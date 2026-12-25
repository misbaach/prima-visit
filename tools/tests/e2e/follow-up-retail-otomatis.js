// Follow up WhatsApp Retail tahap 2A — pemicu otomatis (migrasi 096, keputusan 23 Des 2026 —
// docs/keputusan/2026-12-23-follow-up-retail-otomatis.md): setelah sample (3 hari), setelah membeli (14), lama tidak datang (60),
// ulang tahun (hari H) langsung menjadi follow up "direncanakan" milik BA yang terakhir melayani; hanya pemicu 7 hari terakhir;
// dilewati bila jangan dihubungi / BA nonaktif / LogBook sudah punya follow up / masih ada rencana BA yang sama (selain ultah);
// kunjungan baru membatalkan "lama"; Admin mengatur aktif & hari di Template WA; sekali sehari lewat halaman BA atau Cron.
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, vp) {
    const p = await (await browser.newContext({ viewport: vp || { width: 1280, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await env.afterLogin(p);
    return p;
  }
  const text = async (p, sel) => ((await p.locator(sel).first().innerText()) || '').replace(/\s+/g, ' ').trim();
  const clickReload = async (p, sel) => Promise.all([p.waitForNavigation(), p.click(sel)]);
  const user = email => sql(`SELECT id FROM users WHERE email = '${email}'`);
  const tpl = nama => sql(`SELECT id FROM retail_wa_templates WHERE nama = '${nama}'`);
  const cust = hp => sql(`SELECT id FROM customers WHERE no_hp = '${hp}'`);
  const auto = (c, col) => sql(`SELECT ${col} FROM retail_followups WHERE customer_id = ${c} AND dibuat_oleh IS NULL ORDER BY id DESC LIMIT 1`);
  // hanya customer uji (nomor 0813000070xx) — data demo bisa ikut memicu follow up otomatis
  const OURS = "customer_id IN (SELECT id FROM customers WHERE no_hp LIKE '0813000070%')";
  const autoCount = () => sql(`SELECT COUNT(*) FROM retail_followups WHERE dibuat_oleh IS NULL AND ${OURS}`);
  const dropDemo = () => sql(`DELETE FROM retail_followups WHERE dibuat_oleh IS NULL AND NOT ${OURS}`);

  // ---------------------------------------------------------------- migrasi 096
  ok(sql("SHOW COLUMNS FROM retail_followups LIKE 'otomatis_kunci'") !== '' && sql("SHOW COLUMNS FROM retail_followups LIKE 'sumber'") !== ''
    && tpl('Lama tidak berkunjung') !== '' && tpl('Selamat ulang tahun') !== ''
    && sql("SELECT GROUP_CONCAT(CONCAT(kunci, '=', nilai) ORDER BY kunci) FROM app_settings WHERE kunci IN ('retail_fu_sample', 'retail_fu_pembelian', 'retail_fu_lama', 'retail_fu_ultah')")
      === 'retail_fu_lama=60,retail_fu_pembelian=14,retail_fu_sample=3,retail_fu_ultah=0',
    'Migrasi 096: kolom sumber & otomatis_kunci, template "Lama tidak berkunjung" & "Selamat ulang tahun", hari bawaan 3/14/60/hari H');
  // mulai bersih: data demo tidak ikut, hari ini dianggap sudah dijalankan (dijalankan ulang lewat Simpan pengaturan)
  sql("DELETE FROM retail_followups WHERE dibuat_oleh IS NULL");
  sql(`REPLACE INTO app_settings (kunci, nilai, diperbarui_pada) VALUES ('retail_fu_terakhir', '${env.today()}', NOW())`);

  // ---------------------------------------------------------------- data uji: LogBook lalu dimundurkan
  const ayu = await login('ayu.ba@primaderma.id');
  const siti = await login('siti.ba@primaderma.id');
  const rina = await login('rina.admin@primaderma.id');
  const AYU = user('ayu.ba@primaderma.id'), SITI = user('siti.ba@primaderma.id');
  const store = env.lastStore(AYU), sitiStore = env.lastStore(SITI);
  const w = sql("SELECT CONCAT(k.provinsi_kode, '|', k.kode, '|', kc.kode) FROM wil_kecamatan kc JOIN wil_kabupaten k ON k.kode = kc.kabupaten_kode LIMIT 1").split('|');
  const product = (jenis, st) => sql(`SELECT p.id FROM products p JOIN store_stocks s ON s.produk_id = p.id AND s.store_id = ${st}
    WHERE p.jenis = '${jenis}' AND p.status_aktif = 1 AND s.stok > 5 ORDER BY p.id LIMIT 1`);
  const name = id => sql(`SELECT nama_produk FROM products WHERE id = ${id}`);
  const entry = (st, hp, nama, jenis, over) => Object.assign({ store_id: st, no_hp: hp, nama_customer: nama, gender: 'Perempuan',
    provinsi_kode: w[0], kabupaten_kode: w[1], kecamatan_kode: w[2], jam_kunjungan: '11:00', topik_edukasi: 'Uji otomatis',
    'items[0][produk_id]': product(jenis === 'Sample' ? 'Sample' : 'Jual', st), 'items[0][jenis_item]': jenis, 'items[0][jumlah]': 1 }, over || {});
  // LogBook dibuat hari ini lewat API, lalu dipindah ke kunjungan N hari lalu
  async function past(p, ba, st, hp, nama, jenis, days, over) {
    const r = await env.api(p, 'logbook/simpan', entry(st, hp, nama, jenis, over));
    if (!r.ok) throw new Error('LogBook gagal: ' + JSON.stringify(r));
    const day = env.today(-days);
    sql(`INSERT IGNORE INTO visits (ba_id, store_id, tanggal) VALUES (${ba}, ${st}, '${day}')`);
    const visit = sql(`SELECT id FROM visits WHERE ba_id = ${ba} AND store_id = ${st} AND tanggal = '${day}'`);
    sql(`UPDATE logbooks SET visit_id = ${visit}, tanggal = '${day}' WHERE id = ${r.id}`);
    return { lb: r.id, c: cust(hp) };
  }
  const S  = await past(ayu, AYU, store, '081300007001', 'SARI SAMPLE TIGA', 'Sample', 3);
  const S2 = await past(ayu, AYU, store, '081300007002', 'SANTI SAMPLE DUA', 'Sample', 2);
  const S9 = await past(ayu, AYU, store, '081300007003', 'SELA SAMPLE LAMA', 'Sample', 12);
  const P  = await past(ayu, AYU, store, '081300007004', 'PUTRI BELI EMPAT', 'Purchase', 14);
  const PF = await past(ayu, AYU, store, '081300007005', 'PRITA ADA RENCANA', 'Purchase', 14, { tanggal_follow_up: env.today(2) });
  const L  = await past(ayu, AYU, store, '081300007006', 'LINA LAMA TIDAK DATANG', 'Purchase', 61);
  const U  = await past(ayu, AYU, store, '081300007007', 'UMI ULANG TAHUN', 'Purchase', 30);
  const D  = await past(ayu, AYU, store, '081300007008', 'DEWI JANGAN DIHUBUNGI', 'Sample', 3);
  const X  = await past(siti, SITI, sitiStore, '081300007009', 'XENA BA NONAKTIF', 'Sample', 3);
  const t = env.today().split('-');
  sql(`UPDATE customers SET tanggal_lahir = '${+t[0] - 30}-${t[1]}-${t[2]}' WHERE id = ${U.c}`);
  sql(`INSERT INTO pdc_customer_contact (customer_id, jangan_hubungi_pada) VALUES (${D.c}, NOW()) ON DUPLICATE KEY UPDATE jangan_hubungi_pada = NOW()`);
  sql(`UPDATE users SET status_aktif = 0 WHERE id = ${SITI}`);
  // template pribadi Ayu untuk "lama" didahulukan dari template bersama
  await env.api(ayu, 'follow-up/template/simpan', { id: 0, bersama: '0', nama: 'Kangen Ayu', jenis: 'lama', isi: 'Halo Kak {nama}, kangen nih. {nama_ba}' });
  ok(autoCount() === '0', 'Belum ada follow up otomatis sebelum dijalankan');

  // ---------------------------------------------------------------- pengaturan Admin → dijalankan
  const bad = await env.api(rina, 'follow-up/template/otomatis', { 'aktif[sample]': 1, 'hari[sample]': 0 });
  const deny = await env.api(ayu, 'follow-up/template/otomatis', { 'aktif[sample]': 1, 'hari[sample]': 3 });
  ok(!bad.ok && bad.errors['hari[sample]'] && !deny.ok && autoCount() === '0', 'Pengaturan: hari 0 ditolak per isian; BA tidak bisa mengubah');
  await rina.goto(B + '/follow-up/aturan');   // tab Aturan otomatis (revisi UI 25 Des 2026)
  ok(await rina.locator('[data-fu-auto-row]').count() === 4 && await rina.inputValue('[name="hari[pembelian]"]') === '14'
    && await rina.locator('[name="aktif[ultah]"]').isChecked(), 'Admin: 4 pemicu dengan hari bawaan, semua aktif');
  await clickReload(rina, '[data-fu-auto-form] button[type=submit]');
  dropDemo();
  ok(autoCount() === '4', 'Simpan pengaturan menjalankan pemicu: 4 follow up otomatis dibuat');

  const row = c => auto(c, "CONCAT_WS('|', sumber, ba_id, status, tanggal_rencana, IFNULL(produk, '-'), template_id)");
  ok(row(S.c) === ['sample', AYU, 'direncanakan', env.today(), name(product('Sample', store)), tpl('Tanya hasil sample')].join('|'),
    'Setelah sample: kunjungan 3 hari lalu → rencana hari ini, milik BA kunjungan, {produk} = sample, template "setelah sample"');
  ok(row(P.c) === ['pembelian', AYU, 'direncanakan', env.today(), name(product('Jual', store)), tpl('Terima kasih sudah membeli')].join('|'),
    'Setelah membeli: kunjungan 14 hari lalu → rencana hari ini, template "setelah membeli"');
  ok(row(L.c) === ['lama', AYU, 'direncanakan', env.today(-1), '-', tpl('Kangen Ayu')].join('|'),
    'Lama tidak datang: kunjungan terakhir 61 hari lalu → rencana kemarin (hari ke-60), template pribadi BA didahulukan');
  ok(row(U.c) === ['ultah', AYU, 'direncanakan', env.today(), '-', tpl('Selamat ulang tahun')].join('|'),
    'Ulang tahun hari ini → follow up milik BA LogBook terakhir, template "Selamat ulang tahun"');
  ok([S2, S9, PF, D, X].every(x => sql(`SELECT COUNT(*) FROM retail_followups WHERE customer_id = ${x.c} AND dibuat_oleh IS NULL`) === '0'),
    'Tidak dibuat: pemicu belum tiba (2 hari), lewat 7 hari terakhir (12 hari), LogBook sudah punya rencana, jangan dihubungi, BA nonaktif');
  ok(sql(`SELECT COUNT(*) FROM retail_followup_log WHERE oleh IS NULL AND status = 'direncanakan'
    AND followup_id IN (SELECT id FROM retail_followups WHERE ${OURS})`) === '4',
    'Jejak status dibuat oleh sistem (oleh kosong)');
  await clickReload(rina, '[data-fu-auto-form] button[type=submit]');
  dropDemo();
  ok(autoCount() === '4', 'Dijalankan ulang → tidak ganda (otomatis_kunci unik)');

  // ---------------------------------------------------------------- tampilan BA
  await ayu.goto(B + '/follow-up');
  const card = `[data-fu-item="${auto(S.c, 'id')}"]`;
  ok(/Otomatis · Setelah sample/.test(await text(ayu, card + ' [data-fu-source]')) && /Dibuat sistem/.test(await text(ayu, card + ' [data-fu-made]'))
    && /Dari LogBook/.test(await text(ayu, card + ' [data-fu-context]')),
    'Kartu follow up: label "Otomatis · Setelah sample", "Dibuat sistem", konteks LogBook asal');
  ok(/Otomatis · Lama tidak datang/.test(await text(ayu, `[data-fu-item="${auto(L.c, 'id')}"]`))
    && /Kunjungan terakhir/.test(await text(ayu, `[data-fu-item="${auto(L.c, 'id')}"] [data-fu-context]`)),
    'Lama tidak datang: label & konteks kunjungan terakhir');
  await ayu.goto(B + '/dashboard');
  ok(await ayu.locator('[data-fu-source]').count() >= 1, 'Beranda BA: follow up hari ini menandai yang otomatis');
  await ayu.goto(B + '/follow-up/template');
  ok(/Lama tidak datang: 60 hari/.test(await text(ayu, '[data-fu-auto-summary]')) && await ayu.locator('[data-fu-auto-form]').count() === 0,
    'BA: ringkasan pengaturan otomatis tanpa formulir');

  // ---------------------------------------------------------------- kunjungan baru membatalkan "lama"
  const back = await env.api(ayu, 'logbook/simpan', entry(store, '081300007006', 'LINA LAMA TIDAK DATANG', 'Purchase'));
  ok(back.ok && auto(L.c, 'status') === 'batal'
    && sql(`SELECT COUNT(*) FROM retail_followup_log WHERE followup_id = ${auto(L.c, 'id')} AND status = 'batal' AND oleh IS NULL`) === '1',
    'Customer datang lagi → follow up "lama tidak datang" yang belum terkirim dibatalkan sistem');

  // ---------------------------------------------------------------- nonaktif & sekali sehari
  await rina.goto(B + '/follow-up/aturan');   // tab Aturan otomatis (revisi UI 25 Des 2026)
  await rina.uncheck('[name="aktif[sample]"]');
  await clickReload(rina, '[data-fu-auto-form] button[type=submit]');
  const N = await past(ayu, AYU, store, '081300007010', 'NINA SAMPLE BARU', 'Sample', 3);
  const Q = await past(ayu, AYU, store, '081300007011', 'QORI BELI BARU', 'Purchase', 15);
  sql(`UPDATE app_settings SET nilai = '${env.today(-1)}' WHERE kunci = 'retail_fu_terakhir'`);
  await ayu.goto(B + '/follow-up');
  ok(sql("SELECT nilai FROM app_settings WHERE kunci = 'retail_fu_sample'") === ''
    && sql(`SELECT COUNT(*) FROM retail_followups WHERE customer_id = ${N.c}`) === '0'
    && auto(Q.c, "CONCAT(sumber, '|', tanggal_rencana)") === `pembelian|${env.today(-1)}`
    && sql("SELECT nilai FROM app_settings WHERE kunci = 'retail_fu_terakhir'") === env.today(),
    'Pemicu nonaktif tidak dibuat; halaman BA pertama hari ini menjalankan pemicu (membeli 15 hari lalu → rencana kemarin)');
  sql(`UPDATE users SET status_aktif = 1 WHERE id = ${SITI}`);

  // ---------------------------------------------------------------- aksesibilitas
  const phone = await login('rina.admin@primaderma.id', { width: 390, height: 844 });
  for (const [p, url] of [[phone, '/follow-up/aturan'], [phone, '/follow-up/template'], [await login('ayu.ba@primaderma.id', { width: 390, height: 844 }), '/follow-up']]) {
    await p.goto(B + url);
    await p.evaluate(AXE);
    const v = await p.evaluate(async () => (await axe.run('main', { runOnly: ['wcag2a', 'wcag2aa'] })).violations.map(x => x.id));
    ok(v.length === 0 && await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `axe + tanpa geser horizontal (HP) ${url}: ` + (v.join(', ') || '0 pelanggaran'));
  }
  ok(errors.length === 0, 'Tanpa galat JavaScript' + (errors.length ? ': ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

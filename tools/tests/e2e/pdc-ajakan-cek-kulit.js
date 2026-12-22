// Ajakan cek kulit ulang Primaderma Center (migrasi 091, Pengaturan PDC tahap 2 — docs/keputusan/2026-12-21-pengaturan-pdc.md):
// saran di Tugas Hari Ini N hari (bawaan 60) setelah cek kulit LineVu terakhir di toko PDC, tampil 7 hari, Follow up / Lewati;
// template "Ajakan cek kulit ulang" dengan {tanggal_cek}; jumlah hari diatur di Pengaturan → Aturan (kosong = mati).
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
  const text = async (p, sel) => (await p.locator(sel).first().innerText()).replace(/\s+/g, ' ').trim();
  const clickReload = async (p, sel) => Promise.all([p.waitForNavigation(), p.click(sel)]);

  // ---------------------------------------------------------------- migrasi 091
  const TCEK = sql("SELECT id FROM pdc_wa_templates WHERE jenis = 'cek_kulit'");
  ok(TCEK !== '' && /\{tanggal_cek\}/.test(sql(`SELECT isi FROM pdc_wa_templates WHERE id = ${TCEK}`))
    && sql("SELECT nilai FROM app_settings WHERE kunci = 'pdc_cek_kulit_hari'") === '60',
    'Migrasi 091: template "Ajakan cek kulit ulang" ({tanggal_cek}) + ajakan 60 hari setelah cek kulit');

  // ---------------------------------------------------------------- toko PDC, akun, pelanggan & cek kulit uji
  const rina = await login('rina.admin@primaderma.id');
  const KOTA = sql('SELECT id FROM cities ORDER BY id LIMIT 1');
  await env.api(rina, 'pdc/simpan_toko', { nama_toko: 'Primaderma Center', kode: 'PDC', kota_id: KOTA, retailer_id: sql('SELECT id FROM retailers ORDER BY id LIMIT 1') });
  const PDC = sql("SELECT id FROM stores WHERE unit = 'pdc'");
  const FIELD = sql("SELECT id FROM stores WHERE unit <> 'pdc' ORDER BY id LIMIT 1");
  for (const [u, role] of [['ba.pdc', 'ba_pdc'], ['admin.pdc', 'admin_pdc']]) {
    sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
      SELECT 'UJI ${u}', '${u}@primaderma.id', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), ${KOTA}, 1, 0, NOW() FROM users WHERE email = 'rina.admin@primaderma.id'`);
  }
  const baId = sql("SELECT id FROM users WHERE email = 'ba.pdc@primaderma.id'");
  const [A, Bc, C, D, E, F] = sql('SELECT id FROM customers WHERE kode IS NOT NULL ORDER BY id LIMIT 6').split(/\s+/);
  sql(`UPDATE customers SET no_hp = CONCAT('0812345', LPAD(id, 5, '0')) WHERE id IN (${[A, Bc, C, D, E, F].join()})`);
  const check = (cid, days, store = PDC) => sql(`INSERT INTO skin_analyses (customer_id, store_id, dibuat_oleh, tanggal_pemeriksaan, persetujuan_pada, dibuat_pada)
    VALUES (${cid}, ${store}, ${baId}, '${env.today(-days)}', NOW(), NOW())`);
  check(A, 90); check(A, 60);      // A: cek terakhir 60 hari lalu → hari pertama ajakan
  check(Bc, 66);                   // B: 66 hari lalu → hari terakhir (berlaku 7 hari: 60–66)
  check(C, 67);                    // C: 67 hari lalu → sudah lewat
  check(D, 59);                    // D: 59 hari lalu → belum
  check(E, 62, FIELD);             // E: cek di toko lapangan, bukan PDC → tidak
  check(F, 61);                    // F: jangan dihubungi → tidak
  sql(`INSERT INTO pdc_customer_contact (customer_id, jangan_hubungi_pada, jangan_hubungi_oleh) VALUES (${F}, NOW(), ${baId})`);

  // ---------------------------------------------------------------- Tugas Hari Ini
  const ba = await login('ba.pdc@primaderma.id');
  await ba.goto(B + '/pdc/tugas');
  const rows = async () => ba.$$eval('[data-task="cek_kulit"]', r => r.map(x => x.dataset.taskCustomer + '@' + x.dataset.taskKey));
  ok((await rows()).join() === [`${Bc}@${env.today(-66)}`, `${A}@${env.today(-60)}`].join()
    && /60 hari sejak cek kulit LineVu terakhir/.test(await text(ba, '[data-task-section="cek_kulit"]'))
    && /Cek kulit terakhir/.test(await text(ba, '[data-task-section="cek_kulit"] thead')),
    'Tugas Hari Ini: Ajakan cek kulit ulang untuk B (66 hari) & A (60 hari, cek terakhir); bukan C (lewat 7 hari), D (belum), E (lapangan), F (jangan dihubungi) — pelanggan tanpa belanja tetap muncul');
  await ba.click(`[data-task="cek_kulit"][data-task-customer="${A}"] [data-fu-open]`);
  await ba.waitForSelector('#followup-modal:not(.hidden)');
  const pesan = await ba.inputValue('[data-fu-pesan]');
  const tgl = sql(`SELECT DATE_FORMAT('${env.today(-60)}', '%Y')`);
  ok(await ba.inputValue('[data-fu-template]') === TCEK && pesan.includes('cek kulit terakhir Kakak pada ') && pesan.includes(tgl) && !/\{(?!nama_ba\})/.test(pesan),
    'Follow up: template Ajakan cek kulit ulang terpilih, {tanggal_cek} terisi tanggal cek terakhir — ' + pesan);
  await clickReload(ba, '[data-fu-form] button[type=submit]');
  ok(sql(`SELECT CONCAT(sumber, '|', kunci, '|', template_id) FROM pdc_followups WHERE customer_id = ${A}`) === `cek_kulit|${env.today(-60)}|${TCEK}`
    && !(await rows()).includes(`${A}@${env.today(-60)}`), 'Simpan follow up: sumber cek_kulit + kunci tanggal cek; tugas A hilang');
  let r = await env.api(ba, 'pdc/tugas/lewati', { customer_id: Bc, jenis: 'cek_kulit', kunci: env.today(-66) });
  await ba.reload();
  ok(r.ok && (await rows()).length === 0, 'Lewati ajakan cek kulit B → hilang dari Tugas Hari Ini');
  check(Bc, 0);
  ok(sql(`SELECT COUNT(*) FROM pdc_task_skips WHERE customer_id = ${Bc} AND jenis = 'cek_kulit'`) === '1', 'Lewati tercatat dengan kunci tanggal cek itu (cek kulit berikutnya → ajakan baru)');

  // ---------------------------------------------------------------- Pengaturan → Aturan
  const apdc = await login('admin.pdc@primaderma.id');
  await apdc.goto(B + '/pdc/pengaturan/aturan');
  ok(/Ajakan cek kulit ulang/.test(await text(apdc, '[data-skin-rule]')) && /Saran/.test(await text(apdc, '[data-skin-rule]'))
    && /60 hari/.test(await text(apdc, '[data-skin-days]')) && /Otomatis/.test(await text(apdc, '[data-rules]')),
    'Pengaturan → Aturan: kartu Ajakan cek kulit ulang (Saran, 60 hari); aturan belanja bertanda Otomatis');
  r = await env.api(ba, 'pdc/template/cek_kulit', { hari: 30 });
  ok(!r.ok && sql("SELECT nilai FROM app_settings WHERE kunci = 'pdc_cek_kulit_hari'") === '60', 'BA PDC tidak bisa mengubah ajakan cek kulit');
  r = await env.api(apdc, 'pdc/template/cek_kulit', { hari: 5 });
  ok(!r.ok && r.errors && r.errors.hari, 'Kurang dari 14 hari ditolak');
  await apdc.click('[data-skin-edit]');
  await apdc.waitForSelector('#skin-modal:not(.hidden)');
  await apdc.fill('[data-skin-form] [name="hari"]', '59');
  await clickReload(apdc, '[data-skin-form] button[type=submit]');
  await ba.goto(B + '/pdc/tugas');
  ok(sql("SELECT nilai FROM app_settings WHERE kunci = 'pdc_cek_kulit_hari'") === '59' && (await rows()).join() === `${D}@${env.today(-59)}`,
    'Ubah ke 59 hari → D (59 hari lalu) muncul; C tetap tidak');
  await apdc.goto(B + '/pdc/pengaturan/aturan');
  await apdc.click('[data-skin-edit]');
  await apdc.waitForSelector('#skin-modal:not(.hidden)');
  await apdc.fill('[data-skin-form] [name="hari"]', '');
  await clickReload(apdc, '[data-skin-form] button[type=submit]');
  await ba.goto(B + '/pdc/tugas');
  ok(/Nonaktif/.test(await text(apdc, '[data-skin-rule]')) && await ba.locator('[data-task-section="cek_kulit"]').count() === 0
    && (await env.api(ba, 'pdc/tugas/lewati', { customer_id: D, jenis: 'cek_kulit', kunci: env.today(-59) })).ok === false,
    'Kosongkan → ajakan cek kulit mati: kartu Nonaktif, bagian hilang dari Tugas Hari Ini');

  // ---------------------------------------------------------------- HP: aksesibilitas & tanpa geser horizontal
  await env.api(apdc, 'pdc/template/cek_kulit', { hari: 60 });
  check(E, 60);
  const phone = await login('admin.pdc@primaderma.id', { width: 390, height: 844 });
  for (const url of ['/pdc/pengaturan/aturan', '/pdc/tugas']) {
    await phone.goto(B + url);
    await phone.evaluate(AXE);
    const v = await phone.evaluate(async () => (await axe.run('main', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
    ok(v.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `axe + tanpa geser horizontal (HP) ${url}: ` + (v.join(', ') || '0 pelanggaran'));
  }

  ok(errors.length === 0, 'Tanpa error JavaScript' + (errors.length ? ' — ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

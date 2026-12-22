// Follow up WhatsApp PDC bagian 2 (migrasi 076, keputusan 16 Des 2026 — docs/keputusan/2026-12-16-follow-up-otomatis-pdc.md) &
// follow up otomatis dari penjualan (migrasi 088, keputusan 21 Des 2026 — docs/keputusan/2026-12-21-follow-up-dari-penjualan.md):
// setiap belanja langsung membuat follow up per aturan "N hari setelah belanja" (+ Sapa pelanggan baru), tanpa Follow up / Lewati;
// atribusi: belanja PDC ≤ 14 hari setelah ditandai terkirim → status membeli otomatis + order tertaut; rekap 30 hari di Follow up.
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
  const raw = async (p, sel) => (await p.locator(sel).first().textContent()).replace(/\s+/g, ' ').trim();   // juga isi yang tersembunyi
  const clickReload = async (p, sel) => Promise.all([p.waitForNavigation(), p.click(sel)]);
  const fu = where => sql(`SELECT id FROM pdc_followups WHERE ${where} ORDER BY id DESC LIMIT 1`);

  // ---------------------------------------------------------------- migrasi 076
  const R1 = sql("SELECT id FROM pdc_followup_rules WHERE nama = 'Tanya hasil pemakaian'");
  const TPAKAI = sql("SELECT id FROM pdc_wa_templates WHERE jenis = 'pemakaian'");
  ok(R1 !== '' && sql(`SELECT CONCAT(hari, '|', template_id, '|', aktif) FROM pdc_followup_rules WHERE id = ${R1}`) === `7|${TPAKAI}|1`,
    'Migrasi 076 & 090: aturan awal "Tanya hasil pemakaian" 7 hari setelah belanja → template pemakaian, aktif');
  sql(`UPDATE pdc_followup_rules SET hari = 14 WHERE id = ${R1}`);   // skenario di bawah memakai 14 hari
  ok(/aturan follow up/.test(sql("SELECT nama_fitur FROM permissions WHERE kode_fitur = 'pdc.settings'")), 'Migrasi 076: nama izin pdc.settings menyebut aturan');

  // ---------------------------------------------------------------- toko PDC, akun, pelanggan & order uji
  const rina = await login('rina.admin@primaderma.id');
  const KOTA = sql('SELECT id FROM cities ORDER BY id LIMIT 1');
  await env.api(rina, 'pdc/simpan_toko', { nama_toko: 'Primaderma Center', kode: 'PDC', kota_id: KOTA, retailer_id: sql('SELECT id FROM retailers ORDER BY id LIMIT 1') });
  const PDC = sql("SELECT id FROM stores WHERE unit = 'pdc'");
  for (const [u, role] of [['ba.pdc', 'ba_pdc'], ['admin.pdc', 'admin_pdc']]) {
    sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
      SELECT 'UJI ${u}', '${u}@primaderma.id', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), ${KOTA}, 1, 0, NOW() FROM users WHERE email = 'rina.admin@primaderma.id'`);
  }
  const [G, H, I, J, K, L, M] = sql('SELECT id FROM customers WHERE kode IS NOT NULL ORDER BY id LIMIT 7').split(/\s+/);
  sql(`UPDATE customers SET tanggal_lahir = NULL WHERE id IN (${[G, H, I, J, K, L, M].join()})`);
  let id = 82000;
  const order = (customer, days, item = 'SERUM UJI', total = 50000) => {
    id++;
    sql(`INSERT INTO jubelio_orders (salesorder_id, salesorder_no, nama_pembeli, customer_id, store_id, tanggal, grand_total, disinkron_pada)
      VALUES (${id}, 'SO-${id}', 'X', ${customer}, ${PDC}, '${env.today(-days)} 10:00:00', ${total}, NOW())`);
    sql(`INSERT INTO jubelio_order_items (salesorder_id, kode_barang, nama_barang, qty, harga, jumlah) VALUES (${id}, 'K-${id}', '${item}', 1, ${total}, ${total})`);
    return id;
  };
  // G 15 hari & J 16 hari (masuk aturan 14: hari 14–20) · H 10 hari (belum) · I 21 hari (lewat) · K 31 hari (untuk aturan 30 baru)
  order(G, 40, 'TONER UJI'); order(G, 15, 'SUNSCREEN UJI'); order(J, 16); order(H, 10); order(I, 21); order(K, 31); order(L, 45); order(M, 50);

  // ---------------------------------------------------------------- migrasi 088: follow up otomatis dari penjualan
  const baId = sql("SELECT id FROM users WHERE email = 'ba.pdc@primaderma.id'");
  ok(sql("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pdc_followups'"
    + " AND COLUMN_NAME IN ('otomatis_kunci', 'salesorder_asal')") === '2' && sql(`SELECT IFNULL(mulai, '-') FROM pdc_followup_rules WHERE id = ${R1}`) === '-',
    'Migrasi 088: kolom otomatis_kunci & salesorder_asal; aturan lama berlaku untuk semua belanja (mulai kosong)');
  sql(`UPDATE customers SET no_hp = CONCAT('0812345', LPAD(id, 5, '0')) WHERE id IN (${[G, H, I, J, K, M].join()})`);
  sql(`UPDATE customers SET no_hp = '0215550000' WHERE id = ${L}`);                       // bukan nomor WhatsApp
  sql(`INSERT INTO pdc_customer_contact (customer_id, jangan_hubungi_pada, jangan_hubungi_oleh) VALUES (${M}, NOW(), ${baId})`);
  sql(`INSERT INTO pdc_task_skips (customer_id, jenis, aturan_id, kunci, dilewati_oleh, dilewati_pada)
    VALUES (${K}, 'aturan', ${R1}, '${env.today(-31)}', ${baId}, NOW())`);                // sudah dilewati sebelum migrasi 088
  sql(`INSERT INTO jubelio_salesmen (salesmen_id, nama, user_id, dilihat_pada) VALUES (601, 'SARI PENJUAL', NULL, NOW()), (602, 'DEWI KASIR', ${baId}, NOW())`);
  sql(`UPDATE jubelio_orders SET salesmen_id = 601 WHERE salesorder_id = 82003`);    // J: penjual belum ditautkan
  sql(`UPDATE jubelio_orders SET salesmen_id = 602 WHERE salesorder_id = 82004`);    // H: penjual tertaut ke ba.pdc

  const SINCE = "FROM app_settings WHERE kunci = 'pdc_followup_mulai'";
  ok(sql(`SELECT nilai ${SINCE}`) === '2026-12-01', 'Migrasi 089: follow up otomatis hanya dari belanja sejak 1 Des 2026');
  sql(`UPDATE app_settings SET nilai = '${env.today(-20)}' WHERE kunci = 'pdc_followup_mulai'`);
  const ba = await login('ba.pdc@primaderma.id');   // setelah batas diatur: Beranda PDC ikut membuat follow up otomatis
  await ba.goto(B + '/pdc/tugas');
  ok(sql(`SELECT GROUP_CONCAT(customer_id ORDER BY customer_id) FROM pdc_followups WHERE otomatis_kunci IS NOT NULL`) === [G, H, J].join(),
    'Belanja sebelum batas tanggal (I, 21 hari lalu) tidak dibuatkan follow up otomatis');
  sql(`DELETE ${SINCE}`);                                                                  // kosong = semua belanja
  await ba.goto(B + '/pdc/tugas');
  ok(await ba.locator('[data-task-section^="aturan_"], [data-task-section="baru"], [data-task-section="habis"]').count() === 0,
    'Tugas Hari Ini: aturan, pelanggan baru & hampir habis bukan tugas lagi (tanpa Follow up / Lewati)');
  const auto = (cid, rule = R1) => sql(`SELECT id FROM pdc_followups WHERE customer_id = ${cid} AND otomatis_kunci LIKE 'aturan:${rule}:%'
    AND status = 'direncanakan' ORDER BY id DESC LIMIT 1`);
  ok(sql(`SELECT GROUP_CONCAT(customer_id ORDER BY customer_id) FROM pdc_followups WHERE otomatis_kunci LIKE 'aturan:${R1}:%'`) === [G, H, I, J].join(),
    'Belanja → follow up otomatis untuk G, H, I, J; tidak untuk K (sudah dilewati), L (bukan nomor WA), M (jangan dihubungi)');
  const fG = auto(G);
  ok(sql(`SELECT CONCAT(sumber, '|', aturan_id, '|', kunci, '|', template_id, '|', tanggal_rencana, '|', IFNULL(dibuat_oleh, '-'), '|', salesorder_asal)
    FROM pdc_followups WHERE id = ${fG}`) === `aturan|${R1}|${env.today(-15)}|${TPAKAI}|${env.today(-1)}|-|82002`
    && sql(`SELECT CONCAT(status, '|', IFNULL(oleh, 'otomatis')) FROM pdc_followup_log WHERE followup_id = ${fG}`) === 'direncanakan|otomatis',
    'G: dari belanja terakhir (bukan 40 hari lalu), rencana = belanja + 14 hari, template aturan, tanpa pemilik, jejak otomatis');
  const pesanG = sql(`SELECT pesan FROM pdc_followups WHERE id = ${fG}`);
  ok(/saya \{nama_ba\} dari Primaderma Center/.test(pesanG) && /hasil pemakaian SUNSCREEN UJI yang dibeli/.test(pesanG)
    && !/\{(?!nama_ba\})/.test(pesanG), 'Pesan terisi: {produk} dari order itu; {nama_ba} dibiarkan (diisi BA yang mengirim) — ' + pesanG);
  ok(sql(`SELECT CONCAT(IFNULL(dibuat_oleh, '-'), '|', tanggal_rencana) FROM pdc_followups WHERE id = ${auto(H)}`) === `${baId}|${env.today(4)}`
    && /saya \{nama_ba\} dari/.test(sql(`SELECT pesan FROM pdc_followups WHERE id = ${auto(H)}`))
    && /saya \{nama_ba\} dari/.test(sql(`SELECT pesan FROM pdc_followups WHERE id = ${auto(J)}`)) && sql(`SELECT IFNULL(dibuat_oleh, '-') FROM pdc_followups WHERE id = ${auto(J)}`) === '-',
    'Penjual tertaut → pemilik akun itu; belum tertaut → tanpa pemilik; nama penjual tidak masuk ke pesan');
  ok(/saya Uji dari/.test(await raw(ba, `[data-fu-item="${fG}"] [data-fu-message]`))
    && /saya%20Uji%20dari/.test(await ba.getAttribute(`[data-fu-item="${fG}"] [data-fu-wa]`, 'href')),
    'Follow up otomatis tampil & dibuka di WhatsApp dengan nama BA yang login (Uji), bukan penjual / "Admin"');
  ok(/Dibuat otomatis dari penjualan SO-82002/.test(await text(ba, `[data-fu-item="${fG}"] [data-fu-made]`))
    && await ba.locator(`[data-fu-item="${fG}"] [data-fu-late]`).count() === 1 && await ba.locator(`[data-fu-item="${fG}"] [data-fu-wa]`).count() === 1,
    'Tugas Hari Ini → Follow up jatuh tempo: "Dibuat otomatis dari penjualan SO-…", terlambat, tombol Buka WhatsApp');
  await ba.reload();
  ok(sql('SELECT COUNT(*) FROM pdc_followups WHERE otomatis_kunci IS NOT NULL') === '4', 'Buka halaman lagi: tidak ada follow up ganda');

  const apdc = await login('admin.pdc@primaderma.id');
  ok((await env.api(apdc, 'pdc/penjual/simpan', { salesmen_id: 601, user_id: baId })).ok
    && sql(`SELECT IFNULL(dibuat_oleh, '-') FROM pdc_followups WHERE id = ${auto(J)}`) === baId,
    'Penjual ditautkan ke akun → follow up otomatis terbukanya pindah ke akun itu');
  await ba.goto(B + '/pdc/follow-up?saya=1&tab=terjadwal');
  ok(await ba.locator(`[data-fu-item="${auto(H)}"]`).count() === 1, '"Milik saya" berisi follow up otomatis dari penjualan akun ini');

  const fIold = auto(I);
  const oI = order(I, 2, 'MASKER UJI');
  await ba.goto(B + '/pdc/follow-up');
  ok(sql(`SELECT status FROM pdc_followups WHERE id = ${fIold}`) === 'batal'
    && sql(`SELECT IFNULL(oleh, 'otomatis') FROM pdc_followup_log WHERE followup_id = ${fIold} AND status = 'batal'`) === 'otomatis'
    && sql(`SELECT CONCAT(kunci, '|', tanggal_rencana, '|', salesorder_asal) FROM pdc_followups WHERE id = ${auto(I)}`) === `${env.today(-2)}|${env.today(12)}|${oI}`,
    'Belanja lagi sebelum terkirim → follow up otomatis lama dibatalkan (jejak otomatis), diganti dari belanja terbaru');
  let r = await env.api(ba, 'pdc/tugas/lewati', { customer_id: G, jenis: 'aturan_' + R1, kunci: env.today(-15) });
  ok(!r.ok, 'Lewati jenis aturan ditolak (bukan tugas lagi)');
  r = await env.api(ba, 'pdc/follow-up/simpan', { customer_id: H, sumber: 'aturan', aturan_id: 99999, kunci: env.today(-10), template_id: '',
    produk: '', tanggal_rencana: env.today(), pesan: 'Halo' });
  ok(!r.ok && r.errors && r.errors.aturan_id, 'Simpan follow up dengan aturan yang tidak ada ditolak');
  r = await env.api(ba, 'pdc/template/aturan', { nama: 'x', hari: 3, template_id: TPAKAI, aktif: 1 });
  ok(!r.ok && sql("SELECT COUNT(*) FROM pdc_followup_rules WHERE nama = 'x'") === '0', 'BA PDC tidak bisa menyimpan aturan');

  // ---------------------------------------------------------------- Admin PDC: kelola aturan
  await apdc.goto(B + '/pdc/pengaturan/aturan');
  ok(await apdc.locator('[data-rule]').count() === 1 && /14 hari setelah belanja · Tanya hasil pemakaian/.test(await text(apdc, `[data-rule="${R1}"]`))
    && /langsung membuat follow up/.test(await text(apdc, 'main')), 'Pengaturan → Aturan: daftar aturan (14 hari · template), keterangan follow up otomatis');
  await apdc.click('[data-rule-add]');
  await apdc.fill('[data-rule-form] [name="nama"]', 'Ingatkan stok');
  await apdc.fill('[data-rule-form] [name="hari"]', '0');
  await apdc.selectOption('[data-rule-form] [name="template_id"]', { label: 'Kangen belanja' });
  ok(await apdc.$eval('[data-rule-form] [name="hari"]', el => el.validity.rangeUnderflow), 'Hari 0 ditahan browser (min 1)');
  r = await env.api(apdc, 'pdc/template/aturan', { nama: 'Ingatkan stok', hari: 0, template_id: TPAKAI, aktif: 1 });
  ok(!r.ok && r.errors && r.errors.hari && sql("SELECT COUNT(*) FROM pdc_followup_rules WHERE nama = 'Ingatkan stok'") === '0', 'Hari 0 ditolak server');
  await apdc.fill('[data-rule-form] [name="hari"]', '30');
  await clickReload(apdc, '[data-rule-form] button[type=submit]');
  const R2 = sql("SELECT id FROM pdc_followup_rules WHERE nama = 'Ingatkan stok'");
  const TKANGEN = sql("SELECT id FROM pdc_wa_templates WHERE nama = 'Kangen belanja'");
  ok(R2 !== '' && sql(`SELECT CONCAT(hari, '|', template_id, '|', aktif, '|', mulai) FROM pdc_followup_rules WHERE id = ${R2}`) === `30|${TKANGEN}|1|${env.today()}`,
    'Tambah aturan 30 hari → Kangen belanja, berlaku sejak hari ini');
  await ba.goto(B + '/pdc/tugas');
  ok(sql(`SELECT COUNT(*) FROM pdc_followups WHERE aturan_id = ${R2}`) === '0', 'Aturan baru tidak membuat follow up dari belanja sebelum aturan dibuat');
  const fHold = auto(H);
  const oH = order(H, 0, 'SERUM UJI');
  await ba.goto(B + '/pdc/tugas');
  ok(sql(`SELECT CONCAT(template_id, '|', tanggal_rencana, '|', salesorder_asal) FROM pdc_followups WHERE id = ${auto(H, R2)}`) === `${TKANGEN}|${env.today(30)}|${oH}`
    && sql(`SELECT status FROM pdc_followups WHERE id = ${fHold}`) === 'batal' && auto(H) !== fHold,
    'Belanja baru: aturan 30 hari ikut membuat follow up (Kangen belanja, +30 hari); aturan 14 hari lama diganti');
  r = await env.api(apdc, 'pdc/template/aturan', { nama: 'y', hari: 5, template_id: sql("SELECT id FROM pdc_wa_templates WHERE aktif = 0 LIMIT 1") || 99999, aktif: 1 });
  ok(!r.ok && r.errors && r.errors.template_id, 'Template nonaktif / tidak ada ditolak');
  await apdc.goto(B + '/pdc/pengaturan/aturan');
  await apdc.click(`[data-rule="${R2}"] [data-rule-edit]`);
  await apdc.uncheck('[data-rule-form] [name="aktif"]');
  await clickReload(apdc, '[data-rule-form] button[type=submit]');
  ok(/Nonaktif/.test(await text(apdc, `[data-rule="${R2}"]`)), 'Nonaktifkan aturan');
  order(J, 0);
  await ba.goto(B + '/pdc/tugas');
  ok(auto(J, R2) === '' && auto(J) !== '', 'Aturan nonaktif tidak membuat follow up dari belanja baru');
  r = await env.api(apdc, 'pdc/template/aturan', { id: R1, nama: 'Tanya hasil pemakaian', hari: 10, template_id: TPAKAI, aktif: 1 });
  ok(r.ok && sql(`SELECT tanggal_rencana FROM pdc_followups WHERE id = ${fG}`) === env.today(-5),
    'Ubah hari aturan 14 → 10: follow up otomatis yang belum dikirim dijadwalkan ulang (belanja 15 hari lalu + 10 hari)');

  // pelanggan baru: belanja pertama ≤ 7 hari lalu → "Sapa pelanggan baru" pada hari belanja
  const N = sql('SELECT id FROM customers WHERE kode IS NOT NULL ORDER BY id LIMIT 7, 1');
  sql(`UPDATE customers SET no_hp = '081299988877' WHERE id = ${N}`);
  const oN = order(N, 1, 'SABUN UJI');
  await ba.goto(B + '/pdc/follow-up');
  const TBARU = sql("SELECT id FROM pdc_wa_templates WHERE jenis = 'baru'");
  ok(sql(`SELECT CONCAT(sumber, '|', template_id, '|', tanggal_rencana, '|', otomatis_kunci) FROM pdc_followups WHERE customer_id = ${N} AND sumber = 'baru'`)
    === `baru|${TBARU}|${env.today(-1)}|baru:0:${oN}` && auto(N) !== '',
    'Belanja pertama → "Sapa pelanggan baru" pada hari belanja + aturan 14 hari');

  // ---------------------------------------------------------------- atribusi pembelian ≤ 14 hari setelah terkirim
  await ba.goto(B + '/pdc/follow-up');
  await clickReload(ba, `[data-fu-item="${fG}"] [data-fu-status="terkirim"]`);
  ok(sql(`SELECT CONCAT(terkirim_oleh, '|', terkirim_pada IS NOT NULL) FROM pdc_followups WHERE id = ${fG}`) === `${baId}|1`, 'Tandai terkirim mencatat pengirim & waktunya');
  const sentAt = sql(`SELECT terkirim_pada FROM pdc_followups WHERE id = ${fG}`);
  const orderAt = (oid, expr) => sql(`UPDATE jubelio_orders SET tanggal = ${expr} WHERE salesorder_id = ${oid}`);
  const early = order(G, 0, 'SERUM UJI', 12000); orderAt(early, `'${sentAt}' - INTERVAL 1 HOUR`);
  await ba.goto(B + '/pdc/follow-up?tab=menunggu');
  ok(sql(`SELECT CONCAT(status, '|', IFNULL(salesorder_id, '-')) FROM pdc_followups WHERE id = ${fG}`) === 'terkirim|-', 'Belanja SEBELUM pesan terkirim tidak dihitung');
  const late = order(G, 0, 'SERUM UJI', 75000); orderAt(late, `'${sentAt}' + INTERVAL 2 DAY`);
  await ba.goto(B + '/pdc/follow-up?tab=selesai');
  ok(sql(`SELECT CONCAT(status, '|', salesorder_id) FROM pdc_followups WHERE id = ${fG}`) === `membeli|${late}`
    && sql(`SELECT COUNT(*) FROM pdc_followup_log WHERE followup_id = ${fG} AND status = 'membeli' AND oleh IS NULL`) === '1',
    'Belanja 2 hari setelah terkirim → membeli otomatis, order tertaut, jejak tanpa akun');
  ok(/Belanja Rp\s?75\.000/.test(await text(ba, `[data-fu-item="${fG}"] [data-fu-order]`)) && /SO-/.test(await text(ba, `[data-fu-item="${fG}"] [data-fu-order]`))
    && /Membeli otomatis/.test(await text(ba, `[data-fu-item="${fG}"]`)), 'Follow up menampilkan belanja tertaut & "Membeli otomatis"');
  await ba.goto(B + '/pdc/follow-up?tab=selesai');
  ok(sql(`SELECT COUNT(*) FROM pdc_followup_log WHERE followup_id = ${fG} AND status = 'membeli'`) === '1', 'Buka halaman lagi: tidak tercatat ganda');

  // L: terkirim 20 hari lalu, belanja 5 hari lalu (= 15 hari setelah terkirim) → di luar jendela
  const mk = (cid, status, sentDaysAgo) => {
    sql(`INSERT INTO pdc_followups (customer_id, sumber, kunci, pesan, tanggal_rencana, status, terkirim_oleh, terkirim_pada, dibuat_oleh, dibuat_pada, diubah_pada)
      VALUES (${cid}, 'manual', '', 'Halo', '${env.today(-sentDaysAgo)}', '${status}', ${baId}, '${env.today(-sentDaysAgo)} 09:00:00', ${baId}, NOW(), NOW())`);
    return fu(`customer_id = ${cid}`);
  };
  const fL = mk(L, 'terkirim', 20); order(L, 5);
  const fM = mk(M, 'membeli', 6); const mOrder = order(M, 3, 'SERUM UJI', 30000);
  await ba.goto(B + '/pdc/follow-up?tab=menunggu');
  ok(sql(`SELECT CONCAT(status, '|', IFNULL(salesorder_id, '-')) FROM pdc_followups WHERE id = ${fL}`) === 'terkirim|-', 'Belanja 15 hari setelah terkirim tidak dihitung (batas 14 hari)');
  ok(sql(`SELECT CONCAT(status, '|', salesorder_id) FROM pdc_followups WHERE id = ${fM}`) === `membeli|${mOrder}`
    && sql(`SELECT COUNT(*) FROM pdc_followup_log WHERE followup_id = ${fM}`) === '0', 'Sudah ditandai membeli manual: order ditautkan tanpa jejak baru');

  // ---------------------------------------------------------------- rekap 30 hari
  const recap = async sel => (await text(ba, `[data-fu-recap] ${sel}`));
  ok(await recap('[data-recap-sent]') === '3' && await recap('[data-recap-bought]') === '2' && /66,7%/.test(await recap('[data-recap-rate]'))
    && /105/.test(await recap('[data-recap-value]')), 'Rekap 30 hari: 3 terkirim, 2 membeli, konversi 66,7%, nilai Rp105rb');
  await ba.click('[data-recap-detail] summary');
  ok(/Tanya hasil pemakaian 1 1/.test(await text(ba, '[data-recap-table="template"]')) && /Tanpa template 2 1/.test(await text(ba, '[data-recap-table="template"]'))
    && /UJI ba\.pdc 3 2/.test(await text(ba, '[data-recap-table="ba"]')), 'Rincian per template & per pengirim');

  // ---------------------------------------------------------------- HP: aksesibilitas & tanpa geser horizontal
  const phone = await login('admin.pdc@primaderma.id', { width: 390, height: 844 });
  for (const url of ['/pdc/pengaturan/aturan', '/pdc/follow-up?tab=selesai', '/pdc/tugas']) {
    await phone.goto(B + url);
    await phone.evaluate(AXE);
    const v = await phone.evaluate(async () => (await axe.run('main', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
    ok(v.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `axe + tanpa geser horizontal (HP) ${url}: ` + (v.join(', ') || '0 pelanggaran'));
  }

  ok(errors.length === 0, 'Tanpa error JavaScript' + (errors.length ? ' — ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

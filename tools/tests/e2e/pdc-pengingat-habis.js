// Pengingat "hampir habis" per barang PDC (migrasi 080, keputusan 16 Des 2026 — docs/keputusan/2026-12-16-pengingat-habis-pdc.md):
// Admin & Admin PDC mengatur lama pakai per kode barang Jubelio (pdc.settings) dengan saran median jarak beli ulang. Sejak migrasi 088
// (docs/keputusan/2026-12-21-follow-up-dari-penjualan.md) setiap belanja barang itu langsung membuat follow up "Hampir habis" yang
// direncanakan 7 hari sebelum perkiraan habis (template "habis"); dibeli lagi → follow up lama yang belum terkirim diganti.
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
  const status = async (p, url) => (await p.request.get(B + url)).status();
  const text = async (p, sel) => (await p.locator(sel).first().innerText()).replace(/\s+/g, ' ').trim();
  const clickReload = async (p, sel) => Promise.all([p.waitForNavigation(), p.click(sel)]);

  // ---------------------------------------------------------------- migrasi 080
  const THABIS = sql("SELECT id FROM pdc_wa_templates WHERE jenis = 'habis'");
  ok(sql("SHOW TABLES LIKE 'pdc_item_durations'") === 'pdc_item_durations' && THABIS !== ''
    && /\{produk\}/.test(sql(`SELECT isi FROM pdc_wa_templates WHERE id = ${THABIS}`)),
    'Migrasi 080: tabel pdc_item_durations + template "Pengingat hampir habis" (jenis habis, memakai {produk})');

  // ---------------------------------------------------------------- toko PDC, akun, pelanggan & order uji
  const rina = await login('rina.admin@primaderma.id');
  const KOTA = sql('SELECT id FROM cities ORDER BY id LIMIT 1');
  await env.api(rina, 'pdc/simpan_toko', { nama_toko: 'Primaderma Center', kode: 'PDC', kota_id: KOTA, retailer_id: sql('SELECT id FROM retailers ORDER BY id LIMIT 1') });
  const PDC = sql("SELECT id FROM stores WHERE unit = 'pdc'");
  for (const [u, role] of [['ba.pdc', 'ba_pdc'], ['spv.pdc', 'supervisor_pdc'], ['admin.pdc', 'admin_pdc']]) {
    sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
      SELECT 'UJI ${u}', '${u}@primaderma.id', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), ${KOTA}, 1, 0, NOW() FROM users WHERE email = 'rina.admin@primaderma.id'`);
  }
  sql('UPDATE pdc_followup_rules SET aktif = 0');   // aturan "N hari setelah belanja" bawaan tidak ikut mengambil pelanggan uji
  sql("DELETE FROM app_settings WHERE kunci = 'pdc_followup_mulai'");   // migrasi 089: tanpa batas tanggal → order uji 100 hari lalu ikut
  const [P, Q, R, S, T] = sql('SELECT id FROM customers WHERE kode IS NOT NULL ORDER BY id LIMIT 5').split(/\s+/);
  sql(`UPDATE customers SET no_hp = CONCAT('0812345', LPAD(id, 5, '0')) WHERE id IN (${[P, Q, R, S, T].join()})`);
  let id = 85000;
  const order = (customer, days, kode, nama) => {
    id++;
    const oid = id;
    sql(`INSERT INTO jubelio_orders (salesorder_id, salesorder_no, nama_pembeli, customer_id, store_id, tanggal, grand_total, disinkron_pada, penjual_dibaca)
      VALUES (${id}, 'SO-${id}', 'X', ${customer}, ${PDC}, '${env.today(-days)} 10:00:00', 50000, NOW(), 1)`);
    sql(`INSERT INTO jubelio_order_items (salesorder_id, kode_barang, nama_barang, qty, harga, jumlah) VALUES (${id}, '${kode}', '${nama}', 1, 50000, 50000)`);
    return oid;
  };
  // SRM-01: P beli 100, 70, 40 hari lalu (jarak 30, 30) · Q beli 95, 63, 60 hari lalu (jarak 32; 3 hari diabaikan) → saran 30 dari 3 data
  for (const d of [100, 70, 40]) order(P, d, 'SRM-01', 'SERUM HABIS UJI');
  for (const d of [95, 63, 60]) order(Q, d, 'SRM-01', 'SERUM HABIS UJI');
  order(R, 20, 'TNR-02', 'TONER HABIS UJI');   // satu kali beli → data belum cukup
  order(S, 50, 'SRM-01', 'SERUM HABIS UJI');   // S "jangan dihubungi" → tidak muncul
  sql(`INSERT INTO pdc_customer_contact (customer_id, jangan_hubungi_pada) VALUES (${S}, NOW())`);
  order(T, 100, 'SRM-01', 'SERUM HABIS UJI');  // T: perkiraan habis 55 hari lalu (> 30 hari) → tidak dibuatkan

  // ---------------------------------------------------------------- akses
  const ba = await login('ba.pdc@primaderma.id');
  const spv = await login('spv.pdc@primaderma.id');
  let r = await env.api(spv, 'pdc/template/simpan_lama_pakai', { kode_barang: 'SRM-01', hari: 30 });
  ok(await status(ba, '/pdc/template/lama-pakai') === 403 && await status(spv, '/pdc/template/lama-pakai') === 403 && !r.ok
    && sql('SELECT COUNT(*) FROM pdc_item_durations') === '0', 'BA PDC & Supervisor PDC: halaman & simpan lama pakai ditolak (pdc.settings)');

  // ---------------------------------------------------------------- Admin PDC: daftar barang + saran
  const apdc = await login('admin.pdc@primaderma.id');
  await apdc.goto(B + '/pdc/pengaturan/aturan');
  ok(/0 dari 2 barang/.test(await text(apdc, '[data-item-summary]')), 'Pengaturan → Aturan: kartu Pengingat restock — 0 dari 2 barang diatur');
  await clickReload(apdc, '[data-item-open]');
  const row = k => `[data-item-row="${k}"]`;
  ok(/\/pdc\/pengaturan\/produk$/.test(apdc.url()) && await apdc.locator('[data-item-row]').count() === 2
    && /30 hari/.test(await text(apdc, `${row('SRM-01')} [data-item-tip]`)) && /3 kali beli ulang/.test(await text(apdc, `${row('SRM-01')} [data-item-tip]`))
    && /Data belum cukup/.test(await text(apdc, `${row('TNR-02')} [data-item-tip]`)),
    'Lama pakai: 2 barang; saran SRM-01 = 30 hari dari 3 kali beli ulang (jarak 3 hari diabaikan); TNR-02 data belum cukup');
  ok((await apdc.$$eval('[data-item-row]', rs => rs.map(x => x.dataset.itemRow))).join() === 'SRM-01,TNR-02', 'Urut pembeli terbanyak dulu');

  await apdc.click(`${row('SRM-01')} [data-item-edit]`);
  await apdc.waitForSelector('#item-modal:not(.hidden)');
  ok(await apdc.inputValue('[data-item-form] [name="hari"]') === '30', 'Modal: lama pakai terisi saran (30) karena belum diatur');
  await apdc.fill('[data-item-form] [name="hari"]', '5');
  r = await env.api(apdc, 'pdc/template/simpan_lama_pakai', { kode_barang: 'SRM-01', hari: 5 });
  const r404 = await env.api(apdc, 'pdc/template/simpan_lama_pakai', { kode_barang: 'TIDAK-ADA', hari: 30 });
  ok(!r.ok && r.errors && r.errors.hari && !r404.ok && sql('SELECT COUNT(*) FROM pdc_item_durations') === '0',
    'Lama pakai < 14 hari ditolak; kode barang yang tidak pernah terjual ditolak');
  await apdc.fill('[data-item-form] [name="hari"]', '45');
  await clickReload(apdc, '[data-item-form] button[type=submit]');
  const DUR = sql("SELECT id FROM pdc_item_durations WHERE kode_barang = 'SRM-01'");
  ok(sql(`SELECT CONCAT(hari, '|', nama_barang, '|', diubah_oleh IS NOT NULL) FROM pdc_item_durations WHERE id = ${DUR}`) === '45|SERUM HABIS UJI|1'
    && /45 hari/.test(await text(apdc, `${row('SRM-01')} [data-item-days]`)) && /UJI admin\.pdc/.test(await text(apdc, `${row('SRM-01')} [data-item-days]`)),
    'Simpan 45 hari: tercatat dengan nama barang & pengubah, tampil di tabel');
  await apdc.click(`${row('TNR-02')} [data-item-edit]`);
  await apdc.waitForSelector('#item-modal:not(.hidden)');
  ok(await apdc.inputValue('[data-item-form] [name="hari"]') === '45', 'Modal: tanpa saran & belum diatur → terisi 45 hari (restock bawaan)');
  await apdc.click('#item-modal button[data-modal-close]');
  r = await env.api(apdc, 'pdc/template/simpan_lama_pakai', { kode_barang: 'TNR-02', hari: 30 });
  await apdc.goto(B + '/pdc/pengaturan/produk?status=belum');
  const belum = await apdc.locator('[data-item-row]').count();
  await apdc.goto(B + '/pdc/pengaturan/produk?status=diatur&q=serum');
  ok(r.ok && belum === 0 && await apdc.locator('[data-item-row]').count() === 1, 'Filter "Belum diatur" kosong; "Sudah diatur" + cari "serum" = SRM-01');

  // ---------------------------------------------------------------- follow up otomatis "Hampir habis" (migrasi 088)
  await ba.goto(B + '/pdc/tugas');
  const DUR2 = sql("SELECT id FROM pdc_item_durations WHERE kode_barang = 'TNR-02'");
  const due = () => sql(`SELECT GROUP_CONCAT(CONCAT(customer_id, '@', kunci, '>', tanggal_rencana) ORDER BY tanggal_rencana) FROM pdc_followups
    WHERE sumber = 'habis' AND status = 'direncanakan'`);
  ok(await ba.locator('[data-task-section="habis"]').count() === 0
    && due() === `${Q}@${DUR}:${env.today(-60)}>${env.today(-22)},${P}@${DUR}:${env.today(-40)}>${env.today(-2)},${R}@${DUR2}:${env.today(-20)}>${env.today(3)}`,
    'Belanja → follow up Hampir habis 7 hari sebelum perkiraan habis: Q (lewat), P, R (terjadwal); S (jangan dihubungi) & T (habis > 30 hari lalu) tidak — ' + due());
  const fP = sql(`SELECT id FROM pdc_followups WHERE customer_id = ${P} AND sumber = 'habis'`);
  ok(sql(`SELECT CONCAT(template_id, '|', produk, '|', otomatis_kunci) FROM pdc_followups WHERE id = ${fP}`) === `${THABIS}|SERUM HABIS UJI|habis:${DUR}:85003`
    && /SERUM HABIS UJI yang Kakak beli/.test(sql(`SELECT pesan FROM pdc_followups WHERE id = ${fP}`)),
    'Follow up P: template "Pengingat hampir habis", {produk} = barang itu, dari order pembelian terakhirnya');
  ok(/Hampir habis/.test(await text(ba, `[data-fu-item="${fP}"]`)) && /Dibuat otomatis dari penjualan SO-85003/.test(await text(ba, `[data-fu-item="${fP}"] [data-fu-made]`)),
    'Tugas Hari Ini → Follow up jatuh tempo: sumber "Hampir habis", dibuat otomatis dari penjualan');

  const fQ = sql(`SELECT id FROM pdc_followups WHERE customer_id = ${Q} AND sumber = 'habis'`);
  const oQ = order(Q, 39, 'SRM-01', 'SERUM HABIS UJI');
  await ba.reload();
  ok(sql(`SELECT status FROM pdc_followups WHERE id = ${fQ}`) === 'batal'
    && sql(`SELECT CONCAT(kunci, '>', tanggal_rencana, '|', salesorder_asal) FROM pdc_followups WHERE customer_id = ${Q} AND sumber = 'habis' AND status = 'direncanakan'`)
      === `${DUR}:${env.today(-39)}>${env.today(-1)}|${oQ}`,
    'Q beli lagi (39 hari lalu) → follow up lama dibatalkan, diganti dengan perkiraan habis yang baru');

  // ---------------------------------------------------------------- matikan pengingat
  r = await env.api(apdc, 'pdc/template/simpan_lama_pakai', { kode_barang: 'SRM-01', hari: '' });
  order(T, 0, 'SRM-01', 'SERUM HABIS UJI');
  await ba.reload();
  ok(r.ok && sql(`SELECT IFNULL(hari, '-') FROM pdc_item_durations WHERE id = ${DUR}`) === '-'
    && sql(`SELECT COUNT(*) FROM pdc_followups WHERE customer_id = ${T} AND sumber = 'habis'`) === '0',
    'Kosongkan lama pakai → pengingat mati (baris tetap, hari NULL), belanja baru tidak membuat follow up Hampir habis');
  ok(sql("SELECT COUNT(*) FROM pdc_wa_templates WHERE jenis = 'habis'") === '1' && await status(rina, '/pdc/template/lama-pakai') === 200,
    'Admin juga bisa membuka Produk (URL lama /pdc/template/lama-pakai tetap terbuka)');

  // ---------------------------------------------------------------- aksesibilitas
  r = await env.api(apdc, 'pdc/template/simpan_lama_pakai', { kode_barang: 'SRM-01', hari: 45 });
  const phone = await login('admin.pdc@primaderma.id', { width: 390, height: 844 });
  for (const url of ['/pdc/pengaturan/produk', '/pdc/pengaturan/aturan', '/pdc/tugas']) {
    await phone.goto(B + url);
    await phone.evaluate(AXE);
    const v = await phone.evaluate(async () => (await axe.run('main', { runOnly: ['wcag2a', 'wcag2aa'] })).violations.map(x => x.id));
    ok(v.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `axe + tanpa geser horizontal (HP) ${url}: ` + (v.join(', ') || '0 pelanggaran'));
  }
  ok(errors.length === 0, 'Tanpa galat JavaScript' + (errors.length ? ': ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

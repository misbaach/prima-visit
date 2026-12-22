// Saran produk dari hasil cek kulit Primaderma Center (migrasi 092, Pengaturan PDC tahap 3 — docs/keputusan/2026-12-21-pengaturan-pdc.md):
// aturan "metrik LineVu berstatus X → produk Master" di Pengaturan → Aturan; dicocokkan dengan cek kulit TERAKHIR di toko PDC;
// tampil di profil pelanggan & modal follow up (ketuk → isi {produk}); {ringkasan_kulit} terisi di modal & follow up otomatis.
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
  const openModal = async (p, sel) => { await p.click(sel); await p.waitForSelector('#followup-modal:not(.hidden)'); };
  const chips = async p => p.$$eval('[data-fu-saran]:not(.hidden) [data-fu-saran-item]', b => b.map(x => x.textContent));

  // ---------------------------------------------------------------- migrasi 092
  const TSARAN = sql("SELECT id FROM pdc_wa_templates WHERE nama = 'Saran produk dari hasil cek kulit'");
  ok(sql("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pdc_skin_suggestions'") === '1'
    && TSARAN !== '' && /\{ringkasan_kulit\}/.test(sql(`SELECT isi FROM pdc_wa_templates WHERE id = ${TSARAN}`)),
    'Migrasi 092: tabel pdc_skin_suggestions + template "Saran produk dari hasil cek kulit" ({ringkasan_kulit})');

  // ---------------------------------------------------------------- toko PDC, akun, produk, pelanggan & cek kulit uji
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
  const product = (kode, nama, jenis = 'Jual', aktif = 1) => {
    sql(`INSERT INTO products (kode_barang, nama_produk, jenis, satuan, harga, status_aktif) VALUES ('${kode}', '${nama}', '${jenis}', 'pcs', 50000, ${aktif})`);
    return sql(`SELECT id FROM products WHERE kode_barang = '${kode}'`);
  };
  const SERUM = product('UJI-SK1', 'PRIMADERMA SERUM UJI PORI');
  const KRIM = product('UJI-SK2', 'PRIMADERMA KRIM UJI KILAU');
  const MATI = product('UJI-SK3', 'PRIMADERMA UJI NONAKTIF', 'Jual', 0);
  const TESTER = product('UJI-SK4', 'PRIMADERMA TESTER UJI', 'Tester');
  const [A, Bc, C] = sql(`SELECT id FROM customers WHERE kode IS NOT NULL AND id NOT IN (SELECT customer_id FROM jubelio_orders
    WHERE customer_id IS NOT NULL) ORDER BY id LIMIT 3`).split(/\s+/);
  sql(`UPDATE customers SET no_hp = CONCAT('0812345', LPAD(id, 5, '0')) WHERE id IN (${[A, Bc, C].join()})`);
  const check = (cid, days, results, store = PDC) => {
    sql(`INSERT INTO skin_analyses (customer_id, store_id, dibuat_oleh, tanggal_pemeriksaan, persetujuan_pada, dibuat_pada)
      VALUES (${cid}, ${store}, ${baId}, '${env.today(-days)}', NOW(), NOW())`);
    const id = sql('SELECT MAX(id) FROM skin_analyses');
    for (const [m, st] of Object.entries(results)) sql(`INSERT INTO skin_analysis_results (analysis_id, metrik, rata_rata, status) VALUES (${id}, '${m}', 10, '${st}')`);
  };
  check(A, 100, { pores: 'Baik', sebum: 'Berminyak' });                                 // A: cek lama — tidak dipakai
  check(A, 60, { pores: 'Buruk', radiance: 'Buruk', sebum: 'Kering', wrinkles: 'Baik' }); // A: cek PDC terakhir
  check(A, 2, { pores: 'Baik', radiance: 'Baik' }, FIELD);                              // A: cek di toko lapangan — bukan PDC
  check(Bc, 30, { pores: 'Baik', radiance: 'Baik' });                                   // B: semua baik → tanpa saran

  // ---------------------------------------------------------------- Pengaturan → Aturan
  const apdc = await login('admin.pdc@primaderma.id');
  await apdc.goto(B + '/pdc/pengaturan/aturan');
  ok(/Saran produk dari hasil cek kulit/.test(await text(apdc, 'main')) && /Belum ada saran produk/.test(await text(apdc, '[data-skin-products]')),
    'Aturan: bagian Saran produk dari hasil cek kulit, masih kosong');
  const ba = await login('ba.pdc@primaderma.id');
  let r = await env.api(ba, 'pdc/template/saran_kulit', { hasil: 'pores|Buruk', produk_id: SERUM });
  ok(!r.ok && sql('SELECT COUNT(*) FROM pdc_skin_suggestions') === '0', 'BA PDC tidak bisa menambah saran produk');
  r = await env.api(apdc, 'pdc/template/saran_kulit', { hasil: 'pores|Kering', produk_id: TESTER });
  ok(!r.ok && r.errors && r.errors.hasil && r.errors.produk_id, 'Status di luar skala metrik & produk Tester ditolak');
  await apdc.click('[data-skin-product-add]');
  await apdc.waitForSelector('#skin-product-modal:not(.hidden)');
  await apdc.selectOption('#sp-hasil', 'pores|Buruk');
  await apdc.selectOption('#sp-produk', SERUM);
  await clickReload(apdc, '[data-skin-product-form] button[type=submit]');
  ok(/Pori-pori · Buruk/.test(await text(apdc, '[data-skin-product-rule="pores|Buruk"]'))
    && /SERUM UJI PORI/.test(await text(apdc, '[data-skin-product-rule="pores|Buruk"]')),
    'Tambah lewat modal: Pori-pori · Buruk → SERUM UJI PORI (nama ringkas)');
  for (const [hasil, pid] of [['radiance|Buruk', KRIM], ['pores|Buruk', MATI], ['sebum|Berminyak', KRIM], ['wrinkles|Normal', KRIM]]) {
    await env.api(apdc, 'pdc/template/saran_kulit', { hasil, produk_id: pid });
  }
  r = await env.api(apdc, 'pdc/template/saran_kulit', { hasil: 'pores|Buruk', produk_id: SERUM });
  ok(!r.ok && /sudah disarankan/.test(r.message || '') && sql('SELECT COUNT(*) FROM pdc_skin_suggestions') === '5', 'Saran ganda ditolak');
  await apdc.reload();
  ok((await apdc.$$eval('[data-skin-product-rule]', x => x.map(e => e.dataset.skinProductRule))).join() === 'pores|Buruk,wrinkles|Normal,sebum|Berminyak,radiance|Buruk'
    && /\(nonaktif\)/.test(await text(apdc, '[data-skin-product-rule="pores|Buruk"]')),
    'Daftar urut metrik & skala LineVu; produk nonaktif bertanda (nonaktif)');

  // ---------------------------------------------------------------- profil pelanggan
  await ba.goto(B + '/customer/lihat/' + A);
  ok((await ba.$$eval('[data-pdc-profile-skin-item]', x => x.map(e => e.dataset.pdcProfileSkinItem))).join() === 'pores,radiance'
    && /SERUM UJI PORI/.test(await text(ba, '[data-pdc-profile-skin-item="pores"]'))
    && !/NONAKTIF/.test(await text(ba, '[data-pdc-profile-skin]')) && /KRIM UJI KILAU/.test(await text(ba, '[data-pdc-profile-skin-item="radiance"]')),
    'Profil A: saran dari cek kulit PDC terakhir (pori-pori → serum, kilau kulit → krim); cek lama, cek lapangan & produk nonaktif tidak dipakai');
  await openModal(ba, '[data-pdc-profile-head] [data-fu-open]');
  ok((await chips(ba)).join() === 'SERUM UJI PORI,KRIM UJI KILAU', 'Modal follow up: tombol saran produk');
  await ba.selectOption('[data-fu-template]', TSARAN);
  await ba.click('[data-fu-saran-item="SERUM UJI PORI"]');
  await ba.click('[data-fu-saran-item="KRIM UJI KILAU"]');
  const pesan = await ba.inputValue('[data-fu-pesan]');
  ok(await ba.inputValue('[data-fu-produk]') === 'SERUM UJI PORI, KRIM UJI KILAU'
    && pesan.includes('yang perlu perhatian: pori-pori dan kilau kulit.') && pesan.includes('kami sarankan SERUM UJI PORI, KRIM UJI KILAU')
    && pesan.includes(env.today(-60).slice(0, 4)) && !/\{(?!nama_ba\})/.test(pesan),
    'Ketuk saran → {produk} terisi (pertama mengganti, berikutnya menambah); {ringkasan_kulit} & {tanggal_cek} terisi — ' + pesan);
  await clickReload(ba, '[data-fu-form] button[type=submit]');
  ok(sql(`SELECT CONCAT(produk, '|', template_id) FROM pdc_followups WHERE customer_id = ${A}`) === `SERUM UJI PORI, KRIM UJI KILAU|${TSARAN}`,
    'Follow up tersimpan dengan produk saran');
  await ba.goto(B + '/customer/lihat/' + Bc);
  await openModal(ba, '[data-pdc-profile-head] [data-fu-open]');
  ok(/Belum ada saran produk/.test(await text(ba, '[data-pdc-profile-skin]')) && (await chips(ba)).length === 0,
    'Profil B (semua baik): kartu tanpa saran, modal tanpa tombol saran');
  await ba.goto(B + '/customer/lihat/' + C);
  ok(await ba.locator('[data-pdc-profile-skin]').count() === 0, 'Profil C (belum pernah cek kulit di PDC): tanpa kartu saran');

  // ---------------------------------------------------------------- Tugas Hari Ini (ajakan cek kulit 60 hari)
  sql(`DELETE FROM pdc_followups WHERE customer_id = ${A}`);
  await ba.goto(B + '/pdc/tugas');
  await openModal(ba, `[data-task="cek_kulit"][data-task-customer="${A}"] [data-fu-open]`);
  ok((await chips(ba)).join() === 'SERUM UJI PORI,KRIM UJI KILAU', 'Tugas Hari Ini → Ajakan cek kulit ulang: modal membawa saran produk A');

  // ---------------------------------------------------------------- hapus saran
  await apdc.goto(B + '/pdc/pengaturan/aturan');
  await apdc.click(`[data-skin-product-rule="radiance|Buruk"] [data-skin-product-delete]`);
  await apdc.waitForSelector('[data-confirm-accept]', { state: 'visible' });
  await clickReload(apdc, '[data-confirm-accept]');
  ok(await apdc.locator('[data-skin-product-rule="radiance|Buruk"]').count() === 0 && sql('SELECT COUNT(*) FROM pdc_skin_suggestions') === '4',
    'Hapus saran lewat dialog konfirmasi');
  r = await env.api(apdc, 'pdc/template/hapus_saran_kulit/999999', {});
  ok(!r.ok, 'Hapus saran yang sudah tidak ada → galat');

  // ---------------------------------------------------------------- follow up otomatis dari penjualan
  sql("UPDATE pdc_wa_templates SET isi = CONCAT(isi, ' [{ringkasan_kulit}|{tanggal_cek}]') WHERE aktif = 1");
  sql(`INSERT INTO jubelio_orders (salesorder_id, salesorder_no, nama_pembeli, customer_id, store_id, tanggal, grand_total, disinkron_pada)
    VALUES (83001, 'SO-83001', 'X', ${A}, ${PDC}, '${env.today(-1)} 10:00:00', 50000, NOW())`);
  sql("INSERT INTO jubelio_order_items (salesorder_id, kode_barang, nama_barang, qty, harga, jumlah) VALUES (83001, 'K-83001', 'SERUM UJI', 1, 50000, 50000)");
  await ba.goto(B + '/pdc/tugas');
  const auto = sql(`SELECT pesan FROM pdc_followups WHERE customer_id = ${A} AND otomatis_kunci IS NOT NULL`).split('\n').filter(Boolean);
  ok(auto.length > 0 && auto.every(p => p.includes('[pori-pori|') && p.includes(env.today(-60).slice(0, 4) + ']')),
    'Follow up otomatis: {ringkasan_kulit} & {tanggal_cek} terisi dari cek kulit PDC terakhir — ' + auto.length + ' follow up');

  // ---------------------------------------------------------------- HP: aksesibilitas & tanpa geser horizontal
  const phone = await login('admin.pdc@primaderma.id', { width: 390, height: 844 });
  for (const url of ['/pdc/pengaturan/aturan', '/customer/lihat/' + A]) {
    await phone.goto(B + url);
    await phone.evaluate(AXE);
    const v = await phone.evaluate(async () => (await axe.run('main', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
    ok(v.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `axe + tanpa geser horizontal (HP) ${url}: ` + (v.join(', ') || '0 pelanggaran'));
  }

  ok(errors.length === 0, 'Tanpa error JavaScript' + (errors.length ? ' — ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

// Analisis Kulit (LineVu) Primaderma Center — Tahap 6 RANCANGAN-PDC (migrasi 082, keputusan 16 Des 2026 —
// docs/keputusan/2026-12-16-linevu-pdc.md): mesin impor Analisis Kulit dibuka khusus PDC (izin pdc.linevu: Admin & semua peran PDC;
// hapus pdc.linevu_delete: Admin & Admin PDC) di pdc/analisis-kulit; impor lapangan tetap diarsipkan. Hasil selalu dicatat di toko
// PDC (customer baru berkode SDA-PDC), tanpa langkah produk (halaman hasil menampilkan barang PDC yang dibeli s.d. hari cek), customer
// lama tidak ditimpa nama/gender/tanggal lahirnya, semua hasil customer bisa dibuka (daftar hanya hasil PDC), tersambung ke profil.
// Membaca PDF (OCR) tidak diuji di sini — data hasil dikirim langsung seperti yang dilakukan halaman (lihat tools/tests/arsip/).
const fs = require('fs');
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
const SKIN_DIR = env.TTD + 'skin/';
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

const METRICS = ['pores', 'wrinkles', 'hidden_wrinkles', 'pigmentation', 'melanin', 'red', 'brown', 'sebum', 'porphyrin', 'skin_tone', 'radiance'];
const EXAM = env.today(-30);

/** Isian form hasil lengkap (tanpa foto) */
function payload(over) {
  const d = { no_hp: '081266660001', nama_customer: 'Uji Linevu', gender: 'Perempuan', tanggal_lahir: '1997-04-05', tipe_kulit: 'Kering',
    persetujuan: '1', tanggal_pemeriksaan: EXAM, usia_kulit: '27', tipe_kulit_mesin: 'Kering', kemerahan: '2', jerawat: '1',
    kelembapan_total: '14', kelembapan_t: '23', kelembapan_u: '4', fitzpatrick: '4', lingkar_hitam: '2', pdf_sha256: '' };
  METRICS.forEach((k, i) => {
    d[`metrik[${k}][rata_rata]`] = String(10 + i);
    d[`metrik[${k}][status]`] = k === 'sebum' ? 'Kering' : 'Baik';
  });
  return Object.assign(d, over || {});
}

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email) {
    const p = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    p.on('console', m => { if (m.type() === 'error' && /Content Security Policy/i.test(m.text())) errors.push(email + ' CSP: ' + m.text()); });
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await env.afterLogin(p);
    return p;
  }
  const status = async (p, url) => (await p.request.get(B + url)).status();
  const open = async (p, url) => (await p.goto(B + url)).status();
  // Kirim hasil (11 foto WebP buatan kanvas) dari halaman yang sedang terbuka
  const save = (p, data, base) => p.evaluate(async ([d, metrics, url]) => {
    const blob = await new Promise(r => { const c = document.createElement('canvas'); c.width = 300; c.height = 400; const x = c.getContext('2d'); x.fillStyle = '#c98'; x.fillRect(0, 0, 300, 400); c.toBlob(r, 'image/webp', 0.8); });
    metrics.forEach(k => { d['foto[' + k + ']'] = new File([blob], k + '.webp', { type: 'image/webp' }); });
    return api(url, d);
  }, [data, METRICS, (base || 'pdc/analisis-kulit') + '/simpan']);
  const skinFiles = () => (fs.existsSync(SKIN_DIR) ? fs.readdirSync(SKIN_DIR).filter(f => f.endsWith('.webp')).length : 0);
  const axe = async p => { await p.evaluate(AXE); return p.evaluate(async () => (await axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' '))); };
  const roles = code => sql(`SELECT IFNULL(GROUP_CONCAT(r.kode ORDER BY r.kode), '') FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id WHERE p.kode_fitur = '${code}'`);
  const customer = hp => sql(`SELECT CONCAT_WS('|', id, nama_customer, IFNULL(gender, '-'), IFNULL(tanggal_lahir, '-'), IFNULL(tipe_kulit, '-'), IFNULL(kode, '-'), kunjungan) FROM customers WHERE no_hp = '${hp}'`).split('|');

  // ---------------------------------------------------------------- migrasi 082
  ok(roles('pdc.linevu') === 'admin,admin_pdc,ba_pdc,pe,supervisor_pdc' && roles('pdc.linevu_delete') === 'admin,admin_pdc',
    `Migrasi 082: pdc.linevu = ${roles('pdc.linevu')}; pdc.linevu_delete = ${roles('pdc.linevu_delete')}`);
  ok(roles('analisis_kulit.import') === '', 'Impor lapangan (analisis_kulit.import) tetap tanpa pemegang — diarsipkan');

  // ---------------------------------------------------------------- toko PDC, akun PDC
  const rina = await login('rina.admin@primaderma.id');
  const KOTA = sql('SELECT id FROM cities ORDER BY id LIMIT 1');
  await rina.goto(B + '/pdc/analisis-kulit/tambah');
  ok(await rina.locator('[data-pdc-store-missing]').count() === 1, 'Toko PDC belum dibuat: halaman impor memberi peringatan');
  let r = await save(rina, payload({ no_hp: '081266660099' }));
  ok(!r.ok && /belum dibuat/.test(r.message) && sql("SELECT COUNT(*) FROM skin_analyses") === '0', 'Tanpa toko PDC: simpan ditolak — ' + r.message);
  await env.api(rina, 'pdc/simpan_toko', { nama_toko: 'Primaderma Center', kode: 'PDC', kota_id: KOTA, retailer_id: sql('SELECT id FROM retailers ORDER BY id LIMIT 1') });
  const PDC = sql("SELECT id FROM stores WHERE unit = 'pdc'");
  const FIELD_STORE = sql("SELECT id FROM stores WHERE unit = 'lapangan' AND status_aktif = 1 ORDER BY id LIMIT 1");
  for (const [u, role] of [['ba.pdc', 'ba_pdc'], ['spv.pdc', 'supervisor_pdc'], ['adm.pdc', 'admin_pdc']]) {
    sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
      SELECT 'UJI ${u}', '${u}@primaderma.id', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), ${KOTA}, 1, 0, NOW() FROM users WHERE email = 'rina.admin@primaderma.id'`);
  }

  // ---------------------------------------------------------------- akses & arsip lapangan
  const ayu = await login('ayu.ba@primaderma.id');
  ok(await status(ayu, '/pdc/analisis-kulit') === 403 && await status(ayu, '/pdc/analisis-kulit/tambah') === 403
    && await ayu.locator('#sidebar a[href$="pdc/analisis-kulit"]').count() === 0, 'BA lapangan: tanpa menu & halaman Analisis Kulit PDC (403)');
  const ba = await login('ba.pdc@primaderma.id');
  ok(await ba.locator('#sidebar a[href$="pdc/analisis-kulit"]').count() === 1 && await status(ba, '/analisis-kulit') === 403,
    'BA PDC: menu Analisis Kulit PDC tampil; arsip Analisis Kulit lapangan tetap ditolak (403)');
  ok(await status(rina, '/analisis-kulit/arsip/tambah') === 404, 'Impor lapangan tetap diarsipkan: Admin membuka analisis-kulit/arsip/tambah → 404');
  await rina.goto(B + '/analisis-kulit');
  r = await save(rina, payload({ no_hp: '081266660098' }), 'analisis-kulit/arsip');
  ok(!r.ok && /diarsipkan/.test(r.message), 'Kirim ke analisis-kulit/arsip/simpan tetap ditolak (arsip) — ' + r.message);

  // ---------------------------------------------------------------- halaman impor PDC
  ok(await open(ba, '/pdc/analisis-kulit/tambah') === 200 && /Primaderma Center/i.test(await ba.locator('[data-pdc-store]').innerText())
    && await ba.locator('[data-products]').count() === 0 && await ba.locator('[data-store-picker]').count() === 0,
    'Form impor BA PDC: toko PDC tertera, tanpa pilihan toko & tanpa langkah "Produk yang dipakai"');
  const steps = await ba.$$eval('h2 span.rounded-full', s => s.map(x => x.textContent.trim()).join(','));
  ok(steps === '1,2,3,4', 'Nomor langkah tetap berurutan tanpa langkah produk: ' + steps);
  const cfg = await ba.evaluate(() => JSON.parse(document.getElementById('linevu-config').textContent));
  ok(/\/pdc\/analisis-kulit\/cari_customer$/.test(cfg.lookup) && cfg.keep === true, 'Konfigurasi halaman: pencarian customer lewat pdc/analisis-kulit, identitas dikunci');
  const v1 = await axe(ba);
  ok(v1.length === 0, 'axe halaman impor PDC: ' + (v1.join(', ') || '0 pelanggaran'));

  // ---------------------------------------------------------------- simpan: customer baru
  const before = skinFiles();
  const product = sql("SELECT id FROM products WHERE jenis = 'Jual' ORDER BY id LIMIT 1");
  r = await save(ba, payload({ pdf_sha256: 'b'.repeat(64), store_id: FIELD_STORE, 'produk[0][produk_id]': product, 'produk[0][tanggal_beli]': EXAM }));
  const id1 = sql('SELECT MAX(id) FROM skin_analyses');
  ok(r.ok && new RegExp('/pdc/analisis-kulit/lihat/' + id1 + '$').test(r.redirect), 'BA PDC menyimpan hasil → diarahkan ke pdc/analisis-kulit/lihat/' + id1);
  const c1 = customer('081266660001');
  ok(sql(`SELECT CONCAT_WS('|', store_id, kota_id) FROM skin_analyses WHERE id = ${id1}`) === PDC + '|' + KOTA,
    'Hasil dicatat di toko PDC (store_id kiriman diabaikan)');
  ok(c1[1] === 'UJI LINEVU' && /^SDA-PDC-\d{6}$/.test(c1[5]) && c1[6] === '0',
    `Customer baru: nama huruf besar, kode ${c1[5]}, kunjungan retail tetap 0`);
  ok(sql(`SELECT COUNT(*) FROM skin_analysis_products WHERE analysis_id = ${id1}`) === '0', 'Produk kiriman diabaikan (langkah produk tidak dipakai di PDC)');
  ok(sql(`SELECT COUNT(*) FROM skin_analysis_results WHERE analysis_id = ${id1} AND foto LIKE 'skin/%.webp'`) === '11' && skinFiles() === before + 11, '11 hasil + foto WebP tersimpan');
  // perbaikan 23 Des 2026: customer baru dari Analisis Kulit PDC (belum belanja) tampil di daftar Pembeli PDC — segmen "Belum belanja"
  await ba.goto(B + '/customer');
  ok(await ba.locator('[data-customer-list="pdc"][aria-current]').count() === 1
    && await ba.$eval(`[data-pdc-customer-row="${c1[0]}"] [data-pdc-customer-segment]`, e => e.dataset.pdcCustomerSegment) === 'belum_belanja'
    && /Belum belanja/.test(await ba.locator(`[data-pdc-customer-row="${c1[0]}"] [data-pdc-customer-visit]`).innerText())
    && /^Belum belanja 1/.test((await ba.locator('[data-pdc-segment="belum_belanja"]').innerText()).replace(/\s+/g, ' ').trim()),
    'Data Customer (daftar Pembeli PDC): customer dari Analisis Kulit PDC tampil, segmen & tab "Belum belanja"');
  r = await save(ba, payload({ pdf_sha256: 'b'.repeat(64) }));
  ok(!r.ok && /sudah pernah/.test(r.message) && String(r.url).endsWith('/pdc/analisis-kulit/lihat/' + id1) && skinFiles() === before + 11,
    'PDF yang sama ditolak; tautannya ke halaman PDC — ' + r.message);

  // ---------------------------------------------------------------- customer lama: identitas tidak ditimpa
  sql("INSERT INTO customers (nama_customer, no_hp, gender, dibuat_pada) VALUES ('SITI JUBELIO', '081266660002', 'Perempuan', NOW())");
  sql("INSERT INTO customers (nama_customer, no_hp, dibuat_pada) VALUES ('PELANGGAN PDC', '081266660003', NOW())");
  const found = await ba.evaluate(hp => fetch('/index.php/pdc/analisis-kulit/cari_customer?hp=' + hp, { headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(x => x.json()), '081266660002');
  ok(found.customer && found.customer.nama === 'SITI JUBELIO', 'Cari customer lewat pdc/analisis-kulit mengenali customer lama');
  r = await save(ba, payload({ no_hp: '081266660002', nama_customer: 'Nama Lain', gender: 'Laki-laki', tanggal_lahir: '1990-01-02', tipe_kulit: 'Berminyak' }));
  const id2 = sql('SELECT MAX(id) FROM skin_analyses');
  const c2 = customer('081266660002');
  ok(r.ok && c2[1] === 'SITI JUBELIO' && c2[2] === 'Perempuan' && c2[3] === '1990-01-02' && c2[4] === 'Berminyak',
    `Customer lama: nama & gender tetap, tanggal lahir kosong diisi, tipe kulit diperbarui (${c2.slice(1, 5).join(' · ')})`);
  r = await save(ba, payload({ no_hp: '081266660003', nama_customer: 'Dewi Baru', gender: 'Perempuan', tanggal_lahir: '' }));
  const c3 = customer('081266660003');
  ok(r.ok && c3[1] === 'DEWI BARU' && c3[2] === 'Perempuan', 'Nama sementara "PELANGGAN PDC" dianggap kosong → diisi nama dari form');

  // ---------------------------------------------------------------- barang PDC yang dibeli s.d. hari cek
  let oid = 87000;
  const order = (days, hour, kode, nama) => {
    oid++;
    const d = new Date(new Date(EXAM + 'T00:00:00Z').getTime() + days * 86400e3).toISOString().slice(0, 10);
    sql(`INSERT INTO jubelio_orders (salesorder_id, salesorder_no, nama_pembeli, customer_id, store_id, tanggal, grand_total, disinkron_pada, penjual_dibaca)
      VALUES (${oid}, 'SO-${oid}', 'SITI', ${c2[0]}, ${PDC}, '${d} ${hour}:00:00', 50000, NOW(), 1)`);
    sql(`INSERT INTO jubelio_order_items (salesorder_id, kode_barang, nama_barang, qty, harga, jumlah) VALUES (${oid}, '${kode}', '${nama}', 1, 50000, 50000)`);
  };
  order(-5, '10', 'LV-SERUM', 'SERUM LINEVU UJI');
  order(0, '20', 'LV-TONER', 'TONER LINEVU UJI');
  order(1, '09', 'LV-SABUN', 'SABUN SESUDAH CEK');
  await open(ba, '/pdc/analisis-kulit/lihat/' + id2);
  const items = await ba.$$eval('[data-pdc-item]', ls => ls.map(l => l.getAttribute('data-pdc-item')).sort().join(','));
  ok(items === 'LV-SERUM,LV-TONER', 'Halaman hasil: barang PDC yang dibeli s.d. hari cek (sesudahnya tidak) — ' + items);
  await open(ba, '/pdc/analisis-kulit/lihat/' + id1);
  ok(await ba.locator('[data-analysis-pdc-items]').count() === 0, 'Customer tanpa belanja PDC: kartu barang tidak tampil');

  // ---------------------------------------------------------------- lihat, foto, hapus (BA PDC)
  ok(await ba.locator('article img[src*="/analisis-kulit/f/"]').count() === 11 && await ba.locator('[data-confirm-url*="/hapus/"]').count() === 0,
    'BA PDC melihat detail (11 foto) tanpa tombol Hapus');
  const v2 = await axe(ba);
  ok(v2.length === 0, 'axe halaman hasil PDC: ' + (v2.join(', ') || '0 pelanggaran'));
  const photo = await ba.request.get(B + '/pdc/analisis-kulit/foto/' + id1 + '/pores');
  ok(photo.status() === 200 && /image\/webp/.test(photo.headers()['content-type']) && await status(ayu, '/pdc/analisis-kulit/foto/' + id1 + '/pores') === 403,
    'Foto lewat pdc/analisis-kulit/foto (image/webp); BA lapangan ditolak');
  r = await env.api(ba, 'pdc/analisis-kulit/hapus/' + id1, {});
  ok(!r.ok && sql(`SELECT COUNT(*) FROM skin_analyses WHERE id = ${id1}`) === '1', 'BA PDC tidak bisa menghapus hasil');

  // ---------------------------------------------------------------- hasil bersama: pemeriksaan di toko lapangan
  r = await save(ba, payload({ no_hp: '081266660002', nama_customer: 'SITI', tanggal_pemeriksaan: env.today(-60) }));
  const old2 = sql('SELECT MAX(id) FROM skin_analyses');
  r = await save(ba, payload({ no_hp: '081266660004', nama_customer: 'Retail Saja', tanggal_pemeriksaan: env.today(-90) }));
  const id4 = sql('SELECT MAX(id) FROM skin_analyses');
  sql(`UPDATE skin_analyses SET store_id = ${FIELD_STORE} WHERE id IN (${old2}, ${id4})`);   // seperti arsip lapangan
  await open(ba, '/pdc/analisis-kulit');
  const listed = await ba.$$eval('table[data-cards] tbody tr', rs => rs.map(x => x.innerText));
  ok(listed.some(t => /SITI JUBELIO/.test(t)) && !listed.some(t => /RETAIL SAJA/.test(t)) && await ba.locator('[data-arsip]').count() === 0
    && await ba.locator(`a[href$="/pdc/analisis-kulit/tambah"]`).count() === 1, 'Daftar PDC: hanya hasil yang diimpor di PDC, tombol Impor tampil, tanpa catatan arsip');
  const v3 = await axe(ba);
  ok(v3.length === 0, 'axe daftar Analisis Kulit PDC: ' + (v3.join(', ') || '0 pelanggaran'));
  ok(await open(ba, '/pdc/analisis-kulit/lihat/' + id4) === 200, 'Hasil di toko lapangan tetap bisa dibuka akun PDC (data bersama customer)');
  await open(ba, '/pdc/analisis-kulit/lihat/' + old2);
  ok(new RegExp('/pdc/analisis-kulit/lihat/' + id2 + '\\?banding=' + old2 + '$').test(ba.url()) && await ba.locator('#banding').count() === 1,
    'Membuka pemeriksaan lama → pemeriksaan terakhir dibandingkan dengan yang lama (tetap di URL PDC)');

  // ---------------------------------------------------------------- profil pelanggan & Data Customer
  await open(ba, '/customer/lihat/' + c2[0] + '?tab=analisis');
  const imp = await ba.getAttribute('[data-pdc-linevu-import]', 'href');
  const links = await ba.$$eval('[data-pdc-profile-analysis] a', as => as.map(a => a.getAttribute('href')));
  ok(/\/pdc\/analisis-kulit\/tambah\?hp=081266660002$/.test(imp) && links.length === 2 && links.every(h => /\/pdc\/analisis-kulit\/lihat\/\d+$/.test(h)),
    'Profil pelanggan tab Analisis Kulit: tombol Impor LineVu (nomor HP terisi) & 2 hasil bertautan ke halaman PDC');
  await open(ba, '/pdc/analisis-kulit/tambah?hp=0812-6666-0002');
  ok((await ba.evaluate(() => JSON.parse(document.getElementById('linevu-config').textContent))).hp === '081266660002', 'Impor dari profil: nomor HP ikut terbawa ke form');
  await open(ba, '/customer/lihat/' + c2[0] + '?tab=analisis&grafik=wrinkles&metrik=wrinkles');
  const shown = sel => ba.locator(sel + ' [data-skin-panel]:not([hidden])');   // kartu grafik: 2 panel per metrik (judul & grafik)
  ok(await ba.locator('[data-skin-age] svg').count() === 1 && await ba.locator('[data-skin-metric="wrinkles"]').count() === 1
    && await shown('[data-skin-metric]').locator('svg').count() === 1 && await shown('[data-skin-compare]').locator('[data-skin-side] img').count() === 2
    && await ba.locator('#skin-sebelum option').count() === 2,
    'Tab Analisis Kulit: grafik usia kulit & kelembapan, metrik terpilih vs kelompok usia, pembanding dua tanggal (2 foto)');
  // Revisi 17 Des 2026: dropdown metrik grafik & Bandingkan saling lepas dan tanpa memuat ulang
  await ba.evaluate(() => { window.__noReload = 1; });
  await ba.selectOption('#skin-chart-metric', 'pores');
  ok(await ba.evaluate(() => window.__noReload) === 1 && await ba.locator('[data-skin-metric="pores"]').count() === 1
    && await shown('[data-skin-metric]').first().getAttribute('data-skin-panel') === 'pores' && await shown('[data-skin-compare]').first().getAttribute('data-skin-panel') === 'wrinkles'
    && /grafik=pores/.test(ba.url()) && await ba.inputValue('[data-skin-keep="grafik"]') === 'pores',
    'Ganti metrik grafik → grafik Pori-pori tanpa memuat ulang; kartu Bandingkan tetap Kerutan');
  await ba.selectOption('#skin-compare-metric', 'pores');
  ok(await ba.evaluate(() => window.__noReload) === 1 && await shown('[data-skin-compare]').first().getAttribute('data-skin-panel') === 'pores'
    && /metrik=pores/.test(ba.url()), 'Ganti metrik Bandingkan → panel Pori-pori tanpa memuat ulang');
  await open(ba, '/pdc/analisis-kulit/customer/' + c2[0]);
  ok(new RegExp('/pdc/analisis-kulit/lihat/' + id2 + '$').test(ba.url()), 'Tautan perkembangan → hasil terakhir customer');
  // Mark-Vu Tahap 1B (keputusan 24 Des 2026): satu riwayat kulit — hasil & foto LineVu terlihat semua peran di tab profil
  await open(ayu, '/customer/lihat/' + c2[0] + '?tab=analisis');
  ok(await ayu.locator('[data-pdc-profile-analysis]').count() === 2 && await ayu.locator('[data-pdc-profile-analysis] a').count() === 0
    && await ayu.locator('[data-skin-compare] [data-skin-panel]:not([hidden]) [data-skin-side] img').count() === 2
    && await ayu.locator('[data-pdc-linevu-import]').count() === 0,
    'BA lapangan: tab Analisis kulit profil menampilkan 2 hasil & foto LineVu (tanpa tautan ke halaman PDC, tanpa tombol impor)');
  const lvPhoto = await ayu.locator('[data-skin-compare] [data-skin-side] img').first().getAttribute('src');
  ok((await ayu.request.get(lvPhoto)).status() === 200, 'BA lapangan: foto LineVu di profil bisa dimuat');

  // ---------------------------------------------------------------- Supervisor & Admin PDC
  const spv = await login('spv.pdc@primaderma.id');
  ok(await status(spv, '/pdc/analisis-kulit/tambah') === 200 && !(await env.api(spv, 'pdc/analisis-kulit/hapus/' + id1, {})).ok,
    'Supervisor PDC: boleh impor, tidak boleh menghapus');
  const adm = await login('adm.pdc@primaderma.id');
  await open(adm, '/pdc/analisis-kulit/lihat/' + id1);
  ok(await adm.locator('[data-confirm-url$="/pdc/analisis-kulit/hapus/' + id1 + '"], [data-confirm-url="pdc/analisis-kulit/hapus/' + id1 + '"]').count() === 1,
    'Admin PDC: tombol Hapus tampil (ke pdc/analisis-kulit/hapus)');
  const filesBefore = skinFiles();
  r = await env.api(adm, 'pdc/analisis-kulit/hapus/' + id1, {});
  ok(r.ok && /\/pdc\/analisis-kulit$/.test(r.redirect) && sql(`SELECT COUNT(*) FROM skin_analyses WHERE id = ${id1}`) === '0' && skinFiles() === filesBefore - 11,
    'Admin PDC menghapus hasil: data & 11 foto hilang, kembali ke daftar PDC');
  ok(await status(rina, '/pdc/analisis-kulit') === 200 && await status(rina, '/analisis-kulit/arsip/lihat/' + id2) === 200,
    'Admin: halaman PDC terbuka; hasil PDC juga terbaca di arsip lapangan Admin');

  ok(errors.length === 0, 'Tanpa error JS / CSP' + (errors.length ? ': ' + errors.join(' | ') : ''));
  await browser.close();
  console.log(failures ? `\n${failures} FAILED` : '\nALL PASSED');
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

// Analisis Kulit Mark-Vu Retail — Tahap 1A & 1B (migrasi 102, docs/keputusan/2026-12-24-markvu-retail.md): Pindai QR (tempel tautan) →
// tablet mengambil laporan dari API Mark-Vu → pratinjau (server membaca & memeriksa) → simpan; customer via nomor HP (baru / lama /
// Belum terhubung), QR ganda ditolak, cakupan BA/TL/MR/Admin, PDC tanpa menu, header keamanan khusus halaman pindai.
// 1B: hasil terhubung terbuka bagi semua peran lewat tab Analisis kulit profil; Hubungkan ke customer untuk hasil tanpa nomor.
// 2A (migrasi 103): foto diunduh SERVER dari gambar tiruan (PF_MARKVU_FOTO_BASE → fixtures/markvu/foto), cron harian mencoba ulang.
// 2B (migrasi 104): laporan gagal diambil tablet → simpan tautan (Menunggu data) → Ambil ulang melengkapi baris yang sama.
// API Mark-Vu DICEGAT (page.route) dan dijawab laporan fiktif tools/tests/fixtures/markvu/ — tidak ada panggilan ke vendor.
// Laporan lengkap 3 sisi (Tahap 3A) diuji di markvu-lengkap.js; di sini daftar sisi dijawab gagal → tablet memakai ringkasan sisi QR.
const env = require('../lib/env');
const fs = require('fs');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

const FIX = { laporan: fs.readFileSync(env.fixture('markvu/laporan.json'), 'utf8'), pengukuran: fs.readFileSync(env.fixture('markvu/pengukuran.json'), 'utf8') };
const C0 = '11111111-2222-4333-8444-555555555555';
const J = 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';
const cf = n => '11111111-2222-4333-8444-' + String(n).padStart(12, '0');
const QR = c => `https://aisiausa.umersoft.com:8861/index.html?activeKey=2&jgbm=${J}&cfxh=${c}&xtyy=Indonesia`;
const PHONE = {};   // cfxh → nomor HP di profil alat (bawaan fixture 081200000001)
const NAME = {};
const BROKEN = {};
const DOWN = {};   // cfxh → API Mark-Vu menjawab 500 (laporan tidak bisa diambil tablet)   // cfxh → foto dimensi diarahkan ke berkas yang tidak ada (uji foto gagal diunduh)
/** Jawaban API tiruan untuk kode pemeriksaan c */
const reply = (kind, c) => {
  const d = JSON.parse(FIX[kind].split(C0).join(c));
  if (kind === 'laporan' && c in PHONE) d.api_data.Hyxx.sjhm = PHONE[c];
  if (kind === 'laporan' && c in NAME) d.api_data.Hyxx.xm = NAME[c];
  if (kind === 'laporan' && BROKEN[c]) d.api_data.Dimension[0].yx_dz = d.api_data.Dimension[0].yx_dz.replace('pigmentasi.jpg', 'tidak-ada.jpg');
  return JSON.stringify(d);
};
let vendorCalls = 0;

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, vp) {
    const ctx = await browser.newContext({ viewport: vp || { width: 1280, height: 900 } });
    await ctx.route('https://aisiausa.umersoft.com:8871/**', route => {
      vendorCalls++;
      const u = new URL(route.request().url());
      const kind = /GetReportResultItemNewVersion/.test(u.pathname) ? 'laporan' : /GetSkinMeasurement/.test(u.pathname) ? 'pengukuran' : null;
      if (DOWN[u.searchParams.get('cfxh')]) return route.fulfill({ status: 500, headers: { 'Access-Control-Allow-Origin': '*' }, body: '' });
      const body = kind ? reply(kind, u.searchParams.get('cfxh')) : '{"api_code":"0","api_data":null,"success":false}';
      route.fulfill({ status: 200, contentType: 'application/json', headers: { 'Access-Control-Allow-Origin': '*' }, body });
    });
    const p = await ctx.newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await env.afterLogin(p);
    return p;
  }
  const text = async (p, sel) => ((await p.locator(sel).first().textContent()) || '').replace(/\s+/g, ' ').trim();
  const status = async (p, path) => (await p.goto(B + '/' + path)).status();
  /** Halaman pindai → Tempel tautan → tunggu pratinjau (atau pesan galat) */
  const scan = async (p, link) => {
    await p.goto(B + '/analisis-kulit/pindai');
    await p.click('[data-markvu-paste-toggle]');
    await p.fill('[data-markvu-link]', link);
    await p.click('[data-markvu-paste] button[type=submit]');
    await p.waitForFunction(() => !document.querySelector('[data-markvu-preview]').hidden
      || document.querySelector('[data-markvu-status]').classList.contains('text-red-700'));
  };
  const save = async p => {
    await p.check('[data-markvu-form] input[name=persetujuan]');
    await Promise.all([p.waitForURL(/analisis-kulit\/lihat\/\d+$/), p.click('[data-markvu-form] button[type=submit]')]);
    return +p.url().split('/').pop();
  };

  // ---------------------------------------------------------------- migrasi 102 & izin
  const grants = k => sql(`SELECT GROUP_CONCAT(r.kode ORDER BY r.kode) FROM role_permissions rp JOIN roles r ON r.id = rp.role_id
    JOIN permissions p ON p.id = rp.permission_id WHERE p.kode_fitur = '${k}'`);
  ok(sql("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'markvu_checks'") === '1'
    && grants('markvu.scan') === 'admin,ba' && grants('markvu.view') === 'admin,ba' && grants('markvu.delete') === 'admin',
    'Migrasi 102 + 108 + 111: tabel markvu_checks + izin pindai & lihat (BA, Admin), hapus (Admin); TL (108) & MR (111) tanpa Analisis Kulit');

  // ---------------------------------------------------------------- BA: menu, header keamanan, tautan bukan Mark-Vu
  const ayu = await login('ayu.ba@primaderma.id');
  ok(await ayu.locator('#sidebar a[href$="/analisis-kulit"]').count() === 1, 'BA: menu Analisis Kulit ada');
  const idx = await ayu.goto(B + '/analisis-kulit');
  ok(idx.status() === 200 && await ayu.locator('[data-markvu-scan-link]').count() === 1 && !/umersoft/.test(idx.headers()['content-security-policy'])
    && /camera=\(\)/.test(idx.headers()['permissions-policy']), 'Daftar: tombol Pindai QR; header ketat (tanpa kamera & tanpa koneksi ke Mark-Vu)');
  const pin = await ayu.goto(B + '/analisis-kulit/pindai');
  // [ ;]: antivirus laptop (Kaspersky) menyisipkan alamatnya sendiri ke CSP; yang diuji: API Mark-Vu satu-satunya tambahan aplikasi
  ok(/connect-src 'self' https:\/\/aisiausa\.umersoft\.com:8871[ ;]/.test(pin.headers()['content-security-policy'])
    && /camera=\(self\)/.test(pin.headers()['permissions-policy']) && /microphone=\(\)/.test(pin.headers()['permissions-policy']),
    'Halaman pindai saja: kamera untuk situs ini & koneksi hanya ke API Mark-Vu port 8871');
  const STORE = await ayu.locator('[data-store-picker]').inputValue();
  ok(+STORE > 0, 'BA: toko hari ini tampil di halaman pindai');
  vendorCalls = 0;
  await scan(ayu, 'https://evil.example:8861/index.html?jgbm=' + J + '&cfxh=' + cf(1));
  ok(/bukan QR laporan Mark-Vu/.test(await text(ayu, '[data-markvu-status]')) && vendorCalls === 0 && await ayu.locator('[data-markvu-form]').isHidden(),
    'Tautan bukan Mark-Vu ditolak di perangkat, tanpa memanggil API');

  // ---------------------------------------------------------------- customer baru
  const HP1 = '081277700001';
  PHONE[cf(1)] = HP1;
  ok(sql(`SELECT COUNT(*) FROM customers WHERE no_hp = '${HP1}'`) === '0', 'Nomor uji belum terdaftar');
  await scan(ayu, QR(cf(1)));
  ok(vendorCalls === 3 && /^Skor kulit\s*74 \/ 100$/.test(await text(ayu, '[data-markvu-skor]')) && /^Usia kulit\s*29 tahun$/.test(await text(ayu, '[data-markvu-usia]'))
    && /^Masalah utama\s*Pigmentasi$/.test(await text(ayu, '[data-markvu-masalah]')), 'Pratinjau: skor 74, usia kulit 29, masalah utama (3 panggilan API dari tablet: laporan, pengukuran, daftar sisi)');
  ok(await ayu.locator('[data-markvu-group="permukaan"] li').count() === 4 && await ayu.locator('[data-markvu-group="dalam"] li').count() === 6
    && await text(ayu, '[data-markvu-score="1008"] [data-markvu-level]') === 'Perlu perawatan' && await ayu.locator('[data-markvu-detail]').count() === 3
    && /Saran perawatan\s*Saran uji/.test(await text(ayu, '[data-markvu-teks]')), 'Pratinjau: 4 skor permukaan, 6 lapisan dalam, tingkat berlabel, 3 rincian, teks saran');
  ok(await ayu.inputValue('[data-markvu-phone]') === HP1 && await ayu.inputValue('[data-markvu-name]') === 'UJI MARKVU'
    && await ayu.inputValue('[data-markvu-birth]') === '1995-05-17' && await ayu.isChecked('[data-markvu-gender][value="Perempuan"]')
    && await ayu.isVisible('[data-markvu-new]') && await ayu.isHidden('[data-markvu-found]'), 'Data customer terisi dari profil di alat; catatan "Customer baru"');
  const id1 = await save(ayu);
  const c1 = sql(`SELECT id, kode, bergabung_via, bergabung_store_id, nama_customer FROM customers WHERE no_hp = '${HP1}'`).split('\t');
  ok(c1[0] && /-\d{6}$/.test(c1[1]) && c1[2] === 'Analisis Kulit' && c1[3] === STORE && c1[4] === 'UJI MARKVU', 'Customer baru: kode, bergabung lewat Analisis Kulit di toko BA');
  ok(sql(`SELECT CONCAT_WS('|', customer_id, store_id, cfxh, skor, tanggal_pemeriksaan, dibuat_oleh) FROM markvu_checks WHERE id = ${id1}`)
    === [c1[0], STORE, cf(1), 74, '2026-12-20', 10].join('|'), 'Hasil tersimpan: customer, toko, kode QR, skor, tanggal cek, BA');
  ok(await ayu.getAttribute('[data-markvu-original]', 'href') === QR(cf(1)) && /noreferrer/.test(await ayu.getAttribute('[data-markvu-original]', 'rel'))
    && await ayu.locator('[data-markvu-profile]').count() === 1 && await ayu.locator('[data-markvu-delete]').count() === 0,
    'Halaman hasil: Buka laporan asli (tanpa referrer), Profil customer; BA tanpa tombol Hapus');

  // ---------------------------------------------------------------- 2A: foto diunduh server setelah halaman hasil dibuka
  await ayu.waitForSelector('[data-markvu-photos]:not([data-markvu-photo-pending])');
  ok(sql(`SELECT CONCAT(COUNT(*), '|', SUM(foto IS NOT NULL)) FROM markvu_photos WHERE check_id = ${id1}`) === '5|5'
    && await ayu.locator('[data-markvu-photo] img').count() === 5 && /Wajah \(cahaya putih\).*Sebum T/.test(await text(ayu, '[data-markvu-photos]')),
    'Foto: 5 foto laporan diunduh server setelah halaman hasil dibuka, berlabel (wajah, rincian, dimensi)');
  const files1 = sql(`SELECT GROUP_CONCAT(foto) FROM markvu_photos WHERE check_id = ${id1}`).split(',');
  const src1 = await ayu.locator('[data-markvu-photo] img').first().getAttribute('src');
  ok(files1.every(f => /^skin\/[0-9a-f-]{36}\.webp$/.test(f) && fs.existsSync(env.TTD + f)) && /\/analisis-kulit\/f\/[0-9a-f-]{36}\.webp\?e=/.test(src1)
    && (await ayu.request.get(src1)).status() === 200 && !(await ayu.content()).includes('aliyuncs'),
    'Foto tersimpan privat (skin/<uuid>.webp), tampil lewat URL bertanda tangan; alamat server foto vendor tidak muncul di halaman');

  // ---------------------------------------------------------------- QR yang sama & kiriman dirusak
  await scan(ayu, QR(cf(1)));
  ok(await ayu.isVisible('[data-markvu-sudah]') && (await ayu.getAttribute('[data-markvu-sudah-link]', 'href')).endsWith('/analisis-kulit/lihat/' + id1)
    && await ayu.isDisabled('[data-markvu-form] button[type=submit]'), 'QR yang sama: peringatan + tautan ke hasilnya, tombol simpan mati');
  const body = c => ({ tautan: QR(c), laporan: reply('laporan', c), pengukuran: reply('pengukuran', c), store_id: STORE, nama: 'UJI', gender: 'Perempuan', persetujuan: '1' });
  let r = await env.api(ayu, 'analisis-kulit/simpan', body(cf(1)));
  ok(!r.ok && /sudah pernah disimpan/.test(r.message) && sql(`SELECT COUNT(*) FROM markvu_checks WHERE cfxh = '${cf(1)}'`) === '1', 'Simpan QR yang sama lewat API → ditolak');
  r = await env.api(ayu, 'analisis-kulit/pratinjau', Object.assign(body(cf(5)), { laporan: reply('laporan', cf(6)), pengukuran: reply('pengukuran', cf(6)) }));
  ok(!r.ok && /tidak cocok/.test(r.message), 'Laporan pemeriksaan lain dikirim dengan QR ini → "tidak cocok"');
  r = await env.api(ayu, 'analisis-kulit/simpan', Object.assign(body(cf(7)), { store_id: sql("SELECT id FROM stores WHERE unit <> 'pdc' AND kota_id <> 1 LIMIT 1") }));
  ok(!r.ok && r.errors.store_id && sql(`SELECT COUNT(*) FROM markvu_checks WHERE cfxh = '${cf(7)}'`) === '0', 'BA memilih toko di luar penugasannya → ditolak');

  // ---------------------------------------------------------------- tanpa nomor HP → Belum terhubung
  PHONE[cf(2)] = '';
  BROKEN[cf(2)] = true;
  await scan(ayu, QR(cf(2)));
  ok(await ayu.inputValue('[data-markvu-phone]') === '' && await ayu.isVisible('[data-markvu-nophone]'), 'Tanpa nomor HP: catatan "Belum terhubung"');
  const id2 = await save(ayu);
  ok(sql(`SELECT IFNULL(customer_id, 'NULL') FROM markvu_checks WHERE id = ${id2}`) === 'NULL' && await ayu.isVisible('[data-markvu-unlinked]')
    && await ayu.locator('[data-markvu-profile]').count() === 0, 'Tersimpan tanpa customer; halaman hasil berlabel Belum terhubung');
  await ayu.waitForFunction(() => document.querySelectorAll('[data-markvu-photo] img').length === 4);
  ok(await ayu.locator('[data-markvu-photo-waiting]').count() === 1 && sql(`SELECT percobaan FROM markvu_photos WHERE check_id = ${id2} AND foto IS NULL`) === '1',
    'Foto yang gagal diunduh: "Menunggu diambil…" (percobaan 1), 4 foto lain tampil');
  sql(`UPDATE markvu_photos SET dicoba_pada = NULL WHERE check_id = ${id2}`);
  ok(/Foto Mark-Vu: 0 terunduh, 1 gagal\./.test(env.cron('markvu_foto')) && sql(`SELECT percobaan FROM markvu_photos WHERE check_id = ${id2} AND foto IS NULL`) === '2',
    'Cron markvu_foto mencoba ulang foto yang belum ada (percobaan 2)');
  sql(`UPDATE markvu_photos SET percobaan = 5 WHERE check_id = ${id2} AND foto IS NULL`);
  await ayu.reload();
  ok(await ayu.locator('[data-markvu-photo-failed]').count() === 1 && await ayu.locator('[data-markvu-photo-pending]').count() === 0
    && /0 terunduh, 0 gagal/.test(env.cron('markvu_foto')), 'Percobaan habis (5×): "Foto tidak bisa diambil dari Mark-Vu", cron tidak mencoba lagi');

  // ---------------------------------------------------------------- customer lama: identitas tidak ditimpa
  const old = sql("SELECT id, no_hp, nama_customer FROM customers WHERE kode IS NOT NULL AND no_hp LIKE '08%' AND LENGTH(no_hp) >= 10 ORDER BY id LIMIT 1").split('\t');
  PHONE[cf(3)] = old[1];
  NAME[cf(3)] = 'Nama Di Alat Berbeda';
  await scan(ayu, QR(cf(3)));
  ok(await ayu.isVisible('[data-markvu-found]') && (await text(ayu, '[data-markvu-found]')).includes(old[2]) && await ayu.inputValue('[data-markvu-name]') === old[2],
    'Nomor HP customer lama: "Customer lama", nama dari profilnya');
  await ayu.fill('[data-markvu-name]', 'NAMA DIKETIK ULANG');
  const id3 = await save(ayu);
  ok(sql(`SELECT customer_id FROM markvu_checks WHERE id = ${id3}`) === old[0] && sql(`SELECT nama_customer FROM customers WHERE id = ${old[0]}`) === old[2],
    'Terhubung ke customer lama; namanya tidak berubah');

  // ---------------------------------------------------------------- daftar
  await ayu.goto(B + '/analisis-kulit');
  ok(await ayu.locator('[data-markvu-row]').count() === 3 && await ayu.locator(`[data-markvu-row="${id2}"] [data-markvu-unlinked]`).count() === 1,
    'Daftar BA: 3 hasil, yang tanpa nomor berlabel Belum terhubung');
  await ayu.goto(B + '/analisis-kulit?status=belum');
  ok((await ayu.$$eval('[data-markvu-row]', r => r.map(x => x.dataset.markvuRow))).join() === String(id2), 'Filter Belum terhubung');
  await ayu.goto(B + '/analisis-kulit?q=' + HP1);
  ok((await ayu.$$eval('[data-markvu-row]', r => r.map(x => x.dataset.markvuRow))).join() === String(id1), 'Cari nomor HP');

  // ---------------------------------------------------------------- TL, MR, BA lain, PDC
  const bayu = await login('bayu.tl@primaderma.id');
  ok(await status(bayu, 'analisis-kulit') === 403 && await status(bayu, 'analisis-kulit/pindai') === 403 && await status(bayu, 'analisis-kulit/lihat/' + id1) === 200,
    'TL bawaan (migrasi 108): menu Analisis Kulit ditolak, hasil yang terhubung tetap terbuka lewat profil customer');
  const TLS = ['bayu.tl@primaderma.id', 'dewi.tl@primaderma.id'], MV = ['markvu.scan', 'markvu.view'];
  TLS.forEach(e => env.grant(e, MV));   // dibuka per akun (Permission) untuk menguji cakupan wilayah TL
  ok(await status(bayu, 'analisis-kulit/pindai') === 200 && await bayu.locator('#store_id').count() === 1 && await status(bayu, 'analisis-kulit/lihat/' + id1) === 200,
    'TL wilayahnya: halaman pindai dengan pilihan toko, hasil BA terlihat');
  r = await env.api(bayu, 'analisis-kulit/simpan', Object.assign(body(cf(4)), { no_hp: '', nama: 'UJI TL' }));
  ok(r.ok && sql(`SELECT dibuat_oleh FROM markvu_checks WHERE cfxh = '${cf(4)}'`) === '2', 'TL menyimpan hasil di toko wilayahnya');
  const dewi = await login('dewi.tl@primaderma.id');
  await dewi.goto(B + '/analisis-kulit');
  ok(await status(dewi, 'analisis-kulit/lihat/' + id2) === 404 && (await dewi.goto(B + '/analisis-kulit')) && await dewi.locator('[data-markvu-row]').count() === 0,
    'TL wilayah lain: daftar kosong, hasil Belum terhubung 404');
  ok(await status(dewi, 'analisis-kulit/lihat/' + id1) === 200 && /Data Customer/.test(await text(dewi, 'nav[aria-label="Breadcrumb"]')),
    'TL wilayah lain: hasil yang terhubung terbuka lewat profil customer (remah Data Customer)');
  const sinta = await login('sinta.mr@primaderma.id');
  ok(await status(sinta, 'analisis-kulit') === 403 && await status(sinta, 'analisis-kulit/lihat/' + id1) === 200,
    'MR bawaan (migrasi 111): menu Analisis Kulit ditolak, hasil yang terhubung tetap terbuka lewat profil customer');
  env.grant('sinta.mr@primaderma.id', ['markvu.view']);   // dibuka per akun untuk menguji cakupan nasional
  await sinta.goto(B + '/analisis-kulit');
  ok(await sinta.locator('[data-markvu-row]').count() === 4 && await sinta.locator('[data-markvu-scan-link]').count() === 0
    && await status(sinta, 'analisis-kulit/pindai') === 403, 'MR: melihat semua hasil, tanpa tombol pindai (halaman pindai 403)');
  const maya = await login('maya.ba@primaderma.id');
  ok(await status(maya, 'analisis-kulit/lihat/' + id2) === 404 && await status(maya, 'analisis-kulit/lihat/' + id1) === 200
    && await maya.locator('[data-markvu-link-open]').count() === 0, 'BA toko lain: hasil Belum terhubung 404; hasil terhubung terbuka (profil)');
  sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
    SELECT 'UJI BA PDC', 'mv.pdc@primaderma.id', kata_sandi, (SELECT id FROM roles WHERE kode = 'ba_pdc'), 1, 1, 0, NOW() FROM users WHERE id = 1`);
  const pdc = await login('mv.pdc@primaderma.id');
  ok(await status(pdc, 'analisis-kulit') === 403 && await status(pdc, 'analisis-kulit/lihat/' + id2) === 404
    && await pdc.locator('#sidebar a[href$="/analisis-kulit"]').count() === 0, 'BA PDC: tanpa menu & daftar Analisis Kulit Retail; hasil Belum terhubung 404');

  // ---------------------------------------------------------------- 1B: tab Analisis kulit profil untuk semua peran
  await pdc.goto(B + '/customer/lihat/' + c1[0] + '?tab=analisis');
  ok(await pdc.locator(`[data-markvu-profile-row="${id1}"] a[href$="/analisis-kulit/lihat/${id1}"]`).count() === 1
    && /1 kali cek Mark-Vu/.test(await text(pdc, '[data-pdc-profile-analyses]')) && await pdc.locator('[data-skin-recap]').count() === 0,
    'BA PDC: tab Analisis kulit profil memuat hasil Mark-Vu (tanpa bagian LineVu bila belum ada)');
  await Promise.all([pdc.waitForURL(/analisis-kulit\/lihat\/\d+$/), pdc.click(`[data-markvu-profile-row="${id1}"] a`)]);
  ok(/^Skor kulit\s*74/.test(await text(pdc, '[data-markvu-skor]')) && await pdc.locator('[data-markvu-original]').count() === 1
    && await pdc.locator('[data-markvu-delete], [data-markvu-link-open]').count() === 0
    && (await pdc.locator('nav[aria-label="Breadcrumb"] a').evaluateAll(as => as.map(a => a.getAttribute('href')))).some(h => /customer\/lihat\/\d+\?tab=analisis$/.test(h)),
    'BA PDC: halaman hasil terbuka dari profil (laporan asli, remah kembali ke tab), tanpa Hapus/Hubungkan');
  await ayu.goto(B + '/customer/lihat/' + c1[0] + '?tab=analisis');
  ok(await ayu.locator(`[data-markvu-profile-row="${id1}"]`).count() === 1, 'BA Retail: tab Analisis kulit profil terbuka dengan hasil Mark-Vu');

  // ---------------------------------------------------------------- Admin: arsip & hapus
  const rina = await login('rina.admin@primaderma.id');
  await rina.goto(B + '/analisis-kulit');
  ok(await rina.locator('[data-markvu-row]').count() === 4 && await rina.locator('[data-markvu-archive] a[href$="/analisis-kulit/arsip"]').count() === 1
    && await status(rina, 'analisis-kulit/arsip') === 200, 'Admin: semua hasil + tautan arsip LineVu (analisis-kulit/arsip)');
  await rina.goto(B + '/analisis-kulit/lihat/' + id3);
  ok(await rina.locator('[data-markvu-delete]').count() === 1, 'Admin: tombol Hapus');
  r = await env.api(rina, 'analisis-kulit/unduh_foto/' + id3, {});
  const files3 = sql(`SELECT GROUP_CONCAT(foto) FROM markvu_photos WHERE check_id = ${id3}`).split(',');
  ok(r.ok && files3.length === 5 && files3.every(f => fs.existsSync(env.TTD + f)), 'Admin: unduh_foto mengambil foto hasil yang belum dibuka');
  r = await env.api(rina, 'analisis-kulit/hapus/' + id3, {});
  ok(r.ok && sql(`SELECT COUNT(*) FROM markvu_checks WHERE id = ${id3}`) === '0' && sql(`SELECT COUNT(*) FROM customers WHERE id = ${old[0]}`) === '1'
    && sql(`SELECT COUNT(*) FROM markvu_photos WHERE check_id = ${id3}`) === '0' && files3.every(f => !fs.existsSync(env.TTD + f)),
    'Hapus hasil: baris & berkas foto ikut terhapus; customer tetap');
  r = await env.api(ayu, 'analisis-kulit/hapus/' + id2, {});
  ok(!r.ok && sql(`SELECT COUNT(*) FROM markvu_checks WHERE id = ${id2}`) === '1', 'BA tidak bisa menghapus');

  // ---------------------------------------------------------------- 1B: Hubungkan ke customer
  const link = (p, id, data) => env.api(p, 'analisis-kulit/hubungkan/' + id, Object.assign({ nama: 'UJI', gender: 'Perempuan' }, data));
  await sinta.goto(B + '/analisis-kulit');   // halaman sebelumnya 403 (tanpa window.api)
  r = await link(sinta, id2, { no_hp: '081277700002' });
  ok(!r.ok && sql(`SELECT IFNULL(customer_id, 'NULL') FROM markvu_checks WHERE id = ${id2}`) === 'NULL', 'MR tidak bisa menghubungkan');
  r = await link(ayu, id2, { no_hp: '' });
  ok(!r.ok && r.errors && r.errors.no_hp, 'Hubungkan tanpa nomor HP → isian Nomor HP wajib');
  await ayu.goto(B + '/analisis-kulit/lihat/' + id2);
  ok(await ayu.locator('[data-markvu-link-open]').count() === 1 && await ayu.inputValue('[data-markvu-link-form] [data-markvu-name]') === 'UJI MARKVU'
    && await ayu.isChecked('[data-markvu-link-form] [data-markvu-gender][value="Perempuan"]'), 'Halaman Belum terhubung: form Hubungkan terisi dari profil di alat');
  const HP2 = '081277700002';
  await ayu.fill('[data-markvu-link-form] [data-markvu-phone]', HP2);
  await ayu.waitForSelector('[data-markvu-link-form] [data-markvu-new]:not(.hidden)');
  await ayu.click('[data-markvu-link-form] button[type=submit]');   // dialihkan ke URL yang sama → tunggu form hilang
  await ayu.waitForSelector('[data-markvu-link-form]', { state: 'detached' });
  const c2 = sql(`SELECT id, bergabung_via, bergabung_store_id FROM customers WHERE no_hp = '${HP2}'`).split('\t');
  ok(c2[0] && c2[1] === 'Analisis Kulit' && c2[2] === STORE && sql(`SELECT customer_id FROM markvu_checks WHERE id = ${id2}`) === c2[0]
    && await ayu.locator('[data-markvu-profile]').count() === 1 && await ayu.locator('[data-markvu-link-form]').count() === 0,
    'Nomor baru → customer baru (bergabung lewat Analisis Kulit di toko tempat cek); hasil terhubung');
  r = await link(ayu, id2, { no_hp: HP1 });
  ok(!r.ok && /sudah terhubung/.test(r.message) && sql(`SELECT customer_id FROM markvu_checks WHERE id = ${id2}`) === c2[0], 'Hasil yang sudah terhubung tidak bisa dihubungkan ulang');
  const id4 = sql(`SELECT id FROM markvu_checks WHERE cfxh = '${cf(4)}'`);
  await bayu.goto(B + '/analisis-kulit/lihat/' + id4);
  await bayu.fill('[data-markvu-link-form] [data-markvu-phone]', HP1);
  await bayu.waitForSelector('[data-markvu-link-form] [data-markvu-found]:not(.hidden)');
  ok(await bayu.inputValue('[data-markvu-link-form] [data-markvu-name]') === 'UJI MARKVU', 'TL: nomor customer lama → "Customer lama", nama dari profilnya');
  await bayu.fill('[data-markvu-link-form] [data-markvu-name]', 'NAMA LAIN');
  await bayu.click('[data-markvu-link-form] button[type=submit]');   // dialihkan ke URL yang sama → tunggu form hilang
  await bayu.waitForSelector('[data-markvu-link-form]', { state: 'detached' });
  ok(sql(`SELECT customer_id FROM markvu_checks WHERE id = ${id4}`) === c1[0] && sql(`SELECT nama_customer FROM customers WHERE id = ${c1[0]}`) === 'UJI MARKVU',
    'TL menghubungkan ke customer lama; nama customer tidak berubah');
  await ayu.goto(B + '/customer/lihat/' + c1[0] + '?tab=analisis');
  ok(await ayu.locator('[data-markvu-profile-row]').count() === 2 && await ayu.locator('[data-markvu-chart] svg').count() === 1,
    'Profil: 2 hasil Mark-Vu → grafik skor total');

  // ---------------------------------------------------------------- 2B: laporan gagal diambil → Menunggu data → Ambil ulang
  ok(sql("SELECT CONCAT(COLUMN_DEFAULT, '|', IS_NULLABLE) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'markvu_checks' AND COLUMN_NAME = 'status'")
    .replace(/'/g, '') === 'lengkap|NO' && sql(`SELECT COUNT(*) FROM markvu_checks WHERE status <> 'lengkap'`) === '0', 'Migrasi 104: kolom status (bawaan lengkap)');
  DOWN[cf(10)] = true;
  PHONE[cf(10)] = '081277700010';
  await scan(ayu, QR(cf(10)));
  ok(/tidak bisa diambil/.test(await text(ayu, '[data-markvu-status]')) && await ayu.isVisible('[data-markvu-pending-form]')
    && await ayu.isHidden('[data-markvu-form]'), 'Laporan gagal diambil: tawaran "Simpan tautannya dulu?"');
  await ayu.fill('#pending_nama', 'uji menunggu');
  await ayu.check('[data-markvu-pending-form] input[name=persetujuan]');
  await Promise.all([ayu.waitForURL(/analisis-kulit\/lihat\/\d+$/), ayu.click('[data-markvu-pending-form] button[type=submit]')]);
  const idW = +ayu.url().split('/').pop();
  ok(sql(`SELECT CONCAT_WS('|', status, IFNULL(customer_id, 'NULL'), IFNULL(tanggal_pemeriksaan, 'NULL'), IFNULL(skor, 'NULL'), store_id, dibuat_oleh, nama)
    FROM markvu_checks WHERE id = ${idW}`) === ['menunggu', 'NULL', 'NULL', 'NULL', STORE, 10, 'UJI MENUNGGU'].join('|'),
    'Tersimpan Menunggu data: tautan, toko, BA & nama saja (tanpa tanggal, skor, customer)');
  ok(await ayu.isVisible('[data-markvu-pending]') && await ayu.locator('[data-markvu-retry]').count() === 1 && await ayu.locator('[data-markvu-original]').count() === 1
    && await ayu.locator('[data-markvu-skor], [data-markvu-photos], [data-markvu-link-open]').count() === 0,
    'Halaman hasil Menunggu data: kartu + tombol Ambil ulang & laporan asli; tanpa hasil, foto, Hubungkan');
  r = await link(ayu, idW, { no_hp: '081277700011' });
  ok(!r.ok && /Ambil ulang/.test(r.message) && sql(`SELECT IFNULL(customer_id, 'NULL') FROM markvu_checks WHERE id = ${idW}`) === 'NULL',
    'Hasil Menunggu data tidak bisa dihubungkan lewat API');
  await ayu.goto(B + '/analisis-kulit?status=menunggu');
  ok((await ayu.$$eval('[data-markvu-row]', r => r.map(x => x.dataset.markvuRow))).join() === String(idW)
    && await ayu.locator(`[data-markvu-row="${idW}"] [data-markvu-pending-badge]`).count() === 1, 'Filter Menunggu data + lencana');
  await ayu.goto(B + '/analisis-kulit?status=belum');
  ok(await ayu.locator(`[data-markvu-row="${idW}"]`).count() === 0, 'Filter Belum terhubung tidak memuat hasil Menunggu data');
  DOWN[cf(10)] = false;
  await scan(ayu, QR(cf(10)));
  ok(await ayu.isVisible('[data-markvu-menunggu]') && (await ayu.getAttribute('[data-markvu-menunggu-link]', 'href')).endsWith('/analisis-kulit/pindai?ulang=' + idW)
    && await ayu.isDisabled('[data-markvu-form] button[type=submit]'), 'QR Menunggu data dipindai lagi: arahan ke Ambil ulang, simpan biasa mati');
  r = await env.api(ayu, 'analisis-kulit/simpan', body(cf(10)));
  ok(!r.ok && /sudah pernah disimpan/.test(r.message) && sql(`SELECT COUNT(*) FROM markvu_checks WHERE cfxh = '${cf(10)}'`) === '1', 'Simpan baru QR Menunggu data lewat API → ditolak');
  ok(await status(maya, 'analisis-kulit/pindai?ulang=' + idW) === 404 && await status(sinta, 'analisis-kulit/pindai?ulang=' + idW) === 403
    && await status(ayu, 'analisis-kulit/pindai?ulang=' + id1) === 404, 'Ambil ulang: BA toko lain 404, MR 403, hasil lengkap 404');
  await bayu.goto(B + '/analisis-kulit/lihat/' + idW);
  await Promise.all([bayu.waitForURL(/pindai\?ulang=\d+$/), bayu.click('[data-markvu-retry]')]);
  await bayu.waitForFunction(() => !document.querySelector('[data-markvu-preview]').hidden);
  ok(await bayu.isVisible('[data-markvu-ulang]') && await bayu.inputValue('[data-markvu-phone]') === '081277700010' && await bayu.locator('#store_id').count() === 0
    && await bayu.isHidden('[data-markvu-menunggu]') && await bayu.isEnabled('[data-markvu-form] button[type=submit]'),
    'TL Ambil ulang: laporan dibaca otomatis, toko tetap (tanpa pilihan toko), simpan aktif');
  ok(await save(bayu) === idW, 'Simpan Ambil ulang → kembali ke hasil yang sama');
  const cW = sql(`SELECT id, bergabung_store_id FROM customers WHERE no_hp = '081277700010'`).split('\t');
  ok(sql(`SELECT CONCAT_WS('|', status, customer_id, skor, tanggal_pemeriksaan, store_id, dibuat_oleh) FROM markvu_checks WHERE id = ${idW}`)
    === ['lengkap', cW[0], 74, '2026-12-20', STORE, 10].join('|') && cW[1] === STORE, 'Hasil lengkap: customer baru di toko asal, BA asal tetap tercatat');
  await bayu.waitForSelector('[data-markvu-photos]:not([data-markvu-photo-pending])');
  ok(await bayu.locator('[data-markvu-photo] img').count() === 5 && await bayu.locator('[data-markvu-pending]').count() === 0, 'Foto Ambil ulang diunduh server; kartu Menunggu data hilang');
  await ayu.goto(B + '/analisis-kulit');   // halaman sebelumnya 404 (tanpa window.api)
  r = await env.api(ayu, 'analisis-kulit/simpan_tautan', { tautan: QR(cf(11)), store_id: STORE, nama: 'uji hp menunggu', persetujuan: '1' });
  const idW2 = r.ok ? r.redirect.split('/').pop() : 0;
  r = await env.api(ayu, 'analisis-kulit/simpan', Object.assign(body(cf(12)), { ulang: idW2 }));
  ok(idW2 && !r.ok && /bukan milik/.test(r.message) && sql(`SELECT status FROM markvu_checks WHERE id = ${idW2}`) === 'menunggu'
    && sql(`SELECT COUNT(*) FROM markvu_checks WHERE cfxh = '${cf(12)}'`) === '0', 'Ambil ulang dengan QR lain → ditolak');
  r = await env.api(ayu, 'analisis-kulit/simpan_tautan', { tautan: QR(cf(13)), store_id: STORE, nama: 'UJI' });
  ok(!r.ok && r.errors && r.errors.persetujuan, 'Simpan tautan tanpa persetujuan → ditolak');

  // ---------------------------------------------------------------- HP: aksesibilitas & tanpa geser horizontal
  const phone = await login('ayu.ba@primaderma.id', { width: 390, height: 844 });
  PHONE[cf(8)] = '081277700008';
  r = await env.api(phone, 'analisis-kulit/simpan', Object.assign(body(cf(9)), { no_hp: '', nama: 'UJI HP' }));
  const id9 = r.ok ? r.redirect.split('/').pop() : 0;
  await scan(phone, QR(cf(8)));
  for (const path of ['pindai', 'lihat/' + id1, 'lihat/' + id9, 'lihat/' + idW2, '']) {
    if (path !== 'pindai') await phone.goto(B + '/analisis-kulit/' + path);
    await phone.evaluate(AXE);
    const v = await phone.evaluate(async () => (await axe.run('main', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
    ok(v.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
      'HP ' + (path || 'daftar') + (path === 'lihat/' + id9 ? ' (form Hubungkan)' : path === 'lihat/' + idW2 ? ' (Menunggu data)' : '') + ': axe + tanpa geser horizontal — ' + (v.join(', ') || '0 pelanggaran'));
  }

  TLS.forEach(e => env.ungrant(e, MV));
  env.ungrant('sinta.mr@primaderma.id', ['markvu.view']);
  ok(errors.length === 0, 'Tanpa error JavaScript' + (errors.length ? ' — ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

// Analisis kulit (LineVu): akses & menu, simpan hasil (validasi, foto WebP, customer lama/baru, impor ganda),
// cakupan lihat (BA hanya miliknya, Admin semua), foto lewat controller, dan aksesibilitas.
// Membaca PDF (OCR) diuji terpisah dengan laporan contoh — di sini data hasil dikirim langsung seperti yang dilakukan halaman.
const fs = require('fs');
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
const SKIN_DIR = env.TTD + 'skin/';
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

const METRICS = ['pores', 'wrinkles', 'hidden_wrinkles', 'pigmentation', 'melanin', 'red', 'brown', 'sebum', 'porphyrin', 'skin_tone', 'radiance'];

/** Isian form lengkap (tanpa foto); foto ditambahkan di browser */
function payload(over) {
  const d = { no_hp: '081299990001', nama_customer: 'Uji Analisis', gender: 'Perempuan', tanggal_lahir: '1998-06-03', tipe_kulit: 'Kering',
    persetujuan: '1', tanggal_pemeriksaan: '2026-10-20', usia_kulit: '25', tipe_kulit_mesin: 'Kering', kemerahan: '2', jerawat: '1',
    kelembapan_total: '14', kelembapan_t: '23', kelembapan_u: '4', fitzpatrick: '5', lingkar_hitam: '1', pdf_sha256: '' };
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
    await p.click('button[type=submit]'); await p.waitForURL(/dashboard/);
    return p;
  }
  const status = async (p, url) => (await p.goto(B + '/' + url)).status();
  // Kirim form simpan dengan foto WebP buatan canvas (type: 'webp' | 'png' untuk uji tolak)
  const save = (p, data, type) => p.evaluate(async ([d, metrics, type]) => {
    const blob = await new Promise(r => { const c = document.createElement('canvas'); c.width = 300; c.height = 400; const x = c.getContext('2d'); x.fillStyle = '#c98'; x.fillRect(0, 0, 300, 400); c.toBlob(r, 'image/' + type, 0.8); });
    metrics.forEach(k => { d['foto[' + k + ']'] = new File([blob], k + '.' + type, { type: 'image/' + type }); });
    return api('analisis-kulit/simpan', d);
  }, [data, METRICS, type || 'webp']);
  const skinFiles = () => (fs.existsSync(SKIN_DIR) ? fs.readdirSync(SKIN_DIR).filter(f => f.endsWith('.webp')).length : 0);
  const axe = async p => { await p.evaluate(AXE); return p.evaluate(async () => (await axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' '))); };

  // ---------------------------------------------------------------- izin & menu
  const roles = code => sql(`SELECT GROUP_CONCAT(r.kode ORDER BY r.kode) FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id WHERE p.kode_fitur = '${code}'`);
  ok(roles('analisis_kulit.import') === 'admin,ba' && roles('analisis_kulit.view_all') === 'admin', `Izin bawaan: impor ${roles('analisis_kulit.import')}, lihat semua ${roles('analisis_kulit.view_all')}`);

  const ba = await login('ayu.ba@primaderma.id');
  ok(await ba.locator('#sidebar a[href$="/analisis-kulit"]').count() === 1, 'BA: menu Analisis Kulit ada di sidebar');
  ok(await status(ba, 'analisis-kulit/tambah') === 200 && await ba.locator('[data-linevu-file]').count() === 1 && await ba.locator('[data-analysis-form]').isHidden(),
    'BA: halaman impor terbuka, form hasil tersembunyi sampai PDF dibaca');
  const v = await axe(ba);
  ok(v.length === 0, 'axe halaman impor: ' + (v.join(', ') || '0 pelanggaran'));
  for (const email of ['bayu.tl@primaderma.id', 'fajar.aw@primaderma.id', 'sinta.mr@primaderma.id']) {
    const p = await login(email);
    const s = [await status(p, 'analisis-kulit'), await status(p, 'analisis-kulit/tambah')];
    ok(s.every(x => x === 403) && await p.locator('#sidebar a[href$="/analisis-kulit"]').count() === 0, `${email}: ditolak (${s.join('/')}) & tanpa menu`);
    await p.context().close();
  }

  // ---------------------------------------------------------------- vendor (PDF.js, Tesseract) tersaji
  const assets = ['pdfjs/pdf.min.js', 'pdfjs/pdf.worker.min.js', 'tesseract/tesseract.min.js', 'tesseract/worker.min.js', 'tesseract/core/tesseract-core-simd-lstm.wasm.js', 'tesseract/lang/eng.traineddata.gz'];
  const codes = await Promise.all(assets.map(u => fetch(env.BASE + '/assets/vendor/' + u).then(r => r.arrayBuffer().then(() => r.status), () => 0)));
  ok(codes.every(c => c === 200), 'Aset vendor OCR tersaji: ' + codes.join(','));

  // ---------------------------------------------------------------- validasi
  await status(ba, 'analisis-kulit/tambah');
  const before = skinFiles();
  let r = await save(ba, payload({ persetujuan: '' }));
  ok(!r.ok && r.errors && r.errors.persetujuan, 'Tanpa persetujuan customer ditolak — ' + (r.errors && r.errors.persetujuan));
  r = await save(ba, payload({ 'metrik[pores][status]': 'Kering', 'metrik[wrinkles][rata_rata]': '', usia_kulit: '500', fitzpatrick: '7' }));
  ok(!r.ok && r.errors['metrik[pores][status]'] && r.errors['metrik[wrinkles][rata_rata]'] && r.errors.usia_kulit && r.errors.fitzpatrick,
    'Status di luar skala, rata-rata kosong, usia kulit 500, Fitzpatrick 7 ditolak per kolom');
  r = await save(ba, payload(), 'png');
  ok(!r.ok && /WebP/.test(r.message) && skinFiles() === before, 'Foto bukan WebP ditolak & tidak ada file tertinggal — ' + r.message);
  ok(sql("SELECT COUNT(*) FROM skin_analyses") === '0', 'Belum ada data tersimpan dari kiriman yang ditolak');

  // ---------------------------------------------------------------- simpan: customer baru
  const sha = 'a'.repeat(64);
  r = await save(ba, payload({ pdf_sha256: sha }));
  const id = sql('SELECT MAX(id) FROM skin_analyses');
  ok(r.ok && /analisis-kulit\/lihat\/\d+$/.test(r.redirect), 'BA menyimpan hasil analisis → diarahkan ke detail');
  ok(sql(`SELECT CONCAT_WS('|', c.nama_customer, c.gender, c.tanggal_lahir, c.tipe_kulit) FROM skin_analyses a JOIN customers c ON c.id = a.customer_id WHERE a.id = ${id}`) === 'Uji Analisis|Perempuan|1998-06-03|Kering',
    'Customer baru dibuat dari no HP + nama/gender/tanggal lahir/tipe kulit');
  ok(sql(`SELECT COUNT(*) FROM skin_analysis_results WHERE analysis_id = ${id} AND foto LIKE 'skin/%.webp'`) === '11' && skinFiles() === before + 11, '11 hasil analisis tersimpan, masing-masing dengan foto WebP');
  ok(sql(`SELECT CONCAT_WS('|', usia_kulit, kelembapan_u, fitzpatrick, lingkar_hitam, rata_rata, status) FROM skin_analyses a JOIN skin_analysis_results r ON r.analysis_id = a.id WHERE a.id = ${id} AND r.metrik = 'wrinkles'`) === '25|4|5|1|11|Baik',
    'Angka ringkasan, Fitzpatrick, dark circle, rata-rata & status tersimpan sesuai isian');
  const visitStore = sql("SELECT IFNULL(MAX(v.store_id), 'NULL') FROM visits v JOIN users u ON u.id = v.ba_id WHERE u.email = 'ayu.ba@primaderma.id' AND v.tanggal = CURDATE() AND v.status = 'Berjalan'");
  ok(sql(`SELECT IFNULL(store_id, 'NULL') FROM skin_analyses WHERE id = ${id}`) === visitStore, 'Toko = kunjungan BA yang sedang berjalan (tanpa kunjungan → kosong): ' + visitStore);
  const wantKota = visitStore === 'NULL' ? sql("SELECT kota_id FROM users WHERE email = 'ayu.ba@primaderma.id'") : sql(`SELECT kota_id FROM stores WHERE id = ${visitStore}`);
  ok(sql(`SELECT kota_id FROM skin_analyses WHERE id = ${id}`) === wantKota, 'Kota analisis = kota toko kunjungan (atau kota BA): ' + wantKota);

  r = await save(ba, payload({ pdf_sha256: sha }));
  ok(!r.ok && /sudah pernah/.test(r.message) && skinFiles() === before + 11, 'PDF yang sama tidak bisa disimpan dua kali (foto kiriman kedua dibuang) — ' + r.message);

  // ---------------------------------------------------------------- customer lama: hanya kolom terisi yang diperbarui
  const old = sql("SELECT CONCAT_WS('|', id, no_hp, IFNULL(alamat, '')) FROM customers WHERE alamat IS NOT NULL ORDER BY id LIMIT 1").split('|');
  const found = await ba.evaluate(hp => fetch('/index.php/analisis-kulit/cari_customer?hp=' + hp, { headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(x => x.json()), old[1]);
  ok(found.customer && found.customer.nama, 'Cari customer lewat no HP mengembalikan profil dasar — ' + (found.customer && found.customer.nama));
  r = await save(ba, payload({ no_hp: old[1], nama_customer: 'Nama Diperbarui', tanggal_lahir: '', tipe_kulit: '' }));
  const linked = sql(`SELECT CONCAT_WS('|', a.customer_id, c.nama_customer, IFNULL(c.alamat, '')) FROM skin_analyses a JOIN customers c ON c.id = a.customer_id ORDER BY a.id DESC LIMIT 1`).split('|');
  ok(r.ok && linked[0] === old[0] && linked[1] === 'Nama Diperbarui' && linked[2] === old[2], 'Customer lama: hasil terhubung ke customer yang sama, alamat dari LogBook tetap');

  // ---------------------------------------------------------------- lihat & foto: cakupan
  ok(await status(ba, 'analisis-kulit/lihat/' + id) === 200 && await ba.locator('article img[src*="/analisis-kulit/f/"]').count() === 11
    && await ba.locator('#banding').count() === 0, 'BA melihat detail miliknya (11 foto, tanpa dropdown Bandingkan karena baru 1 pemeriksaan)');
  const tone = await ba.locator('article', { hasText: 'Skin tone (warna kulit)' }).innerText();
  const zoneText = (await ba.content()).match(/Zona [A-J]\b/);
  ok(/Tipe V\b/.test(tone) && /Level 1/.test(tone) && !zoneText, 'Kartu Skin tone menampilkan Fitzpatrick (Tipe V) & dark circle; nilai zona tidak ditampilkan'
    + (zoneText ? ' — masih ada "' + zoneText[0] + '"' : ''));
  const v2 = await axe(ba);
  ok(v2.length === 0, 'axe halaman detail: ' + (v2.join(', ') || '0 pelanggaran'));
  const photo = await ba.goto(B + '/analisis-kulit/foto/' + id + '/pores');
  ok(photo.status() === 200 && /image\/webp/.test(photo.headers()['content-type']), 'Foto disajikan lewat controller (image/webp)');
  ok(await status(ba, 'analisis-kulit/foto/' + id + '/bukan_metrik') === 404, 'Metrik tidak dikenal → 404');

  // ---------------------------------------------------------------- URL foto bertanda tangan (disajikan tanpa memuat framework)
  await status(ba, 'analisis-kulit/lihat/' + id);
  const signedSrc = new URL(await ba.getAttribute('article img', 'src'), env.BASE).href;
  const anon = await browser.newContext();   // tanpa login: hak akses = memiliki URL yang dibuat untuk pengguna berizin
  const sres = await anon.request.get(signedSrc, { maxRedirects: 0 });
  const hdr = sres.headers();
  ok(sres.status() === 200 && hdr['content-type'] === 'image/webp' && hdr['cross-origin-resource-policy'] === 'same-origin'
    && /^private, max-age=\d+, immutable$/.test(hdr['cache-control']) && !hdr['set-cookie'] && (await sres.body()).slice(8, 12).toString() === 'WEBP',
    'URL foto bertanda tangan: WebP, private + immutable, same-origin, tanpa cookie/session');
  const variant = (k, v) => { const x = new URL(signedSrc); x.searchParams.set(k, v); return x.href; };
  const now = Math.floor(Date.now() / 1000);
  const bad = [variant('s', '0'.repeat(32)), variant('e', String(now - 10)), variant('e', String(now + 30 * 86400)),
    signedSrc.replace(/f\/[0-9a-f-]{36}\.webp/, 'f/11111111-1111-4111-8111-111111111111.webp'), signedSrc.split('?')[0]];
  const badCodes = [];
  for (const u of bad) badCodes.push((await anon.request.get(u, { maxRedirects: 0 })).status());
  ok(badCodes.every(c => c === 404), 'Tanda tangan diubah / kedaluwarsa / terlalu lama / file lain / tanpa tanda → 404: ' + badCodes.join(','));
  ok((await anon.request.get(signedSrc, { headers: { 'If-None-Match': hdr['etag'] } })).status() === 304, 'ETag sama → 304 tanpa isi');
  ok((await anon.request.get(B + '/analisis-kulit/foto/' + id + '/pores', { maxRedirects: 0 })).status() !== 200, 'Endpoint lama tetap wajib login');
  await anon.close();
  await status(ba, 'analisis-kulit?q=Uji');
  ok(await ba.locator('tbody tr').count() === 1, 'Daftar BA + pencarian nama');

  // ---------------------------------------------------------------- cakupan kota: BA sekota boleh, kota lain tidak
  const cid = sql(`SELECT customer_id FROM skin_analyses WHERE id = ${id}`);
  const sameCity = await login('putri.ba@primaderma.id');   // Kediri, sama dengan ayu
  ok(await status(sameCity, 'analisis-kulit/lihat/' + id) === 200 && await status(sameCity, 'analisis-kulit/foto/' + id + '/pores') === 200
    && await status(sameCity, 'analisis-kulit/customer/' + cid) === 200, 'BA sekota melihat detail, foto & riwayat analisis BA lain di kotanya');
  await status(sameCity, 'analisis-kulit');
  ok(await sameCity.locator('tbody tr').count() === 2, 'Daftar BA sekota berisi analisis di kotanya');
  const otherCity = await login('silvy.ba@primaderma.id');  // Jombang
  ok(await status(otherCity, 'analisis-kulit/lihat/' + id) === 404 && await status(otherCity, 'analisis-kulit/foto/' + id + '/pores') === 404
    && await status(otherCity, 'analisis-kulit/customer/' + cid) === 404, 'BA kota lain tidak bisa membuka detail / foto / riwayat (404)');
  await status(otherCity, 'analisis-kulit');
  ok(await otherCity.locator('tbody tr').count() === 0, 'Daftar BA kota lain kosong');

  // ---------------------------------------------------------------- daftar: 1 baris per customer → lihat = hasil terakhir; bandingkan Lama vs Baru di tiap kartu
  const older = payload({ tanggal_pemeriksaan: '2026-09-01', usia_kulit: '28', 'metrik[pores][status]': 'Buruk', 'metrik[pores][rata_rata]': '31', 'metrik[wrinkles][status]': 'Normal', 'metrik[sebum][status]': 'Level 3' });
  r = await save(ba, older);
  const id2 = sql('SELECT MAX(id) FROM skin_analyses');
  await status(ba, 'analisis-kulit?q=Uji');
  const listRow = ba.locator('tbody tr'), lihatBtn = listRow.locator('a', { hasText: 'Lihat' });
  ok(r.ok && await listRow.count() === 1 && /2×/.test(await listRow.innerText()) && (await lihatBtn.getAttribute('href')).endsWith('/lihat/' + id),
    'Daftar: 1 baris per customer walau 2× cek; Lihat → pemeriksaan terakhir');
  await lihatBtn.click();
  await ba.waitForURL(/\/lihat\/\d+$/);
  const y = async sel => (await ba.locator(sel).boundingBox()).y;
  ok(/Hasil cek kulit terakhir/.test(await ba.locator('h1 + p').innerText()) && await ba.locator('article img').count() === 11 && await ba.inputValue('#banding') === ''
    && await y('#h-customer') < await y('#banding') && await y('#banding') < await y('#h-ringkasan'),
    'Lihat: data customer paling atas, lalu dropdown bandingkan, lalu hasil cek terakhir (11 foto)');
  await Promise.all([ba.waitForURL(/banding=/), ba.selectOption('#banding', id2)]);
  const card = key => ba.locator('article[data-metric="' + key + '"]');
  const pores = await card('pores').innerText();
  ok(await ba.inputValue('#banding') === id2 && await card('pores').locator('img').count() === 2 && /Lama · 1 Sep/.test(pores) && /Baru · 20 Okt/.test(pores)
    && /Buruk[\s\S]*Baik/.test(pores) && /31[\s\S]*10/.test(pores) && /Membaik/.test(pores),
    'Pilih tanggal → kartu Pori-pori: foto Lama vs Baru, kondisi (Buruk) vs (Baik), rata-rata 31 vs 10, membaik');
  ok(/Membaik/.test(await card('wrinkles').innerText()) && /Berubah/.test(await card('sebum').innerText()) && /Tetap/.test(await card('melanin').innerText())
    && await ba.locator('article img').count() === 22, 'Semua 11 kartu dibandingkan di halaman yang sama (22 foto); sebum = berubah, sama = tetap');
  const line = (await ba.locator('form [role=status]').innerText()).replace(/\s+/g, ' ');
  ok(/2 Membaik/.test(line) && /0 Memburuk/.test(line) && /8 Tetap/.test(line) && /1 Berubah/.test(line), 'Ringkasan singkat perubahan di bawah dropdown — ' + line);
  ok(/28 th\s*vs\s*25 th/.test((await ba.locator('section[aria-labelledby="h-ringkasan"]').innerText()).replace(/\n/g, ' ')), 'Ringkasan usia kulit: 28 th vs 25 th');
  ok(await ba.locator('#h-semua, details').count() === 0, 'Tanpa daftar "Semua pemeriksaan" & tanpa baris lipat');
  const v4 = await axe(ba);
  ok(v4.length === 0, 'axe lihat + perbandingan: ' + (v4.join(', ') || '0 pelanggaran'));
  await ba.locator('a', { hasText: 'Tutup perbandingan' }).click();
  await ba.waitForURL(/\/lihat\/\d+$/);
  ok(await ba.locator('article img').count() === 11, '"Tutup perbandingan" kembali ke hasil terakhir saja');
  await status(ba, 'analisis-kulit/lihat/' + id2);
  ok(ba.url().endsWith('/lihat/' + id + '?banding=' + id2) && await ba.inputValue('#banding') === id2, 'Membuka pemeriksaan lama → hasil terakhir dibandingkan dengan yang lama itu');
  const foreign = sql(`SELECT MIN(id) FROM skin_analyses WHERE customer_id <> ${cid}`);
  await status(ba, 'analisis-kulit/lihat/' + id + '?banding=' + foreign);
  ok(await ba.locator('article img').count() === 11 && await ba.inputValue('#banding') === '', 'Id pemeriksaan customer lain diabaikan (tidak dibandingkan)');
  await status(ba, 'analisis-kulit/customer/' + cid);
  ok(ba.url().endsWith('/lihat/' + id), 'Tautan lama /customer/<id> diarahkan ke hasil terakhir');

  // ---------------------------------------------------------------- 4 pemeriksaan: tetap 1 baris, dropdown berisi 3 tanggal lama
  await save(ba, payload({ tanggal_pemeriksaan: '2026-08-01', usia_kulit: '30', kelembapan_total: '10' }));
  await save(ba, payload({ tanggal_pemeriksaan: '2026-07-01', usia_kulit: '31', kelembapan_total: '9' }));
  const oldest = sql(`SELECT id FROM skin_analyses WHERE customer_id = ${cid} AND tanggal_pemeriksaan = '2026-07-01'`);
  await status(ba, 'analisis-kulit?q=Uji');
  ok(await ba.locator('tbody tr').count() === 1 && /4×/.test(await ba.locator('tbody tr').innerText()), 'Daftar tetap 1 baris (4× cek)');
  await ba.setViewportSize({ width: 390, height: 844 });
  await status(ba, 'analisis-kulit/lihat/' + id);
  ok(await ba.locator('#banding option').count() === 4, 'Dropdown berisi 3 pemeriksaan lama');
  await Promise.all([ba.waitForURL(new RegExp('banding=' + oldest)), ba.selectOption('#banding', oldest)]);
  ok(/1 Jul/.test(await ba.locator('form [role=status]').innerText()) && /31 th\s*vs\s*25 th/.test((await ba.locator('section[aria-labelledby="h-ringkasan"]').innerText()).replace(/\n/g, ' ')),
    'Bandingkan dengan yang tertua (1 Jul vs 20 Okt)');
  ok(await ba.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'HP (390 px): tanpa geser horizontal');
  const v5 = await axe(ba);
  ok(v5.length === 0, 'axe lihat + perbandingan di HP: ' + (v5.join(', ') || '0 pelanggaran'));
  await ba.setViewportSize({ width: 1280, height: 900 });

  // ---------------------------------------------------------------- form impor: tautan riwayat & peringatan tanggal sama
  const look = await ba.evaluate(() => fetch('/index.php/analisis-kulit/cari_customer?hp=081299990001', { headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(x => x.json()));
  ok(look.customer.analisis === 4 && look.customer.riwayat.endsWith('/analisis-kulit/customer/' + cid) && look.customer.tanggal.includes('2026-10-20'), 'Cari customer: jumlah analisis, tanggal & tautan riwayat');
  await status(ba, 'analisis-kulit/tambah');
  await ba.evaluate(() => { const f = document.querySelector('[data-analysis-form]'); f.hidden = false; const d = f.querySelector('#tanggal_pemeriksaan'); d.value = '2026-10-20'; d.dispatchEvent(new Event('change', { bubbles: true })); });
  await ba.fill('[data-phone]', '081299990001');
  await ba.waitForSelector('[data-same-day]:not(.hidden)', { timeout: 10000 }).catch(() => {});
  const warn = await ba.locator('[data-same-day]').isVisible();
  await ba.fill('#tanggal_pemeriksaan', '2026-10-21');
  await ba.locator('#tanggal_pemeriksaan').dispatchEvent('change');
  ok(warn && !(await ba.locator('[data-same-day]').isVisible()) && await ba.locator('[data-found] a[target=_blank]').count() === 1,
    'Form impor: peringatan bila tanggal pemeriksaan sama sudah ada + tautan riwayat (tab baru)');

  const admin = await login('rina.admin@primaderma.id');
  await status(admin, 'analisis-kulit');
  ok(await admin.locator('tbody tr').count() === 2 && await status(admin, 'analisis-kulit/lihat/' + id) === 200, 'Admin melihat semua customer (2 baris)');
  const v3 = await axe(admin);
  ok(v3.length === 0, 'axe daftar analisis: ' + (v3.join(', ') || '0 pelanggaran'));

  // ---------------------------------------------------------------- hapus: hanya Admin
  ok(roles('analisis_kulit.delete') === 'admin', 'Izin hapus bawaan hanya Admin: ' + roles('analisis_kulit.delete'));
  const delBtn = p => p.locator('[data-confirm-url^="analisis-kulit/hapus/"]');
  await status(ba, 'analisis-kulit/lihat/' + id2);
  const baTry = await ba.evaluate(u => api(u, {}), 'analisis-kulit/hapus/' + id2);
  ok(await delBtn(ba).count() === 0 && !baTry.ok && sql(`SELECT COUNT(*) FROM skin_analyses WHERE id = ${id2}`) === '1', 'BA: tanpa tombol hapus & permintaan hapus langsung ditolak — ' + baTry.message);
  const filesBefore = skinFiles();
  await status(admin, 'analisis-kulit/lihat/' + id2);   // → hasil terakhir dibandingkan dengan id2; tombol "Hapus pemeriksaan lama ini"
  const oldSigned = new URL(await admin.locator('article[data-metric="pores"] img').first().getAttribute('src'), env.BASE).href;   // foto "Lama" (id2)
  await admin.locator('[data-confirm-url="analisis-kulit/hapus/' + id2 + '"]').click();
  await admin.click('[data-confirm-accept]');
  await admin.waitForURL(new RegExp('analisis-kulit/lihat/' + id + '$'), { timeout: 10000 }).catch(() => {});
  ok(admin.url().endsWith('/lihat/' + id) && sql(`SELECT COUNT(*) FROM skin_analyses WHERE id = ${id2}`) === '0'
    && sql(`SELECT COUNT(*) FROM skin_analysis_results WHERE analysis_id = ${id2}`) === '0' && skinFiles() === filesBefore - 11,
    'Admin menghapus lewat konfirmasi: hasil + 11 foto terhapus, kembali ke kondisi terakhir customer');
  ok(sql(`SELECT COUNT(*) FROM customers WHERE id = ${cid}`) === '1' && sql(`SELECT COUNT(*) FROM skin_analyses WHERE customer_id = ${cid}`) === '3', 'Data customer & pemeriksaan lainnya tetap');
  ok((await admin.context().request.get(oldSigned, { maxRedirects: 0 })).status() === 404, 'URL foto bertanda tangan milik pemeriksaan yang dihapus langsung 404');
  const r2 = await admin.evaluate(u => api(u, {}), 'analisis-kulit/hapus/' + foreign);
  ok(r2.ok && /\/analisis-kulit$/.test(r2.redirect), 'Hapus pemeriksaan satu-satunya → kembali ke daftar analisis');

  ok(errors.length === 0, 'Tanpa error JS / pelanggaran CSP: ' + (errors.join(' | ') || '0'));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

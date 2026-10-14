// Uji unggah tanda tangan: validasi (format jpg/jpeg/png, maks. 2 MB, isi benar-benar gambar), nama file UUID,
// file fisik di uploads/signatures/ + path relatif di users.tanda_tangan_url, endpoint baca yang wajib login,
// file tidak bisa diakses langsung, surat di web memakai URL ber-login sedangkan PDF tetap menanam gambar.
const { chromium, request } = require('playwright-core');
const fs = require('fs');
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };
const PATH_RE = /^signatures\/[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\.png$/;
const PNG_MAGIC = '89504e47';

(async () => {
  const browser = await chromium.launch(env.browserOptions());
  const errors = [];
  async function login(email) {
    const p = await (await browser.newContext()).newPage();
    p.on('pageerror', e => errors.push(email + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForURL(/dashboard/);
    return p;
  }
  /** POST multipart ke akun/simpan_ttd dengan file (Buffer) — persis seperti form unggah */
  const upload = (p, name, mime, buffer) => p.evaluate(async ([name, mime, b64]) => {
    const meta = n => document.querySelector(`meta[name="${n}"]`).content;
    const bytes = Uint8Array.from(atob(b64), c => c.charCodeAt(0));
    const fd = new FormData();
    fd.append('ttd', new Blob([bytes], { type: mime }), name);
    fd.set(meta('csrf-name'), meta('csrf-hash'));
    const r = await fetch(meta('base-url') + '/akun/simpan_ttd', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } });
    return Object.assign({ status: r.status }, await r.json());
  }, [name, mime, buffer.toString('base64')]);
  const current = id => sql(`SELECT IFNULL(tanda_tangan_url,'NULL') FROM users WHERE id=${id}`);

  const bayu = await login('bayu.tl@primaderma.id');   // TL: berhak menyetujui surat → punya menu Tanda Tangan
  await bayu.goto(B + '/akun/tanda_tangan');
  const before = current(2);
  const jpg = fs.readFileSync(env.fixture('ttd_uji.jpg'));

  /* ===== Validasi ===== */
  let r = await upload(bayu, 'ttd.gif', 'image/gif', Buffer.from('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', 'base64'));
  ok(!r.ok && /PNG|JPG/.test(r.errors.ttd || '') && current(2) === before, 'Format GIF ditolak (hanya jpg, jpeg, png)');
  r = await upload(bayu, 'ttd.png', 'image/png', Buffer.from('<?php echo "bukan gambar"; ?>'));
  ok(!r.ok && /gambar PNG atau JPG/.test(r.errors.ttd || '') && current(2) === before, 'Skrip PHP berekstensi .png ditolak (isi diperiksa, bukan ekstensi)');
  r = await upload(bayu, 'ttd.jpg', 'image/jpeg', Buffer.concat([Buffer.from('GIF89a'), Buffer.alloc(200)]));
  ok(!r.ok && current(2) === before, 'File GIF yang disamarkan sebagai .jpg ditolak');
  r = await upload(bayu, 'besar.png', 'image/png', Buffer.concat([Buffer.from(PNG_MAGIC, 'hex'), Buffer.alloc(2 * 1024 * 1024 + 10)]));
  ok(!r.ok && /maksimal 2 MB/.test(r.errors.ttd || '') && current(2) === before, 'File lebih dari 2 MB ditolak');
  r = await upload(bayu, 'ttd.txt', 'text/plain', jpg);
  ok(!r.ok && current(2) === before, 'Gambar asli berekstensi .txt ditolak (ekstensi harus jpg/jpeg/png)');

  /* ===== Unggah sah: UUID, file fisik, path relatif di database ===== */
  r = await upload(bayu, 'Tanda Tangan Saya.JPEG', 'image/jpeg', jpg);
  const saved = current(2);
  ok(r.ok && PATH_RE.test(saved) && saved !== before, `JPEG sah tersimpan; kolom tanda_tangan_url = path relatif bernama UUID (${saved})`);
  const file = env.TTD + saved;
  ok(fs.existsSync(file) && fs.readFileSync(file).slice(0, 4).toString('hex') === PNG_MAGIC, 'File fisik ada di uploads/signatures/ dan diproses ulang menjadi PNG');
  ok(!before.startsWith('signatures/') || before === 'NULL' || !fs.existsSync(env.TTD + before) || +sql(`SELECT COUNT(*) FROM stock_request_approvals WHERE ttd_file='${before}'`) > 0,
    'Tanda tangan lama: dihapus dari disk kecuali masih dipakai surat');
  r = await upload(bayu, 'lagi.png', 'image/jpeg', jpg);
  ok(r.ok && current(2) !== saved, 'Unggah ulang → nama UUID baru (tidak menimpa file lain)');
  const latest = current(2), name = latest.split('/')[1];

  /* ===== Endpoint baca file: wajib login ===== */
  await bayu.goto(B + '/akun/tanda_tangan');
  const src = await bayu.getAttribute('img[src*="/tanda-tangan/"]', 'src');
  ok(src === env.BASE + '/tanda-tangan/' + name, `Halaman Tanda Tangan memakai URL endpoint dari base URL konfigurasi (${src})`);
  let res = await bayu.request.get(src);
  ok(res.status() === 200 && res.headers()['content-type'] === 'image/png' && (await res.body()).slice(0, 4).toString('hex') === PNG_MAGIC, 'Pengguna yang login: URL tanda tangan → 200 image/png');
  ok(/no-store/.test(res.headers()['cache-control'] || '') && res.headers()['x-content-type-options'] === 'nosniff', 'Respons tidak disimpan cache (no-store) & nosniff');
  const guest = await request.newContext();
  res = await guest.get(src, { maxRedirects: 0 });
  const guestBody = await res.body();
  ok(res.status() === 401 && guestBody.slice(0, 4).toString('hex') !== PNG_MAGIC, 'Tamu (belum login): 401 tanpa isi gambar');
  res = await guest.get(env.BASE + '/uploads/' + latest, { maxRedirects: 0 });
  ok(!(res.status() === 200 && (await res.body()).slice(0, 4).toString('hex') === PNG_MAGIC), `Akses langsung /uploads/${latest} tidak menyajikan file (status ${res.status()})`);
  res = await bayu.request.get(env.BASE + '/tanda-tangan/' + '00000000-0000-4000-8000-000000000000.png');
  ok(res.status() === 404, 'UUID yang tidak ada → 404');
  for (const bad of ['..%2F..%2Fapplication%2Fconfig%2Fdatabase.php', '..%2Fuploads%2Findex.html', 'abc.png']) {
    res = await bayu.request.get(env.BASE + '/tanda-tangan/' + bad);
    ok(res.status() !== 200 || !/database|DB_|<\?php/.test(await res.text()), `Nama tidak sah "${decodeURIComponent(bad)}" tidak membuka file lain (status ${res.status()})`);
  }

  /* ===== Surat: web memakai URL ber-login, PDF menanam gambar ===== */
  const pid = sql("SELECT request_id FROM stock_request_approvals WHERE keputusan='Disetujui' ORDER BY id LIMIT 1");
  const admin = await login('rina.admin@primaderma.id');
  await admin.goto(B + '/permohonan/lihat/' + pid);
  const srcs = await admin.$$eval('[data-surat] img[alt^="Tanda tangan"]', imgs => imgs.map(i => i.getAttribute('src')));
  ok(srcs.length > 0 && srcs.every(s => s.startsWith(env.BASE + '/tanda-tangan/')), `Surat di web: ${srcs.length} tanda tangan lewat URL ber-login (bukan data URI)`);
  ok(await admin.$$eval('[data-surat] img[alt^="Tanda tangan"]', imgs => imgs.every(i => i.complete && i.naturalWidth > 0)), 'Gambar tanda tangan di surat termuat (sesi login terkirim)');
  const pdf = await admin.request.get(B + '/permohonan/pdf/' + pid);
  ok(pdf.headers()['content-type'].includes('application/pdf') && (await pdf.body()).length > 5000, 'PDF surat tetap terbentuk dengan tanda tangan tertanam');

  /* ===== Hapus tanda tangan ===== */
  r = await bayu.evaluate(() => api('akun/hapus_ttd'));
  ok(r.ok && current(2) === 'NULL' && !fs.existsSync(env.TTD + latest), 'Hapus tanda tangan: kolom NULL & file yang tidak dipakai surat dibuang');

  console.log('\nJS errors: ' + (errors.length ? errors.join('\n') : 'none'));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

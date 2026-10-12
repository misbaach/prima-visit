// Uji keamanan: masuk cepat hanya lokal, pembatasan brute force (DB), wajib ganti kata sandi bawaan,
// header keamanan, cookie HttpOnly, CSRF, akses per role (IDOR), halaman bawaan CI dihapus.
// Server A (8099): router production + PF_IZINKAN_SANDI_DEMO. Server B (8098): tanpa router & tanpa pengecualian (seperti Laragon).
const { chromium, request } = require('playwright-core');
const env = require('../lib/env');
const fs = require('fs');
const A = env.BASE + '/index.php', B = env.BASE_PLAIN + '/index.php';
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const b = await chromium.launch(env.browserOptions());
  const page = async (base) => { const p = await (await b.newContext()).newPage(); return p; };
  const loginAs = async (p, base, email, pass) => { await p.goto(base + '/login'); await p.fill('#email', email); await p.fill('#password', pass); await p.click('button[type=submit]'); await p.waitForLoadState('networkidle'); return p.url(); };

  /* ===== 1. Masuk cepat (as_role) ===== */
  let p = await page();
  let r = await p.goto(A + '/auth/as_role/admin');
  ok(r.status() === 404, 'Mode production (berbagi/tunnel): /auth/as_role/admin → 404');
  r = await p.goto(B + '/auth/as_role/admin');
  await p.waitForURL(/dashboard/, { timeout: 10000 }).catch(() => {});
  ok(/dashboard/.test(p.url()), 'Laptop sendiri (localhost, development): masuk cepat tetap bisa untuk developer');
  const rq = await request.newContext();
  let res = await rq.get(B + '/auth/as_role/admin', { headers: { 'X-Forwarded-For': '192.168.68.50' }, maxRedirects: 0 });
  ok(res.status() === 404, 'Lewat proxy/tunnel (X-Forwarded-For): masuk cepat → 404');
  res = await rq.get(env.BASE_PLAIN + '/index.php/auth/as_role/admin', { headers: { Host: 'prima-field.example.com' }, maxRedirects: 0 });
  ok(res.status() === 404, 'Host bukan localhost (mis. via nama domain/LAN): masuk cepat → 404');
  res = await rq.get(B + '/login', { headers: { 'X-Forwarded-For': '192.168.68.50' } });
  ok(!(await res.text()).includes('as_role'), 'Halaman login dari jaringan: tombol masuk cepat tidak ditampilkan');
  res = await rq.get(B + '/halaman-tidak-ada-xyz', { headers: { 'X-Forwarded-For': '192.168.68.50' } });
  const t404 = await res.text();
  ok(!/Severity|Filename|Line Number|C:\\laragon/.test(t404), 'Error dari jaringan tidak menampilkan detail teknis/path server');
  res = await rq.get(A + '/welcome');
  ok(!(await res.text()).includes('Welcome to CodeIgniter') && !fs.existsSync(env.ROOT + '/application/controllers/Welcome.php'), 'Halaman bawaan "Welcome to CodeIgniter" dihapus');

  /* ===== 2. Header keamanan & cookie ===== */
  res = await rq.get(A + '/login');
  const h = res.headers();
  ok(h['x-frame-options'] === 'DENY' && h['x-content-type-options'] === 'nosniff' && /frame-ancestors 'none'/.test(h['content-security-policy'] || '') && /object-src 'none'/.test(h['content-security-policy'] || ''),
    'Header: X-Frame-Options DENY, nosniff, CSP (frame-ancestors none, object-src none)');
  ok(/no-store/.test(h['cache-control'] || '') && !h['x-powered-by'] && /camera=\(\)/.test(h['permissions-policy'] || ''), 'Header: Cache-Control no-store, tanpa X-Powered-By, Permissions-Policy');
  p = await page();
  await loginAs(p, A, 'ayu.ba@primaderma.id', 'Primaderma123');
  const cookies = await p.context().cookies();
  ok(cookies.filter(c => /ci_session|csrf_cookie/.test(c.name)).every(c => c.httpOnly), 'Cookie sesi & CSRF HttpOnly (tidak bisa dibaca skrip)');
  const errs = []; p.on('pageerror', e => errs.push(e.message)); p.on('console', m => { if (m.type() === 'error' && /Content Security Policy/.test(m.text())) errs.push(m.text()); });
  for (const u of ['dashboard', 'logbook/tambah', 'stok', 'permohonan/buat', 'akun/tanda_tangan']) await p.goto(A + '/' + u);
  ok(errs.length === 0, 'CSP tidak memblokir apa pun di halaman utama (tanpa error)' + (errs.length ? ' — ' + errs[0].slice(0, 120) : ''));

  /* ===== 3. CSRF & akses per role ===== */
  res = await rq.post(A + '/akun/simpan_password', { form: { old: 'x', new: 'Abcdefg123', confirm: 'Abcdefg123' } });
  ok(res.status() === 403, 'POST tanpa token CSRF ditolak (403)');
  const api = (url, data) => p.evaluate(([u, d]) => api(u, d), [url, data || {}]);
  let x = await api('pengguna/simpan', { nama_lengkap: 'Penyusup', email: 'x@x.id', role: 'admin', password: 'Abcdefg123' });
  ok(!x.ok && sql("SELECT COUNT(*) FROM users WHERE email='x@x.id'") === '0', 'BA tidak bisa membuat akun Admin (eskalasi hak ditolak)');
  x = await api('permission/simpan_role', { role: 'ba', 'perms[]': 'akses.users' });
  ok(!x.ok, 'BA tidak bisa mengubah permission');
  x = await api('stok/simpan', { store_id: 2, produk_id: 1, jenis: 'Penambahan Manual', jumlah: 99 });
  ok(!x.ok, 'BA tidak bisa mengubah stok');
  const other = sql('SELECT id FROM stock_requests WHERE ba_id <> 10 LIMIT 1');
  ok((await p.goto(A + '/permohonan/lihat/' + other)).status() === 404 && (await p.goto(A + '/permohonan/pdf/' + other)).status() === 404, 'BA tidak bisa membuka/mengunduh surat BA lain (404)');
  ok((await p.goto(A + '/pengguna')).status() === 403 && (await p.goto(A + '/logbook/export')).status() === 403, 'BA tidak bisa membuka Pengguna / ekspor LogBook semua BA (403)');

  /* ===== 4. Brute force (disimpan di database, bukan sesi) ===== */
  sql("DELETE FROM login_attempts");
  for (let i = 0; i < 5; i++) { const q = await page(); await loginAs(q, A, 'siti.ba@primaderma.id', 'salah' + i); await q.context().close(); }
  const q = await page();
  await loginAs(q, A, 'siti.ba@primaderma.id', 'Primaderma123');
  ok(/login/.test(q.url()) && /Terlalu banyak percobaan/.test(await q.textContent('body')), '5× salah → kata sandi BENAR pun ditolak sementara, walau sesi/cookie baru (tidak bisa diakali)');
  ok(+sql("SELECT COUNT(*) FROM login_attempts WHERE email='siti.ba@primaderma.id'") === 5, 'Percobaan gagal tercatat di database (per email & IP)');
  const q2 = await page();
  ok(/dashboard/.test(await loginAs(q2, A, 'putri.ba@primaderma.id', 'Primaderma123')), 'Akun lain tidak ikut terkunci');
  sql("UPDATE login_attempts SET dicoba_pada = DATE_SUB(NOW(), INTERVAL 16 MINUTE) WHERE email='siti.ba@primaderma.id'");
  const q3 = await page();
  ok(/dashboard/.test(await loginAs(q3, A, 'siti.ba@primaderma.id', 'Primaderma123')) && sql("SELECT COUNT(*) FROM login_attempts WHERE email='siti.ba@primaderma.id'") === '0', 'Setelah 15 menit bisa masuk lagi; catatan gagal dibersihkan saat berhasil');
  // Waktu respons email terdaftar vs tidak terdaftar setara (tidak membocorkan akun)
  const time = async email => { const c = await request.newContext(); const s = await (await c.get(A + '/login')).text(); const tok = s.match(/name="csrf_token" value="([^"]+)"/); const t0 = Date.now(); await c.post(A + '/login', { form: { email, password: 'salahsekali', csrf_token: tok ? tok[1] : '' } }); return Date.now() - t0; };
  const tKnown = await time('maya.ba@primaderma.id'), tUnknown = await time('tidakada@primaderma.id');
  ok(tUnknown > 25 && Math.abs(tKnown - tUnknown) < 250, `Waktu respons email terdaftar (${tKnown} ms) vs tidak terdaftar (${tUnknown} ms) setara`);
  sql("DELETE FROM login_attempts");

  /* ===== 5. Wajib ganti kata sandi bawaan (server B = tanpa pengecualian uji) ===== */
  const w = await page();
  const url = await loginAs(w, B, 'rahma.ba@primaderma.id', 'Primaderma123');
  ok(/akun\/password/.test(url) && await w.isVisible('[data-wajib-ganti]') && sql("SELECT wajib_ganti_sandi FROM users WHERE email='rahma.ba@primaderma.id'") === '1', 'Masuk dengan kata sandi bawaan → langsung diarahkan ke Ganti Password (ditandai di database)');
  await w.goto(B + '/dashboard');
  ok(/akun\/password/.test(w.url()), 'Halaman lain tidak bisa dibuka sebelum kata sandi diganti');
  const apiB = (url, data) => w.evaluate(([u, d]) => api(u, d), [url, data || {}]);
  x = await apiB('logbook/cari_customer?hp=08123', {});
  ok(!x.ok, 'Permintaan AJAX juga ditolak sebelum kata sandi diganti');
  x = await apiB('akun/simpan_password', { old: 'Primaderma123', new: 'Primaderma123', confirm: 'Primaderma123' });
  ok(!x.ok, 'Kata sandi baru = bawaan ditolak');
  x = await apiB('akun/simpan_password', { old: 'Primaderma123', new: 'Rahma2026x', confirm: 'Rahma2026x' });
  ok(!x.ok && x.errors && x.errors.new, 'Kata sandi yang memuat nama email ditolak (mudah ditebak)');
  x = await apiB('akun/simpan_password', { old: 'Primaderma123', new: 'Kediri#Pagi7', confirm: 'Kediri#Pagi7' });
  ok(x.ok && x.redirect && sql("SELECT wajib_ganti_sandi FROM users WHERE email='rahma.ba@primaderma.id'") === '0', 'Kata sandi kuat diterima → tanda wajib ganti dihapus, lanjut ke dashboard');
  await w.goto(B + '/dashboard');
  ok(/dashboard/.test(w.url()), 'Setelah diganti, aplikasi bisa dipakai normal');
  // Reset oleh Admin → wajib ganti
  const ad = await page();
  await loginAs(ad, A, 'rina.admin@primaderma.id', 'Primaderma123');
  const uid = sql("SELECT id FROM users WHERE email='rahma.ba@primaderma.id'");
  x = await ad.evaluate(u => api('pengguna/reset_password/' + u, {}), uid);
  ok(x.ok && sql(`SELECT wajib_ganti_sandi FROM users WHERE id=${uid}`) === '1', 'Kata sandi hasil reset Admin wajib diganti pengguna saat masuk');
  x = await ad.evaluate(() => api('pengguna/simpan', { nama_lengkap: 'Uji Lemah', email: 'lemah@primaderma.id', role: 'ba', kota_id: 1, password: 'password', status_aktif: 1 }));
  ok(!x.ok && x.errors && x.errors.password, 'Admin tidak bisa membuat akun dengan kata sandi lemah');

  await b.close();
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

// Halaman error mandiri Prima Field (helpers/error_page_helper.php): 403, 404 (rute tak dikenal, show_404, _not_found), 419 (CSRF),
// 429 (login dikunci: kini tampil di form Masuk, lihat e2e/login.js) & 503 (saklar perawatan) — kode status, halaman penuh tanpa sidebar,
// ilustrasi maskot, tombol yang benar, JSON untuk permintaan AJAX, tidak bergeser horizontal di ponsel, axe. Halaman 500 diuji di tools/tests/unit/error_page.php.
const fs = require('fs');
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
const FLAG = env.STORAGE + 'perawatan.flag';
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };
const AJAX = { 'X-Requested-With': 'XMLHttpRequest' };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, vp) {
    const p = await (await browser.newContext({ viewport: vp || { width: 1280, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForURL(/dashboard|toko-hari-ini|\/pdc$/);
    return p;
  }
  const page = async vp => (await browser.newContext({ viewport: vp || { width: 1280, height: 900 } })).newPage();
  const shown = async (p, code) => (await p.locator(`[data-error-page="${code}"]`).count()) === 1;
  const axe = async p => { await p.evaluate(AXE); return p.evaluate(async () => (await axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' '))); };
  const fit = p => p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);

  // ---------------------------------------------------------------- 404
  const ba = await login('ayu.ba@primaderma.id', { width: 390, height: 844 });
  let r = await ba.goto(B + '/halaman-yang-tidak-ada');
  ok(r.status() === 404 && await shown(ba, 404), 'Alamat tidak dikenal → 404 dengan halaman error Prima Field');
  ok(await ba.locator('aside, nav').count() === 0 && await ba.locator('.art svg .maskot').count() === 1, '404: halaman penuh tanpa sidebar/menu + ilustrasi maskot');
  ok(/\(404\) · Prima Field$/.test(await ba.title()) && /tidak ditemukan/i.test(await ba.textContent('.label')), '404: judul tab & label "Halaman tidak ditemukan"');
  ok(await fit(ba), '404 di ponsel (390px): tanpa geser horizontal');
  let v = await axe(ba);
  ok(v.length === 0, 'axe 404 (ponsel): ' + (v.join(', ') || '0 pelanggaran'));
  await ba.click('[data-error-action=home]');
  ok(await ba.locator('[data-error-page]').count() === 0 && await ba.locator('nav').count() > 0, '404: tombol "Ke Beranda" kembali ke aplikasi (dengan menu)');
  r = await ba.request.get(B + '/logbook/foto/999999', { headers: AJAX });
  let j = await r.json().catch(() => ({}));
  ok(r.status() === 404 && j.ok === false && /tidak ditemukan/.test(j.message), '404 lewat AJAX (_not_found) → JSON {ok:false}, bukan HTML');
  const admin = await login('rina.admin@primaderma.id');
  r = await admin.goto(B + '/master/export/tidak-ada');
  ok(r.status() === 404 && await shown(admin, 404), 'show_404() (mis. master tidak dikenal) → halaman 404 yang sama');
  const helpers = ['analitik/store_rows', 'analitik/export_rows', 'analitik_follow_up/default_template', 'analitik_laporan/item_rows', 'pdc_gabung/phone_hint'];
  const codes = [];
  for (const u of helpers) codes.push((await admin.request.get(B + '/' + u)).status());
  ok(codes.every(c => c === 404), 'Fungsi bantu public static di controller bukan alamat halaman → 404 (bukan 500): ' + codes.join(', '));

  // ---------------------------------------------------------------- 403
  await admin.context().close();
  await ba.goto(B + '/dashboard');
  r = await ba.goto(B + '/pengguna', { referer: env.BASE + '/index.php/dashboard' });
  const detail = await ba.textContent('[data-error-detail]').catch(() => '');
  ok(r.status() === 403 && await shown(ba, 403) && /Anda masuk sebagai .+\(Beauty Advisor\)/i.test(detail), '403: BA membuka Pengguna → Akses ditolak + nama & peran akun: ' + detail);
  ok(/\/dashboard$/.test(await ba.getAttribute('[data-error-action=back]', 'href')), '403: tombol "Kembali ke halaman sebelumnya" ke halaman asal (situs sendiri)');
  r = await ba.goto(B + '/pengguna', { referer: 'https://contoh-lain.test/jebakan' });
  ok(await ba.locator('[data-error-action=back]').count() === 0, '403: halaman asal dari situs lain tidak dijadikan tombol Kembali');
  v = await axe(ba);
  ok(v.length === 0 && await fit(ba), 'axe 403 (ponsel) & tanpa geser horizontal: ' + (v.join(', ') || '0 pelanggaran'));

  // ---------------------------------------------------------------- 419
  const guest = await page();
  await guest.goto(B + '/login');
  await guest.evaluate(() => { document.querySelectorAll('input[type=hidden]').forEach(i => { if (/csrf/i.test(i.name)) i.value = 'kedaluwarsa'; }); });
  await guest.fill('#email', 'ayu.ba@primaderma.id'); await guest.fill('#password', 'Primaderma123');
  const [res419] = await Promise.all([guest.waitForResponse(x => /\/login$/.test(x.url()) && x.request().method() === 'POST'), guest.click('button[type=submit]')]);
  await guest.waitForLoadState();
  ok(res419.status() === 419 && await shown(guest, 419), 'Token CSRF kedaluwarsa → 419 "Halaman kedaluwarsa" (bukan 403 bawaan CI berbahasa Inggris)');
  ok(/\/login$/.test(await guest.getAttribute('[data-error-action=back]', 'href')), '419: tombol utama kembali ke formulir (halaman yang sama) untuk dimuat ulang');
  await guest.click('[data-error-action=back]');
  ok(await guest.waitForSelector('#email', { timeout: 5000 }).then(() => true, () => false), '419: setelah kembali, formulir login bisa dipakai lagi');
  r = await ba.request.post(B + '/akun/simpan_password', { headers: AJAX, form: { old: 'x', new: 'Abcdefg123', confirm: 'Abcdefg123' } });
  j = await r.json().catch(() => ({}));
  ok(r.status() === 419 && j.ok === false && /kedaluwarsa/.test(j.message), '419 lewat AJAX → JSON "Sesi keamanan kedaluwarsa"');

  // ---------------------------------------------------------------- 429
  sql("DELETE FROM login_attempts");
  sql("INSERT INTO login_attempts (email, ip, dicoba_pada) SELECT 'putri.ba@primaderma.id', '203.0.113.9', NOW() FROM users LIMIT 5");
  await guest.fill('#email', 'putri.ba@primaderma.id'); await guest.fill('#password', 'Primaderma123');
  const [res429] = await Promise.all([guest.waitForResponse(x => /\/login$/.test(x.url()) && x.request().method() === 'POST'), guest.click('button[type=submit]')]);
  await guest.waitForLoadState();
  const wait = +res429.headers()['retry-after'];
  ok(res429.status() === 429 && !await shown(guest, 429) && wait > 0 && wait <= 900, '5× salah → 429 + Retry-After ' + wait + ' detik, tetap di form Masuk');
  ok(await guest.locator('[data-login-kunci]').count() === 1 && await guest.isDisabled('[data-login-submit]'), '429: pesan "Akun dikunci sementara" + tombol Masuk terkunci');
  sql("DELETE FROM login_attempts");

  // ---------------------------------------------------------------- 503 (saklar perawatan)
  fs.writeFileSync(FLAG, '');
  try {
    r = await guest.goto(B + '/login');
    ok(r.status() === 503 && await shown(guest, 503) && r.headers()['retry-after'] === '300', 'Berkas perawatan.flag ada → semua halaman 503 + Retry-After 300');
    ok(await guest.locator('[data-error-action=reload]').count() === 1 && await guest.locator('#email').count() === 0, '503: tombol "Muat ulang", formulir login tidak tampil');
    r = await ba.request.get(B + '/dashboard', { headers: AJAX });
    j = await r.json().catch(() => ({}));
    ok(r.status() === 503 && j.ok === false && /diperbarui/.test(j.message), '503 juga untuk pengguna yang sedang masuk; AJAX → JSON');
    const cli = env.cron('harian');
    ok(!/diperbarui|503/.test(cli), 'Perintah CLI/cron (migrasi, backup, sinkron) tetap berjalan saat perawatan');
    v = await axe(guest);
    ok(v.length === 0, 'axe 503: ' + (v.join(', ') || '0 pelanggaran'));
  } finally {
    fs.unlinkSync(FLAG);
  }
  r = await guest.goto(B + '/login');
  ok(r.status() === 200 && await guest.locator('#email').count() === 1, 'Berkas perawatan dihapus → aplikasi normal lagi');

  ok(errors.length === 0, 'Tanpa error JavaScript' + (errors.length ? ': ' + errors[0] : ''));
  await browser.close();
  console.log(failures ? `\n${failures} cek GAGAL` : '\nSemua cek lulus');
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); try { fs.unlinkSync(FLAG); } catch (x) {} process.exit(2); });

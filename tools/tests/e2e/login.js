// Login — revisi UI 25 Des 2026 (docs/keputusan/2026-12-25-revisi-ui-login.md): ilustrasi di atas (ponsel) / panel kiri + tagline
// (desktop), tombol "Lihat" menempel, "Ingat saya selama 30 hari", salah sandi + sisa percobaan, dikunci di form (429 + hitung mundur),
// kunci per jaringan, reset Admin membuka kunci, Buat kata sandi baru tanpa sidebar (tanpa sandi lama bila baru masuk; dengan sandi lama
// bila masuk lewat "Ingat saya"), daftar syarat langsung, Keluar, axe & tanpa geser horizontal.
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const AXE = env.axe();
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };
const MOBILE = { width: 390, height: 844 }, DESKTOP = { width: 1366, height: 768 };
const BARU = 'keisha.ba@primaderma.id';

(async () => {
  const browser = await env.launch();
  const errors = [];
  const page = async vp => {
    const p = await (await browser.newContext({ viewport: vp || MOBILE })).newPage();
    p.on('pageerror', e => errors.push(p.url() + ': ' + e.message));
    return p;
  };
  const axe = async p => { await p.waitForTimeout(300); await p.evaluate(AXE); return p.evaluate(async () => (await axe.run(document, { runOnly: ['wcag2a', 'wcag2aa'] })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' '))); };
  const fit = p => p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);
  const text = async (p, s) => (await p.textContent(s)).replace(/\s+/g, ' ').trim();
  const submit = async (p, email, pass) => {
    if (email !== null) await p.fill('#email', email);
    await p.fill('#password', pass);
    const [res] = await Promise.all([p.waitForResponse(r => /\/login$/.test(r.url()) && r.request().method() === 'POST'), p.click('[data-login-submit]')]);
    await p.waitForLoadState();
    return res;
  };
  const restore = () => sql(`UPDATE users u JOIN (SELECT kata_sandi FROM users WHERE email='ayu.ba@primaderma.id') x SET u.kata_sandi = x.kata_sandi, u.wajib_ganti_sandi = 0 WHERE u.email='${BARU}'`);
  sql('DELETE FROM login_attempts');

  // ---------------------------------------------------------------- tampilan normal
  let p = await page();
  await p.goto(B + '/login');
  ok(await text(p, 'h1') === 'Masuk ke Prima Field' && !/diberikan Admin|Aplikasi lapangan/.test(await text(p, 'body')), 'Judul "Masuk ke Prima Field" tanpa subjudul & tanpa kalimat Aplikasi lapangan');
  ok(await p.isVisible('[data-auth-hero] svg') && !await p.isVisible('text=Catat setiap konsultasi'), 'Ponsel: ilustrasi di atas, tagline desktop tersembunyi');
  const hero = await p.locator('[data-auth-hero]').boundingBox(), card = await p.locator('main').boundingBox();
  ok(card.y < hero.y + hero.height, 'Ponsel: kartu form menumpuk di bawah ilustrasi (sudut membulat)');
  ok(await p.getAttribute('#email', 'placeholder') === 'nama@unitedfarmatic.com' && await p.getAttribute('#password', 'placeholder') === 'Kata sandi', 'Placeholder email & kata sandi');
  await p.click('[data-password-toggle]');
  ok(await p.getAttribute('#password', 'type') === 'text' && await text(p, '[data-toggle-label]') === 'Sembunyikan', 'Tombol "Lihat" → kata sandi terlihat, label jadi "Sembunyikan"');
  await p.click('[data-password-toggle]');
  ok(await p.getAttribute('#password', 'type') === 'password' && await text(p, '[data-toggle-label]') === 'Lihat', 'Klik lagi → tersembunyi, label "Lihat"');
  ok(/Ingat saya selama 30 hari/.test(await text(p, 'form')) && !(await p.$('#remember-help')) && !/dipakai bergantian/.test(await text(p, 'form')), '"Ingat saya selama 30 hari" tanpa teks bantuan');
  ok(/Khusus karyawan/.test(await text(p, 'main')), 'Kaki: "© Primaderma · Khusus karyawan"');
  let v = await axe(p);
  ok(v.length === 0 && await fit(p), 'axe login (ponsel) & tanpa geser horizontal: ' + (v.join(', ') || '0 pelanggaran'));

  const d = await page(DESKTOP);
  await d.goto(B + '/login');
  const left = await d.locator('[data-auth-hero]').boundingBox(), form = await d.locator('form[data-login-form]').boundingBox();
  ok(await d.isVisible('text=Catat setiap konsultasi, rawat setiap pelanggan.') && left.x === 0 && Math.abs(left.width - 683) <= 2, 'Desktop: panel kiri setengah layar + tagline');
  ok(form.x > left.width && form.width <= 450, 'Desktop: form di panel kanan, lebar terbatas');
  v = await axe(d);
  ok(v.length === 0, 'axe login (desktop): ' + (v.join(', ') || '0 pelanggaran'));

  // ---------------------------------------------------------------- salah kata sandi → sisa percobaan
  let res = await submit(p, 'ayu.ba@primaderma.id', 'salahsekali');
  ok(res.status() === 200 && /Email\/username atau kata sandi salah\. 4 percobaan lagi sebelum akun dikunci 15 menit\./.test(await text(p, '[data-login-error]')), 'Salah 1× → "Email/username atau kata sandi salah. 4 percobaan lagi sebelum akun dikunci 15 menit."');
  ok(await p.inputValue('#email') === 'ayu.ba@primaderma.id' && await p.getAttribute('#password', 'aria-invalid') === 'true', 'Email tetap terisi, isian kata sandi ditandai merah (aria-invalid)');
  ok(await p.evaluate(() => document.activeElement.id) === 'password', 'Fokus langsung di kata sandi');
  await submit(p, null, 'salahlagi');
  ok(await text(p, '[data-sisa]') === '3 percobaan lagi', 'Salah 2× → 3 percobaan lagi');
  v = await axe(p);
  ok(v.length === 0, 'axe salah sandi (ponsel): ' + (v.join(', ') || '0 pelanggaran'));
  await submit(p, 'tidakada@primaderma.id', 'apasaja');
  ok(await text(p, '[data-sisa]') === '4 percobaan lagi', 'Email tak terdaftar diperlakukan sama (tidak membocorkan akun)');
  sql("UPDATE users SET status_aktif = 0 WHERE email='silvy.ba@primaderma.id'");
  await submit(p, 'silvy.ba@primaderma.id', 'Primaderma123');
  ok(/nonaktif/.test(await text(p, '[data-login-error]')) && await p.locator('[data-sisa]').count() === 0, 'Akun nonaktif: pesan sendiri tanpa sisa percobaan');
  sql("UPDATE users SET status_aktif = 1 WHERE email='silvy.ba@primaderma.id'");

  // ---------------------------------------------------------------- dikunci di form: 429 + hitung mundur
  await submit(p, 'ayu.ba@primaderma.id', 'salah3');
  await submit(p, null, 'salah4');
  res = await submit(p, null, 'salah5');
  const wait = +res.headers()['retry-after'];
  ok(res.status() === 429 && wait > 0 && wait <= 900 && await p.locator('[data-error-page]').count() === 0, 'Salah ke-5 → langsung dikunci: 429 + Retry-After ' + wait + ' dtk, tetap di form Masuk');
  ok(/Akun dikunci sementara karena 5 kali salah\. Coba lagi dalam \d+:\d\d/.test(await text(p, '[data-login-kunci]')), 'Pesan gelap "Akun dikunci sementara karena 5 kali salah. Coba lagi dalam mm:ss"');
  ok(await p.isDisabled('[data-login-submit]') && /^Terkunci · coba lagi \d+:\d\d$/.test(await text(p, '[data-login-submit]')), 'Tombol abu "Terkunci · coba lagi mm:ss"');
  ok(await p.inputValue('#email') === 'ayu.ba@primaderma.id', 'Email tetap terisi saat dikunci');
  const t1 = await text(p, '[data-login-submit]');
  await p.waitForTimeout(2100);
  ok(t1 !== await text(p, '[data-login-submit]'), 'Hitung mundur berjalan (' + t1 + ' → ' + await text(p, '[data-login-submit]') + ')');
  v = await axe(p);
  ok(v.length === 0 && await fit(p), 'axe dikunci (ponsel) & tanpa geser horizontal: ' + (v.join(', ') || '0 pelanggaran'));
  const q = await page();
  await q.goto(B + '/login');
  res = await submit(q, 'ayu.ba@primaderma.id', 'Primaderma123');
  ok(res.status() === 429 && await q.locator('[data-login-kunci]').count() === 1, 'Sandi benar pun ditolak selama dikunci (halaman/cookie baru)');

  const ad = await page(DESKTOP);
  await ad.goto(B + '/login'); await submit(ad, 'rina.admin@primaderma.id', 'Primaderma123'); await env.afterLogin(ad);
  const uid = sql("SELECT id FROM users WHERE email='ayu.ba@primaderma.id'");
  const hash = sql("SELECT kata_sandi FROM users WHERE email='ayu.ba@primaderma.id'");
  const reset = await ad.evaluate(u => api('pengguna/reset_password/' + u, {}), uid);
  ok(reset.ok && sql("SELECT COUNT(*) FROM login_attempts WHERE email='ayu.ba@primaderma.id'") === '0', 'Reset kata sandi oleh Admin sekaligus membuka kunci masuk');
  sql(`UPDATE users SET kata_sandi='${hash}', wajib_ganti_sandi=0 WHERE id=${uid}`);

  // hitung mundur habis → tombol Masuk aktif lagi
  sql("DELETE FROM login_attempts");
  sql("INSERT INTO login_attempts (email, ip, dicoba_pada) SELECT 'putri.ba@primaderma.id', '203.0.113.9', DATE_SUB(NOW(), INTERVAL 898 SECOND) FROM users LIMIT 5");
  await q.goto(B + '/login');
  res = await submit(q, 'putri.ba@primaderma.id', 'apasaja');
  await q.waitForFunction(() => !document.querySelector('[data-login-submit]').disabled, null, { timeout: 6000 }).catch(() => {});
  ok(res.status() === 429 && !await q.isDisabled('[data-login-submit]') && await text(q, '[data-login-submit]') === 'Masuk'
    && /Waktu tunggu selesai/.test(await text(q, '[data-login-kunci]')), 'Hitung mundur habis → "Waktu tunggu selesai", tombol Masuk aktif lagi');

  // kunci per jaringan (30 percobaan dari IP yang sama)
  sql('DELETE FROM login_attempts');
  await submit(q, 'putri.ba@primaderma.id', 'salah');
  const ip = sql('SELECT ip FROM login_attempts ORDER BY dicoba_pada DESC LIMIT 1');
  sql(`INSERT INTO login_attempts (email, ip, dicoba_pada) SELECT CONCAT('acak', a.id, '-', b.id, '@contoh.id'), '${ip}', NOW() FROM users a CROSS JOIN users b LIMIT 30`);
  res = await submit(q, 'siti.ba@primaderma.id', 'Primaderma123');
  ok(res.status() === 429 && /Masuk dikunci sementara karena terlalu banyak percobaan dari jaringan ini/.test(await text(q, '[data-login-kunci]')), 'Terlalu banyak dari satu jaringan → "Masuk dikunci sementara … dari jaringan ini"');
  sql('DELETE FROM login_attempts');

  // ---------------------------------------------------------------- Buat kata sandi baru (baru saja masuk dengan sandi sementara)
  sql(`UPDATE users SET wajib_ganti_sandi = 1 WHERE email='${BARU}'`);
  const w = await page();
  await w.goto(B + '/login');
  await submit(w, BARU, 'Primaderma123');
  ok(/akun\/password/.test(w.url()) && await w.isVisible('[data-wajib-ganti]') && await w.locator('#sidebar, nav').count() === 0, 'Wajib ganti → halaman "Buat kata sandi baru" penuh tanpa sidebar');
  ok(/^Berhasil masuk sebagai /.test(await text(w, '[data-wajib-ganti] p')) && await text(w, 'h1') === 'Buat kata sandi baru', 'Pil "Berhasil masuk sebagai …" + judul');
  ok(await w.locator('#pw-old').count() === 0, 'Baru saja masuk dengan sandi sementara → tanpa isian sandi lama');
  const okRules = () => w.$$eval('[data-rule]', ls => ls.filter(l => l.hasAttribute('data-ok')).map(l => l.dataset.rule).join(','));
  await w.fill('#pw-new', 'pendek');
  ok(await okRules() === '', 'Syarat: "pendek" belum memenuhi apa pun');
  await w.fill('#pw-new', 'Kediri#Pagi7');
  ok(await okRules() === 'len,mix', 'Syarat langsung tercentang: minimal 8 & huruf besar/kecil/angka');
  await w.fill('#pw-confirm', 'Kediri#Pagi7');
  ok(await okRules() === 'len,mix,match' && await w.locator('[data-rule]').count() === 3 && await w.locator('[data-rule=diff]').count() === 0, 'Semua syarat yang tampil tercentang; "berbeda dari sementara" tidak tampil (dicek server saat disimpan)');
  v = await axe(w);
  ok(v.length === 0 && await fit(w), 'axe Buat kata sandi baru (ponsel) & tanpa geser horizontal: ' + (v.join(', ') || '0 pelanggaran'));
  await w.fill('#pw-confirm', 'Kediri#Pagi8');
  await w.click('[data-submit]');
  ok(/belum sama/.test(await text(w, '[data-sandi-error]')) && await w.getAttribute('#pw-confirm', 'aria-invalid') === 'true', 'Ulangi tidak sama → pesan + isian ditandai');
  await w.fill('#pw-new', 'Primaderma123'); await w.fill('#pw-confirm', 'Primaderma123');
  await w.click('[data-submit]');
  await w.waitForSelector('[data-error=new]:not(.hidden)');
  ok(/masih sama/.test(await text(w, '[data-sandi-error]')) && /berbeda/.test(await text(w, '[data-error=new]')), 'Sama dengan sandi sementara → ditolak server, pesan di isian');
  await w.fill('#pw-new', 'Kediri#Pagi7'); await w.fill('#pw-confirm', 'Kediri#Pagi7');
  await Promise.all([w.waitForURL(u => !/akun\/password/.test(u)), w.click('[data-submit]')]);
  await env.afterLogin(w);
  ok(sql(`SELECT wajib_ganti_sandi FROM users WHERE email='${BARU}'`) === '0' && await w.isVisible('#toast [data-toast-body]'), 'Simpan & masuk → tanda wajib ganti hilang, lanjut ke aplikasi + toast');

  // ---------------------------------------------------------------- masuk lewat "Ingat saya" → sandi lama tetap diminta
  restore();
  sql(`UPDATE users SET wajib_ganti_sandi = 1 WHERE email='${BARU}'`);
  const r = await page(DESKTOP);
  await r.goto(B + '/login');
  await r.check('input[name=remember]');
  await submit(r, BARU, 'Primaderma123');
  const keep = (await r.context().cookies()).filter(c => c.name === 'pd_remember');
  await r.context().clearCookies(); await r.context().addCookies(keep);
  await r.goto(B + '/akun/password');
  await r.waitForURL(/akun\/password/);
  ok(await r.locator('#pw-old').count() === 1 && await r.isVisible('[data-wajib-ganti]'), 'Masuk lewat "Ingat saya" (bukan sandi sementara) → isian "Kata sandi sementara" tetap ada');
  ok(await r.locator('[data-auth-hero]').count() === 1 && await r.isVisible('text=Catat setiap konsultasi'), 'Desktop: halaman Buat kata sandi baru memakai panel kiri yang sama');
  await r.fill('#pw-new', 'Kediri#Pagi7'); await r.fill('#pw-confirm', 'Kediri#Pagi7');
  await r.click('[data-submit]');
  ok(/sementara/.test(await text(r, '[data-sandi-error]')) && await r.getAttribute('#pw-old', 'aria-invalid') === 'true', 'Sandi lama kosong → diminta mengisi kata sandi sementara');
  await r.fill('#pw-old', 'Primaderma123');
  await r.fill('#pw-new', 'Kediri#Pagi7'); await r.fill('#pw-confirm', 'Kediri#Pagi7');
  ok(await r.$eval('[data-rule=diff]', l => l.hasAttribute('data-ok')), 'Dengan isian sandi lama, "berbeda dari sementara" dicek langsung');
  v = await axe(r);
  ok(v.length === 0, 'axe Buat kata sandi baru (desktop, dengan sandi lama): ' + (v.join(', ') || '0 pelanggaran'));
  await Promise.all([r.waitForURL(/login/), r.click('[data-sandi-keluar]')]);
  ok(/login/.test(r.url()) && await r.locator('#email').count() === 1, '"Bukan akun Anda? Keluar" → kembali ke halaman Masuk');
  restore();

  ok(errors.length === 0, 'Tanpa error JS' + (errors.length ? ': ' + errors.join(' | ') : ''));
  await browser.close();
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  process.exit(failures ? 1 : 0);
})();

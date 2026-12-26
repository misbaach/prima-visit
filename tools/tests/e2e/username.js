// Username (26 Des 2026, migrasi 112): BA keberatan nama depannya dipakai di pesan WhatsApp. Username opsional diisi sendiri
// (Akun → Username) atau Admin; dipakai sebagai {nama_ba} dan untuk masuk selain email, dengan batas percobaan yang sama.
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const AXE = env.axe();
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };
const AYU = 'ayu.ba@primaderma.id';

(async () => {
  const browser = await env.launch();
  const page = async () => (await browser.newContext()).newPage();
  const submit = async (p, login, pass) => {
    await p.fill('#email', login); await p.fill('#password', pass);
    const [res] = await Promise.all([p.waitForResponse(r => /\/login$/.test(r.url()) && r.request().method() === 'POST'), p.click('[data-login-submit]')]);
    await p.waitForLoadState();
    return res;
  };
  const login = async who => { const p = await page(); await p.goto(B + '/login'); await submit(p, who, 'Primaderma123'); await env.afterLogin(p); return p; };
  const save = (p, username) => p.evaluate(u => api('akun/simpan_username', { username: u }), username);
  const stored = email => sql(`SELECT IFNULL(username, '-') FROM users WHERE email = '${email}'`);
  sql('DELETE FROM login_attempts');
  sql('UPDATE users SET username = NULL');

  const ayu = await login(AYU);
  await ayu.goto(B + '/akun/username');
  const isi = (await ayu.textContent('form[action$="simpan_username"]')).replace(/\s+/g, ' ');
  ok(/Kosongkan untuk memakai "Ayu"/.test(isi) && /saya Ayu dari/.test(isi),
    'Akun → Username: belum diisi, pesan WhatsApp memakai nama depan "Ayu"');
  await ayu.waitForTimeout(300); await ayu.evaluate(AXE);
  const v = await ayu.evaluate(async () => (await axe.run(document, { runOnly: ['wcag2a', 'wcag2aa'] })).violations.map(x => x.id));
  ok(v.length === 0, 'axe Akun → Username: ' + (v.join(', ') || '0 pelanggaran'));
  for (const bad of ['ay', 'ayu ni', 'ayu2', 'a'.repeat(21)]) {
    const r = await save(ayu, bad);
    ok(!r.ok && r.errors.username && stored(AYU) === '-', `Username "${bad}" ditolak (${r.errors.username || r.message})`);
  }
  let r = await save(ayu, ' Ayuni ');
  ok(r.ok && stored(AYU) === 'ayuni', 'Username " Ayuni " disimpan huruf kecil tanpa spasi: ' + stored(AYU));
  await ayu.goto(B + '/follow-up/template');
  const vars = JSON.parse(await ayu.getAttribute('[data-fu-sample-vars]', 'data-fu-sample-vars'));
  ok(vars.nama_ba === 'Ayuni', '{nama_ba} di contoh template WA = "Ayuni" (bukan nama depan): ' + vars.nama_ba);

  const siti = await login('siti.ba@primaderma.id');
  r = await save(siti, 'AYUNI');
  ok(!r.ok && r.errors.username === 'Username sudah dipakai akun lain.', 'Username yang sama di akun lain ditolak (tanpa beda huruf besar-kecil)');
  r = await save(ayu, 'ayuni');
  ok(r.ok, 'Menyimpan ulang username sendiri tetap boleh');

  const u = await page();
  await u.goto(B + '/login');
  ok(await u.textContent('label[for=email]') === 'Email atau username' && await u.getAttribute('#email', 'type') === 'text', 'Form masuk: "Email atau username"');
  await submit(u, 'AyUnI', 'Primaderma123'); await env.afterLogin(u);
  ok(/dashboard/.test(u.url()), 'Masuk dengan username (tanpa beda huruf besar-kecil) berhasil');

  sql('DELETE FROM login_attempts');
  const t = await page();
  await t.goto(B + '/login');
  await submit(t, AYU, 'salah1');
  await submit(t, AYU, 'salah2');
  await submit(t, 'ayuni', 'salah3');
  ok((await t.textContent('[data-sisa]')).trim() === '2 percobaan lagi', 'Salah 2× lewat email + 1× lewat username = satu penghitung (2 percobaan lagi)');
  ok(/Email\/username atau kata sandi salah/.test(await t.textContent('[data-login-error]')), 'Pesan salah: "Email/username atau kata sandi salah."');
  sql('DELETE FROM login_attempts');

  r = await ayu.evaluate(() => api('akun/simpan_password', { old: 'Primaderma123', new: 'Ayuni#Pagi7', confirm: 'Ayuni#Pagi7' }));
  ok(!r.ok && /username/.test(r.errors.new || ''), 'Kata sandi baru yang memuat username ditolak (mudah ditebak)');

  const ad = await login('rina.admin@primaderma.id');
  const row = sql(`SELECT u.id, u.nama_lengkap, u.email, r.kode, u.kota_id, u.status_aktif FROM users u JOIN roles r ON r.id = u.role_id
    WHERE u.email = 'siti.ba@primaderma.id'`).split('\t');
  const kota = sql(`SELECT GROUP_CONCAT(kota_id) FROM user_cities WHERE user_id = ${row[0]}`).split(',').filter(Boolean);
  const form = { id: row[0], nama_lengkap: row[1], email: row[2], role: row[3], kota_id: row[4], status_aktif: row[5] };
  kota.forEach((k, i) => { form[`kota_ids[${i}]`] = k; });
  r = await ad.evaluate(f => api('pengguna/simpan', f), Object.assign({ username: 'Sitii' }, form));
  ok(r.ok && stored('siti.ba@primaderma.id') === 'sitii', 'Admin mengisi username di Pengguna & Role: ' + stored('siti.ba@primaderma.id'));
  r = await ad.evaluate(f => api('pengguna/simpan', f), Object.assign({ username: '' }, form));
  ok(r.ok && stored('siti.ba@primaderma.id') === '-', 'Admin mengosongkan username → kembali ke nama depan (NULL)');
  await ad.goto(B + '/pengguna');
  ok(await ad.locator('#u-username').count() === 1, 'Panel Pengguna punya isian Username');

  sql('UPDATE users SET username = NULL');
  await browser.close();
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

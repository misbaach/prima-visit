// Keamanan lanjutan (melengkapi security / injection / output-sanitization): Host header injection, sesi lama setelah sandi diganti,
// IDOR lintas wilayah (TL), mass assignment, unggahan berbahaya, XSS lewat parameter URL, file sensitif, TRACE, CORS, input array.
const env = require('../lib/env');
const http = require('http');
const B = env.BASE + '/index.php';
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };
const LEAK = /Fatal error|Warning:|Notice:|Stack trace|mysqli|SQLSTATE|You have an error in your SQL|\/home\/|C:\\\\|application[\\/]|system[\\/]core/i;

/** Permintaan HTTP mentah (bisa memalsukan Host / metode) */
function raw(method, path, headers) {
  const u = new URL(env.BASE);
  return new Promise(resolve => {
    const req = http.request({ host: u.hostname, port: u.port, method, path, headers: headers || {} }, res => {
      let body = ''; res.on('data', d => { body += d; }); res.on('end', () => resolve({ status: res.statusCode, headers: res.headers, body }));
    });
    req.on('error', e => resolve({ status: 0, headers: {}, body: e.message }));
    req.end();
  });
}

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, pass) {
    const p = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', pass || 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForLoadState('load');
    return p;
  }
  const api = env.api;

  // ---------------------------------------------------------------- Host header injection
  const evil = await raw('GET', '/index.php/login', { Host: 'evil.example' });
  ok(!/evil\.example/.test(evil.body), 'Header Host palsu tidak dipakai untuk tautan / base URL (Host header injection) — status ' + evil.status);
  const evil2 = await raw('GET', '/index.php/login', { Host: env.BASE.replace(/^https?:\/\//, ''), 'X-Forwarded-Host': 'evil.example' });
  ok(!/evil\.example/.test(evil2.body), 'X-Forwarded-Host palsu diabaikan');
  const lokal = await raw('GET', '/index.php/login', { Host: 'localhost:' + new URL(env.BASE).port });
  ok(!/localhost/.test(lokal.body) && /127\.0\.0\.1/.test(lokal.body), 'Mode production: host lokal yang tidak terdaftar (localhost) tidak dipakai — hanya daftar hosts (N4)');

  // ---------------------------------------------------------------- sesi lama berakhir setelah sandi diganti
  const NEWPASS = 'Kebun-Mawar-2026!';
  const a1 = await login('siti.ba@primaderma.id'), a2 = await login('siti.ba@primaderma.id');
  await a2.goto(B + '/dashboard');
  ok(/dashboard/.test(a2.url()), 'Data uji: akun yang sama masuk di dua perangkat');
  let x = await api(a1, 'akun/simpan_password', { old: 'Primaderma123', new: NEWPASS, confirm: NEWPASS });
  await a2.goto(B + '/dashboard');
  ok(x.ok && /\/login/.test(a2.url()), 'Sandi diganti di satu perangkat → sesi di perangkat lain otomatis keluar');
  await a1.goto(B + '/dashboard');
  ok(/dashboard/.test(a1.url()), 'Perangkat yang mengganti sandi tetap masuk');
  const rina = await login('rina.admin@primaderma.id');
  const ayu2 = await login('ayu.ba@primaderma.id');
  await api(rina, 'pengguna/reset_password/' + sql("SELECT id FROM users WHERE email = 'ayu.ba@primaderma.id'"), {});
  await ayu2.goto(B + '/dashboard');
  ok(/\/login/.test(ayu2.url()), 'Admin mereset sandi → sesi pengguna itu keluar');

  // "Ingat saya": sesi hilang (cookie sesi dihapus) → masuk lagi lewat token, versi sesi ikut ditulis (tidak ditolak fail-closed)
  const rem = await (await browser.newContext()).newPage();
  await rem.goto(B + '/login'); await rem.fill('#email', 'aurora.ba@primaderma.id'); await rem.fill('#password', 'Primaderma123');
  if (await rem.locator('input[name=remember]').count()) await rem.check('input[name=remember]');
  await rem.click('button[type=submit]'); await rem.waitForLoadState('load');
  await rem.context().clearCookies({ name: 'ci_session' });
  await rem.goto(B + '/dashboard'); await rem.goto(B + '/logbook');
  ok(/\/logbook/.test(rem.url()), '"Ingat saya" setelah sesi hilang: tetap masuk & bisa berpindah halaman (versi sesi ditulis saat token dipakai)');

  // ---------------------------------------------------------------- kata sandi hanya ditulis Password_model::set (N2)
  const INIT = 'Awal-Kuat-2026';
  const kota1 = sql('SELECT id FROM cities ORDER BY id LIMIT 1');
  x = await api(rina, 'pengguna/simpan', { nama_lengkap: 'Uji Sandi Pengguna', email: 'uji.sandi1@primaderma.id', role: 'manager_retail', kota_id: kota1, password: INIT, status_aktif: 1 });
  const y = await api(rina, 'master/simpan/ba', { nama_lengkap: 'Uji Sandi BA', email: 'uji.sandi2@primaderma.id', 'kota_ids[0]': kota1, no_hp: '0812-5555-0101', password: INIT, status_aktif: 1 });
  const flags = sql("SELECT GROUP_CONCAT(CONCAT(wajib_ganti_sandi, LEFT(kata_sandi, 4)) ORDER BY email) FROM users WHERE email IN ('uji.sandi1@primaderma.id', 'uji.sandi2@primaderma.id')");
  ok(x.ok && y.ok && flags === '1$2y$,1$2y$', 'Akun baru (Pengguna & Data Master BA): kata sandi awal di-hash & wajib diganti — ' + flags);
  const n1 = await login('uji.sandi2@primaderma.id', INIT);
  ok(/akun\/password/.test(n1.url()), 'Akun BA baru bisa masuk dengan kata sandi awal → diarahkan ke Ganti Password');
  const baId = sql("SELECT id FROM users WHERE email = 'uji.sandi2@primaderma.id'"), hashBefore = sql(`SELECT kata_sandi FROM users WHERE id = ${baId}`);
  await api(rina, 'master/simpan/ba', { id: baId, nama_lengkap: 'Uji Sandi BA', email: 'uji.sandi2@primaderma.id', 'kota_ids[0]': kota1, no_hp: '0812-5555-0101', password: 'Diganti-Lewat-Edit1', status_aktif: 1 });
  ok(sql(`SELECT kata_sandi FROM users WHERE id = ${baId}`) === hashBefore, 'Ubah data BA dengan field password tambahan tidak mengganti kata sandi');

  // ---------------------------------------------------------------- TL: data kota lain (IDOR)
  const bayu = await login('bayu.tl@primaderma.id');   // Kediri
  const farLetter = sql("SELECT r.id FROM stock_requests r JOIN stores s ON s.id = r.store_id WHERE s.kota_id NOT IN (SELECT kota_id FROM user_cities WHERE user_id = 2) ORDER BY r.id LIMIT 1");
  const farStore = sql("SELECT id FROM stores WHERE kota_id NOT IN (SELECT kota_id FROM user_cities WHERE user_id = 2) ORDER BY id LIMIT 1");
  const farBa = sql("SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.kode = 'ba' AND u.kota_id NOT IN (SELECT kota_id FROM user_cities WHERE user_id = 2) ORDER BY u.id LIMIT 1");
  const farVisit = sql("SELECT IFNULL((SELECT v.id FROM tl_visits v WHERE v.tl_id <> 2 ORDER BY v.id LIMIT 1), 0)");
  const st = async u => (await bayu.request.get(B + u, { maxRedirects: 0 })).status();
  ok([await st('/permohonan/lihat/' + farLetter), await st('/permohonan/lampiran/' + farLetter + '/kondisi')].every(s => s === 404), 'TL tidak bisa membuka surat / lampiran kota lain (404)');
  ok(await st('/performa/ba/' + farBa) === 404, 'TL tidak bisa membuka performa BA kota lain (404)');
  ok(+farVisit === 0 || [403, 404].includes(await st('/kunjungan-tl/lihat/' + farVisit)), 'TL tidak bisa membuka kunjungan TL lain (403/404)');
  await bayu.goto(B + '/stok?toko=' + farStore);
  ok(!(await bayu.textContent('main')).includes(sql(`SELECT nama_toko FROM stores WHERE id = ${farStore}`)), 'Stok Toko: toko kota lain lewat ?toko= tidak ditampilkan');
  x = await api(bayu, 'target/simpan', { periode: sql("SELECT DATE_FORMAT(CURDATE(), '%Y-%m')"), [`rows[${farBa}][konsumen]`]: 5 });
  ok(!x.ok && sql(`SELECT COUNT(*) FROM kpi_targets WHERE ba_id = ${farBa} AND konsumen = 5`) === '0', 'TL tidak bisa mengisi target BA kota lain');

  // ---------------------------------------------------------------- BA: mass assignment & unggahan
  const ayu = await login('putri.ba@primaderma.id');
  const before = sql("SELECT role_id FROM users WHERE email = 'putri.ba@primaderma.id'");
  x = await api(ayu, 'akun/simpan_pin', { pin: '1234', pin2: '1234', password: 'Primaderma123', role_id: 1, status_aktif: 1, email: 'hack@x.id' });
  ok(sql("SELECT CONCAT(role_id, '|', email) FROM users WHERE id = (SELECT id FROM (SELECT id FROM users WHERE email IN ('putri.ba@primaderma.id', 'hack@x.id')) t LIMIT 1)") === before + '|putri.ba@primaderma.id', 'Field tambahan (role_id, email) di form akun diabaikan (mass assignment)');
  const svg = await ayu.evaluate(async () => {
    const fd = new FormData();
    fd.append('ttd', new File(['<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(1)</script></svg>'], 'ttd.png', { type: 'image/png' }));
    fd.append(document.querySelector('meta[name="csrf-name"]').content, document.querySelector('meta[name="csrf-hash"]').content);
    const r = await fetch(document.querySelector('meta[name="base-url"]').content + '/akun/simpan_ttd', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
    return { status: r.status, text: await r.text() };
  });
  ok(svg.status >= 400 || /tidak|harus|gagal|valid/i.test(svg.text), 'Unggah SVG berisi skrip sebagai tanda tangan ditolak');

  // ---------------------------------------------------------------- XSS lewat parameter URL (tercermin)
  const PAY = '"><svg/onload=alert(77)>';
  const dialogs = [];
  ayu.on('dialog', d => { dialogs.push(d.message()); d.dismiss(); });
  for (const u of ['/logbook?q=', '/customer?q=', '/permohonan?q=', '/stok?q=', '/toko-hari-ini?kembali=']) {
    await ayu.goto(B + u + encodeURIComponent(PAY));
  }
  ok(dialogs.length === 0 && !(await ayu.content()).includes('<svg/onload=alert(77)>'), 'Parameter URL berisi skrip tidak dieksekusi / di-escape (XSS tercermin)');

  // ---------------------------------------------------------------- file sensitif, TRACE, CORS, input array
  const files = ['/.env', '/.git/HEAD', '/application/config/database.local.php', '/application/config/email.local.php', '/application/cache/skin-photo.key',
    '/composer.json', '/package.json', '/README.md', '/tools/tests/run.sh', '/docs/FITUR.md', '/uploads/', '/uploads/signatures/', '/application/logs/', '/system/core/CodeIgniter.php', '/index.php/migrate', '/index.php/cron/harian'];
  const leaks = [];
  for (const f of files) {
    const r = await raw('GET', f, {});
    if (r.status === 200 && /smtp_pass|'password'\s*=>|<\?php|"dependencies"|ref: refs|Index of|\$config|define\(/.test(r.body)) leaks.push(f + ' ' + r.status);
  }
  ok(leaks.length === 0, `${files.length} file / folder sensitif tidak bisa dibaca dari web` + (leaks.length ? ' — ' + leaks.join(', ') : ''));
  const tr = await raw('TRACE', '/index.php/login', { 'X-Rahasia': 'abc' });
  ok(!(tr.status === 200 && /X-Rahasia/i.test(tr.body)), 'Metode TRACE tidak memantulkan header (status ' + tr.status + ')');
  const cors = await raw('GET', '/index.php/login', { Origin: 'https://evil.example' });
  ok(!cors.headers['access-control-allow-origin'], 'Tanpa header CORS untuk origin asing');
  const probes = [['permohonan/terima/abc', { 'items': ['x'], catatan: ['y'] }], ['master/simpan/produk', { id: ['1'], kode_barang: ['A'], nama_produk: { a: 1 } }],
    ['target/simpan', { periode: ['2026-11'], rows: 'x' }], ['pengguna/simpan', { email: ['a@b.c'], role_id: ['1'] }]];
  const leaky = [];
  for (const [u, d] of probes) { const j = await api(rina, u, d); if (LEAK.test(JSON.stringify(j))) leaky.push(u); }
  ok(leaky.length === 0, 'Input berbentuk array / ID bukan angka tidak membocorkan error PHP' + (leaky.length ? ' — ' + leaky.join(', ') : ''));

  // ---------------------------------------------------------------- Admin lewat permission, bukan role (Langkah 2, F2)
  const shipId = sql("SELECT IFNULL((SELECT id FROM stock_requests WHERE status = 'Disetujui' AND cara_kirim = 'Ekspedisi' AND diterima_pada IS NULL ORDER BY id LIMIT 1), 0)");
  const jualId = sql("SELECT IFNULL((SELECT id FROM stock_requests WHERE status = 'Disetujui' AND jalur = 'jual' AND diterima_pada IS NULL ORDER BY id LIMIT 1), 0)");
  const rinaId = sql("SELECT id FROM users WHERE email = 'rina.admin@primaderma.id'");
  const revoke = code => sql(`INSERT INTO user_permissions (user_id, permission_id, boleh_akses) SELECT ${rinaId}, id, 0 FROM permissions WHERE kode_fitur = '${code}'`);
  ok(+shipId > 0 && +jualId > 0, 'Data uji: surat ekspedisi & surat Produk Jual yang belum diterima tersedia');
  ok(sql("SELECT COUNT(*) FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id WHERE r.kode = 'admin' AND p.kode_fitur = 'permohonan.receive_any'") === '1',
    'Admin memegang permohonan.receive_any secara bawaan (keputusan D2)');
  const adm = rina;
  x = await api(adm, 'permohonan/resi/' + shipId, { ekspedisi: 'JNE', no_resi: 'BAWAAN-123' });
  ok(x.ok && sql(`SELECT no_resi FROM stock_requests WHERE id = ${shipId}`) === 'BAWAAN-123', 'Admin dengan permission bawaan tetap bisa mengubah resi');
  revoke('permohonan.approve_mr');
  x = await api(adm, 'permohonan/resi/' + shipId, { ekspedisi: 'JNE', no_resi: 'CABUT-123' });
  ok(!x.ok && sql(`SELECT IFNULL(no_resi, '-') FROM stock_requests WHERE id = ${shipId}`) !== 'CABUT-123', 'Admin yang permohonan.approve_mr-nya dicabut tidak bisa mengubah resi (permission berlaku, bukan role)');
  revoke('permohonan.receive_any');
  const itemId = sql(`SELECT id FROM stock_request_items WHERE request_id = ${jualId} ORDER BY id LIMIT 1`);
  x = await api(adm, 'permohonan/terima/' + jualId, { [`items[${itemId}][kondisi]`]: 'Sesuai' });
  ok(!x.ok && sql(`SELECT IFNULL(diterima_pada, '-') FROM stock_requests WHERE id = ${jualId}`) === '-', 'Admin yang permohonan.receive_any-nya dicabut tidak bisa mencatat penerimaan surat BA lain');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

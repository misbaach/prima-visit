// Uji serangan injeksi: SQL injection (parameter URL, form login, segmen URL), XSS tersimpan di form teks,
// path traversal file tanda tangan, dan open redirect setelah login. Semua payload dikirim ke server uji.
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

const SQLI = ["' OR '1'='1", '1 OR 1=1', "1' AND SLEEP(3)-- -", "1); DROP TABLE users;-- -", '" UNION SELECT kata_sandi FROM users-- -', '%27%20OR%201%3D1'];
const LEAK = /Database Error|SQL syntax|mysqli|You have an error|Unknown column|\$2y\$1|Fatal error|Severity:/i;
const GET_PARAMS = {
  'dashboard': ['periode'],
  'jadwal': ['minggu', 'kota'],
  'logbook': ['q', 'dari', 'sampai', 'toko', 'ba'],
  'logbook/cari_customer': ['hp'],
  'riwayat/kunjungan': ['dari', 'sampai', 'toko', 'ba', 'status'],
  'kunjungan-tl/pantau': ['dari', 'sampai', 'tl', 'toko', 'status'],
  'permohonan': ['status', 'q'],
  'stok': ['toko', 'jenis', 'status', 'q'],
  'performa': ['periode', 'kota'],
  'target': ['periode', 'tab', 'kota'],
  'laporan/penjualan': ['periode', 'kota', 'toko'],
  'permission': ['user', 'tab', 'role'],
};
// Penanda XSS: bila ter-render sebagai HTML, muncul elemen [data-pwn] di halaman
const XSS = 'Uji<img src=x data-pwn onerror=alert(1)>"\'><svg data-pwn onload=alert(2)>';

(async () => {
  const browser = await env.launch();
  const errors = [], dialogs = [];
  async function login(email, password) {
    const p = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    p.on('dialog', d => { dialogs.push(p.url() + ' ' + d.message()); d.dismiss(); });
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', password || 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForURL(/dashboard/);
    return p;
  }
  const api = (p, url, data) => p.evaluate(([u, d]) => api(u, d), [url, data || {}]);
  const users = () => sql('SELECT COUNT(*) FROM users');
  const before = { users: users(), tables: sql("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()") };

  // ---------------------------------------------------------------- SQL injection: form login
  const guest = await (await browser.newContext()).newPage();
  for (const email of ["' OR 1=1-- -", 'admin@primaderma.id\' OR \'1\'=\'1', '" OR ""="']) {
    await guest.goto(B + '/login'); await guest.fill('#email', email); await guest.fill('#password', "' OR '1'='1");
    await guest.click('button[type=submit]'); await guest.waitForTimeout(400);
    const html = await guest.content();
    ok(/\/login/.test(guest.url()) && !LEAK.test(html), `Login SQLi ditolak tanpa bocoran error: ${email}`);
  }
  sql('DELETE FROM login_attempts');

  // ---------------------------------------------------------------- SQL injection: semua parameter URL
  const admin = await login('rina.admin@primaderma.id');
  let bad = [], slow = [];
  for (const [path, params] of Object.entries(GET_PARAMS)) {
    const t = Date.now(); await admin.request.get(`${B}/${path}`, { maxRedirects: 0 }); const base = Date.now() - t;   // waktu normal halaman ini
    for (const param of params) for (const payload of SQLI) {
      const t0 = Date.now();
      const r = await admin.request.get(`${B}/${path}?${param}=${encodeURIComponent(payload)}`, { maxRedirects: 0 });
      const ms = Date.now() - t0, body = await r.text();
      if (r.status() >= 500 || LEAK.test(body)) bad.push(`${path}?${param} [${payload}] → ${r.status()}`);
      if (ms - base > 2500) slow.push(`${path}?${param} ${ms}ms (normal ${base}ms)`);
    }
  }
  const total = Object.values(GET_PARAMS).flat().length * SQLI.length;
  ok(bad.length === 0, `${total} permintaan SQLi di parameter URL: tanpa error 500 / bocoran database` + (bad.length ? ' — ' + bad.slice(0, 5).join('; ') : ''));
  ok(slow.length === 0, 'SLEEP(3) tidak pernah dieksekusi (tidak ada respons > 2,5 detik lebih lambat dari normal)' + (slow.length ? ' — ' + slow.join('; ') : ''));

  // ---------------------------------------------------------------- SQL injection: segmen URL & endpoint JSON
  const seg = {};
  for (const u of ['permohonan/lihat/1%20OR%201=1', "performa/ba/10'", 'wilayah/kabupaten/35%27%20OR%20%271%27=%271', "wilayah/kecamatan/35.71'--", 'master/kota?id=1%20OR%201=1']) {
    const r = await admin.request.get(B + '/' + u, { maxRedirects: 0 });
    seg[u] = r.status() + (LEAK.test(await r.text()) ? ' BOCOR' : '');
  }
  ok(Object.values(seg).every(s => /^(200|400|404|403|303|307)$/.test(s)), 'Segmen URL berisi SQL ditolak (400 = karakter URL terlarang) / tanpa bocoran — ' + JSON.stringify(seg));
  const kab = await admin.request.get(B + "/wilayah/kabupaten/35' OR '1'='1");
  ok(!(await kab.text()).includes('"35.71"') || (await kab.text()).length < 50, 'Wilayah: payload OR 1=1 tidak mengembalikan semua data');
  let x = await api(admin, "master/hapus/toko/1 OR 1=1");
  ok(!x.ok && sql('SELECT COUNT(*) FROM stores') !== '0', 'POST hapus dengan ID "1 OR 1=1" tidak menghapus apa pun — ' + x.message);
  ok(users() === before.users && sql("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()") === before.tables, 'Tabel & data utuh setelah semua payload (DROP TABLE tidak tereksekusi)');

  // ---------------------------------------------------------------- XSS tersimpan: semua form teks utama
  x = await api(admin, 'master/simpan/kota', { nama_kota: XSS, kode_kota: 'XSS', provinsi_kode: '35' });
  const kota = sql("SELECT id FROM cities WHERE kode_kota='XSS'");
  ok(x.ok && sql(`SELECT nama_kota FROM cities WHERE id=${kota}`) === XSS, 'Nama kota berisi tag tersimpan apa adanya (tidak dirusak, di-escape saat tampil)');
  await api(admin, 'master/simpan/retailer', { nama_retailer: XSS, status_aktif: '1' });
  const retailer = sql("SELECT id FROM retailers ORDER BY id DESC LIMIT 1");
  await api(admin, 'master/simpan/toko', { nama_toko: XSS, kode: 'XSS', retailer_id: retailer, kota_id: 1, alamat: XSS, status_aktif: '1' });
  await api(admin, 'pengguna/simpan', { nama_lengkap: XSS, email: 'xss.ba@primaderma.id', role: 'ba', kota_id: 1, password: 'AwalSandi123', status_aktif: 1 });
  const d = new Date(Date.now() + 20 * 864e5); while ([0, 6].includes(d.getDay())) d.setDate(d.getDate() + 1);
  await api(admin, 'jadwal/libur_tambah', { tanggal: d.toISOString().slice(0, 10), keterangan: XSS.slice(0, 140), kota_id: 1 });
  const tl = await login('bayu.tl@primaderma.id');
  await api(tl, 'kunjungan-tl/check_in', { store_id: sql('SELECT id FROM stores WHERE kota_id=1 AND status_aktif=1 ORDER BY id LIMIT 1') });
  x = await api(tl, 'kunjungan-tl/check_out', { catatan: XSS });
  ok(x.ok, 'Catatan kunjungan TL berisi tag diterima sebagai teks');
  const ba = await login('ayu.ba@primaderma.id');
  x = await api(ba, 'permohonan/simpan', { store_id: sql('SELECT id FROM stores WHERE kota_id=1 AND status_aktif=1 ORDER BY id LIMIT 1'), keperluan: XSS, 'items[0][produk_id]': 23, 'items[0][jumlah]': 1 });
  const req = sql('SELECT MAX(id) FROM stock_requests');
  ok(x.ok, 'Keperluan surat berisi tag diterima sebagai teks');

  const pages = [[admin, 'master/kota'], [admin, 'master/retailer'], [admin, 'master/toko'], [admin, 'pengguna'], [admin, 'jadwal?kota=1'], [admin, 'dashboard'],
    [admin, 'kunjungan-tl/pantau'], [admin, 'permohonan'], [admin, 'permohonan/lihat/' + req], [ba, 'permohonan/lihat/' + req], [tl, 'kunjungan-tl'], [tl, 'jadwal'], [tl, 'dashboard']];
  const rendered = [], shown = [];
  for (const [p, u] of pages) {
    await p.goto(B + '/' + u); await p.waitForTimeout(150);
    if (await p.locator('[data-pwn]').count()) rendered.push(u);
    if ((await p.content()).includes('&lt;img src=x data-pwn')) shown.push(u);
  }
  ok(rendered.length === 0, `XSS tersimpan tidak ter-render sebagai HTML di ${pages.length} halaman` + (rendered.length ? ' — ' + rendered.join(', ') : ''));
  ok(shown.length >= 8, `Payload tampil sebagai teks biasa (ter-escape) di ${shown.length} halaman: ${shown.join(', ')}`);
  ok(dialogs.length === 0, 'Tidak ada skrip injeksi yang berjalan (alert tidak muncul)' + (dialogs.length ? ' — ' + dialogs.join('; ') : ''));
  const xl = await admin.request.get(B + '/kunjungan-tl/export');
  ok(xl.status() === 200, 'Ekspor Excel dengan data berisi tag tetap berhasil');

  // ---------------------------------------------------------------- path traversal & open redirect
  const trav = {};
  for (const f of ['..%2f..%2fapplication%2fconfig%2fdatabase.php', '..%5c..%5cindex.php', 'signatures%2f..%2f..%2f.htaccess', '%2e%2e%2f%2e%2e%2fREADME.md']) {
    const r = await admin.request.get(B + '/tanda-tangan/' + f);
    trav[f] = r.status() + (/<\?php|'hostname'|\$db\[/.test(await r.text()) ? ' BOCOR' : '');
  }
  ok(Object.values(trav).every(s => /^(400|403|404)$/.test(s)), 'Path traversal pada /tanda-tangan/ ditolak — ' + JSON.stringify(trav));
  for (const target of ['/%2F%2Fevil.example/x', '/%5C%5Cevil.example', '/https:%2F%2Fevil.example']) {
    const g = await (await browser.newContext()).newPage();
    await g.goto(B + target); await g.goto(B + '/login');
    await g.fill('#email', 'rina.admin@primaderma.id'); await g.fill('#password', 'Primaderma123');
    await g.click('button[type=submit]'); await g.waitForLoadState('load'); await g.waitForTimeout(300);
    ok(new URL(g.url()).host === new URL(env.BASE).host, `Open redirect ${target} → tetap di aplikasi (${new URL(g.url()).pathname})`);
  }

  console.log('\nJS errors: ' + (errors.length ? errors.join('\n') : 'none'));
  ok(errors.length === 0, 'Tidak ada error JavaScript');
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

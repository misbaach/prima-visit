// Batas wilayah fail-closed (Langkah 1, F1; D1: MR memegang semua kota lewat permission wilayah.nasional).
// - akun tanpa wilayah.nasional & tanpa kota → tidak melihat data berwilayah apa pun (bukan "semua kota")
// - MR berkota yang wilayah.nasional-nya dicabut → hanya kotanya
// - MR dengan wilayah.nasional (sinta, tanpa kota) → tetap semua kota
// Data Customer memang nasional untuk semua peran (keputusan pengguna), jadi tidak diuji di sini.
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email) {
    const p = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForLoadState('load');
    return p;
  }
  // Akun uji: salin kata sandi demo sinta; cabut wilayah.nasional lewat pengecualian per akun (bila permission-nya sudah ada)
  const mk = (email, kota) => {
    sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
      SELECT 'UJI ${email}', '${email}', kata_sandi, role_id, ${kota}, 1, 0, NOW() FROM users WHERE email = 'sinta.mr@primaderma.id'`);
    sql(`INSERT INTO user_permissions (user_id, permission_id, boleh_akses) SELECT u.id, p.id, 0 FROM users u, permissions p
      WHERE u.email = '${email}' AND p.kode_fitur = 'wilayah.nasional'`);
    env.grant(email, ['master.toko']);   // Data Master Toko dicabut dari MR (migrasi 111); dibuka per akun untuk menguji cakupan
  };
  mk('mr.tanpakota@primaderma.id', 'NULL');
  mk('mr.kediri@primaderma.id', 1);
  const rows = async (p, url, sel) => { await p.goto(B + url); return p.locator(sel).count(); };
  const anyLetter = sql("SELECT r.id FROM stock_requests r JOIN stores s ON s.id = r.store_id WHERE s.kota_id = 3 ORDER BY r.id LIMIT 1");   // Bandung

  // ---------------------------------------------------------------- tanpa wilayah.nasional & tanpa kota → kosong
  const none = await login('mr.tanpakota@primaderma.id');
  ok(/dashboard/.test(none.url()), 'Data uji: MR tanpa kota (wilayah.nasional dicabut) bisa masuk');
  const n = {
    surat: await rows(none, '/permohonan', '[data-request-table] tr[data-row]'),
    logbook: await rows(none, '/logbook', '[data-lb-row]'),
    toko: await rows(none, '/master/toko', '#crud-table tr[data-row]'),
  };
  ok(n.surat === 0 && n.logbook === 0 && n.toko === 0, 'Tanpa wilayah.nasional & tanpa kota: surat, LogBook, toko kosong (bukan semua kota) — ' + JSON.stringify(n));
  ok((await none.request.get(B + '/permohonan/lihat/' + anyLetter)).status() === 404, 'Tanpa wilayah.nasional & tanpa kota: detail surat kota mana pun 404');

  // ---------------------------------------------------------------- MR berkota tanpa wilayah.nasional → hanya kotanya
  const kdr = await login('mr.kediri@primaderma.id');
  await kdr.goto(B + '/master/toko');
  const kotaToko = await kdr.$$eval('#crud-table tr[data-row]', rs => [...new Set(rs.map(r => r.dataset.fKota))]);
  ok(kotaToko.length === 1 && kotaToko[0] === 'Kediri', 'MR berkota tanpa wilayah.nasional: hanya toko kotanya — ' + kotaToko.join(','));
  ok((await kdr.request.get(B + '/permohonan/lihat/' + anyLetter)).status() === 404, 'MR Kediri tanpa wilayah.nasional tidak membuka surat Bandung (404)');

  // ---------------------------------------------------------------- MR dengan wilayah.nasional → semua kota
  env.grant('sinta.mr@primaderma.id', ['master.toko']);
  const sinta = await login('sinta.mr@primaderma.id');
  await sinta.goto(B + '/master/toko');
  const semua = await sinta.$$eval('#crud-table tr[data-row]', rs => [...new Set(rs.map(r => r.dataset.fKota))]);
  ok(semua.length === +sql('SELECT COUNT(DISTINCT kota_id) FROM stores'), 'MR dengan wilayah.nasional (tanpa kota): toko semua kota — ' + semua.join(','));
  ok((await sinta.request.get(B + '/permohonan/lihat/' + anyLetter)).status() === 200, 'MR dengan wilayah.nasional membuka surat kota mana pun');
  ok(sql("SELECT COUNT(*) FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id WHERE p.kode_fitur = 'wilayah.nasional' AND r.kode IN ('admin', 'manager_retail')") === '2',
    'Permission wilayah.nasional dimiliki role Admin & Manager Retail');

  // ---------------------------------------------------------------- "Kepada:" surat mengikuti batas wilayah yang sama (Langkah 2, commit C)
  const kdrLetter = sql("SELECT r.id FROM stock_requests r JOIN stores s ON s.id = r.store_id WHERE s.kota_id = 1 ORDER BY r.id LIMIT 1");
  const bdgKepada = (await sinta.request.get(B + '/permohonan/lihat/' + anyLetter).then(r => r.text())).match(/Kepada Yth\.(.*?)di tempat/s)[1];
  const kdrKepada = (await sinta.request.get(B + '/permohonan/lihat/' + kdrLetter).then(r => r.text())).match(/Kepada Yth\.(.*?)di tempat/s)[1];
  ok(/SINTA|Sinta/.test(bdgKepada) && !/tanpakota/i.test(bdgKepada) && !/mr\.kediri/i.test(bdgKepada),
    'Kepada (surat Bandung): MR nasional tercantum; MR tanpa wilayah.nasional (tanpa kota / berkota Kediri) tidak');
  ok(/mr\.kediri/i.test(kdrKepada) && !/tanpakota/i.test(kdrKepada), 'Kepada (surat Kediri): MR berkota Kediri tercantum; MR tanpa kota & tanpa wilayah.nasional tidak');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

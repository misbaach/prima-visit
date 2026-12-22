// Fondasi Primaderma Center / PDC (migrasi 068, docs/RANCANGAN-PDC.md): satu toko PDC + peran BA/Supervisor/Admin PDC, unit
// terpisah dari lapangan — akun PDC tidak melihat data lapangan (wilayah kosong), peran lapangan (BA, TL, MR) dan halaman
// lapangan Admin tidak memuat toko PDC, toko PDC tidak bisa diubah lewat Data Master/Penugasan BA, sinkron pabrik tidak
// mengubah akun PDC.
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
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await env.afterLogin(p);
    return p;
  }
  const api = env.api;
  const html = async (p, url) => { await p.goto(B + url); return p.content(); };
  const NAME = 'PRIMADERMA CENTER UJI';
  const KOTA = sql("SELECT kota_id FROM user_cities WHERE user_id = (SELECT id FROM users WHERE email = 'bayu.tl@primaderma.id') ORDER BY kota_id LIMIT 1");
  const RETAILER = sql('SELECT id FROM retailers ORDER BY id LIMIT 1');

  // ---------------------------------------------------------------- migrasi
  ok(sql("SELECT GROUP_CONCAT(kode ORDER BY id) FROM roles WHERE kode LIKE '%\\_pdc'") === 'ba_pdc,supervisor_pdc,admin_pdc',
    'Migrasi 068: peran BA PDC, Supervisor PDC, Admin PDC');
  ok(sql("SELECT GROUP_CONCAT(r.kode) FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id WHERE p.kode_fitur = 'pdc.toko'") === 'admin',
    'Izin pdc.toko (kelola toko PDC) hanya untuk Admin');
  ok(sql("SELECT COUNT(*) FROM stores WHERE unit <> 'lapangan'") === '0', 'Toko lama semuanya unit lapangan');

  // ---------------------------------------------------------------- Admin membuat toko PDC
  const rina = await login('rina.admin@primaderma.id');
  ok((await html(rina, '/pdc')).includes('Belum ada toko Primaderma Center'), 'Admin: halaman Primaderma Center, toko belum ada');
  ok(await rina.locator('nav a[href$="/pdc"]').count() > 0, 'Admin: menu Primaderma Center tampil');
  let r = await api(rina, 'pdc/simpan_toko', { nama_toko: '', kode: 'PDC', kota_id: KOTA, retailer_id: RETAILER });
  ok(!r.ok && r.errors && r.errors.nama_toko, 'Nama toko wajib diisi');
  r = await api(rina, 'pdc/simpan_toko', { nama_toko: 'Primaderma  center uji', kode: 'PDC', kota_id: KOTA, retailer_id: RETAILER, alamat: 'Jl. Uji 1' });
  ok(r.ok && /dibuat/.test(r.message), 'Admin membuat toko PDC — ' + r.message);
  const PDC = sql("SELECT id FROM stores WHERE unit = 'pdc'");
  ok(sql(`SELECT CONCAT_WS('|', nama_toko, kode, status_aktif) FROM stores WHERE id = ${PDC}`) === NAME + '|PDC|1', 'Toko PDC: nama HURUF BESAR, unit pdc, langsung aktif');
  r = await api(rina, 'pdc/simpan_toko', { nama_toko: NAME, kode: 'PDC', kota_id: KOTA, retailer_id: RETAILER, alamat: 'Jl. Uji 2' });
  ok(r.ok && sql("SELECT COUNT(*) FROM stores WHERE unit = 'pdc'") === '1' && sql(`SELECT alamat FROM stores WHERE id = ${PDC}`) === 'Jl. Uji 2',
    'Simpan kedua mengubah toko yang sama (hanya satu toko PDC)');

  // ---------------------------------------------------------------- akun PDC
  const mk = (email, role) => sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
    SELECT 'UJI ${role}', '${email}', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), ${KOTA}, 1, 0, NOW() FROM users WHERE email = 'rina.admin@primaderma.id'`);
  mk('ba.pdc@primaderma.id', 'ba_pdc'); mk('spv.pdc@primaderma.id', 'supervisor_pdc'); mk('admin.pdc@primaderma.id', 'admin_pdc');
  ok((await html(rina, '/pdc/pengaturan/toko')).includes('UJI ba_pdc') && await rina.locator('[data-pdc-member]').count() === 3,
    'Admin: Pengaturan → Toko & Tim menampilkan 3 akun PDC');
  ok((await html(rina, '/permission')).includes('Supervisor PDC'), 'Halaman Permission memuat peran PDC');

  // Data Customer bukan fitur lapangan: buku customer bersama untuk semua peran (migrasi 071); /pdc = beranda unit PDC (Work_unit)
  const FIELD = ['/logbook/tambah', '/logbook', '/stok', '/permohonan', '/laporan/penjualan', '/master/toko', '/penugasan-ba',
    '/kunjungan-tl', '/kunjungan-tl/pantau', '/jadwal-pabrik', '/performa', '/target'];
  for (const [email, label] of [['ba.pdc@primaderma.id', 'BA PDC'], ['spv.pdc@primaderma.id', 'Supervisor PDC'], ['admin.pdc@primaderma.id', 'Admin PDC']]) {
    const p = await login(email);
    ok(/\/pdc$/.test(p.url()) && (await p.locator('[data-pdc-home-store]').innerText()).toUpperCase() === NAME && await p.locator('[data-pdc-home]').count() === 1
      && await p.locator('[data-pdc-store-form]').count() === 0, label + ': beranda /pdc = ringkasan PDC (nama toko di atas judul), tanpa form toko, tanpa memilih toko hari ini');
    const nav = await p.$$eval('nav a[href]', as => as.map(a => new URL(a.href).pathname));
    const leaked = FIELD.filter(u => nav.some(n => n.endsWith(u)));
    ok(leaked.length === 0, label + ': menu tanpa fitur lapangan' + (leaked.length ? ' — ' + leaked.join(', ') : ''));
    const open = [];
    for (const u of FIELD) if (![403, 404].includes((await p.request.get(B + u)).status())) open.push(u);
    ok(open.length === 0, label + ': halaman lapangan ditolak (403/404)' + (open.length ? ' — terbuka: ' + open.join(', ') : ''));
    r = await api(p, 'pdc/simpan_toko', { nama_toko: 'X', kode: 'X', kota_id: KOTA, retailer_id: RETAILER });
    ok(!r.ok && sql(`SELECT nama_toko FROM stores WHERE id = ${PDC}`) === NAME, label + ': tidak bisa mengubah toko PDC (izin Admin)');
  }

  // Wilayah kosong walau diberi izin lapangan + wilayah.nasional per akun (fail-closed)
  sql(`INSERT INTO user_permissions (user_id, permission_id, boleh_akses) SELECT u.id, p.id, 1 FROM users u, permissions p
    WHERE u.email = 'admin.pdc@primaderma.id' AND p.kode_fitur IN ('wilayah.nasional', 'logbook.view_all', 'master.toko')`);
  const apdc = await login('admin.pdc@primaderma.id');
  await apdc.goto(B + '/logbook');
  const lbPdc = await apdc.locator('[data-lb-row]').count();
  await apdc.goto(B + '/master/toko');
  const tokoPdc = await apdc.locator('tr[data-row]').count();
  await rina.goto(B + '/logbook');
  const lbAdmin = await rina.locator('[data-lb-row]').count();
  ok(lbPdc === 0 && tokoPdc === 0 && lbAdmin > 0, `Akun PDC dengan izin lapangan + wilayah.nasional tetap tanpa data lapangan (LogBook ${lbPdc}, toko ${tokoPdc}; Admin ${lbAdmin} LogBook)`);

  // ---------------------------------------------------------------- lapangan tidak memuat toko PDC
  const pages = {
    'rina.admin@primaderma.id': ['/master/toko', '/stok', '/laporan/penjualan', '/penugasan-ba', '/logbook', '/customer', '/kunjungan-tl/pantau'],
    'sinta.mr@primaderma.id': ['/master/toko', '/penugasan-ba', '/laporan/penjualan', '/customer', '/kunjungan-tl/pantau', '/stok'],
    'bayu.tl@primaderma.id': ['/kunjungan-tl', '/stok', '/penugasan-ba', '/logbook', '/laporan/penjualan', '/customer'],
    'ayu.ba@primaderma.id': ['/toko-hari-ini', '/stok', '/logbook/tambah'],
  };
  for (const [email, urls] of Object.entries(pages)) {
    const p = email === 'rina.admin@primaderma.id' ? rina : await login(email);
    const seen = [];
    for (const u of urls) if ((await html(p, u)).includes(NAME)) seen.push(u);
    ok(seen.length === 0, email.split('@')[0] + ': toko PDC tidak muncul di halaman lapangan' + (seen.length ? ' — muncul di ' + seen.join(', ') : ''));
  }

  // ---------------------------------------------------------------- toko PDC tidak bisa diubah dari jalur lapangan
  const sinta = await login('sinta.mr@primaderma.id');
  const bayu = await login('bayu.tl@primaderma.id');
  const AYU = sql("SELECT id FROM users WHERE email = 'ayu.ba@primaderma.id'");
  const edit = { id: PDC, nama_toko: 'DIUBAH', kode: 'X', kota_id: KOTA, retailer_id: RETAILER };
  const blocked = [
    ['MR ubah lewat Data Master', await api(sinta, 'master/simpan/toko', edit)],
    ['MR hapus lewat Data Master', await api(sinta, 'master/hapus/toko/' + PDC)],
    ['Admin ubah lewat Data Master', await api(rina, 'master/simpan/toko', edit)],
    ['Admin hapus lewat Data Master', await api(rina, 'master/hapus/toko/' + PDC)],
    ['Admin tugaskan BA lapangan', await api(rina, 'penugasan-ba/simpan', { store_id: PDC, 'ba_ids[0]': AYU })],
    ['TL check-in kunjungan', await api(bayu, 'kunjungan-tl/check_in', { store_id: PDC })],
  ].filter(([, res]) => res.ok).map(([what]) => what);
  ok(blocked.length === 0 && sql(`SELECT CONCAT_WS('|', nama_toko, status_aktif) FROM stores WHERE id = ${PDC}`) === NAME + '|1'
    && sql(`SELECT COUNT(*) FROM store_ba WHERE store_id = ${PDC}`) === '0',
    'Toko PDC tidak bisa diubah/dihapus/ditugasi lewat jalur lapangan' + (blocked.length ? ' — lolos: ' + blocked.join(', ') : ''));

  const [S, BAS] = sql('SELECT store_id, GROUP_CONCAT(user_id) FROM store_ba GROUP BY store_id ORDER BY store_id LIMIT 1').split('\t');
  const again = { store_id: S };
  BAS.split(',').forEach((id, i) => { again[`ba_ids[${i}]`] = id; });
  r = await api(rina, 'penugasan-ba/simpan', again);
  ok(r.ok && sql(`SELECT status_aktif FROM stores WHERE id = ${PDC}`) === '1', 'Hitung ulang status toko (penugasan BA) tidak menonaktifkan toko PDC (tanpa BA lapangan)');

  // ---------------------------------------------------------------- sinkron karyawan pabrik tidak mengubah akun PDC
  sql("UPDATE users SET role_id = (SELECT id FROM roles WHERE kode = 'ba_pdc') WHERE email = 'maya.ba@primaderma.id'");   // ada di data pabrik tiruan
  const out = env.cron('ufi');
  ok(/dilewati 1 \(akun Primaderma Center tidak diubah\)/.test(out), 'Sinkron karyawan melewati akun PDC yang emailnya ada di data pabrik');
  ok(sql("SELECT CONCAT_WS('|', r.kode, u.status_aktif) FROM users u JOIN roles r ON r.id = u.role_id WHERE u.email = 'maya.ba@primaderma.id'") === 'ba_pdc|1'
    && sql(`SELECT CONCAT_WS('|', unit, status_aktif) FROM stores WHERE id = ${PDC}`) === 'pdc|1',
    'Setelah sinkron pabrik: peran akun PDC tetap, toko PDC tetap aktif');

  ok(errors.length === 0, 'Tanpa error JavaScript' + (errors.length ? ' — ' + errors.slice(0, 3).join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

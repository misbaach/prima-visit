// Nama huruf besar (fitur 7, migrasi 051): nama customer (LogBook, ubah data), nama pengguna (Pengguna & Role, Data Master BA)
// dan nama toko disimpan HURUF BESAR dengan spasi dirapikan; kolom input menampilkan huruf besar saat mengetik.
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, vp) {
    const p = await (await browser.newContext({ viewport: vp || { width: 1280, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForURL(/dashboard/);
    return p;
  }
  const api = env.api;
  const STORE = env.lastStore(10);
  const S = sql("SELECT id FROM products WHERE jenis = 'Sample' AND status_aktif = 1 ORDER BY id LIMIT 1");
  const ayu = await login('ayu.ba@primaderma.id');
  const rina = await login('rina.admin@primaderma.id');

  // ---------------------------------------------------------------- customer dari LogBook
  let x = await api(ayu, 'logbook/simpan', { store_id: STORE, no_hp: '0812-7100-2001', nama_customer: '  sari   wulandari ', gender: 'Perempuan', provinsi_kode: '35', kabupaten_kode: '35.71',
    kecamatan_kode: '35.71.01', jam_kunjungan: '10:00', topik_edukasi: 'Uji nama', 'items[0][produk_id]': S, 'items[0][jenis_item]': 'Sample', 'items[0][jumlah]': 1 });
  ok(x.ok && sql("SELECT nama_customer FROM customers WHERE no_hp = '081271002001'") === 'SARI WULANDARI' && sql(`SELECT nama_customer FROM logbooks WHERE id = ${x.id}`) === 'SARI WULANDARI'
    && /LogBook SARI WULANDARI tersimpan/.test(x.message), 'Customer baru dari LogBook: "  sari   wulandari " → "SARI WULANDARI" (customer, LogBook, pesan)');
  await ayu.goto(B + '/logbook/tambah');
  ok(await ayu.$eval('#nama_customer', e => getComputedStyle(e).textTransform === 'uppercase' && e.getAttribute('autocapitalize') === 'characters'), 'Form LogBook: kolom nama tampil huruf besar & keyboard HP huruf kapital');

  // ---------------------------------------------------------------- Admin: ubah data customer
  const cid = sql("SELECT id FROM customers WHERE no_hp = '081271002001'");
  x = await api(rina, 'customer/ubah/' + cid, { nama_customer: 'sari wulan dari', no_hp: '0812-7100-2001', gender: 'Perempuan' });
  ok(x.ok && sql(`SELECT nama_customer FROM customers WHERE id = ${cid}`) === 'SARI WULAN DARI' && sql(`SELECT GROUP_CONCAT(DISTINCT nama_customer) FROM logbooks WHERE customer_id = ${cid}`) === 'SARI WULAN DARI',
    'Ubah data customer (Admin): nama huruf besar, ikut di LogBook');

  // ---------------------------------------------------------------- pengguna, BA, toko
  x = await api(rina, 'pengguna/simpan', { nama_lengkap: 'budi  santoso', email: 'budi.mr@primaderma.id', role: 'manager_retail', password: 'Rahasia123', status_aktif: 1 });
  ok(x.ok && sql("SELECT nama_lengkap FROM users WHERE email = 'budi.mr@primaderma.id'") === 'BUDI SANTOSO', 'Pengguna & Role: nama akun → "BUDI SANTOSO"');
  await rina.goto(B + '/pengguna');
  ok(await rina.$eval('#u-nama', e => getComputedStyle(e).textTransform === 'uppercase'), 'Form pengguna: kolom nama tampil huruf besar');
  x = await api(rina, 'master/simpan/ba', { nama_lengkap: 'citra dewi', email: 'citra.ba@primaderma.id', no_hp: '0812-7100-2002', 'kota_ids[0]': 1, password: 'Rahasia123', status_aktif: 1 });
  ok(x.ok && sql("SELECT nama_lengkap FROM users WHERE email = 'citra.ba@primaderma.id'") === 'CITRA DEWI', 'Data Master BA: nama → "CITRA DEWI"');
  x = await api(rina, 'master/simpan/toko', { nama_toko: 'toko  maju jaya', kode: 'Maju', kota_id: 1, retailer_id: sql('SELECT MIN(id) FROM retailers'), alamat: 'Jl. Uji 1', status_aktif: 1 });
  ok(x.ok && sql("SELECT nama_toko FROM stores WHERE kode = 'Maju'") === 'TOKO MAJU JAYA', 'Data Master Toko: nama → "TOKO MAJU JAYA"');
  await rina.goto(B + '/master/toko');
  ok(await rina.$eval('[name=nama_toko]', e => getComputedStyle(e).textTransform === 'uppercase' && e.getAttribute('autocapitalize') === 'characters'), 'Form toko: kolom nama tampil huruf besar');
  sql("DELETE FROM users WHERE email IN ('budi.mr@primaderma.id', 'citra.ba@primaderma.id')");

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

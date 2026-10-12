// Cek data demo baru: semua halaman tanpa error per akun, pembatasan wilayah tiap TL, dan alur LogBook BA
const { chromium } = require('playwright-core');
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

const MGR_PAGES = ['dashboard', 'jadwal', 'stok', 'performa', 'logbook', 'riwayat/kunjungan', 'target', 'target?tab=ba',
  'laporan/penjualan?periode=30', 'master/produk', 'logbook/export', 'laporan/export', 'performa/export', 'riwayat/kunjungan_export'];
const ADMIN_EXTRA = ['master/kota', 'master/retailer', 'master/toko', 'master/ba', 'pengguna', 'permission'];
const BA_PAGES = ['dashboard', 'kunjungan', 'logbook/tambah', 'logbook', 'stok', 'riwayat/kunjungan'];
// TL → kota, BA yang diharapkan
const TLS = {
  'bayu.tl@primaderma.id':   ['Kediri', 1, ['Ayu Pratiwi', 'Putri Ramadhani', 'Siti Nurhaliza']],
  'dewi.tl@primaderma.id':   ['Jombang', 2, ['Silvy Kinara']],
  'hendra.tl@primaderma.id': ['Bandung', 3, ['Maya Anggraini', 'Rahma Aulia']],
  'kanya.tl@primaderma.id':  ['Surabaya', 4, ['Aurora Wulan', 'Keisha Bella']],
};

(async () => {
  const browser = await chromium.launch(env.browserOptions());
  const errors = [];
  async function login(email) {
    const ctx = await browser.newContext({ viewport: { width: 1366, height: 900 } });
    const p = await ctx.newPage();
    p.on('pageerror', e => errors.push(email + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForURL(/dashboard/);
    return p;
  }
  async function pagesOk(p, email, pages) {
    let bad = 0;
    for (const url of pages) {
      const r = await p.request.get(B + '/' + url);
      const body = await r.text();
      if (r.status() !== 200 || /A PHP Error|Fatal error|Database Error|Uncaught/i.test(body)) { bad++; console.log(`  ! ${email} /${url} → ${r.status()}`); }
    }
    ok(bad === 0, `${email}: ${pages.length} halaman tanpa error`);
  }

  /* --- Admin --- */
  const ad = await login('rina.admin@primaderma.id');
  await pagesOk(ad, 'admin', MGR_PAGES.concat(ADMIN_EXTRA));
  await ad.goto(B + '/performa');
  ok(await ad.locator('#perf-table tr[data-row]').count() === 8, 'Admin melihat 8 BA di Performa');

  /* --- Tiap TL hanya wilayahnya --- */
  for (const [email, [kota, kid, bas]] of Object.entries(TLS)) {
    const p = await login(email);
    await pagesOk(p, email, MGR_PAGES);
    ok((await p.textContent('[data-wilayah]')).includes('Wilayah ' + kota), `${email}: header "Wilayah ${kota}"`);
    await p.goto(B + '/performa');
    const names = (await p.$$eval('#perf-table tr[data-row]', rs => rs.map(r => r.dataset.vNama))).sort();
    ok(names.join(',') === bas.slice().sort().join(','), `${email}: Performa hanya BA ${kota} (${names.join(', ')})`);
    const stores = await p.$$eval('#target-table [data-row]', rs => rs.length).catch(() => 0);
    await p.goto(B + '/target');
    const nStores = await p.locator('#target-table [data-row]').count();
    ok(String(nStores) === sql(`SELECT COUNT(*) FROM stores WHERE kota_id=${kid}`), `${email}: Target per toko = ${nStores} toko ${kota}`);
    const noVal = (await p.locator('#sidebar a[href*="validasi"]').count()) === 0 && (await p.request.get(B + '/validasi')).status() === 404;
    ok(noVal, `${email}: menu & halaman Validasi LogBook sudah tidak ada (LogBook langsung valid)`);
  }

  /* --- BA: halaman & simpan LogBook dengan produk PRIMADERMA --- */
  for (const email of ['ayu.ba@primaderma.id', 'silvy.ba@primaderma.id', 'keisha.ba@primaderma.id']) {
    const p = await login(email);
    await pagesOk(p, email, BA_PAGES);
  }
  const ayu = await login('ayu.ba@primaderma.id');
  await ayu.goto(B + '/logbook/tambah');
  await ayu.click('[data-add-item=Purchase]');
  const opts = await ayu.$$eval('[data-group=Purchase] [data-item-product] option[value]:not([value=""])', os => os.map(o => o.textContent));
  ok(opts.length === 22 && opts.some(t => t.includes('PRIMADERMA Cica B3 GEL 20G') && t.includes('Rp 59.000')), `Form LogBook: 22 produk jual PRIMADERMA dengan harga`);
  const store = sql("SELECT store_id FROM visits WHERE ba_id=10 AND tanggal=CURDATE()");
  const tester = +sql(`SELECT id FROM products WHERE jenis='Tester' AND status_aktif=1 AND id NOT IN (SELECT produk_id FROM tester_conditions WHERE store_id=${store} AND isi='Habis') ORDER BY id LIMIT 1`);
  const res = await ayu.evaluate(t => api('logbook/simpan', { no_hp: '0812-3456-7890', nama_customer: 'Customer Uji', gender: 'Perempuan',
    provinsi_kode: '35', kabupaten_kode: '35.71', kecamatan_kode: '35.71.01', alamat: 'Jl. Uji No. 1', jam_kunjungan: '11:00', topik_edukasi: 'Rutinitas skincare kulit berminyak',
    'items[0][produk_id]': 5, 'items[0][jenis_item]': 'Purchase', 'items[0][jumlah]': 1,
    'items[1][produk_id]': 39, 'items[1][jenis_item]': 'Sample', 'items[1][jumlah]': 1,
    'items[2][produk_id]': t, 'items[2][jenis_item]': 'Tester' }), tester);
  ok(res.ok && sql(`SELECT GROUP_CONCAT(CONCAT(produk_id,':',IFNULL(harga_satuan,'-')) ORDER BY produk_id) FROM logbook_items WHERE logbook_id=${res.id}`) === `5:59000,${tester}:-,39:-`,
    `Ayu menyimpan LogBook di ${sql(`SELECT nama_toko FROM stores WHERE id=${store}`)} (beli Cica B3 Gel Rp 59.000 + sample + tester)`);

  console.log('\nJS errors: ' + (errors.length ? errors.join('\n') : 'none'));
  if (errors.length) failures++;
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

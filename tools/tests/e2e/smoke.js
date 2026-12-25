const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

const MGR_PAGES = ['dashboard', 'stok', 'performa', 'logbook', 'target', 'target?tab=ba',
  'laporan/penjualan?periode=30', 'master/produk', 'logbook/export', 'laporan/export', 'performa/export'];
// Disembunyikan dari TL sejak migrasi 108 (keputusan 25 Des 2026): menu hilang & URL ditolak 403
const TL_HIDDEN = ['target', 'target?tab=ba', 'master/produk', 'analisis-kulit', 'stok/selisih', 'stok/rekap-selisih', 'penugasan-ba'];
const TL_PAGES = MGR_PAGES.filter(u => !TL_HIDDEN.includes(u));
const ADMIN_EXTRA = ['master/kota', 'master/retailer', 'master/toko', 'master/ba', 'pengguna', 'permission'];
const BA_PAGES = ['dashboard', 'logbook/tambah', 'logbook', 'stok', 'permohonan/buat'];   // analisis kulit diarsipkan (fitur 8)
// Jadwal, hari libur & absensi BA dipindah ke aplikasi lain (migrasi 030)
const GONE = ['jadwal', 'jadwal/libur_tambah', 'kunjungan', 'kunjungan/checkin', 'riwayat/kunjungan', 'riwayat/kunjungan_export'];
const TLS = {
  'bayu.tl@primaderma.id':   ['Kediri', 1, ['Ayu Pratiwi', 'Putri Ramadhani', 'Siti Nurhaliza']],
  'dewi.tl@primaderma.id':   ['Jombang', 2, ['Silvy Kinara']],
  'hendra.tl@primaderma.id': ['Bandung', 3, ['Maya Anggraini', 'Rahma Aulia']],
  'kanya.tl@primaderma.id':  ['Surabaya', 4, ['Aurora Wulan', 'Keisha Bella']],
};

(async () => {
  const browser = await env.launch();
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

  async function goneOk(p, email) {
    const alive = [];
    for (const url of GONE) if ((await p.request.get(B + '/' + url)).status() !== 404) alive.push(url);
    await p.goto(B + '/dashboard');
    const menu = await p.textContent('#sidebar');
    ok(!alive.length && !/Jadwal Tim|Kunjungan Hari Ini|Riwayat Kunjungan/.test(menu), `${email}: halaman & menu Jadwal / Absensi sudah tidak ada` + (alive.length ? ' — masih ada: ' + alive.join(', ') : ''));
  }

  const ad = await login('rina.admin@primaderma.id');
  await pagesOk(ad, 'admin', MGR_PAGES.concat(ADMIN_EXTRA));
  await goneOk(ad, 'admin');
  await ad.goto(B + '/performa');
  ok(await ad.locator('#perf-board [data-row]').count() === 8, 'Admin melihat 8 BA di Performa');

  for (const [email, [kota, kid, bas]] of Object.entries(TLS)) {
    const p = await login(email);
    await pagesOk(p, email, TL_PAGES);
    ok((await p.textContent('[data-wilayah]')).includes('Wilayah ' + kota), `${email}: header "Wilayah ${kota}"`);
    await p.goto(B + '/performa');
    const names = (await p.$$eval('#perf-board [data-row]', rs => rs.map(r => r.dataset.vNama))).sort();
    ok(names.join(',') === bas.slice().sort().join(','), `${email}: Performa hanya BA ${kota} (${names.join(', ')})`);
    const open = [];
    for (const url of TL_HIDDEN) if ((await p.request.get(B + '/' + url)).status() !== 403) open.push(url);
    const links = await p.locator('#sidebar a[href$="/target"], #sidebar a[href$="/master/produk"], #sidebar a[href$="/analisis-kulit"], '
      + '#sidebar a[href$="/stok/selisih"], #sidebar a[href$="/penugasan-ba"]').count();
    ok(!open.length && links === 0, `${email}: Analisis Kulit, Selisih Stok, Target & KPI, Penugasan BA, Produk tersembunyi (403, tanpa menu)`
      + (open.length ? ' — masih terbuka: ' + open.join(', ') : ''));
    const noVal = (await p.locator('#sidebar a[href*="validasi"]').count()) === 0 && (await p.request.get(B + '/validasi')).status() === 404;
    ok(noVal, `${email}: menu & halaman Validasi LogBook sudah tidak ada (LogBook langsung valid)`);
  }

  for (const email of ['ayu.ba@primaderma.id', 'silvy.ba@primaderma.id', 'keisha.ba@primaderma.id']) {
    const p = await login(email);
    await pagesOk(p, email, BA_PAGES);
    if (email === 'ayu.ba@primaderma.id') await goneOk(p, email);
  }
  const ayu = await login('ayu.ba@primaderma.id');
  await ayu.goto(B + '/logbook/tambah');
  const opts = await ayu.evaluate(() => JSON.parse(document.getElementById('logbook-products').textContent).Jual);
  await ayu.evaluate(() => document.querySelector('[data-add-item=Purchase]').click());   // lembar pilih produk (langkah 3)
  await ayu.waitForSelector('#lb-picker [data-pick]');
  const cica = await ayu.textContent('#lb-picker [data-pick="5"]');
  ok(opts.length === 22 && opts.every(o => /^PRIMADERMA /.test(o.nama)) && /Cica B3 GEL 20G/.test(cica) && /Rp\s59\srb · stok \d+/.test(cica.replace(/\u00a0/g, ' ')),
    `Form LogBook: 22 produk jual PRIMADERMA; lembar pilih produk menampilkan harga & stok (${cica.replace(/\s+/g, ' ').trim()})`);
  const store = env.lastStore(10);
  ok(+await ayu.inputValue('[data-store-picker]') === store, 'Form LogBook: toko otomatis = toko terakhir tempat BA mencatat LogBook');
  const tester = +sql(`SELECT id FROM products WHERE jenis='Tester' AND status_aktif=1 AND id NOT IN (SELECT produk_id FROM tester_conditions WHERE store_id=${store} AND isi='Habis') ORDER BY id LIMIT 1`);
  const entry = (t, s) => ({ store_id: s, no_hp: '0812-3456-7890', nama_customer: 'Customer Uji', gender: 'Perempuan',
    provinsi_kode: '35', kabupaten_kode: '35.71', kecamatan_kode: '35.71.01', alamat: 'Jl. Uji No. 1', jam_kunjungan: '11:00', topik_edukasi: 'Rutinitas skincare kulit berminyak',
    'items[0][produk_id]': 5, 'items[0][jenis_item]': 'Purchase', 'items[0][jumlah]': 1,
    'items[1][produk_id]': 39, 'items[1][jenis_item]': 'Sample', 'items[1][jumlah]': 1,
    'items[2][produk_id]': t, 'items[2][jenis_item]': 'Tester' });
  const other = +sql("SELECT id FROM stores WHERE status_aktif = 1 AND kota_id <> (SELECT kota_id FROM users WHERE id = 10) LIMIT 1");
  const before = +sql('SELECT COUNT(*) FROM logbooks');
  const bad = await ayu.evaluate(e => api('logbook/simpan', e), entry(tester, other));
  ok(!bad.ok && bad.errors && bad.errors.store_id && +sql('SELECT COUNT(*) FROM logbooks') === before, 'Toko di luar kota BA ditolak server (LogBook tidak tersimpan)');
  const res = await ayu.evaluate(e => api('logbook/simpan', e), entry(tester, store));
  ok(res.ok && sql(`SELECT GROUP_CONCAT(CONCAT(produk_id,':',IFNULL(harga_satuan,'-')) ORDER BY produk_id) FROM logbook_items WHERE logbook_id=${res.id}`) === `5:59000,${tester}:-,39:-`,
    `Ayu menyimpan LogBook di ${sql(`SELECT nama_toko FROM stores WHERE id=${store}`)} (beli Cica B3 Gel Rp 59.000 + sample + tester)`);

  // ---------------------------------------------------------------- Aktivitas BA hari ini (dari LogBook, pengganti status kunjungan)
  const worked = kota => +sql(`SELECT COUNT(DISTINCT v.ba_id) FROM visits v JOIN logbooks l ON l.visit_id = v.id JOIN users u ON u.id = v.ba_id
    WHERE v.tanggal = CURDATE() AND u.status_aktif = 1 ${kota ? 'AND u.kota_id = ' + kota : ''}`);
  const card = async p => { await p.goto(B + '/dashboard'); return { sub: (await p.textContent('[data-ba-today] h2 + p')).trim(), rows: await p.$$eval('[data-ba-today-row]', rs => rs.map(r => ({ t: r.textContent.replace(/\s+/g, ' ').trim(), href: r.getAttribute('href') }))) }; };
  let c = await card(ad);
  const nBa = +sql("SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.kode = 'ba' AND u.status_aktif = 1");
  const placed = +sql("SELECT COUNT(*) FROM daily_stores d JOIN users u ON u.id = d.user_id JOIN roles r ON r.id = u.role_id WHERE r.kode = 'ba' AND u.status_aktif = 1 AND d.tanggal = CURDATE()");
  ok(c.sub === `${placed} dari ${nBa} BA sudah memilih toko · ${worked()} mencatat LogBook` && c.rows.length === Math.min(12, nBa) && /\d+ customer · .+terakhir\s*\d\d:\d\d$/.test(c.rows[0].t),
    `Dashboard Admin: "Aktivitas BA hari ini" — ${c.sub}; yang sudah mencatat di atas`);
  ok(c.rows.every(r => /logbook\?dari=\d{4}-\d\d-\d\d&sampai=\d{4}-\d\d-\d\d&ba=\d+$/.test(r.href)), 'Tiap BA tertaut ke LogBook-nya hari ini');
  const tl = await login('bayu.tl@primaderma.id');
  c = await card(tl);
  ok(c.rows.length === 3 && c.rows.every(r => /Kediri/.test(r.t)) && /^\d dari 3 BA sudah memilih toko · /.test(c.sub) && c.sub.endsWith(`${worked(1)} mencatat LogBook`), 'Dashboard TL: hanya BA Kediri — ' + c.sub);

  console.log('\nJS errors: ' + (errors.length ? errors.join('\n') : 'none'));
  if (errors.length) failures++;
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

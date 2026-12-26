// Navigasi seragam: jejak navigasi (breadcrumb) otomatis di semua halaman kecuali Dashboard & Toko hari ini
// (MY_Controller::_breadcrumbs — Beranda › grup menu › halaman menu › halaman ini) dan tombol "Kembali" otomatis di halaman anak
// (back_button: ke halaman induk; history.back() bila datang dari induk agar filter tetap; konfirmasi bila ada isian belum disimpan).
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, vp) {
    const p = await (await browser.newContext({ viewport: vp || { width: 1280, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await env.afterLogin(p);
    return p;
  }
  // Jejak yang terlihat: label (+ '↗' bila tautan); nama grup tersembunyi di HP tidak ikut
  const crumbs = p => p.$$eval('[data-breadcrumb] > span', ss => ss.filter(s => getComputedStyle(s).display !== 'none').map(s => s.textContent.trim() + (s.querySelector('a') ? '↗' : ''))).catch(() => []);
  const rel = u => { const x = new URL(u); return (x.pathname + x.search).replace(/^\/(index\.php\/?)?/, ''); };   // path relatif aplikasi (dengan / tanpa index.php)
  const back = async p => { const h = await p.getAttribute('[data-back]', 'href').catch(() => null); return h && rel(h); };
  const path = p => rel(p.url());

  // ---------------------------------------------------------------- BA (desktop)
  const ba = await login('ayu.ba@primaderma.id');
  ok(await ba.locator('[data-breadcrumb]').count() === 0, 'Dashboard: tanpa jejak navigasi (halaman awal)');
  await ba.goto(B + '/logbook/tambah');
  ok((await crumbs(ba)).join(' › ') === 'Beranda↗ › Pelanggan › Input LogBook' && await back(ba) === null, 'Halaman menu (Input LogBook): Beranda › bagian › judul, tanpa tombol Kembali');
  await ba.goto(B + '/customer');
  ok((await crumbs(ba)).join(' › ') === 'Beranda↗ › Pelanggan › Data Customer', 'Desktop: nama bagian menu ikut tampil (tanpa tautan)');
  ok(await ba.locator('[data-breadcrumb] [aria-current="page"]').count() === 1 && (await ba.textContent('[data-breadcrumb] [aria-current="page"]')).trim() === 'Data Customer',
    'Hanya halaman ini yang bertanda aria-current (bukan nama grup)');
  const req = sql('SELECT id FROM stock_requests WHERE ba_id = 10 ORDER BY id LIMIT 1');
  const nomor = sql(`SELECT nomor FROM stock_requests WHERE id = ${req}`);
  await ba.goto(B + '/permohonan/lihat/' + req);
  ok((await crumbs(ba)).join(' › ') === `Beranda↗ › Produk & Stok › Permohonan Produk↗ › ${nomor}` && await back(ba) === 'permohonan', 'Detail surat: Beranda › Produk & Stok › Permohonan Produk › nomor + Kembali ke daftar');
  const heads = await ba.$eval('[data-back]', b => [...b.parentElement.children].map(e => e.textContent.trim().replace(/\s+/g, ' ')));
  ok(heads[0] === 'Kembali', 'Tombol Kembali selalu paling kiri di baris aksi — ' + heads.join(' · '));
  await ba.goto(B + '/permohonan/buat');
  ok(await back(ba) === 'permohonan' && (await crumbs(ba)).includes('Buat Surat'), 'Form buat surat: jejak + Kembali ke daftar');
  for (const [url, trail] of [['akun/password', 'Beranda↗ › Akun › Ganti Password'], ['akun/tanda_tangan', 'Beranda↗ › Akun › Tanda Tangan'], ['akun/username', 'Beranda↗ › Akun › Username']]) {
    await ba.goto(B + '/' + url);
    ok((await crumbs(ba)).join(' › ') === trail, `Halaman akun ${url}: ${trail}`);
  }
  sql(`DELETE FROM daily_stores WHERE user_id = 10 AND tanggal = CURDATE()`);
  await ba.goto(B + '/toko-hari-ini');
  ok(await ba.locator('[data-breadcrumb]').count() === 0, 'Toko hari ini (gerbang harian): tanpa jejak navigasi');
  await ba.check('[data-today-option] input >> nth=0');
  await Promise.all([ba.waitForNavigation(), ba.click('[data-today-form] button[type=submit]')]);

  // Kembali: dari daftar bertilter → kembali ke daftar dengan filter yang sama; dibuka langsung → ke halaman induk
  const cust = sql('SELECT id FROM customers ORDER BY id LIMIT 1');
  const code = sql(`SELECT kode FROM customers WHERE id = ${cust}`);
  await ba.goto(B + '/customer?q=' + encodeURIComponent(code));
  await Promise.all([ba.waitForNavigation(), ba.click(`a[href$="customer/lihat/${cust}"]`)]);
  ok(await back(ba) === 'customer' && (await crumbs(ba)).join(' › ') === `Beranda↗ › Pelanggan › Data Customer↗ › ${code}`, 'Detail customer: jejak + Kembali');
  await Promise.all([ba.waitForNavigation(), ba.click('[data-back]')]);
  ok(path(ba) === 'customer?q=' + encodeURIComponent(code), 'Kembali dari detail → daftar dengan filter pencarian yang tadi — ' + path(ba));
  const fresh = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
  await fresh.goto(B + '/login'); await fresh.fill('#email', 'ayu.ba@primaderma.id'); await fresh.fill('#password', 'Primaderma123');
  await fresh.click('button[type=submit]'); await env.afterLogin(fresh);
  await fresh.goto(B + '/customer/lihat/' + cust);
  await Promise.all([fresh.waitForNavigation(), fresh.click('[data-back]')]);
  ok(path(fresh) === 'customer', 'Detail dibuka langsung (bukan dari daftar) → Kembali ke halaman induk');
  await fresh.context().close();

  // ---------------------------------------------------------------- HP: nama grup disembunyikan, axe
  const hp = await login('bayu.tl@primaderma.id', { width: 390, height: 844 });
  await hp.goto(B + '/performa');
  const ym = env.month();
  ok((await crumbs(hp)).join(' › ') === 'Beranda↗ › Performa BA' && await back(hp) === null, 'HP: nama grup menu disembunyikan; halaman menu tanpa Kembali');
  await hp.goto(B + `/performa/ba/10?periode=${ym}`);
  ok((await crumbs(hp)).join(' › ') === 'Beranda↗ › Performa BA↗ › Ayu Pratiwi' && /^performa\?periode=/.test(await back(hp)), 'HP: detail Performa BA → jejak + Kembali ke Performa periode yang sama');
  await hp.evaluate(AXE);
  const v = await hp.evaluate(async () => (await axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
  ok(v.length === 0 && await hp.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'axe + tanpa geser horizontal (HP): ' + (v.join(', ') || '0 pelanggaran'));
  await hp.goto(B + '/kunjungan-tl');
  ok(await back(hp) === null, 'Kunjungan Toko (menu TL): tanpa Kembali');

  // ---------------------------------------------------------------- Admin
  const admin = await login('rina.admin@primaderma.id');
  for (const [url, trail] of [['kunjungan-tl/pantau', 'Beranda↗ › Tim Lapangan › Kunjungan Team Leader'], ['master/toko', 'Beranda↗ › Data Master › Toko'], ['pengguna', 'Beranda↗ › Akun & Akses › Pengguna & Role']]) {
    await admin.goto(B + '/' + url);
    ok((await crumbs(admin)).join(' › ') === trail && await back(admin) === null, `${url}: ${trail}, tanpa Kembali (judul halaman boleh beda dari label menu)`);
  }
  const aw = admin;   // Admin Wilayah ditiadakan (migrasi 045): Admin yang mengelola stok
  const store = sql("SELECT s.id FROM stores s JOIN cities c ON c.id = s.kota_id WHERE s.status_aktif = 1 AND c.nama_kota = 'Surabaya' ORDER BY s.id LIMIT 1");
  await aw.goto(B + '/stok/penyesuaian?toko=' + store);
  ok(await back(aw) === `stok?toko=${store}&jenis=Jual` && (await crumbs(aw)).join(' › ') === 'Beranda↗ › Produk & Stok › Stok Toko↗ › Hitung ulang stok', 'Hitung ulang stok: Kembali ke Stok Toko (toko & filter Produk Jual)');
  await aw.fill('[data-batch-form] input[type=number] >> nth=0', '3');
  await aw.click('[data-back]');
  await aw.waitForSelector('#confirm-modal:not(.hidden)');
  ok(/stok\/penyesuaian/.test(aw.url()) && /belum disimpan/.test(await aw.textContent('#confirm-modal')), 'Ada isian belum disimpan: Kembali meminta konfirmasi dulu');
  await Promise.all([aw.waitForNavigation(), aw.click('[data-confirm-accept]')]);
  ok(new RegExp(`stok\\?toko=${store}`).test(path(aw)), 'Setuju → kembali ke Stok Toko');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

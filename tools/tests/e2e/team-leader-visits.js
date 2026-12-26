// Kunjungan Team Leader (check-in/out + catatan), pemantauan Manager Retail/Admin,
// cakupan BA otomatis Manager Retail (kota tanpa TL), Data Master tertutup bagi Manager Retail (migrasi 111) & dikelola Admin.
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, viewport) {
    const p = await (await browser.newContext({ viewport: viewport || { width: 1280, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForURL(/dashboard/);
    return p;
  }
  const api = (p, url, data) => p.evaluate(([u, d]) => api(u, d), [url, data || {}]);
  const status = async (p, url) => (await p.goto(B + '/' + url)).status();
  const axe = async p => { await p.evaluate(AXE); return p.evaluate(async () => (await axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' '))); };
  const noHScroll = p => p.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1);
  const a11y = async (p, label) => { const v = await axe(p); ok(v.length === 0 && await noHScroll(p), `axe + tanpa geser horizontal (${label}): ` + (v.join(', ') || '0 pelanggaran')); };
  const tlId = sql("SELECT id FROM users WHERE email='bayu.tl@primaderma.id'");
  const tlKota = sql(`SELECT kota_id FROM users WHERE id=${tlId}`);
  const own = sql(`SELECT id FROM stores WHERE kota_id=${tlKota} AND status_aktif=1 ORDER BY id LIMIT 1`);
  const other = sql(`SELECT id FROM stores WHERE kota_id<>${tlKota} AND status_aktif=1 ORDER BY id LIMIT 1`);
  const visit = () => sql(`SELECT CONCAT(status,'|',IFNULL(catatan,'-')) FROM tl_visits WHERE tl_id=${tlId} ORDER BY id DESC LIMIT 1`);

  // ---------------------------------------------------------------- TL: check-in / check-out (HP)
  const tl = await login('bayu.tl@primaderma.id', { width: 390, height: 844 });
  ok(await status(tl, 'kunjungan-tl') === 200 && await tl.locator('nav.bottom-0 a[href$="/kunjungan-tl"]').count() === 1,
    'TL: halaman Kunjungan Toko terbuka & ada di bilah navigasi bawah HP');
  await a11y(tl, 'HP, Kunjungan Toko — check-in');
  ok(await tl.locator('#store_id option').count() === 1 + Number(sql(`SELECT COUNT(*) FROM stores WHERE kota_id=${tlKota} AND status_aktif=1`)),
    'Pilihan toko = toko aktif di kota TL saja');
  let x = await api(tl, 'kunjungan-tl/check_in', { store_id: other });
  ok(!x.ok && sql(`SELECT COUNT(*) FROM tl_visits`) === '0', 'Toko di luar wilayah TL ditolak — ' + x.message);
  x = await api(tl, 'kunjungan-tl/check_out', { catatan: 'Tidak ada kunjungan.' });
  ok(!x.ok, 'Check-out tanpa kunjungan berjalan ditolak — ' + x.message);
  x = await api(tl, 'kunjungan-tl/check_in', { store_id: own });
  ok(x.ok && visit() === 'Berjalan|-', 'Check-in tercatat (Berjalan) — ' + x.message);
  x = await api(tl, 'kunjungan-tl/check_in', { store_id: own });
  ok(!x.ok && /Selesaikan dulu/.test(x.message) && sql(`SELECT COUNT(*) FROM tl_visits WHERE status='Berjalan'`) === '1', 'Hanya satu kunjungan berjalan per TL');
  await tl.goto(B + '/kunjungan-tl');
  await a11y(tl, 'HP, Kunjungan Toko — check-out');
  ok(/Sedang berkunjung/.test(await tl.textContent('main')) && await tl.locator('[data-section]').count() === 7 && await tl.isDisabled('[data-checkout-btn]'),
    'Halaman menampilkan kunjungan berjalan + 7 bagian checklist; check-out belum aktif');
  x = await api(tl, 'kunjungan-tl/check_out');
  ok(!x.ok && /Lengkapi dulu bagian/.test(x.message) && visit() === 'Berjalan|-', 'Check-out sebelum checklist lengkap ditolak — ' + x.message);
  const note = 'Display rapi <b>tebal</b>; tester habis, BA perlu pendampingan.';
  await env.fillChecklist(tl, 'sementara');
  await tl.goto(B + '/kunjungan-tl');
  await tl.click('[data-section="kesimpulan"] summary');
  await tl.fill('#kes-catatan', note);
  await Promise.all([tl.waitForResponse(r => /simpan_bagian/.test(r.url())), tl.click('[data-section="kesimpulan"] button[type=submit]')]);
  await tl.waitForFunction(() => !document.querySelector('[data-checkout-btn]').disabled);
  await Promise.all([tl.waitForNavigation(), tl.click('[data-checkout-btn]')]);
  ok(visit() === 'Selesai|' + note && /kunjungan-tl\/lihat\/\d+$/.test(tl.url()), 'Check-out lewat form: status Selesai + catatan untuk BA tersimpan, lalu ke halaman detail');
  await tl.goto(B + '/kunjungan-tl');
  ok(/Mulai kunjungan/.test(await tl.textContent('main')) && (await tl.textContent('main aside')).includes(note), 'Setelah check-out: form check-in kembali, catatan tampil di riwayat');
  ok(await tl.locator('main aside b').count() === 0, 'Catatan di-escape (tag HTML tidak dirender)');
  ok(await status(tl, 'kunjungan-tl/pantau') === 403, 'TL tidak punya akses pantau');

  // ---------------------------------------------------------------- tutup otomatis kunjungan yang lupa check-out
  sql(`INSERT INTO tl_visits (tl_id, store_id, tanggal, waktu_check_in, status) VALUES (${tlId}, ${own}, CURDATE() - INTERVAL 1 DAY, CONCAT(CURDATE() - INTERVAL 1 DAY, ' 10:00:00'), 'Berjalan')`);
  const admin = await login('rina.admin@primaderma.id');
  ok(sql(`SELECT status FROM tl_visits WHERE tanggal = CURDATE() - INTERVAL 1 DAY AND tl_id = ${tlId}`) === 'Berjalan', 'Membuka aplikasi tidak lagi menutup kunjungan (tugas latar pindah ke Cron harian)');
  env.cron('harian');
  ok(sql(`SELECT CONCAT(status,'|',TIME(waktu_check_out)) FROM tl_visits WHERE tanggal = CURDATE() - INTERVAL 1 DAY`) === 'Ditutup Otomatis|23:59:59', 'Cron harian: kunjungan kemarin yang lupa check-out ditutup otomatis (jam 23:59:59)');

  // ---------------------------------------------------------------- Manager Retail & Admin memantau
  const mr = await login('sinta.mr@primaderma.id');
  const mrPhone = await login('sinta.mr@primaderma.id', { width: 390, height: 844 });
  await mrPhone.goto(B + '/kunjungan-tl/pantau');
  await a11y(mrPhone, 'HP, pantau Kunjungan TL');
  ok(await status(mr, 'kunjungan-tl') === 403, 'Manager Retail tidak mencatat kunjungan TL (hanya memantau)');
  ok(await status(mr, 'kunjungan-tl/pantau') === 200, 'Manager Retail: halaman Kunjungan TL terbuka');
  let main = await mr.textContent('main');
  ok(main.includes(note) && /Bayu Santoso/.test(main) && /Rekap per Team Leader/.test(main), 'Pantau: catatan, nama TL, rekap per TL tampil');
  await a11y(mr, 'desktop, pantau Kunjungan TL');
  ok(await mr.locator('main b').filter({ hasText: 'tebal' }).count() === 0, 'Pantau: catatan di-escape');
  ok(/Ditutup Otomatis/.test(main) && (await mr.textContent('main')).match(/Lupa check-out\s*1/), 'Pantau: kunjungan ditutup otomatis terhitung');
  await mr.goto(B + '/kunjungan-tl/pantau?status=Selesai&tl=' + tlId);
  ok(await mr.locator('table').last().locator('tbody tr').count() === 1, 'Filter TL + status Selesai → 1 kunjungan');
  await mr.goto(B + '/dashboard');
  main = await mr.textContent('main');
  await a11y(mr, 'desktop, dashboard Manager Retail');
  ok(/Kunjungan Team Leader hari ini/.test(main) && /1 kunjungan selesai/.test(main), 'Dashboard Manager Retail: ringkasan kunjungan TL hari ini');
  ok(await mr.locator('nav a[href$="/kunjungan-tl/pantau"]').count() >= 1, 'Menu "Kunjungan TL" untuk Manager Retail');
  ok(await status(admin, 'kunjungan-tl/pantau') === 200, 'Admin: halaman Kunjungan TL terbuka');
  const xl = await admin.request.get(B + '/kunjungan-tl/export');
  ok(xl.status() === 200 && /spreadsheetml/.test(xl.headers()['content-type']), 'Admin: ekspor Excel kunjungan TL');
  const ba = await login('ayu.ba@primaderma.id');
  ok(await status(ba, 'kunjungan-tl') === 403 && await status(ba, 'kunjungan-tl/pantau') === 403, 'BA tidak punya akses Kunjungan TL');

  // ---------------------------------------------------------------- Manager Retail memantau semua BA (nasional, keputusan 24 Des 2026)
  await mr.goto(B + '/logbook');
  const baOpts = await mr.$$eval('select[name=ba] option', os => os.slice(1).map(o => o.textContent.trim()));
  const baAktif = +sql("SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.kode = 'ba'");
  ok(baOpts.includes('Ayu Pratiwi') && baOpts.length >= Math.min(baAktif, 2),
    'Semua kota demo ber-TL → Manager Retail tetap memantau BA-nya (Riwayat LogBook nasional): ' + baOpts.length + ' BA');
  ok(await status(mr, 'performa/ba/' + sql("SELECT id FROM users WHERE email='ayu.ba@primaderma.id'")) === 200
    && await status(mr, 'target') === 200 && await status(mr, 'follow-up/pantau') === 200, 'Performa BA Kediri (kota ber-TL), Target & Follow up terbuka untuk MR');

  // ---------------------------------------------------------------- Data Master: tertutup bagi Manager Retail (migrasi 111), dikelola Admin
  const pages = {};
  for (const u of ['master/kota', 'master/retailer', 'master/toko', 'master/produk', 'master/ba']) pages[u] = await status(mr, u);
  ok(Object.values(pages).every(s => s === 403), 'Manager Retail (migrasi 111): Kota, Retailer, Toko, Produk & BA ditolak — ' + JSON.stringify(pages));
  await mr.goto(B + '/dashboard');   // halaman 403 berdiri sendiri (tanpa app.js): api() dari halaman aplikasi
  x = await api(mr, 'master/simpan/kota', { nama_kota: 'Malang', kode_kota: 'MLG', provinsi_kode: '35' });
  ok(!x.ok && sql("SELECT COUNT(*) FROM cities WHERE kode_kota='MLG'") === '0', 'MR tidak bisa menambah kota lewat API');
  await admin.goto(B + '/dashboard');
  x = await api(admin, 'master/simpan/kota', { nama_kota: 'Malang', kode_kota: 'MLG', provinsi_kode: '35' });
  const kota = sql("SELECT id FROM cities WHERE kode_kota='MLG'");
  ok(x.ok && kota, 'Admin menambah kota Malang');
  x = await api(admin, 'master/simpan/retailer', { nama_retailer: 'Sinar Kosmetik', status_aktif: '1' });
  const retailer = sql("SELECT id FROM retailers WHERE nama_retailer='Sinar Kosmetik'");
  ok(x.ok && retailer, 'Admin menambah retailer');
  x = await api(admin, 'master/simpan/toko', { nama_toko: 'Sinar Ijen', kode: 'Sinar', retailer_id: retailer, kota_id: kota, alamat: 'Jl. Ijen 5', status_aktif: '1' });
  const toko = sql("SELECT id FROM stores WHERE kode='Sinar'");
  ok(x.ok && toko, 'Admin menambah toko di Malang');
  x = await api(admin, 'master/simpan/toko', { id: toko, nama_toko: 'Sinar Ijen Malang', kode: 'Sinar', retailer_id: retailer, kota_id: kota, alamat: 'Jl. Ijen 5' });
  ok(x.ok && sql(`SELECT CONCAT(nama_toko,'|',status_aktif) FROM stores WHERE id=${toko}`) === 'SINAR IJEN MALANG|0', 'Admin mengubah & menonaktifkan toko (nama huruf besar)');
  x = await api(admin, 'master/simpan/kota', { id: kota, nama_kota: 'Kota Malang', kode_kota: 'MLG', provinsi_kode: '35' });
  ok(x.ok && sql(`SELECT nama_kota FROM cities WHERE id=${kota}`) === 'Kota Malang', 'Admin mengubah kota');
  x = await api(admin, 'master/hapus/kota/' + kota);
  ok(!x.ok && /Masih dipakai/.test(x.message), 'Hapus kota yang masih dipakai toko ditolak — ' + x.message);
  x = await api(admin, 'master/hapus/retailer/' + retailer);
  ok(!x.ok && /Masih dipakai/.test(x.message), 'Hapus retailer yang masih dipakai toko ditolak');
  x = await api(admin, 'master/hapus/toko/' + own);
  ok(!x.ok && /Masih dipakai/.test(x.message), 'Hapus toko yang punya riwayat ditolak — ' + x.message);
  x = await api(admin, 'master/hapus/toko/' + toko);
  ok(x.ok && sql(`SELECT COUNT(*) FROM stores WHERE id=${toko}`) === '0', 'Toko yang belum dipakai boleh dihapus');
  x = await api(mr, 'master/simpan/produk', { nama_produk: 'X', kode_barang: 'X1', jenis: 'Jual' });
  ok(!x.ok, 'MR tidak bisa mengubah master Produk');

  console.log('\nJS errors: ' + (errors.length ? errors.join('\n') : 'none'));
  ok(errors.length === 0, 'Tidak ada error JavaScript');
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

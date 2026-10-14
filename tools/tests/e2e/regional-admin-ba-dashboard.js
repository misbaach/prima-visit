const { chromium } = require('playwright-core');
const env = require('../lib/env');
const fs = require('fs');
const B = env.BASE + '/index.php';
const AXE = env.axe();
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await chromium.launch(env.browserOptions());
  const errors = [];
  async function login(email, vp) {
    const p = await (await browser.newContext({ viewport: vp || { width: 1366, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForURL(/dashboard/);
    return p;
  }
  const api = (p, url, data) => p.evaluate(([u, d]) => api(u, d), [url, data || {}]);
  const axe = async p => { await p.evaluate(AXE); return p.evaluate(async () => (await axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' '))); };

  const jatim = sql("SELECT GROUP_CONCAT(id ORDER BY id) FROM cities WHERE provinsi_kode='35'");
  ok(jatim === '1,2,4' && sql('SELECT IFNULL(provinsi_kode,"-") FROM cities WHERE id=3') === '32', 'Data: Kediri, Jombang, Surabaya = Jawa Timur; Bandung = Jawa Barat');
  const fajar = await login('fajar.aw@primaderma.id');
  ok((await fajar.textContent('[data-wilayah]')).trim() === 'Wilayah Jawa Timur', 'Header Admin Wilayah: "Wilayah Jawa Timur" (provinsi, bukan kota)');
  const awMain = await fajar.textContent('main');
  ok(await fajar.locator('[data-aw-kpi]').count() === 1 && await fajar.locator('[data-aw-low-stock]').count() === 1 && await fajar.locator('[data-aw-movements]').count() === 1
    && /Menunggu Validasi Anda/.test(awMain), 'Dashboard Admin Wilayah: ringkasan stok, stok perlu perhatian, pergerakan stok, antrean surat');
  const baNames = sql("SELECT u.nama_lengkap FROM users u JOIN roles r ON r.id=u.role_id WHERE r.kode='ba'").split(/\r?\n/);
  const stockText = await fajar.textContent('[data-aw-kpi]') + await fajar.textContent('[data-aw-low-stock]') + await fajar.textContent('[data-aw-movements]');
  const hit = (awMain.match(/Kunjungan Hari Ini|Status Kunjungan|LogBook|Jadwal Tim|Produk Terlaris/g) || []).concat(baNames.filter(n => n && stockText.includes(n)));
  ok(hit.length === 0, 'Dashboard Admin Wilayah tanpa kunjungan, LogBook, jadwal; bagian stok tanpa nama BA' + (hit.length ? ' — ditemukan: ' + hit.join(', ') : ''));
  ok(/Terjual/.test(await fajar.textContent('[data-aw-movements]')), 'Penjualan tampil sebagai pergerakan stok "Terjual"');
  ok(await fajar.locator('#cari-global').count() === 0 && !/kunjungan, LogBook/.test(await fajar.textContent('footer')),
    'Admin Wilayah: tanpa pencarian customer/BA di topbar, footer tanpa "kunjungan, LogBook"');
  const perStore = await fajar.$$eval('[data-aw-low-stock] > ul > li', lis => lis.map(li => ({ n: li.querySelectorAll('ul > li').length, more: (li.querySelector('a[href*="stok?toko="].text-xs') || {}).textContent || '' })));
  const lowTotal = +sql(`SELECT COUNT(*) ${"FROM store_stocks ss JOIN stores s ON s.id=ss.store_id JOIN cities c ON c.id=s.kota_id JOIN products p ON p.id=ss.produk_id WHERE c.provinsi_kode='35' AND s.status_aktif=1 AND p.status_aktif=1 AND p.jenis='Jual' AND ss.stok <= p.batas_stok_minimum"}`);
  const shown = perStore.reduce((t, x) => t + x.n + (+(x.more.match(/\d+/) || [0])[0]), 0);
  ok(perStore.length <= 6 && perStore.every(x => x.n <= 5) && (await fajar.locator('[data-aw-low-stock] p:has-text("toko lain")').count() > 0 || shown === lowTotal),
    `Stok Perlu Perhatian ringkas: maks. 6 toko & 5 produk per toko, sisanya "+N produk lain" (${perStore.map(x => x.n + (x.more ? '+' + x.more.match(/\d+/)[0] : '')).join(', ')})`);
  const jatimLow = "FROM store_stocks ss JOIN stores s ON s.id=ss.store_id JOIN cities c ON c.id=s.kota_id JOIN products p ON p.id=ss.produk_id WHERE c.provinsi_kode='35' AND s.status_aktif=1 AND p.status_aktif=1 AND p.jenis='Jual' AND ss.stok <= p.batas_stok_minimum";
  const kpiVals = await fajar.$$eval('[data-aw-kpi] p.text-2xl', ps => ps.map(p => p.textContent.trim()));
  const expected = [sql("SELECT COUNT(*) FROM stores s JOIN cities c ON c.id=s.kota_id WHERE c.provinsi_kode='35' AND s.status_aktif=1"),
    sql(`SELECT COUNT(*) ${jatimLow} AND ss.stok > 0`), sql(`SELECT COUNT(*) ${jatimLow} AND ss.stok <= 0`)];
  ok(kpiVals.slice(0, 3).join() === expected.join(), `Ringkasan stok sesuai data Jawa Timur (toko, menipis, habis): ${kpiVals.slice(0, 3).join(' / ')}`);
  const lowStores = await fajar.$$eval('[data-aw-low-stock] a[href*="stok?toko="]', as => as.map(a => +a.href.split('toko=')[1]));
  const jatimStores = sql("SELECT s.id FROM stores s JOIN cities c ON c.id=s.kota_id WHERE c.provinsi_kode='35'").split(/\s+/).map(Number);
  ok(lowStores.length > 0 && lowStores.every(id => jatimStores.includes(id)), `Stok perlu perhatian hanya toko Jawa Timur (${lowStores.length} toko)`);
  const moveStores = await fajar.$$eval('[data-aw-movements] li p.text-xs', ps => ps.map(p => p.textContent.split(' · ')[0]));
  const jatimNames = sql("SELECT s.nama_toko FROM stores s JOIN cities c ON c.id=s.kota_id WHERE c.provinsi_kode='35'").split(/\r?\n/);
  ok(moveStores.length > 0 && moveStores.every(n => jatimNames.includes(n)), 'Pergerakan stok hanya dari toko Jawa Timur');
  await fajar.goto(B + '/stok');
  const groups = await fajar.$$eval('#pilih-toko optgroup', g => g.map(x => x.label));
  const nStores = +sql("SELECT COUNT(*) FROM stores s JOIN cities c ON c.id=s.kota_id WHERE c.provinsi_kode='35' AND s.status_aktif=1");
  ok(groups.join(',') === 'Jombang,Kediri,Surabaya' && await fajar.locator('#pilih-toko option').count() === nStores, `Stok Toko: ${nStores} toko dari 3 kota Jawa Timur, tanpa Bandung`);
  await fajar.goto(B + '/stok?toko=5');
  ok(await fajar.$eval('#pilih-toko', s => s.value) !== '5', 'Toko Bandung (provinsi lain) tidak bisa dibuka lewat URL');
  const pid = sql("SELECT id FROM products WHERE jenis='Jual' AND status_aktif=1 LIMIT 1");
  let x = await api(fajar, 'stok/simpan', { store_id: 8, produk_id: pid, jenis: 'Penambahan Manual', jumlah: 2 });
  ok(x.ok, 'Barang masuk di toko Surabaya (kota lain, provinsi sama) berhasil');
  x = await api(fajar, 'stok/simpan', { store_id: 5, produk_id: pid, jenis: 'Penambahan Manual', jumlah: 2 });
  ok(!x.ok, 'Barang masuk di toko Bandung (Jawa Barat) ditolak');
  const bayu = await login('bayu.tl@primaderma.id');
  await bayu.goto(B + '/stok');
  ok((await bayu.$$eval('#pilih-toko optgroup', g => g.map(x => x.label))).join(',') === 'Kediri', 'Team Leader tetap satu kota (Kediri)');

  const keisha = await login('keisha.ba@primaderma.id', { width: 390, height: 844 });
  x = await api(keisha, 'permohonan/simpan', { store_id: 8, keperluan: 'Stok produk jual menipis jelang promo', 'items[0][produk_id]': pid, 'items[0][jumlah]': 6 });
  const sby = sql('SELECT MAX(id) FROM stock_requests');
  const kanya = await login('kanya.tl@primaderma.id');
  const sinta = await login('sinta.mr@primaderma.id');
  await api(kanya, 'permohonan/setujui/' + sby);
  await api(sinta, 'permohonan/setujui/' + sby);
  ok(x.ok && sql(`SELECT CONCAT(status,'|',tahap) FROM stock_requests WHERE id=${sby}`) === 'Menunggu|AW', 'Surat toko Surabaya sampai tahap Admin Wilayah');
  await fajar.goto(B + '/permohonan?status=aksi');
  ok(await fajar.locator(`[data-request-table] tr[data-row] a[href$="lihat/${sby}"]`).count() >= 1, 'Surat Surabaya masuk tab "Perlu tindakan" Admin Wilayah Jawa Timur');
  await fajar.goto(B + '/permohonan/lihat/' + sby);
  ok((await fajar.textContent('[data-surat]')).includes('Admin Wilayah Jawa Timur (Fajar Nugroho)'), 'Surat: "Kepada Admin Wilayah Jawa Timur (Fajar Nugroho)"');
  x = await api(fajar, 'permohonan/setujui/' + sby);
  ok(x.ok && sql(`SELECT tahap FROM stock_requests WHERE id=${sby}`) === 'TOKO', 'Admin Wilayah Jawa Timur menyetujui surat Surabaya');
  const bdgAw = sql("SELECT r.id FROM stock_requests r JOIN stores s ON s.id=r.store_id WHERE s.kota_id=3 LIMIT 1");
  ok((await fajar.goto(B + '/permohonan/lihat/' + bdgAw)).status() === 404, 'Surat Bandung (Jawa Barat) tidak terlihat oleh Admin Wilayah Jawa Timur (404)');
  await keisha.goto(B + '/permohonan/lihat/' + sby);
  await keisha.click('[data-modal-open="#store-sign-modal"]'); await keisha.waitForTimeout(300);
  await keisha.fill('#st-nama', 'Ibu Wati');
  const bx = await keisha.locator('[data-sign-canvas]').boundingBox();
  await keisha.mouse.move(bx.x + 30, bx.y + 100); await keisha.mouse.down();
  for (let i = 0; i <= 40; i++) await keisha.mouse.move(bx.x + 30 + i * 6, bx.y + 90 + Math.sin(i / 3) * 35);
  await keisha.mouse.up();
  await Promise.all([keisha.waitForResponse(r => /ttd_toko/.test(r.url())), keisha.click('#store-sign-modal button[type=submit]')]);
  ok(sql(`SELECT CONCAT(status,'|',penerima) FROM email_log WHERE request_id=${sby} ORDER BY id DESC LIMIT 1`) === 'Disimpan|fajar.aw@primaderma.id', 'Surat Surabaya selesai → email ke Admin Wilayah Jawa Timur (kota tanpa email distributor)');

  const rina = await login('rina.admin@primaderma.id');
  await rina.goto(B + '/pengguna');
  await rina.click('[data-modal-open="#user-modal"]:not([data-fill])');
  await rina.selectOption('#u-role', 'admin_wilayah');
  ok(await rina.isVisible('#u-provinsi') && await rina.isHidden('#u-kota') && await rina.$eval('#u-provinsi', s => s.required), 'Form pengguna: role Admin Wilayah → pilih Provinsi (wajib), kolom Kota disembunyikan');
  await rina.selectOption('#u-role', 'ba');
  ok(await rina.isHidden('#u-provinsi') && await rina.isVisible('#u-kota') && await rina.$eval('#u-kota', s => s.required), 'Role BA → kembali ke Kota (wajib)');
  await rina.goto(B + '/pengguna');
  ok((await rina.textContent(`tr:has-text("fajar.aw@primaderma.id")`)).includes('Prov. Jawa Timur'), 'Daftar pengguna: wilayah Admin Wilayah tampil sebagai provinsi');
  x = await api(rina, 'master/simpan/kota', { nama_kota: 'Malang', kode_kota: 'MLG' });
  ok(!x.ok && x.errors && x.errors.provinsi_kode, 'Tambah kota tanpa provinsi ditolak');
  x = await api(rina, 'master/simpan/kota', { nama_kota: 'Malang', kode_kota: 'MLG', provinsi_kode: '35' });
  ok(x.ok, 'Tambah kota Malang (Jawa Timur)');
  await fajar.goto(B + '/stok');
  await fajar.goto(B + '/dashboard');
  x = await api(rina, 'master/simpan/kota', { id: 3, nama_kota: 'Bandung', kode_kota: 'BDG', provinsi_kode: '35', email_distributor: 'distributor.bandung@example.com' });
  await fajar.goto(B + '/stok');
  ok(x.ok && (await fajar.$$eval('#pilih-toko optgroup', g => g.map(x => x.label))).includes('Bandung'), 'Provinsi kota diubah → wilayah Admin Wilayah ikut berubah tanpa mengubah akunnya');
  await api(rina, 'master/simpan/kota', { id: 3, nama_kota: 'Bandung', kode_kota: 'BDG', provinsi_kode: '32', email_distributor: 'distributor.bandung@example.com' });
  await rina.goto(B + '/master/kota');
  ok(/Provinsi/.test(await rina.textContent('main thead')) && (await rina.textContent('main tbody')).includes('Jawa Barat'), 'Data Master Kota: kolom Provinsi');

  const cust = sql("SELECT c.id, c.no_hp, c.tipe_kulit FROM customers c JOIN logbooks l ON l.customer_id=c.id WHERE c.tipe_kulit IS NOT NULL AND c.kebutuhan_kulit IS NOT NULL GROUP BY c.id HAVING COUNT(*) > 5 ORDER BY COUNT(*) DESC LIMIT 1").split('\t');
  const lastNeed = sql(`SELECT COALESCE(SUBSTRING_INDEX(l.kebutuhan_kulit, ',', 1), l.kebutuhan_lain) FROM logbooks l JOIN visits v ON v.id=l.visit_id WHERE l.customer_id=${cust[0]} AND (l.kebutuhan_kulit IS NOT NULL OR l.kebutuhan_lain IS NOT NULL) ORDER BY v.tanggal DESC, l.id DESC LIMIT 1`);
  const ayu = await login('ayu.ba@primaderma.id');
  await ayu.goto(B + '/logbook/tambah');
  await ayu.fill('#no_hp', cust[1]);
  await ayu.waitForSelector('[data-cust-history]:not(.hidden)');
  await ayu.waitForTimeout(800);
  const f = await ayu.evaluate(() => ({ tipe: (document.querySelector('[name=tipe_kulit]:checked') || {}).value, needs: document.querySelectorAll('[name="kebutuhan[]"]:checked').length, hint: document.querySelector('[data-need-last]').textContent, hintOn: !document.querySelector('[data-need-last]').classList.contains('hidden') }));
  ok(f.tipe === cust[2], `Tipe kulit terisi otomatis (${cust[2]})`);
  ok(f.needs === 0, 'Kebutuhan kulit TIDAK diisi otomatis (semua kosong)');
  ok(f.hintOn && f.hint.includes(lastNeed) && /tanyakan lagi/.test(f.hint), `Kebutuhan terakhir ditampilkan sebagai referensi di bawah label ("${f.hint.slice(0, 50)}…")`);
  ok(/Kebutuhan kulit ditanyakan lagi/.test(await ayu.textContent('[data-found]')), 'Pemberitahuan customer lama menjelaskan kebutuhan ditanyakan lagi');
  const custNeed = sql(`SELECT IFNULL(kebutuhan_kulit,'-') FROM customers WHERE id=${cust[0]}`);
  const sample = sql("SELECT id FROM products WHERE jenis='Sample' AND status_aktif=1 LIMIT 1");
  const w = sql(`SELECT CONCAT(k.provinsi_kode,'|',k.kode,'|',c.kecamatan_kode) FROM customers c JOIN wil_kecamatan kc ON kc.kode=c.kecamatan_kode JOIN wil_kabupaten k ON k.kode=kc.kabupaten_kode WHERE c.id=${cust[0]}`).split('|');
  const base = { no_hp: cust[1], nama_customer: 'Uji Kebutuhan', gender: 'Perempuan', tipe_kulit: cust[2], provinsi_kode: w[0], kabupaten_kode: w[1], kecamatan_kode: w[2],
    jam_kunjungan: '11:00', topik_edukasi: 'Uji kebutuhan kulit', 'items[0][produk_id]': sample, 'items[0][jenis_item]': 'Sample', 'items[0][jumlah]': 2 };
  x = await api(ayu, 'logbook/simpan', base);
  ok(x.ok && sql(`SELECT IFNULL(kebutuhan_kulit,'NULL') FROM logbooks WHERE id=${x.id}`) === 'NULL' && sql(`SELECT IFNULL(kebutuhan_kulit,'-') FROM customers WHERE id=${cust[0]}`) === custNeed,
    'Simpan tanpa kebutuhan: LogBook ini kosong, profil customer tetap menyimpan kebutuhan terakhir');
  x = await api(ayu, 'logbook/simpan', Object.assign({}, base, { 'kebutuhan[0]': 'Jerawat', 'kebutuhan[1]': 'Kulit kusam' }));
  ok(x.ok && sql(`SELECT kebutuhan_kulit FROM logbooks WHERE id=${x.id}`) === 'Jerawat,Kulit kusam' && sql(`SELECT kebutuhan_kulit FROM customers WHERE id=${cust[0]}`) === 'Jerawat,Kulit kusam',
    'Simpan dengan kebutuhan: tercatat di LogBook kunjungan ini & menjadi kebutuhan terakhir customer');

  await ayu.goto(B + '/logbook/tambah');
  await ayu.fill('#no_hp', cust[1]);
  await ayu.waitForSelector('[data-cust-history]:not(.hidden)');
  await ayu.waitForTimeout(600);
  const vis = () => ayu.$$eval('[data-h-visit]', ls => ls.filter(l => !l.classList.contains('hidden')).length);
  ok(await vis() === 3 && /Tampilkan 2 kunjungan lagi/.test(await ayu.textContent('[data-h-toggle]')), 'Ringkas: 3 kunjungan terbaru terlihat, sisanya lewat "Tampilkan 2 kunjungan lagi"');
  await ayu.click('[data-h-toggle]');
  ok(await vis() === 5 && await ayu.getAttribute('[data-h-toggle]', 'aria-expanded') === 'true', 'Tombol membuka 5 kunjungan (aria-expanded)');
  const first = await ayu.textContent('[data-h-visit]');
  ok(/Butuh: Jerawat, Kulit kusam/.test(first) && /Sample:/.test(first) && /tidak beli/.test(first), 'Kunjungan teratas jelas: jenis produk per baris (Beli/Sample/Tester), kebutuhan saat itu, "tidak beli" bila tanpa pembelian');
  ok(await ayu.locator('[data-h-visit] .bg-brand-cream-500').count() >= 1, 'Penanda warna jenis sama dengan label jenis di aplikasi (Sample = krem)');
  const prof = await ayu.textContent('[data-h-profil]');
  ok(prof.includes('Tipe kulit: ' + cust[2]) && /Kebutuhan terakhir \(\d+ \w+\): Jerawat, Kulit kusam/.test(prof), 'Blok profil: tipe kulit + kebutuhan terakhir beserta tanggalnya');
  ok(await ayu.locator('[data-h-fav] li').count() <= 3, '"Sering dibeli" maks. 3 produk');
  ok(/kunjungan/.test(await ayu.textContent('[data-cust-history] dl')) && /total belanja/.test(await ayu.textContent('[data-cust-history] dl')), 'Angka utama satu baris: kunjungan · total belanja · terakhir datang');
  let v = await axe(ayu);
  ok(v.length === 0, 'axe (LogBook + riwayat baru): 0 pelanggaran' + (v.length ? ' — ' + v.join(', ') : ''));

  const store = +sql('SELECT store_id FROM visits WHERE ba_id=10 AND tanggal=CURDATE()');
  sql(`DELETE FROM tester_conditions WHERE store_id=${store} AND produk_id IN (SELECT id FROM (SELECT p.id FROM products p WHERE p.jenis='Tester' AND p.status_aktif=1 ORDER BY p.id LIMIT 2) t)`);
  const ayuM = await login('ayu.ba@primaderma.id', { width: 390, height: 844 });
  await ayuM.goto(B + '/dashboard');
  const order = await ayuM.$$eval('[data-stok-group]', g => g.map(x => x.dataset.stokGroup).join(','));
  ok(order === 'Tester,Jual', 'Urutan: "Kondisi tester" (tugas BA) dulu, lalu "Stok produk jual" (informasi)');
  const total = +sql("SELECT COUNT(*) FROM products WHERE jenis='Tester' AND status_aktif=1");
  const checked = +sql(`SELECT COUNT(*) FROM tester_conditions tc JOIN products p ON p.id=tc.produk_id WHERE tc.store_id=${store} AND p.status_aktif=1 AND p.jenis='Tester'`);
  ok((await ayuM.textContent('[data-tester-progress]')).replace(/\s+/g, ' ').trim() === `Sudah dicek ${checked} dari ${total}`, `Progres jelas: "Sudah dicek ${checked} dari ${total}"`);
  const pills = (await ayuM.textContent('[data-tester-counts]')).replace(/\s+/g, ' ');
  const m = pills.match(/Baik (\d+) Kurang baik (\d+) Belum dicek (\d+)/);
  ok(m && +m[1] + +m[2] + +m[3] === total && +m[3] === total - checked, `Jumlah per kondisi: ${pills.trim()}`);
  ok(/Cek \d+ tester yang belum dicek/.test(await ayuM.textContent('[data-cek-tester]')), 'Tombol utama: "Cek N tester yang belum dicek"');
  await ayuM.click('[data-cek-tester]');
  await ayuM.waitForURL(/stok/);
  const st = await ayuM.evaluate(() => ({ jenis: document.querySelector('[data-filter-jenis][aria-pressed=true]').dataset.filterJenis, status: document.querySelector('[data-status-group]:not(.hidden) [data-filter-status][aria-pressed=true]').dataset.filterStatus,
    rows: [...document.querySelectorAll('#stock-table [data-row]:not(.hidden)')].map(r => r.dataset.fStatus) }));
  ok(st.jenis === 'Tester' && st.status === 'Belum dicek' && st.rows.length === total - checked && st.rows.every(s => s === 'Belum dicek'), 'Tombol membuka Stok Toko langsung pada tester yang belum dicek');
  await ayuM.goto(B + '/dashboard');
  const bad = await ayuM.$$eval('[data-stok-group=Tester] [data-stok-item]', li => li.map(x => x.querySelectorAll('.bg-brand-peach-100').length));
  ok(bad.length <= 3 && bad.every(n => n >= 1), 'Tester bermasalah: masalah tampil sebagai label terpisah (bukan kalimat panjang)');
  const jp = (await ayuM.textContent('[data-jual-counts]')).replace(/\s+/g, ' ');
  const mj = jp.match(/Aman (\d+) Menipis (\d+) Habis (\d+)/);
  ok(mj && +mj[2] === +sql(`SELECT COUNT(*) FROM store_stocks ss JOIN products p ON p.id=ss.produk_id WHERE ss.store_id=${store} AND p.jenis='Jual' AND p.status_aktif=1 AND ss.stok > 0 AND ss.stok <= p.batas_stok_minimum`), `Stok produk jual: ringkasan ${jp.trim()}`);
  ok(/Stok diisi Admin Wilayah/.test(await ayuM.textContent('[data-stok-group=Jual]')), 'Bagian produk jual menjelaskan siapa yang mengisi stok');
  v = await axe(ayuM);
  ok(v.length === 0, 'axe (dashboard BA): 0 pelanggaran' + (v.length ? ' — ' + v.join(', ') : ''));

  console.log('\nJS errors: ' + (errors.length ? errors.join('\n') : 'none'));
  if (errors.length) failures++;
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

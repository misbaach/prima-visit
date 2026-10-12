// Uji perubahan v12: kode barang, stok (tester = kondisi saja; Sample/Jual lihat-saja BA & TL; Admin Wilayah),
// LogBook tanpa validasi, profil customer + wilayah berantai yang bisa dicari, ekspor Excel
const { chromium } = require('playwright-core');
const env = require('../lib/env');
const { execSync } = require('child_process');
const fs = require('fs');
const B = env.BASE + '/index.php';
const AXE = env.axe();
const PHP = JSON.stringify(env.PHP);
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await chromium.launch(env.browserOptions());
  const errors = [];
  async function login(email, vp) {
    const p = await (await browser.newContext({ viewport: vp || { width: 1280, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForURL(/dashboard/);
    return p;
  }
  const post = (p, url, data) => p.evaluate(([u, d]) => api(u, d), [url, data]);
  const axe = async p => { await p.evaluate(AXE); return p.evaluate(async () => (await axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(v => v.id + ' (' + v.nodes[0].target.join(' ') + ')')); };
  const xl = async (p, url) => {
    const r = await p.request.get(B + url);
    const f = env.out('dl_' + Date.now() + '.xlsx');
    fs.writeFileSync(f, await r.body());
    let j;
    try { j = JSON.parse(execSync(PHP + ' ' + JSON.stringify(env.XLSX_DUMP) + ' ' + JSON.stringify(f)).toString()); } catch (e) { j = { error: 'tidak terbaca' }; }
    fs.unlinkSync(f);
    j.ctype = r.headers()['content-type']; j.disp = r.headers()['content-disposition'] || '';
    return j;
  };

  const ad = await login('rina.admin@primaderma.id');
  const aw = await login('fajar.aw@primaderma.id');
  const tl = await login('bayu.tl@primaderma.id');
  const ba = await login('ayu.ba@primaderma.id', { width: 390, height: 844 });
  const store = +sql('SELECT store_id FROM visits WHERE ba_id=10 AND tanggal=CURDATE()');
  const sample = +sql("SELECT id FROM products WHERE jenis='Sample' AND status_aktif=1 ORDER BY id LIMIT 1");
  const tester = +sql("SELECT id FROM products WHERE jenis='Tester' AND status_aktif=1 ORDER BY id LIMIT 1");

  /* ===== 1 & 4. Kode barang ===== */
  ok(sql("SELECT COUNT(*), COUNT(DISTINCT kode_barang), SUM(kode_barang IS NULL OR kode_barang='') FROM products") === '50\t50\t0', 'Semua 50 produk punya kode barang unik');
  await ad.goto(B + '/master/produk');
  ok((await ad.textContent('main table thead')).includes('Kode') && (await ad.textContent('main table tbody')).includes('K00081'), 'Data Master Produk: kolom Kode tampil');
  let r = await post(ad, 'master/simpan/produk', { nama_produk: 'Uji Kode', jenis: 'Sample', satuan: 'sachet', batas_stok_minimum: 5, status_aktif: 1 });
  ok(!r.ok && r.errors && r.errors.kode_barang, 'Kode barang wajib diisi');
  r = await post(ad, 'master/simpan/produk', { kode_barang: 'k00081', nama_produk: 'Uji Kode', jenis: 'Sample', satuan: 'sachet', batas_stok_minimum: 5, status_aktif: 1 });
  ok(!r.ok && /sudah dipakai/.test(r.errors.kode_barang || ''), 'Kode barang harus unik (tidak peka huruf besar/kecil)');
  r = await post(ad, 'master/simpan/produk', { kode_barang: 'sm 99', nama_produk: 'Uji Kode', jenis: 'Sample', satuan: 'sachet', batas_stok_minimum: 5, status_aktif: 1 });
  ok(!r.ok && r.errors.kode_barang, 'Kode barang dengan spasi/karakter aneh ditolak');
  r = await post(ad, 'master/simpan/produk', { kode_barang: 'sm-099', nama_produk: 'Uji Kode', jenis: 'Sample', satuan: 'sachet', batas_stok_minimum: 5, status_aktif: 1 });
  ok(r.ok && sql("SELECT COUNT(*) FROM products WHERE kode_barang='SM-099'") === '1', 'Kode barang baru disimpan dalam huruf besar (SM-099)');
  sql("DELETE FROM products WHERE kode_barang='SM-099'");
  await ba.goto(B + '/stok');
  ok(/(JL|SM|TS)-\d{3}/.test(await ba.textContent('#stock-table')), 'Halaman Stok menampilkan kode barang');
  await ba.goto(B + '/logbook/tambah');
  await ba.click('[data-add-item=Purchase]');
  ok((await ba.$$eval('[data-group=Purchase] [data-item-product] option[value]:not([value=""])', os => os.map(o => o.textContent))).every(t => /^K\d{5} · /.test(t)), 'Form LogBook: pilihan produk diawali kode barang');
  await ad.goto(B + '/permohonan/lihat/' + sql("SELECT id FROM stock_requests ORDER BY id LIMIT 1"));
  const itemTable = await ad.locator('main table', { hasText: 'Nama Produk' }).innerText();
  ok(/No\s+Kode\s+Nama Produk/.test(itemTable) && /(JL|SM|TS)-\d{3}/.test(itemTable), 'Surat permohonan: kolom Kode barang di tabel barang');

  /* ===== 2. Stok (v13): hanya Produk Jual; tester = kondisi oleh BA; Sample tanpa stok ===== */
  const jual = 1;
  ok(sql("SELECT COUNT(*) FROM store_stocks ss JOIN products p ON p.id=ss.produk_id WHERE p.jenis<>'Jual'") === '0', 'Hanya Produk Jual yang punya stok (Tester & Sample tidak)');
  await ba.goto(B + '/stok');
  ok(await ba.locator('[data-modal-open="#stock-modal"]').count() === 0 && await ba.locator('[data-modal-open="#tester-modal"]').count() === 12 && /catat kondisi tester/.test(await ba.textContent('main')),
    'BA di toko jadwalnya: tanpa tombol stok, tombol "Catat kondisi" di 12 tester');
  ok(await ba.locator('[data-filter-jenis=Sample]').count() === 0 && await ba.locator('#stock-table [data-row][data-f-jenis=Sample]').count() === 0, 'Halaman Stok tanpa Sample (tab & baris)');
  await ba.click('[data-filter-jenis=Tester]');
  const testerRows = await ba.$$eval('#stock-table [data-row][data-f-jenis=Tester]', rs => rs.map(r => ({ qty: !!r.querySelector('.text-lg'), status: r.dataset.fStatus, bar: !!r.querySelector('[role=img]') })));
  ok(testerRows.length === 12 && testerRows.every(t => !t.qty && !t.bar && ['Baik', 'Kurang baik', 'Belum dicek'].includes(t.status)), 'Baris tester tanpa jumlah & bilah stok; status Baik / Kurang baik / Belum dicek');
  const otherStore = +sql(`SELECT id FROM stores WHERE kota_id=1 AND id<>${store} LIMIT 1`);
  await ba.goto(B + '/stok?toko=' + otherStore);
  ok(await ba.locator('[data-modal-open="#tester-modal"]').count() === 0 && /toko jadwalmu hari ini/.test(await ba.textContent('main')), 'BA di toko lain: hanya lihat + tautan ke toko jadwalnya');
  // Kondisi tester oleh BA lewat UI (toko jadwal hari ini)
  await ba.goto(B + '/stok?jenis=Tester');
  await ba.locator('[data-modal-open="#tester-modal"]').first().click();
  const tid = +(await ba.inputValue('#tester-modal [name=produk_id]'));
  await ba.locator('#tester-modal label', { hasText: 'Hampir habis' }).click();
  await Promise.all([ba.waitForResponse(x => /kondisi_tester/.test(x.url())), ba.click('#tester-modal button[type=submit]')]);
  await ba.waitForTimeout(200);
  ok(sql(`SELECT CONCAT(isi,'|',dicatat_oleh) FROM tester_conditions WHERE store_id=${store} AND produk_id=${tid}`) === 'Hampir habis|10', 'BA mencatat kondisi tester via UI (tersimpan atas nama BA, toko jadwal hari ini)');
  r = await post(ba, 'stok/kondisi_tester', { store_id: otherStore, produk_id: tester, isi: 'Setengah', wadah: 'Baik', kualitas: 'Baik' });
  ok(r.ok && sql(`SELECT COUNT(*) FROM tester_conditions WHERE store_id=${otherStore} AND produk_id=${tester} AND dicatat_oleh=10`) === '0'
    && sql(`SELECT isi FROM tester_conditions WHERE store_id=${store} AND produk_id=${tester}`) === 'Setengah', 'BA: toko kiriman diabaikan — kondisi selalu untuk toko jadwal hari ini');
  r = await post(ba, 'stok/simpan', { store_id: store, produk_id: jual, jenis: 'Penambahan Manual', jumlah: 5 });
  ok(!r.ok && /izin/.test(r.message), 'BA tidak bisa mengubah stok (403)');
  const rahma = await login('rahma.ba@primaderma.id');
  const sid = sql('SELECT id FROM schedules WHERE ba_id=15 AND tanggal=CURDATE()');
  sql(`UPDATE schedules SET tanggal = tanggal - INTERVAL 400 DAY WHERE id=${sid}`);
  r = await post(rahma, 'stok/kondisi_tester', { produk_id: tester, isi: 'Habis', wadah: 'Baik', kualitas: 'Baik' });
  sql(`UPDATE schedules SET tanggal = tanggal + INTERVAL 400 DAY WHERE id=${sid}`);
  ok(!r.ok && /jadwal/.test(r.message), 'BA tanpa jadwal hari ini tidak bisa mencatat kondisi tester');
  await tl.goto(B + '/stok');
  const r1 = await post(tl, 'stok/simpan', { store_id: store, produk_id: jual, jenis: 'Penambahan Manual', jumlah: 5 });
  const r2 = await post(tl, 'stok/kondisi_tester', { store_id: store, produk_id: tester, isi: 'Habis', wadah: 'Baik', kualitas: 'Baik' });
  ok(await tl.locator('[data-modal-open="#stock-modal"], [data-modal-open="#tester-modal"]').count() === 0 && !r1.ok && !r2.ok, 'TL: hanya lihat — server menolak ubah stok & kondisi tester');

  // Admin Wilayah: hanya stok Produk Jual (barang masuk & stok opname)
  const s0 = +sql(`SELECT stok FROM store_stocks WHERE store_id=${store} AND produk_id=${jual}`);
  r = await post(aw, 'stok/simpan', { store_id: store, produk_id: jual, jenis: 'Penambahan Manual', jumlah: 5 });
  ok(r.ok && +sql(`SELECT stok FROM store_stocks WHERE store_id=${store} AND produk_id=${jual}`) === s0 + 5, 'Admin Wilayah: barang masuk Produk Jual (+5)');
  r = await post(aw, 'stok/simpan', { store_id: store, produk_id: jual, jenis: 'Stok Opname', jumlah: s0 - 3 });
  ok(r.ok && +sql(`SELECT stok FROM store_stocks WHERE store_id=${store} AND produk_id=${jual}`) === s0 - 3 && /selisih -8/.test(r.message)
    && /^Stok opname: fisik/.test(sql(`SELECT catatan FROM stock_movements WHERE store_id=${store} AND produk_id=${jual} ORDER BY id DESC LIMIT 1`)), 'Stok opname: isi jumlah fisik → stok = fisik, selisih −8 tercatat');
  const nMov = sql('SELECT COUNT(*) FROM stock_movements');
  r = await post(aw, 'stok/simpan', { store_id: store, produk_id: jual, jenis: 'Stok Opname', jumlah: s0 - 3 });
  ok(r.ok && /sudah sesuai/.test(r.message) && sql('SELECT COUNT(*) FROM stock_movements') === nMov, 'Stok opname tanpa selisih: "sudah sesuai", tidak ada riwayat baru');
  r = await post(aw, 'stok/simpan', { store_id: store, produk_id: sample, jenis: 'Penambahan Manual', jumlah: 5 });
  const rT = await post(aw, 'stok/simpan', { store_id: store, produk_id: tester, jenis: 'Penambahan Manual', jumlah: 1 });
  ok(!r.ok && !rT.ok && /hanya dicatat untuk Produk Jual/.test(r.message), 'Stok Sample & Tester tidak bisa diubah (hanya Produk Jual)');
  r = await post(aw, 'stok/simpan', { store_id: 5, produk_id: jual, jenis: 'Penambahan Manual', jumlah: 5 });
  ok(!r.ok, 'Admin Wilayah Kediri tidak bisa mengubah stok toko Bandung');
  r = await post(aw, 'stok/kondisi_tester', { store_id: store, produk_id: tester, isi: 'Habis', wadah: 'Baik', kualitas: 'Baik' });
  ok(!r.ok && /izin/.test(r.message), 'Admin Wilayah tidak lagi mencatat kondisi tester');
  r = await post(ad, 'stok/simpan', { store_id: 5, produk_id: jual, jenis: 'Penambahan Manual', jumlah: 1 });
  ok(!r.ok && /izin/.test(r.message), 'Admin pusat tidak lagi mengubah stok — hanya Admin Wilayah (v14)');
  await aw.goto(B + '/stok');
  const awStores = await aw.$$eval('#pilih-toko option', os => os.map(o => o.value));
  ok(awStores.length === +sql("SELECT COUNT(*) FROM stores s JOIN cities c ON c.id=s.kota_id WHERE c.provinsi_kode='35' AND s.status_aktif=1") && await aw.locator('[data-modal-open="#tester-modal"]').count() === 0
    && await aw.locator('#stock-table [data-modal-open="#stock-modal"][data-title="Stok Opname"]').count() === 22, 'Admin Wilayah (provinsi Jawa Timur): semua toko Kediri, Jombang, Surabaya — tanpa Bandung; tombol stok opname di 22 produk jual; tanpa tombol kondisi tester');
  let v = await axe(aw);
  ok(v.length === 0, 'axe Stok (Admin Wilayah): 0 pelanggaran' + (v.length ? ' — ' + v.join(', ') : ''));

  // v15: penjualan tidak boleh melebihi stok toko (mencegah stok minus)
  sql(`UPDATE store_stocks SET stok=1 WHERE store_id=${store} AND produk_id=${jual}`);
  const nSampleRows = sql(`SELECT COUNT(*) FROM store_stocks WHERE store_id=${store} AND produk_id=${sample}`);
  const nLb = sql('SELECT COUNT(*) FROM logbooks');
  const lbData = (qty) => ({ no_hp: '0812-6666-0001', nama_customer: 'Uji Stok', gender: 'Perempuan', provinsi_kode: '35', kabupaten_kode: '35.71', kecamatan_kode: '35.71.01',
    jam_kunjungan: '10:00', topik_edukasi: 'Uji stok', 'items[0][produk_id]': jual, 'items[0][jenis_item]': 'Purchase', 'items[0][jumlah]': qty,
    'items[1][produk_id]': sample, 'items[1][jenis_item]': 'Sample', 'items[1][jumlah]': 5 });
  r = await post(ba, 'logbook/simpan', lbData(3));
  ok(!r.ok && /tinggal 1/.test(r.message) && r.stock && r.stock[0].sisa === 1 && +sql(`SELECT stok FROM store_stocks WHERE store_id=${store} AND produk_id=${jual}`) === 1 && sql('SELECT COUNT(*) FROM logbooks') === nLb,
    'Beli 3 saat stok 1: ditolak server ("tinggal 1"), stok & LogBook tidak berubah');
  r = await post(ba, 'logbook/simpan', lbData(1));
  ok(r.ok && +sql(`SELECT stok FROM store_stocks WHERE store_id=${store} AND produk_id=${jual}`) === 0, 'Beli 1 saat stok 1: tersimpan, stok jadi 0 (tidak minus)');
  ok(sql(`SELECT COUNT(*) FROM store_stocks WHERE store_id=${store} AND produk_id=${sample}`) === nSampleRows && sql(`SELECT COUNT(*) FROM stock_movements WHERE referensi_id=${r.id} AND produk_id=${sample}`) === '0',
    'Sample di LogBook hanya tercatat jumlahnya (tanpa stok/riwayat stok)');
  r = await post(ba, 'logbook/simpan', lbData(1));
  ok(!r.ok && /habis/.test(r.message), 'Stok 0: produk tidak bisa dijual ("habis")');
  // Data lama yang sudah minus tetap ditandai untuk stok opname
  sql(`UPDATE store_stocks SET stok=-2 WHERE store_id=${store} AND produk_id=${jual}`);
  await aw.goto(B + '/stok?toko=' + store);
  ok((await aw.textContent(`[data-row][data-produk="${jual}"]`)).includes('perlu stok opname') && /perlu stok opname/.test(await aw.textContent('[data-stock-summary]')), 'Stok minus (data lama) ditandai "perlu stok opname"');
  r = await post(aw, 'stok/simpan', { store_id: store, produk_id: jual, jenis: 'Stok Opname', jumlah: 0 });
  ok(r.ok && +sql(`SELECT stok FROM store_stocks WHERE store_id=${store} AND produk_id=${jual}`) === 0, 'Stok opname fisik 0 menutup selisih (−2 → 0)');
  await ba.goto(B + '/logbook/tambah');
  await ba.click('[data-add-item=Purchase]');
  ok(await ba.locator(`[data-group=Purchase] option[value="${jual}"][disabled]`).count() === 1 && /stok habis/.test(await ba.textContent(`[data-group=Purchase] option[value="${jual}"]`)),
    'Form LogBook: produk jual stok 0 tidak bisa dipilih ("stok habis")');
  sql(`UPDATE store_stocks SET stok=3 WHERE store_id=${store} AND produk_id=${jual}`);
  await ba.goto(B + '/logbook/tambah');
  await ba.click('[data-add-item=Purchase]');
  await ba.selectOption('[data-group=Purchase] [data-item-product]', String(jual));
  await ba.fill('[data-group=Purchase] [data-item-qty]', '4'); await ba.dispatchEvent('[data-group=Purchase] [data-item-qty]', 'input');
  const note = await ba.textContent('[data-group=Purchase] [data-item-note]');
  ok(/tinggal 3/.test(note) && await ba.locator('[data-group=Purchase] .border-red-300, [data-group=Purchase] [data-item-row].border-red-300').count() === 1, 'Jumlah melebihi stok: peringatan merah "tinggal 3"');

  // Tester berisi "Habis" tidak bisa dipilih di LogBook
  sql(`INSERT INTO tester_conditions (store_id, produk_id, isi, wadah, kualitas, dicatat_oleh, dicatat_pada) VALUES (${store}, ${tester}, 'Habis', 'Baik', 'Baik', 6, NOW()) ON DUPLICATE KEY UPDATE isi='Habis'`);
  await ba.goto(B + '/logbook/tambah');
  await ba.click('[data-add-item=Tester]');
  const tOpts = await ba.$$eval('[data-group=Tester] [data-item-product] option[value]:not([value=""])', os => os.map(o => +o.value));
  ok(!tOpts.includes(tester) && tOpts.length >= 1 && await ba.locator('[data-group=Tester] option[disabled]').count() === 0, 'Form LogBook: tester berisi "Habis" tidak ditampilkan; tester lain selalu bisa dipilih (tanpa stok)');

  /* ===== Role Admin Wilayah ===== */
  r = await post(ad, 'pengguna/simpan', { nama_lengkap: 'AW Uji', email: 'aw.uji@primaderma.id', role: 'admin_wilayah', password: 'Rahasia123', status_aktif: 1 });
  ok(!r.ok && r.errors && r.errors.provinsi_kode, 'Admin Wilayah wajib punya provinsi (v16: skala provinsi)');
  r = await post(ad, 'pengguna/simpan', { nama_lengkap: 'AW Uji', email: 'aw.uji@primaderma.id', role: 'admin_wilayah', provinsi_kode: '32', password: 'Rahasia123', status_aktif: 1 });
  ok(r.ok && sql("SELECT r.kode FROM users u JOIN roles r ON r.id=u.role_id WHERE u.email='aw.uji@primaderma.id'") === 'admin_wilayah', 'Admin membuat akun Admin Wilayah (provinsi Jawa Barat)');
  const awb = await (await browser.newContext()).newPage();
  await awb.goto(B + '/login'); await awb.fill('#email', 'aw.uji@primaderma.id'); await awb.fill('#password', 'Rahasia123'); await awb.click('button[type=submit]'); await awb.waitForURL(/akun\/password/);
  ok(await awb.isVisible('[data-wajib-ganti]'), 'Akun baru dari Admin: wajib ganti kata sandi saat pertama masuk (keamanan v18)');
  sql("UPDATE users SET wajib_ganti_sandi=0 WHERE email='aw.uji@primaderma.id'");
  await awb.goto(B + '/stok');
  ok((await awb.$$eval('#pilih-toko option', os => os.map(o => o.textContent))).every(t => !/Anggun|Galuh|Anita|Putro|Galaxy/.test(t)), 'Admin Wilayah Jawa Barat hanya melihat toko di Jawa Barat (Bandung)');
  await awb.context().close();
  sql("DELETE FROM users WHERE email='aw.uji@primaderma.id'");
  await ad.goto(B + '/permission');
  const permText = await ad.textContent('main');
  ok(/Catat kondisi tester/.test(permText) && !/Setujui \/ tolak LogBook/.test(permText) && /Admin Wilayah/.test(permText), 'Matriks permission: ada role Admin Wilayah & "Catat kondisi tester", tanpa permission validasi');

  /* ===== 3a. LogBook tanpa validasi ===== */
  for (const [who, p] of [['Admin', ad], ['TL', tl]]) {
    await p.goto(B + '/dashboard');
    const noMenu = (await p.locator('#sidebar a[href*="validasi"]').count()) === 0;
    const html = await p.textContent('main');
    ok(noMenu && !/Menunggu validasi|Riwayat Validasi/i.test(html) && /LogBook Terbaru/.test(html), `${who}: tidak ada menu/antrean validasi; dashboard menampilkan "LogBook Terbaru"`);
  }
  ok((await ad.request.get(B + '/validasi')).status() === 404 && (await ad.request.post(B + '/validasi/putuskan')).status() !== 200, 'Halaman & endpoint validasi sudah dihapus');
  ok(sql("SELECT COUNT(*) FROM logbooks WHERE status_validasi<>'Valid'") === '0', 'Semua LogBook lama berstatus Valid');
  ok(!/LogBook menunggu validasi|entri LogBook.*ditolak/i.test(await ad.textContent('[data-notif], header')), 'Notifikasi tanpa "LogBook menunggu validasi" / "LogBook ditolak"');

  /* ===== 3b. Data customer: validasi server ===== */
  const base = { no_hp: '0812-7777-0001', nama_customer: 'Uji Profil', gender: 'Perempuan', provinsi_kode: '35', kabupaten_kode: '35.71', kecamatan_kode: '35.71.01',
    jam_kunjungan: '10:00', topik_edukasi: 'Uji profil customer', 'items[0][produk_id]': sample, 'items[0][jenis_item]': 'Sample', 'items[0][jumlah]': 1 };
  const without = k => { const o = Object.assign({}, base); delete o[k]; return o; };
  r = await post(ba, 'logbook/simpan', without('gender'));
  ok(!r.ok && r.errors.gender, 'Gender wajib');
  r = await post(ba, 'logbook/simpan', without('kecamatan_kode'));
  ok(!r.ok && r.errors.kecamatan_kode, 'Kecamatan wajib');
  r = await post(ba, 'logbook/simpan', Object.assign({}, base, { kabupaten_kode: '35.06' }));
  ok(!r.ok && r.errors.kecamatan_kode, 'Kecamatan harus sesuai kabupaten/kota & provinsi');
  r = await post(ba, 'logbook/simpan', Object.assign({}, base, { tanggal_lahir: '2099-01-01' }));
  ok(!r.ok && r.errors.tanggal_lahir, 'Tanggal lahir tidak boleh di masa depan');
  r = await post(ba, 'logbook/simpan', Object.assign({}, base, { tipe_kulit: 'Bersisik' }));
  ok(!r.ok && r.errors.tipe_kulit, 'Tipe kulit di luar daftar ditolak');

  /* ===== 3c. Form LogBook lewat UI: dropdown wilayah yang bisa dicari ===== */
  await ba.goto(B + '/logbook/tambah');
  const hp = '0813-5555-' + String(Date.now()).slice(-4);
  await ba.fill('#no_hp', hp);
  await ba.waitForSelector('[data-new]:not(.hidden)');
  await ba.fill('#nama_customer', 'Dina <b>Uji</b>');
  await ba.check('input[name=gender][value=Perempuan]');
  await ba.fill('#tanggal_lahir', '1995-04-12');
  ok(await ba.getAttribute('#provinsi_kode-cb', 'role') === 'combobox' && await ba.isDisabled('#kabupaten_kode-cb'), 'Provinsi = combobox; Kota/Kabupaten nonaktif sampai provinsi dipilih');
  await ba.click('#provinsi_kode-cb'); await ba.keyboard.type('jawa ti');
  ok(await ba.getAttribute('#provinsi_kode-cb', 'aria-expanded') === 'true' && (await ba.$$eval('#provinsi_kode-list [role=option]', l => l.map(x => x.textContent))).join() === 'Jawa Timur', 'Ketik "jawa ti" → hanya Jawa Timur');
  await ba.keyboard.press('Enter');
  await ba.waitForFunction(() => !document.getElementById('kabupaten_kode').disabled);
  await ba.click('#kabupaten_kode-cb'); await ba.keyboard.type('kota kediri'); await ba.keyboard.press('Enter');
  await ba.waitForFunction(() => !document.getElementById('kecamatan_kode').disabled);
  await ba.click('#kecamatan_kode-cb'); await ba.keyboard.type('mojo');
  await ba.keyboard.press('ArrowDown'); await ba.keyboard.press('ArrowUp'); await ba.keyboard.press('Enter');
  ok(await ba.evaluate(() => [provinsi_kode.value, kabupaten_kode.value, kecamatan_kode.value].join('/')) === '35/35.71/35.71.01', 'Wilayah terpilih: Jawa Timur / Kota Kediri / Mojoroto');
  await ba.fill('#alamat', 'Jl. Uji No. 5');
  await ba.check('input[name=tipe_kulit][value=Kombinasi]');
  await ba.check('input[name="kebutuhan[]"][value=Jerawat]');
  await ba.check('input[name="kebutuhan[]"][value="Perlindungan UV"]');
  await ba.fill('#skincare_sebelumnya', 'Sabun <img src=x onerror=window.__xs=1>');
  await ba.fill('#topik_edukasi', 'Uji profil customer lewat form');
  await ba.click('[data-add-item=Sample]');
  await ba.selectOption('[data-group=Sample] [data-item-product]', String(sample));
  v = await axe(ba);
  ok(v.length === 0, 'axe form LogBook (combobox terbuka/tertutup): 0 pelanggaran' + (v.length ? ' — ' + v.join(', ') : ''));
  const [resp] = await Promise.all([ba.waitForResponse(x => /logbook\/simpan/.test(x.url())), ba.click('form [type=submit]')]);
  const saved = await resp.json();
  ok(saved.ok, 'LogBook lewat UI tersimpan' + (saved.ok ? '' : ' — ' + saved.message + ' ' + JSON.stringify(saved.errors)));
  const row = sql(`SELECT CONCAT_WS('|', c.gender, c.tanggal_lahir, c.tipe_kulit, c.kebutuhan_kulit, c.kecamatan_kode, c.alamat, l.kecamatan_kode, l.status_validasi) FROM logbooks l JOIN customers c ON c.id=l.customer_id WHERE l.id=${saved.id}`);
  ok(row === 'Perempuan|1995-04-12|Kombinasi|Jerawat,Perlindungan UV|35.71.01|Jl. Uji No. 5|35.71.01|Valid', 'Profil customer & wilayah tersimpan; LogBook langsung Valid (' + row + ')');

  // Customer berikutnya: provinsi & kota tetap, kecamatan kosong
  await ba.click('[data-next]');
  await ba.waitForFunction(() => !document.getElementById('kecamatan_kode').disabled);
  ok(await ba.evaluate(() => [provinsi_kode.value, kabupaten_kode.value, kecamatan_kode.value].join('/')) === '35/35.71/', '"Customer berikutnya": provinsi & kota tetap terpilih, kecamatan dikosongkan');

  // Customer lama: semua data terisi otomatis
  await ba.fill('#no_hp', hp);
  await ba.waitForSelector('[data-found]:not(.hidden)');
  await ba.waitForFunction(() => document.getElementById('kecamatan_kode').value === '35.71.01', null, { timeout: 5000 }).catch(() => {});
  const auto = await ba.evaluate(() => ({
    gender: (document.querySelector('[name=gender]:checked') || {}).value, tgl: tanggal_lahir.value, kulit: (document.querySelector('[name=tipe_kulit]:checked') || {}).value,
    needs: [...document.querySelectorAll('[name="kebutuhan[]"]:checked')].map(c => c.value).join(','), wil: document.getElementById('kecamatan_kode-cb').value + ', ' + document.getElementById('kabupaten_kode-cb').value,
    skin: skincare_sebelumnya.value }));
  ok(auto.gender === 'Perempuan' && auto.tgl === '1995-04-12' && auto.kulit === 'Kombinasi' && auto.needs === '' && auto.wil === 'Mojoroto, Kota Kediri' && auto.skin.startsWith('Sabun'),
    'Customer lama: gender, tgl lahir, tipe kulit, skincare, dan wilayah terisi otomatis; kebutuhan kulit TIDAK (v16, ditanyakan ulang)');

  // Drawer detail (TL) & XSS
  await tl.goto(B + '/logbook?q=' + encodeURIComponent('Dina'));
  await tl.click(`[data-lb-open*='"id":${saved.id},']`);
  const drawer = await tl.textContent('#lb-drawer');
  ok(/Perempuan · \d+ th/.test(drawer) && drawer.includes('Kombinasi') && drawer.includes('Perlindungan UV') && drawer.includes('Kec. Mojoroto, Kota Kediri, Jawa Timur') && drawer.includes('<img src=x') && !(await tl.evaluate(() => window.__xs)),
    'Drawer: profil customer & alamat lengkap tampil; isian ber-HTML tetap teks');
  ok(!/Tolak|Setujui|validasi/i.test(drawer), 'Drawer tanpa tombol setujui/tolak');

  /* ===== 5. Ekspor Excel ===== */
  const exports = ['logbook/export?dari=2020-01-01', 'laporan/export?periode=30', 'performa/export', 'riwayat/kunjungan_export', 'master/export/produk', 'master/export/toko', 'master/export/kota', 'master/export/ba'];
  for (const u of exports) {
    const j = await xl(ad, '/' + u);
    ok(/spreadsheetml/.test(j.ctype) && /\.xlsx"/.test(j.disp) && !j.error && j.header.length > 2 && j.freeze === 'A2' && /^A1:/.test(j.filter) && j.formulas === 0,
      `Ekspor ${u.split('?')[0]} → .xlsx (${j.header ? j.header.length : 0} kolom, ${j.rows ? j.rows.length : 0} baris, header dibekukan + filter)`);
  }
  const lbx = await xl(ad, '/logbook/export?dari=2020-01-01');
  ok(['Gender', 'Tanggal Lahir', 'Tipe Kulit', 'Kebutuhan Kulit', 'Skincare Sebelumnya', 'Kecamatan', 'Kabupaten/Kota', 'Provinsi'].every(h => lbx.header.includes(h)) && !lbx.header.some(h => /Status|Validator|Penolakan/.test(h)),
    'Ekspor LogBook: kolom profil customer & wilayah; tanpa kolom status/validasi');
  const px = await xl(ad, '/master/export/produk');
  ok(px.header[0] === 'Kode Barang' && px.rows.every(rw => /^(K\d{5}|TS-\d{3}|SM-\d{3})$/.test(rw[0])), 'Ekspor Produk: kolom pertama Kode Barang');
  const perf = await xl(ad, '/performa/export');
  ok(!perf.header.some(h => /Valid|Ditolak|Pending/.test(h)), 'Ekspor Performa tanpa kolom validasi');
  await ad.goto(B + '/logbook');
  ok(/Ekspor Excel/.test(await ad.textContent('main')) && !/CSV/.test(await ad.textContent('main')), 'Tombol berlabel "Ekspor Excel"');

  /* ===== Dashboard BA: stok perlu perhatian (tetap) ===== */
  await ba.goto(B + '/dashboard');
  const groups = await ba.$$eval('[data-stok-group]', gs => gs.map(g => ({ j: g.dataset.stokGroup, n: g.querySelectorAll('[data-stok-item]').length })));
  const dashQty = await ba.$$eval('[data-stok-group=Tester] [data-stok-item]', li => li.filter(x => /pcs/.test(x.textContent)).length);
  ok(groups.map(g => g.j).join() === 'Tester,Jual' && groups.every(g => g.n <= 3) && dashQty === 0,
    'Dashboard BA: 2 bagian (Kondisi tester dulu, lalu Stok produk jual; maks. 3), tester tanpa angka stok');

  /* ===== Tanda tangan surat tetap di tengah ===== */
  const approved = sql("SELECT id FROM stock_requests WHERE ba_id=10 AND status='Disetujui' LIMIT 1");
  await ba.goto(B + '/permohonan/lihat/' + approved);
  const g = await ba.evaluate(() => {
    const img = document.querySelector('img[alt^="Tanda tangan"]'), td = img.closest('td'), name = td.querySelector('div[style*="underline"]');
    const a = img.getBoundingClientRect(), rg = document.createRange(); rg.selectNodeContents(name); const t = rg.getBoundingClientRect();
    return Math.abs((a.left + a.width / 2) - (t.left + t.width / 2));
  });
  ok(g < 3, `Surat: tanda tangan tetap di tengah (selisih ${g.toFixed(1)}px)`);

  console.log('\nJS errors: ' + (errors.length ? errors.join('\n') : 'none'));
  if (errors.length) failures++;
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

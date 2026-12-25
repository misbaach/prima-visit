// Sinkron penjualan POS Primaderma Center dari Jubelio (migrasi 069, docs/RANCANGAN-PDC.md §4). API dibaca dari berkas
// tiruan yang ditulis suite ini ke tools/tests/.storage/jubelio/ (PF_JUBELIO_BASE di run.sh) — tidak pernah memanggil Jubelio.
// Keputusan 11 Des 2026: hanya kanal JUBELIO-POS, customer hanya pembeli bernomor valid (08…), 1 nomor = 1 customer, nomor
// tersamar bukan customer, customer lama hanya diisi kolom kosong, nama HURUF BESAR, kode customer baru SDA-PDC-…. Keputusan 12 Des 2026:
// angka kunjungan/belanja di customers hanya retail — belanja PDC di customer_toko toko PDC (070); barang PDC cukup kode & nama Jubelio;
// Data Customer = buku bersama (071): semua peran (lapangan & PDC) melihat semua customer & riwayatnya, hanya Admin mengubah.
const { execFileSync } = require('child_process');
const fs = require('fs');
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

const DIR = env.STORAGE + 'jubelio/';
const put = (name, data) => fs.writeFileSync(DIR + name + '.json', JSON.stringify(data));
/** Waktu ISO UTC `days` hari lalu pukul `hour` WIB */
const ago = (days, hour = 10) => { const d = new Date(Date.now() - days * 86400000); d.setUTCHours(hour - 7, 0, 0, 0); return d.toISOString(); };
const ANI = '081270000001', TIGA = '081270000007';

(async () => {
  fs.mkdirSync(DIR, { recursive: true });
  for (const f of fs.readdirSync(DIR)) fs.unlinkSync(DIR + f);
  const PRODUCT = sql("SELECT kode_barang FROM products WHERE kode_barang <> '' ORDER BY id LIMIT 1");
  const [LAMA, LAMA_HP, LAMA_KODE, LAMA_NAMA, LAMA_N, LAMA_RP] = sql(`SELECT id, no_hp, kode, nama_customer, kunjungan, total_belanja FROM customers
    WHERE kode IS NOT NULL AND no_hp REGEXP '^08[0-9]{8,11}$' ORDER BY id LIMIT 1`).split('\t');
  sql(`UPDATE customers SET gender = NULL WHERE id = ${LAMA}`);

  // ---------------------------------------------------------------- data Jubelio tiruan
  const orders = [];
  function order(id, days, detail, channel = 'JUBELIO-POS', modified = null) {
    const row = { salesorder_id: id, salesorder_no: 'SO-' + id, channel_name: channel, store_name: channel, transaction_date: ago(days),
      last_modified: modified || ago(days, 11), internal_status: 'COMPLETED' };
    orders.push(row);
    if (detail) put('sales_orders_' + id, Object.assign({ salesorder_id: id, salesorder_no: 'SO-' + id, transaction_date: row.transaction_date,
      last_modified: row.last_modified, items: [] }, detail));
  }
  const item = (amount, qty = 1) => ({ item_code: PRODUCT, item_name: 'Produk uji', qty: 0, qty_in_base: qty, price: amount / qty, disc_amount: 0, amount });
  order(9001, 1, { contact_id: 501, customer_name: 'ani  pdc', customer_phone: '+62 812-7000-0001', grand_total: 150000, items: [item(150000, 2)] });
  order(9002, 2, { contact_id: 501, customer_name: 'Ani Pdc', customer_phone: '6281270000001', grand_total: 50000,
    items: [Object.assign(item(50000), { item_code: 'PD000101-' + PRODUCT })] });   // SKU Jubelio: <kode grup>-<kode barang>
  order(9003, 1, { contact_id: 503, customer_name: 'Pembeli Tersamar', customer_phone: '62812****0003', grand_total: 70000 });
  order(9004, 1, null, 'SHOPEE');   // marketplace: detail tidak pernah dibaca (berkasnya tidak ada → sinkron gagal bila dibaca)
  order(9005, 2, { contact_id: 505, customer_name: 'dari kontak', grand_total: 40000 });
  order(9006, 1, { contact_id: 506, customer_name: 'Nama Lain Jubelio', grand_total: 25000 });
  order(9007, 20, { contact_id: 507, customer_name: 'Riwayat Tiga', customer_phone: TIGA, grand_total: 30000 });
  const list = () => put('sales_orders_completed', { data: orders, totalCount: orders.length });
  list();
  put('contacts_501', { contact_id: 501, contact_name: 'ANI PDC', mobile: '6281270000001' });
  put('contacts_503', { contact_id: 503, contact_name: 'Pembeli Tersamar', mobile: '62812****0003', phone: '' });
  put('contacts_505', { contact_id: 505, contact_name: 'dari kontak', mobile: '6285770000005', b_sex: 'P', b_birthday: '1995-03-04T00:00:00.000Z' });
  put('contacts_506', { contact_id: 506, contact_name: 'Nama Lain Jubelio', mobile: '62' + LAMA_HP.slice(1), b_sex: 'L' });

  // ---------------------------------------------------------------- tanpa toko PDC: gagal & tercatat
  let out = env.cron('jubelio');
  ok(/GAGAL sinkron Jubelio: Toko Primaderma Center belum dibuat/.test(out) && sql("SELECT status FROM jubelio_sync_runs WHERE jenis = 'penjualan' ORDER BY id DESC LIMIT 1") === 'gagal',
    'Tanpa toko PDC: sinkron gagal & tercatat — ' + out.trim().split('\n').pop());

  const browser = await env.launch();
  const errors = [];
  async function login(email) {
    const p = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await env.afterLogin(p);
    return p;
  }
  const rina = await login('rina.admin@primaderma.id');
  const KOTA = sql('SELECT id FROM cities ORDER BY id LIMIT 1');
  let r = await env.api(rina, 'pdc/simpan_toko', { nama_toko: 'Primaderma Center', kode: 'PDC', kota_id: KOTA,
    retailer_id: sql('SELECT id FROM retailers ORDER BY id LIMIT 1') });
  const PDC = sql("SELECT id FROM stores WHERE unit = 'pdc'");
  ok(r.ok && PDC !== '', 'Admin membuat toko PDC');

  // ---------------------------------------------------------------- sinkron pertama (Cron)
  out = env.cron('jubelio');
  ok(/Order POS baru 6, diperbarui 0, customer baru 3, tanpa nomor HP valid 1\./.test(out), 'Sinkron 1: 6 order POS, 3 customer baru, 1 tanpa nomor — '
    + out.trim().split('\n').pop());
  ok(sql('SELECT GROUP_CONCAT(salesorder_id ORDER BY salesorder_id) FROM jubelio_orders') === '9001,9002,9003,9005,9006,9007',
    'Order marketplace (SHOPEE) tidak ditarik; order 20 hari lalu ikut lewat riwayat bertahap');
  const ani = sql(`SELECT CONCAT_WS('|', id, kode, nama_customer, kunjungan, total_belanja, bergabung_via, bergabung_pada, IFNULL(terakhir_store_id, '-'),
    IFNULL(terakhir_datang, '-')) FROM customers WHERE no_hp = '${ANI}'`).split('|');
  const pdcSum = id => sql(`SELECT CONCAT_WS('|', kunjungan, total_belanja) FROM customer_toko WHERE customer_id = ${id} AND store_id = ${PDC}`);
  const fieldSum = id => sql(`SELECT CONCAT_WS('|', kunjungan, total_belanja) FROM customers WHERE id = ${id}`);
  const lastPos = id => sql(`SELECT MAX(DATE(tanggal)) FROM jubelio_orders WHERE customer_id = ${id}`);
  ok(/^SDA-PDC-\d{6}$/.test(ani[1]), 'Kode customer PDC berawalan SDA-PDC (bukan dari kode kota) — ' + ani[1]);
  ok(ani[2] === 'ANI PDC' && ani[5] === 'Jubelio' && sql(`SELECT COUNT(*) FROM customers WHERE no_hp = '${ANI}'`) === '1',
    '1 nomor = 1 customer: dua order → satu customer, nama HURUF BESAR, bergabung via Jubelio');
  ok(ani[6] === sql('SELECT DATE(tanggal) FROM jubelio_orders WHERE salesorder_id = 9002') && ani[7] === PDC && ani[8] === lastPos(ani[0]),
    'Tanggal bergabung = transaksi POS pertama; terakhir datang = transaksi POS terakhir di toko PDC (riwayat mundur tidak menggantinya)');
  ok(pdcSum(ani[0]) === '2|200000' && ani[3] === '0' && ani[4] === '0',
    'Belanja PDC tercatat di toko PDC (2×, 200.000); angka retail customer tetap 0');
  ok(sql("SELECT CONCAT_WS('|', qty, jumlah, kode_barang) FROM jubelio_order_items WHERE salesorder_id = 9001") === '2.00|150000|' + PRODUCT
    && sql('SELECT kode_barang FROM jubelio_order_items WHERE salesorder_id = 9002') === 'PD000101-' + PRODUCT,
    'Barang order: jumlah dari qty_in_base, kode barang Jubelio disimpan apa adanya');
  ok(sql("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'jubelio_order_items' AND column_name = 'product_id'") === '0',
    'Barang PDC tidak ditautkan ke Master Produk retail (kolom product_id tidak ada)');
  ok(sql('SELECT IFNULL(customer_id, 0) FROM jubelio_orders WHERE salesorder_id = 9003') === '0'
    && sql("SELECT COUNT(*) FROM customers WHERE no_hp LIKE '%0003'") === '0', 'Nomor tersamar marketplace bukan customer');
  ok(sql("SELECT CONCAT_WS('|', nama_customer, gender, tanggal_lahir) FROM customers WHERE no_hp = '085770000005'") === 'DARI KONTAK|Perempuan|1995-03-04',
    'Order tanpa nomor: nomor, gender, tanggal lahir dari kontak Jubelio');
  ok(sql(`SELECT CONCAT_WS('|', kode, nama_customer, IFNULL(gender, '-'), kunjungan, total_belanja) FROM customers WHERE id = ${LAMA}`)
    === [LAMA_KODE, LAMA_NAMA, 'Laki-laki', LAMA_N, LAMA_RP].join('|') && pdcSum(LAMA) === '1|25000',
    'Customer retail yang sama nomornya: kode & nama tetap, kolom kosong (gender) diisi; angka retail tidak berubah, belanja PDC di toko PDC');

  // ---------------------------------------------------------------- sinkron ulang: idempoten, riwayat berlanjut, order berubah
  order(9008, 60, { contact_id: 501, customer_name: 'Ani', customer_phone: ANI, grand_total: 10000 });
  list();
  out = env.cron('jubelio');
  ok(/Order POS baru 1, diperbarui 0, customer baru 0/.test(out) && pdcSum(ani[0]) === '3|210000',
    'Sinkron 2: order lama tidak dihitung dua kali; riwayat 60 hari lalu ikut di potongan berikutnya');
  ok(sql(`SELECT bergabung_pada FROM customers WHERE id = ${ani[0]}`) === sql('SELECT DATE(tanggal) FROM jubelio_orders WHERE salesorder_id = 9008'),
    'Tanggal bergabung mundur ke transaksi yang lebih lama');
  const o1 = orders.find(o => o.salesorder_id === 9001);
  o1.last_modified = ago(1, 15);
  put('sales_orders_9001', { salesorder_id: 9001, contact_id: 501, customer_name: 'Ani', customer_phone: ANI, transaction_date: o1.transaction_date,
    last_modified: o1.last_modified, grand_total: 180000, items: [item(180000, 3)] });
  list();
  out = env.cron('jubelio');
  ok(/Order POS baru 0, diperbarui 1/.test(out) && pdcSum(ani[0]) === '3|240000' && fieldSum(ani[0]) === '0|0',
    'Order yang berubah di Jubelio: belanja toko PDC disesuaikan selisihnya, kunjungan tetap, angka retail tetap 0');

  // ---------------------------------------------------------------- migrasi 070 turun-naik
  const migrate = v => execFileSync(env.PHP, ['index.php', 'migrate'].concat(v ? ['version', String(v)] : []), { cwd: env.ROOT,
    env: { ...process.env, DB_NAME: env.DB, DB_USER: process.env.PF_TEST_DB_USER || 'root', DB_PASS: process.env.PF_TEST_DB_PASS || '', DB_HOST: '127.0.0.1' },
    stdio: ['ignore', 'pipe', 'ignore'] }).toString();
  const lamaBefore = fieldSum(LAMA);
  migrate(69);
  const mixed = [fieldSum(ani[0]), fieldSum(LAMA)];
  migrate();
  ok(mixed[0] === '3|240000' && mixed[1] === [+LAMA_N + 1, +LAMA_RP + 25000].join('|'),
    'Migrasi 071 & 070 turun: angka PDC kembali tercampur seperti C6 lama — ' + mixed.join(' / '));
  ok(fieldSum(ani[0]) === '0|0' && fieldSum(LAMA) === lamaBefore && pdcSum(ani[0]) === '3|240000'
    && sql(`SELECT CONCAT_WS('|', terakhir_store_id, terakhir_datang) FROM customers WHERE id = ${ani[0]}`) === PDC + '|' + lastPos(ani[0]),
    'Migrasi 070 & 071 naik: angka PDC dikeluarkan dari angka customer, toko PDC utuh, terakhir datang = transaksi POS terakhir');

  // ---------------------------------------------------------------- cek API hanya-baca
  out = env.cron('jubelio_cek');
  ok(/Login berhasil/.test(out) && /customer_phone valid/.test(out) && /Kolom kontak:/.test(out) && /JUBELIO-POS \d/.test(out),
    'Cek API: login, kanal, kolom order & kontak dilaporkan');
  ok(!/ANI PDC|0812|6281|Nama Lain/i.test(out), 'Cek API tidak menampilkan nama atau nomor pelanggan');

  // ---------------------------------------------------------------- buku customer bersama: semua peran melihat, hanya Admin mengubah
  const sinta = await login('sinta.mr@primaderma.id');
  const bayu = await login('bayu.tl@primaderma.id');
  const ayu = await login('ayu.ba@primaderma.id');
  const seen = async (p, url) => { const res = await p.goto(B + url); return { status: res.status(), html: await p.content() }; };
  const row = async (p, url, id = ani[0]) => { await p.goto(B + url); return p.locator(`[data-customer-row="${id}"]`).count(); };
  const lamaKode = sql(`SELECT kode FROM customers WHERE id = ${LAMA}`);
  async function readOnlyBook(p, who) {
    // akun PDC mulai di daftar Pembeli PDC (keputusan 16 Des 2026 Satu Data Customer) → buku bersama = ?daftar=semua
    ok(await row(p, '/customer?daftar=semua&q=' + ANI) === 1 && await row(p, '/customer?daftar=semua&q=' + lamaKode, LAMA) === 1
      && await p.locator(`[data-customer-row="${LAMA}"] [data-pdc-num]`).count() === 0
      && (await p.textContent(`[data-customer-row="${LAMA}"] [data-customer-visits]`)).trim() === sql(`SELECT c.kunjungan + (SELECT COALESCE(SUM(ct.kunjungan), 0) FROM customer_toko ct JOIN stores s ON s.id = ct.store_id
        AND s.unit = 'pdc' WHERE ct.customer_id = c.id) FROM customers c WHERE c.id = ${LAMA}`) + '×',
      who + ': Data Customer memuat customer PDC & retail; kunjungan retail + PDC jadi satu angka');
    const d = await seen(p, '/customer/lihat/' + ani[0]);
    // semua peran: kartu Total Belanja + kunjungan per toko + tab Riwayat belanja (sejak 25 Des 2026)
    const orders = (await seen(p, '/customer/lihat/' + ani[0] + '?tab=riwayat')).html;
    ok(d.status === 200 && /data-customer-total/.test(d.html) && /data-store-item="/.test(d.html) && d.html.includes('PRIMADERMA CENTER')
      && /data-pdc-profile-order="SO-9002"/.test(orders)
      && !/data-customer-edit-open/.test(d.html), who + ': detail customer PDC terbuka (belanja PDC), tanpa tombol Ubah data');
    const l = await seen(p, '/customer/lihat/' + LAMA);
    ok(l.status === 200 && l.html.includes('PRIMADERMA CENTER') && (l.html.match(/data-store-item="/g) || []).length >= 2,
      who + ': customer retail yang belanja di PDC — riwayat toko retail & PDC terbaca');
    r = await env.api(p, 'customer/ubah/' + ani[0], { nama_customer: 'GANTI', no_hp: ANI });
    ok(!r.ok && sql(`SELECT nama_customer FROM customers WHERE id = ${ani[0]}`) === 'ANI PDC', who + ': tidak bisa mengubah data customer');
  }
  for (const [p, who] of [[sinta, 'MR'], [bayu, 'TL'], [ayu, 'BA retail']]) await readOnlyBook(p, who);
  ok(/data-customer-edit-open/.test((await seen(rina, '/customer/lihat/' + ani[0])).html), 'Admin: tombol Ubah data customer');

  // ---------------------------------------------------------------- kartu status & tombol sinkron
  const mk = (email, role) => sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
    SELECT 'UJI ${role}', '${email}', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), ${KOTA}, 1, 0, NOW() FROM users WHERE email = 'rina.admin@primaderma.id'`);
  mk('admin.pdc@primaderma.id', 'admin_pdc'); mk('ba.pdc@primaderma.id', 'ba_pdc'); mk('spv.pdc@primaderma.id', 'supervisor_pdc');
  ok(sql("SELECT GROUP_CONCAT(r.kode ORDER BY r.kode) FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id WHERE p.kode_fitur = 'customer.view' AND r.kode LIKE '%pdc'") === 'admin_pdc,ba_pdc,supervisor_pdc',
    'Izin customer.view: BA PDC, Supervisor PDC & Admin PDC (migrasi 071)');
  ok(sql("SELECT GROUP_CONCAT(r.kode ORDER BY r.kode) FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id WHERE p.kode_fitur = 'pdc.sync'") === 'admin,admin_pdc',
    'Izin pdc.sync: Admin & Admin PDC');
  await rina.goto(B + '/pdc/pengaturan/sinkronisasi');
  ok(await rina.locator('[data-pdc-jubelio-orders]').innerText() === '7' && await rina.locator('[data-pdc-sync-form]').count() === 1
    && await rina.locator('[data-pdc-jubelio-status="berhasil"]').count() === 1, 'Admin: kartu Jubelio (7 order, sinkron terakhir berhasil) + tombol');
  const apdc = await login('admin.pdc@primaderma.id');
  ok(await apdc.locator('[data-pdc-jubelio]').count() === 0, 'Beranda PDC tanpa kartu sinkron Jubelio (22 Des 2026)');
  await apdc.goto(B + '/pdc/pengaturan/sinkronisasi');
  ok(await apdc.locator('[data-pdc-sync-form]').count() === 1, 'Admin PDC: tombol Sinkron Jubelio di Pengaturan → Sinkronisasi');
  r = await env.api(apdc, 'pdc/sinkron', {});
  ok(r.ok && /Sinkron Jubelio selesai\. Order POS baru 0, diperbarui 0/.test(r.message), 'Admin PDC: Sinkron sekarang — ' + r.message);
  const bpdc = await login('ba.pdc@primaderma.id');
  r = await env.api(bpdc, 'pdc/sinkron', {});
  ok(!r.ok && await bpdc.locator('[data-pdc-jubelio]').count() === 0 && await bpdc.locator('[data-pdc-sync-form]').count() === 0,
    'BA PDC: tanpa status & tombol sinkron, sinkron ditolak');
  for (const [email, who] of [['ba.pdc@primaderma.id', 'BA PDC'], ['spv.pdc@primaderma.id', 'Supervisor PDC'], ['admin.pdc@primaderma.id', 'Admin PDC']]) {
    const p = email === 'ba.pdc@primaderma.id' ? bpdc : email === 'admin.pdc@primaderma.id' ? apdc : await login(email);
    const nav = await p.$$eval('nav a[href]', as => as.map(a => new URL(a.href).pathname));
    ok(nav.some(n => n.endsWith('/customer')), who + ': menu Data Customer');
    await readOnlyBook(p, who);
    ok(!/Semua di Riwayat LogBook/.test((await seen(p, '/customer/lihat/' + LAMA)).html), who + ': tanpa tautan Riwayat LogBook (bukan izinnya)');
  }

  // ---------------------------------------------------------------- pembeli umum (order lama Jubelio: contact_id -1, tanpa nomor)
  order(9012, 2, { contact_id: -1, customer_name: 'PELANGGAN UMUM', grand_total: 15000 });
  put('contacts_-1', { contact_id: -1, contact_name: 'PELANGGAN UMUM', phone: '' });   // Jubelio asli menjawab kontak -1
  list();
  out = env.cron('jubelio');
  ok(/Order POS baru 1, diperbarui 0, customer baru 0, tanpa nomor HP valid 1\./.test(out)
    && sql("SELECT CONCAT_WS('|', IFNULL(contact_id, '-'), IFNULL(customer_id, '-')) FROM jubelio_orders WHERE salesorder_id = 9012") === '-|-'
    && sql('SELECT COUNT(*) FROM jubelio_contacts WHERE contact_id = 0') === '0',
    'Pembeli umum (contact_id -1): order tersimpan tanpa kontak & tanpa customer, sinkron tidak gagal — ' + out.trim().split('\n').pop());

  // ---------------------------------------------------------------- sinkron sempat terhenti: tidak ada order yang terlewat
  const cursor = (name, days) => sql(`REPLACE INTO jubelio_cursors (nama, nilai, diperbarui_pada) VALUES ('${name}', NOW() - INTERVAL ${days} DAY, NOW())`);
  const has = id => sql(`SELECT COUNT(*) FROM jubelio_orders WHERE salesorder_id = ${id}`) === '1';
  sql("REPLACE INTO jubelio_cursors (nama, nilai, diperbarui_pada) VALUES ('riwayat_sampai', '2000-01-01 00:00:00', NOW())");   // riwayat lama sudah lengkap
  cursor('terbaru_sampai', 10);
  order(9009, 6, { contact_id: 501, customer_name: 'Ani', customer_phone: ANI, grand_total: 5000 });
  list();
  out = env.cron('jubelio');
  ok(has(9009) && /Order POS baru 1/.test(out) && !/terhenti/.test(out), 'Terhenti 10 hari: order 6 hari lalu tetap ditarik — '
    + out.trim().split('\n').pop());
  cursor('terbaru_sampai', 45);
  order(9010, 30, { contact_id: 501, customer_name: 'Ani', customer_phone: ANI, grand_total: 5000 });
  order(9011, 5, { contact_id: 501, customer_name: 'Ani', customer_phone: ANI, grand_total: 5000 });
  list();
  out = env.cron('jubelio');
  ok(has(9010) && !has(9011) && /Sinkron sempat terhenti: order terbaru disusul sampai .+, berlanjut/.test(out),
    'Terhenti 45 hari: disusul per 31 hari (order 30 hari lalu dulu) — ' + out.trim().split('\n').pop());
  out = env.cron('jubelio');
  ok(has(9011) && !/terhenti/.test(out), 'Sinkron berikutnya menyusul sisanya sampai sekarang (order 5 hari lalu)');
  ok(pdcSum(ani[0]) === '6|255000' && fieldSum(ani[0]) === '0|0', 'Order susulan dihitung sekali di toko PDC (kunjungan 6, belanja 255.000)');
  // order POS baru masuk daftar "selesai" lama setelah transaksi (23 Des 2026: 1–2 hari, kadang > 3 hari) — tetap ditarik
  order(9014, 10, { contact_id: 514, customer_name: 'Telat Selesai', customer_phone: '081270000014', grand_total: 12000 }, 'JUBELIO-POS', ago(0, 9));
  list();
  out = env.cron('jubelio');
  ok(has(9014) && /Order POS baru 1/.test(out), 'Order 10 hari lalu yang baru ditandai selesai tetap ditarik (rentang 31 hari) — '
    + out.trim().split('\n').pop());

  // ---------------------------------------------------------------- kesehatan sinkron: kartu merah & notifikasi (Admin, Admin PDC)
  const SYNC = '/pdc/pengaturan/sinkronisasi';   // kartu sinkron lengkap (Beranda PDC tanpa kartu sejak 22 Des 2026)
  const health = async (p, path) => { await p.goto(B + path); return p.getAttribute('[data-pdc-jubelio]', 'data-pdc-jubelio-health'); };
  const bell = (p, prefix) => p.locator(`#notif-menu [data-notif-key^="${prefix}"]`);
  const groupOf = l => l.evaluate(a => a.closest('[data-notif-group]').dataset.notifGroup);
  ok(await health(rina, SYNC) === 'sehat' && await bell(rina, 'jubelio').count() === 0, 'Sinkron sehat: kartu normal, tanpa notifikasi');
  sql('UPDATE jubelio_sync_runs SET mulai = mulai - INTERVAL 5 HOUR, selesai = selesai - INTERVAL 5 HOUR');   // Cron berhenti 5 jam
  const SEJAK = sql("SELECT MAX(selesai) FROM jubelio_sync_runs WHERE jenis = 'penjualan' AND status = 'berhasil'");
  ok(await health(rina, SYNC) === 'bermasalah' && /terakhir berhasil (5 jam lalu|kemarin)/.test(await rina.locator('[data-pdc-jubelio-alert]').innerText())
    && await bell(rina, 'jubelio:' + SEJAK).count() === 1 && await groupOf(bell(rina, 'jubelio:')) === 'aksi',
    'Sukses terakhir 5 jam lalu: kartu merah + notifikasi Admin di Perlu tindakan');
  fs.unlinkSync(DIR + 'sales_orders_completed.json');   // Jubelio tidak bisa dibaca
  for (let i = 0; i < 3; i++) env.cron('jubelio');
  ok(sql("SELECT GROUP_CONCAT(status) FROM (SELECT status FROM jubelio_sync_runs WHERE jenis = 'penjualan' ORDER BY id DESC LIMIT 3) t") === 'gagal,gagal,gagal',
    '3 sinkron gagal tercatat');
  ok(await health(apdc, SYNC) === 'bermasalah' && /gagal 3 kali berturut-turut/.test(await bell(apdc, 'jubelio:').innerText())
    && await bell(apdc, 'jubelio:' + SEJAK).count() === 1, 'Admin PDC: kartu merah + notifikasi "gagal 3 kali" (kunci sama = satu masalah)');
  await bpdc.goto(B + '/dashboard');
  ok(await bpdc.locator('[data-pdc-jubelio]').count() === 0 && await bell(bpdc, 'jubelio').count() === 0, 'BA PDC: tanpa kartu sinkron & tanpa notifikasi');
  list();
  out = env.cron('jubelio');
  const PULIH = sql("SELECT MAX(id) FROM jubelio_sync_runs WHERE jenis = 'penjualan'");
  ok(await health(rina, SYNC) === 'sehat' && await bell(rina, 'jubelio:').count() === 0 && await bell(rina, 'jubelio-pulih:' + PULIH).count() === 1
    && await groupOf(bell(rina, 'jubelio-pulih:')) === 'info', 'Sinkron pulih: kartu normal, notifikasi masalah hilang, "kembali berjalan" di Informasi');
  // galat database (nilai di luar kolom DECIMAL(14,0)): dulu Cron berhenti tanpa catatan (db_debug), kini tercatat gagal
  const runs = () => sql("SELECT COUNT(*) FROM jubelio_sync_runs WHERE jenis = 'penjualan'");
  const before = runs();
  order(9013, 1, { contact_id: 501, customer_name: 'Ani', customer_phone: ANI, grand_total: 1e20 });
  list();
  out = env.cron('jubelio');
  ok(/GAGAL sinkron Jubelio: Gagal menyimpan order Jubelio/.test(out) && +runs() === +before + 1
    && sql("SELECT status FROM jubelio_sync_runs WHERE jenis = 'penjualan' ORDER BY id DESC LIMIT 1") === 'gagal' && !has(9013),
    'Galat database saat menyimpan order: sinkron tercatat gagal, order itu tidak tersimpan setengah — ' + out.trim().split('\n').pop());
  orders.pop(); list();

  // ---------------------------------------------------------------- akun Jubelio di perusahaan lain (23 Des 2026)
  const latest = sql('SELECT GROUP_CONCAT(salesorder_id) FROM (SELECT salesorder_id FROM jubelio_orders ORDER BY tanggal DESC, salesorder_id DESC LIMIT 2) x').split(',');
  const gone = id => fs.writeFileSync(DIR + 'sales_orders_' + id + '.404', '');
  order(9015, 1, { contact_id: 501, customer_name: 'Ani', customer_phone: ANI, grand_total: 7000 });
  list();
  gone(latest[0]);
  out = env.cron('jubelio');
  ok(has(9015) && /Order POS baru 1/.test(out), 'Satu order terakhir 404 (mis. dihapus) tetap dianggap perusahaan benar — ' + out.trim().split('\n').pop());
  order(9016, 1, { contact_id: 501, customer_name: 'Ani', customer_phone: ANI, grand_total: 8000 });
  list();
  for (const id of sql('SELECT GROUP_CONCAT(salesorder_id) FROM (SELECT salesorder_id FROM jubelio_orders ORDER BY tanggal DESC, salesorder_id DESC LIMIT 2) x').split(',')) gone(id);
  const runsBefore = runs();
  out = env.cron('jubelio');
  ok(/GAGAL sinkron Jubelio: Order POS terakhir yang tersimpan tidak ditemukan di Jubelio — akun Jubelio kemungkinan sedang memilih perusahaan lain/.test(out)
    && !has(9016) && +runs() === +runsBefore + 1 && sql("SELECT status FROM jubelio_sync_runs WHERE jenis = 'penjualan' ORDER BY id DESC LIMIT 1") === 'gagal',
    'Semua order POS terakhir 404 → salah perusahaan: sinkron berhenti sebelum membaca, tercatat gagal dengan petunjuk');
  await rina.goto(B + SYNC);
  ok(/Ganti Perusahaan/.test(await rina.textContent('[data-pdc-jubelio]')), 'Kartu sinkron menampilkan petunjuk ganti perusahaan');
  for (const f of fs.readdirSync(DIR).filter(f => f.endsWith('.404'))) fs.unlinkSync(DIR + f);
  out = env.cron('jubelio');
  ok(has(9016) && /Order POS baru 1/.test(out), 'Perusahaan benar lagi → sinkron berikutnya menarik order yang tertunda');

  ok(errors.length === 0, 'Tanpa error JavaScript' + (errors.length ? ' — ' + errors.slice(0, 3).join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

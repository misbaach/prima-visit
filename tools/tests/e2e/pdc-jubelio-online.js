// Pembeli Online PDC — sinkron pesanan selesai Shopee & Tokopedia dari Jubelio (migrasi 110, keputusan 25 Des 2026:
// docs/keputusan/2026-12-25-pembeli-online-pdc.md). API dibaca dari berkas tiruan (PF_JUBELIO_BASE di run.sh), data pembeli fiktif.
// Ikut Cron jubelio SETELAH sinkron POS berhasil; hanya toko config jubelio.kanal_online; pembeli = platform + buyer_id;
// nilai belanja = jumlah baris barang (tanpa ongkir, baris batal dilewati); wilayah teks asli + kode wil_* bila cocok;
// batas detail per jalan (config online_batas) → rentang diulang di jalan berikutnya; catatan & kesehatan terpisah dari POS.
// Migrasi 116: pesanan yang masih berjalan (daftar sales/orders/, 14 hari terakhir) disimpan terpisah untuk grafik penanda Laporan.
const fs = require('fs');
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

const DIR = env.STORAGE + 'jubelio/';
const put = (name, data) => fs.writeFileSync(DIR + name + '.json', typeof data === 'string' ? data : JSON.stringify(data));
// tanggal WIB (UTC+7): geser 7 jam dulu agar uji sebelum pukul 07.00 tidak jatuh ke hari sebelumnya
const ago = (days, hour = 10) => { const d = new Date(Date.now() + 7 * 3600000 - days * 86400000); d.setUTCHours(hour - 7, 0, 0, 0); return d.toISOString(); };
const LIMIT2 = env.STORAGE + 'jubelio-online-batas.local.php';   // config online_batas = 2 (bukan akun Jubelio sungguhan)
const SHOPEE = 'SHOPEE - Primaderma Official Store', TOPED = 'Shop | Tokopedia - Primaderma', TTS = 'TOKOPEDIA - Primaderma (TTS)';
const BIG = '7494000000000000001';   // ID pembeli Tokopedia lebih besar dari angka aman JavaScript/PHP float

(async () => {
  fs.mkdirSync(DIR, { recursive: true });
  for (const f of fs.readdirSync(DIR)) fs.unlinkSync(DIR + f);
  fs.writeFileSync(LIMIT2, "<?php\n$jubelio_local = array('online_batas' => 2);\n");
  const cron = (limit2) => env.cron('jubelio', limit2 ? { PF_JUBELIO_LOCAL: LIMIT2 } : {});
  const onlineLine = out => (out.split('\n').find(l => /(^|\] )(Sinkron online|GAGAL sinkron online)/.test(l.trim())) || '').trim();

  // ---------------------------------------------------------------- migrasi 110 & izin
  ok(['online_buyers', 'online_orders', 'online_order_items'].every(t => sql(`SHOW TABLES LIKE '${t}'`) === t),
    'Migrasi 110: tabel online_buyers, online_orders, online_order_items');
  ok(sql(`SELECT GROUP_CONCAT(r.kode ORDER BY r.kode) FROM role_permissions rp JOIN roles r ON r.id = rp.role_id
    JOIN permissions p ON p.id = rp.permission_id WHERE p.kode_fitur = 'pdc.online'`) === 'admin,admin_pdc,pe,supervisor_pdc',
    'Izin pdc.online: Admin, Admin PDC, Supervisor PDC, PE pantau (BA PDC tidak)');

  // ---------------------------------------------------------------- data Jubelio tiruan
  const orders = [];
  const list = () => put('sales_orders_completed', { data: orders, totalCount: orders.length });
  function order(id, days, store, detail, modified) {
    const row = { salesorder_id: id, salesorder_no: 'SO-' + id, channel_name: store.split(' ')[0], store_name: store,
      transaction_date: ago(days), last_modified: modified || ago(days, 11), internal_status: 'COMPLETED' };
    orders.push(row);
    if (detail) put('sales_orders_' + id, Object.assign({ salesorder_id: id, salesorder_no: 'SO-' + id, transaction_date: row.transaction_date,
      last_modified: row.last_modified, items: [] }, detail));
    return row;
  }
  const item = (code, amount, extra) => Object.assign({ item_code: code, item_name: 'Produk ' + code, qty: 1, qty_in_base: 1, price: amount,
    disc_amount: 0, amount }, extra || {});
  const area = (prov, city, kec) => ({ shipping_province: prov, shipping_city: city, shipping_area: kec, shipping_post_code: '40000' });
  order(9301, 1, 'JUBELIO-POS', { contact_id: 901, customer_name: 'Pembeli Pos', customer_phone: '081270009301', grand_total: 50000,
    items: [item('POS-1', 50000)] });
  order(9401, 2, SHOPEE, Object.assign({ buyer_id: 5001, username: 'pembeli.satu', customer_name: 'Pembeli Satu', sub_total: 130000,
    total_disc: 10000, shipping_cost: 15000, grand_total: 135000, courier: 'Kurir Uji', is_cod: false,
    items: [item('K-1', 100000, { qty: 2, qty_in_base: 2, price: 55000, disc_amount: 10000 }), item('K-2', 30000, { is_canceled_item: true })] },
    area('Jawa Barat', 'Kota Bandung', 'Coblong')));
  order(9402, 40, SHOPEE, Object.assign({ buyer_id: 5001, username: 'pembeli.satu', customer_name: 'Pembeli Satu', sub_total: 40000,
    shipping_cost: 9000, grand_total: 49000, items: [item('K-3', 40000)] }, area('Jawa Barat', 'Kab. Bandung', 'Cicalengka')));
  order(9403, 3, TOPED);
  put('sales_orders_9403', JSON.stringify(Object.assign({ salesorder_id: 9403, salesorder_no: 'SO-9403', transaction_date: ago(3),
    last_modified: ago(3, 11), buyer_id: 'BIGID', customer_name: 'P***a', sub_total: 75000, shipping_cost: 0, grand_total: 75000, is_cod: true,
    items: [item('K-1', 75000)] }, area('DKI Jakarta', 'Jakarta Selatan', 'Kebayoran Baru'))).replace('"BIGID"', BIG));
  order(9404, 5, TTS, Object.assign({ buyer_id: 6001, customer_name: 'B***i', sub_total: 20000, grand_total: 20000, items: [item('K-4', 20000)] },
    area('Jawa Barat', 'Kota Antah', 'Entah')));
  order(9405, 2, 'INTERNAL - Toko Default');   // toko lain: detail tidak pernah dibaca (berkasnya tidak ada → sinkron gagal bila dibaca)
  order(9406, 2, 'SHOPEE - Toko Lain');
  order(9407, 4, SHOPEE, Object.assign({ customer_name: 'Tanpa Id', sub_total: 10000, grand_total: 10000, items: [item('K-5', 10000)] },
    area('', '', '')));
  list();

  // ---------------------------------------------------------------- tanpa toko PDC: POS gagal → online tidak dijalankan
  let out = cron();
  const onlineRuns = () => +sql("SELECT COUNT(*) FROM jubelio_sync_runs WHERE jenis = 'online'");
  ok(/GAGAL sinkron Jubelio/.test(out) && onlineLine(out) === '' && onlineRuns() === 0,
    'Sinkron POS gagal (toko PDC belum ada): pesanan online tidak dijalankan & tidak tercatat');

  const browser = await env.launch();
  const errors = [];
  async function login(email, vp) {
    const p = await (await browser.newContext({ viewport: vp || { width: 1280, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await env.afterLogin(p);
    return p;
  }
  const rina = await login('rina.admin@primaderma.id');
  await env.api(rina, 'pdc/simpan_toko', { nama_toko: 'Primaderma Center', kode: 'PDC', kota_id: sql('SELECT id FROM cities ORDER BY id LIMIT 1'),
    retailer_id: sql('SELECT id FROM retailers ORDER BY id LIMIT 1') });

  // ---------------------------------------------------------------- jalan 1 & 2: batas 2 detail per jalan
  const saved = () => sql('SELECT IFNULL(GROUP_CONCAT(salesorder_id ORDER BY salesorder_id), \'\') FROM online_orders');
  const cursor = n => sql(`SELECT IFNULL(MAX(nilai), '-') FROM jubelio_cursors WHERE nama = '${n}'`);
  out = cron(true);
  ok(/Sinkron Jubelio: Order POS baru 1/.test(out) && /Pesanan online baru 2, diperbarui 0\. Pesanan 31 hari terakhir belum lengkap/.test(onlineLine(out))
    && saved().split(',').length === 2 && cursor('online_terbaru_sampai') === '-',
    'Jalan 1 (batas 2): POS dulu, lalu 2 pesanan online; rentang 31 hari belum habis → posisi tidak maju — ' + onlineLine(out));
  ok(sql("SELECT GROUP_CONCAT(CONCAT(jenis, ':', status) ORDER BY id) FROM jubelio_sync_runs") === 'penjualan:gagal,penjualan:berhasil,online:berhasil',
    'Catatan sinkron terpisah per jenis (penjualan / online)');
  out = cron(true);
  ok(/Pesanan online baru 2, diperbarui 0\. Riwayat sudah ditarik sampai/.test(onlineLine(out)) && saved() === '9401,9403,9404,9407'
    && cursor('online_terbaru_sampai') !== '-' && cursor('online_riwayat_sampai') !== '-',
    'Jalan 2: yang tersimpan dilewati, sisa 2 pesanan; toko INTERNAL & toko lain tidak ditarik; posisi maju — ' + onlineLine(out));
  out = cron();
  ok(/Pesanan online baru 1/.test(onlineLine(out)) && saved() === '9401,9402,9403,9404,9407',
    'Jalan 3: riwayat mundur 31 hari berikutnya menarik pesanan 40 hari lalu — ' + onlineLine(out));
  sql("UPDATE jubelio_cursors SET nilai = '2025-07-20 00:00:00' WHERE nama = 'online_riwayat_sampai'");
  out = cron();
  ok(/Riwayat lengkap sejak 1 Jul 2025\./.test(onlineLine(out)) && cursor('online_riwayat_sampai') === '2025-07-01 00:00:00',
    'Riwayat sampai tanggal mulai_online → "Riwayat lengkap" — ' + onlineLine(out));
  ok(sql('SELECT COUNT(*) FROM jubelio_orders') === '1', 'Tabel POS hanya berisi order kasir (pesanan online terpisah)');

  // ---------------------------------------------------------------- isi tabel: pesanan, barang, pembeli, wilayah
  const o1 = sql(`SELECT CONCAT_WS('|', platform, toko, nilai_barang, sub_total, diskon, ongkir, grand_total, kurir, cod, provinsi, kota, kecamatan,
    kabupaten_kode, kecamatan_kode) FROM online_orders WHERE salesorder_id = 9401`);
  ok(o1 === `shopee|${SHOPEE}|100000|130000|10000|15000|135000|Kurir Uji|0|Jawa Barat|Kota Bandung|Coblong|32.73|32.73.02`,
    'Pesanan Shopee: nilai barang tanpa ongkir & baris batal, wilayah teks + kode (Kota Bandung, Coblong) — ' + o1);
  ok(sql("SELECT GROUP_CONCAT(CONCAT_WS(':', kode_barang, qty, diskon, jumlah)) FROM online_order_items WHERE salesorder_id = 9401") === 'K-1:2.00:10000:100000',
    'Barang pesanan: baris batal tidak disimpan');
  const b1 = sql(`SELECT CONCAT_WS('|', username, nama, jumlah_pesanan, total_belanja, DATE(pesanan_pertama), kota, kabupaten_kode, kecamatan_kode)
    FROM online_buyers WHERE platform = 'shopee' AND buyer_id = '5001'`);
  ok(b1 === ['pembeli.satu', 'Pembeli Satu', 2, 140000, env.today(-40), 'Kota Bandung', '32.73', '32.73.02'].join('|'),
    'Pembeli Shopee berulang: 2 pesanan, total 140.000, pesanan pertama 40 hari lalu, domisili = pesanan terakhir — ' + b1);
  const b2 = sql(`SELECT CONCAT_WS('|', platform, buyer_id, IFNULL(username, '-'), nama, kabupaten_kode, kecamatan_kode) FROM online_buyers
    WHERE buyer_id = '${BIG}'`);
  ok(b2 === `tokopedia|${BIG}|-|P***a|31.74|31.74.07`, 'Pembeli Tokopedia: ID besar utuh, tanpa username, nama tersamar apa adanya, DKI Jakarta → '
    + 'Kota Administrasi Jakarta Selatan — ' + b2);
  ok(sql("SELECT CONCAT_WS('|', platform, toko, kota, kecamatan, IFNULL(kabupaten_kode, '-'), IFNULL(kecamatan_kode, '-')) FROM online_orders WHERE salesorder_id = 9404")
    === `tokopedia|${TTS}|Kota Antah|Entah|-|-`, 'Toko TTS = platform Tokopedia; wilayah tidak dikenal: teks asli disimpan, kode kosong');
  ok(sql('SELECT IFNULL(online_buyer_id, 0) FROM online_orders WHERE salesorder_id = 9407') === '0'
    && sql('SELECT COUNT(*) FROM online_buyers') === '3', 'Pesanan tanpa ID pembeli tetap tersimpan tanpa pembeli; 3 pembeli (2 platform)');

  // ---------------------------------------------------------------- pesanan berubah & pesanan hilang (404)
  const r1 = orders.find(o => o.salesorder_id === 9401);
  r1.last_modified = ago(1, 15);
  put('sales_orders_9401', Object.assign({ salesorder_id: 9401, salesorder_no: 'SO-9401', transaction_date: r1.transaction_date,
    last_modified: r1.last_modified, buyer_id: 5001, username: 'pembeli.satu.baru', sub_total: 80000, shipping_cost: 15000, grand_total: 95000,
    items: [item('K-1', 80000)] }, area('Jawa Barat', 'Kota Bandung', 'Coblong')));
  order(9408, 1, SHOPEE);
  fs.writeFileSync(DIR + 'sales_orders_9408.404', '');
  list();
  out = cron();
  ok(/Pesanan online baru 0, diperbarui 1, tidak ditemukan 1\./.test(onlineLine(out)) && !saved().includes('9408')
    && sql("SELECT CONCAT_WS('|', username, total_belanja) FROM online_buyers WHERE buyer_id = '5001'") === 'pembeli.satu.baru|120000'
    && sql("SELECT status FROM jubelio_sync_runs WHERE jenis = 'online' ORDER BY id DESC LIMIT 1") === 'berhasil',
    'Pesanan berubah: nilai & ringkasan pembeli diperbarui; pesanan 404 dilewati tanpa menggagalkan sinkron — ' + onlineLine(out));
  orders.pop(); list();

  // ---------------------------------------------------------------- pesanan berjalan (migrasi 116): daftar sales/orders/ untuk grafik penanda
  ok(['online_orders_berjalan', 'online_berjalan_items'].every(t => sql(`SHOW TABLES LIKE '${t}'`) === t)
    && /Pesanan berjalan belum terbaca \(Jubelio \(berkas uji\) tidak ditemukan: sales_orders\.json\)\.$/.test(onlineLine(out)),
    'Migrasi 116: tabel pesanan berjalan; daftar berjalan tidak terbaca → hanya dicatat, sinkron tetap berhasil');
  const running = [];
  const putRunning = () => put('sales_orders', { data: running, totalCount: running.length });
  const run = (id, days, store, status, detail, extra) => {
    running.push(Object.assign({ salesorder_id: id, salesorder_no: 'SO-' + id, store_name: store, channel_name: store.split(' ')[0],
      transaction_date: ago(days), internal_status: status, channel_status: status === 'PROCESSING' ? 'Processing' : status }, extra || {}));
    if (detail) put('sales_orders_' + id, { salesorder_id: id, salesorder_no: 'SO-' + id, transaction_date: ago(days), items: detail });
  };
  run(9501, 1, SHOPEE, 'PROCESSING', [item('K-1', 60000, { qty: 2, qty_in_base: 2 }), item('K-9', 5000, { is_canceled_item: true })]);
  run(9502, 2, TOPED, 'PROCESSING', [item('K-2', 40000)], { is_paid: false });   // COD: dibayar saat diterima
  run(9508, 4, SHOPEE, 'SHIPPED', [item('K-3', 30000)], { channel_status: 'To Confirm Receive' });   // dikirim, belum diterima
  run(9503, 1, SHOPEE, 'PENDING');                                                 // belum dibayar: detail tidak dibaca (berkasnya tidak ada)
  run(9504, 1, SHOPEE, 'PROCESSING', null, { is_canceled: true });
  run(9505, 1, 'INTERNAL - Toko Default', 'PROCESSING');
  run(9401, 2, SHOPEE, 'PROCESSING');                                              // sudah Selesai (online_orders): tidak ganda
  run(9506, 20, SHOPEE, 'PROCESSING');                                             // > 14 hari: berhenti membaca (daftar terbaru dulu)
  putRunning();
  out = cron();
  const berjalan = () => sql(`SELECT IFNULL(GROUP_CONCAT(CONCAT_WS(':', salesorder_id, platform, nilai_barang, status) ORDER BY salesorder_id), '')
    FROM online_orders_berjalan`);
  ok(berjalan() === '9501:shopee:60000:Processing,9502:tokopedia:40000:Processing,9508:shopee:30000:To Confirm Receive'
    && /Pesanan masih berjalan 3\.$/.test(onlineLine(out))
    && sql("SELECT GROUP_CONCAT(CONCAT_WS(':', kode_barang, qty)) FROM online_berjalan_items WHERE salesorder_id = 9501") === 'K-1:2.00'
    && saved() === '9401,9402,9403,9404,9407',
    'Pesanan berjalan: diproses (termasuk COD) & dikirim belum diterima disimpan dengan barangnya; belum dibayar, batal, toko lain, yang sudah Selesai & > 14 hari tidak — '
    + onlineLine(out));
  fs.unlinkSync(DIR + 'sales_orders_9502.json');
  running.find(x => x.salesorder_id === 9502).channel_status = 'Ready To Ship';
  running.find(x => x.salesorder_id === 9501).internal_status = 'CANCELED';
  putRunning();
  sql("INSERT INTO online_orders_berjalan (salesorder_id, platform, tanggal, nilai_barang, status, disinkron_pada) VALUES (9403, 'tokopedia', NOW(), 1, 'x', NOW())");
  out = cron();
  ok(berjalan() === '9502:tokopedia:40000:Ready To Ship,9508:shopee:30000:To Confirm Receive' && sql('SELECT COUNT(*) FROM online_berjalan_items') === '2'
    && /Pesanan masih berjalan 2\.$/.test(onlineLine(out)),
    'Jalan berikutnya: status diperbarui tanpa membaca detail lagi; batal & yang sudah Selesai dibuang (barangnya ikut) — ' + onlineLine(out));

  // ---------------------------------------------------------------- salah perusahaan: POS berhenti → online ikut berhenti
  fs.writeFileSync(DIR + 'sales_orders_9301.404', '');
  const before = onlineRuns();
  out = cron();
  ok(/GAGAL sinkron Jubelio: Order POS terakhir/.test(out) && onlineLine(out) === '' && onlineRuns() === before,
    'Akun Jubelio di perusahaan lain: POS gagal → pesanan online tidak dibaca');
  fs.unlinkSync(DIR + 'sales_orders_9301.404');

  // ---------------------------------------------------------------- kartu di Pengaturan → Sinkronisasi; kesehatan terpisah
  const SYNC = B + '/pdc/pengaturan/sinkronisasi';
  await rina.goto(SYNC);
  const card = rina.locator('[data-online-sync]');
  ok(await card.getAttribute('data-online-health') === 'sehat' && /^5\s*Shopee 3 · Tokopedia 2$/.test((await card.locator('[data-online-orders]').innerText()).trim())
    && (await card.locator('[data-online-buyers]').innerText()).trim() === '3' && /1 Jul 2025/.test(await card.locator('[data-online-history]').innerText()),
    'Kartu Pesanan online: 5 pesanan (Shopee 3 · Tokopedia 2), 3 pembeli, data sejak 1 Jul 2025');
  ok(/Pesanan online baru 0/.test(await card.locator('[data-online-summary]').innerText())
    && /pesanan Shopee & Tokopedia ditarik terpisah/.test(await rina.locator('[data-pdc-jubelio-help]').textContent()),
    'Kartu menampilkan catatan sinkron online terakhir; bantuan kartu POS menyebut pesanan online terpisah');
  for (let i = 0; i < 3; i++) sql("INSERT INTO jubelio_sync_runs (jenis, mulai, selesai, status, ringkasan) VALUES ('online', NOW(), NOW(), 'gagal', 'uji')");
  await rina.goto(SYNC);
  ok(await card.getAttribute('data-online-health') === 'bermasalah' && /gagal 3 kali berturut-turut/.test(await card.locator('[data-online-alert]').innerText())
    && await rina.getAttribute('[data-pdc-jubelio]', 'data-pdc-jubelio-health') === 'sehat'
    && await rina.locator('#notif-menu [data-notif-key^="jubelio"]').count() === 0,
    'Online gagal 3× → kartu online merah; kartu POS tetap sehat & tanpa notifikasi sinkron POS');
  ok(!/Pembeli Satu|pembeli\.satu|P\*\*\*a/.test(await card.textContent()), 'Kartu hanya angka (tanpa nama/username pembeli)');

  // ---------------------------------------------------------------- tombol Sinkron sekarang (26 Des 2026)
  ok(await card.locator('[data-online-sync-form]').count() === 1, 'Admin: tombol Sinkron sekarang di kartu Pesanan online');
  order(9409, 1, SHOPEE, Object.assign({ buyer_id: 5002, username: 'pembeli.dua', customer_name: 'Pembeli Dua', sub_total: 25000, grand_total: 25000,
    items: [item('K-6', 25000)] }, area('Jawa Barat', 'Kota Bandung', 'Coblong')));
  list();
  await rina.goto(B + '/pdc/online');
  ok(await rina.locator('[data-online-sync-bar] [data-online-sync-form]').count() === 1
    && await rina.getAttribute('[data-online-last]', 'data-online-last') === 'gagal', 'Pembeli Online: status sinkron terakhir (gagal) + tombol');
  await Promise.all([rina.waitForEvent('load'), rina.click('[data-online-sync-form] button[type=submit]')]);
  ok(saved().includes('9409') && sql("SELECT status FROM jubelio_sync_runs WHERE jenis = 'online' ORDER BY id DESC LIMIT 1") === 'berhasil'
    && await rina.getAttribute('[data-online-last]', 'data-online-last') === 'berhasil' && /Sinkron (baru saja|\d+ menit lalu)/.test(await rina.textContent('[data-online-last]')),
    'Klik Sinkron sekarang: pesanan baru tersimpan, halaman dimuat ulang dengan status berhasil');
  let r = await env.api(rina, 'pdc/online/sinkron', {});
  ok(r.ok && /^Sinkron pesanan online selesai\. Pesanan online baru 0, diperbarui 0\./.test(r.message), 'Sinkron lagi: tidak ada yang baru — ' + r.message);
  fs.writeFileSync(DIR + 'sales_orders_9301.404', '');
  r = await env.api(rina, 'pdc/online/sinkron', {});
  ok(!r.ok && /Order POS terakhir yang tersimpan tidak ditemukan/.test(r.message)
    && sql("SELECT status FROM jubelio_sync_runs WHERE jenis = 'online' ORDER BY id DESC LIMIT 1") === 'gagal',
    'Tombol mengecek perusahaan Jubelio sendiri: salah perusahaan → gagal & tercatat');
  fs.unlinkSync(DIR + 'sales_orders_9301.404');
  await rina.goto(B + '/pdc/online');
  ok(await rina.getAttribute('[data-online-last]', 'data-online-last') === 'gagal'
    && await rina.locator('[data-online-last] a[href$="pdc/pengaturan/sinkronisasi"]').count() === 1, 'Sinkron gagal: teks merah + tautan Lihat detail');
  sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
    SELECT 'UJI SPV', 'spv.online@contoh.test', kata_sandi, (SELECT id FROM roles WHERE kode = 'supervisor_pdc'), kota_id, 1, 0, NOW()
    FROM users WHERE email = 'rina.admin@primaderma.id'`);
  const spv = await login('spv.online@contoh.test');
  await spv.goto(B + '/pdc/online');
  r = await env.api(spv, 'pdc/online/sinkron', {});
  ok(await spv.locator('[data-online-last]').count() === 1 && await spv.locator('[data-online-sync-form]').count() === 0 && !r.ok,
    'Supervisor PDC (tanpa pdc.sync): melihat status, tanpa tombol, sinkron ditolak');

  fs.unlinkSync(LIMIT2);
  ok(errors.length === 0, 'Tanpa error JavaScript' + (errors.length ? ' — ' + errors.slice(0, 3).join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

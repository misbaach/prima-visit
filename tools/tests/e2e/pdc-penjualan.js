// Penjualan Primaderma Center (/pdc/penjualan, migrasi 073, keputusan 14 Des 2026 — docs/keputusan/2026-12-14-penjualan-pdc.md):
// rekap transaksi POS Jubelio per periode dibanding periode sebelumnya yang sama panjang. Lihat: Admin, Admin PDC, Supervisor PDC
// (pdc.sales); BA PDC & peran lapangan tidak. Ekspor Excel: Admin & Admin PDC (pdc.export), tercatat di Log Ekspor.
// Data order ditulis langsung ke DB uji (sinkron Jubelio sendiri diuji di pdc-jubelio.js).
const { execSync } = require('child_process');
const fs = require('fs');
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

/** Tanggal WIB hari ini & awal bulan lalu (Y-m-d) — sama dengan date() PHP server (Asia/Jakarta) */
const TODAY = env.today();
const PREV1 = env.month(-1) + '-01';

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
  const status = async (p, url) => (await p.request.get(B + url)).status();
  const text = async (p, sel) => (await p.locator(sel).first().innerText()).replace(/\s+/g, ' ').trim();

  // ---------------------------------------------------------------- migrasi 073
  const holders = k => sql(`SELECT GROUP_CONCAT(r.kode ORDER BY r.kode) FROM role_permissions rp JOIN roles r ON r.id = rp.role_id
    JOIN permissions p ON p.id = rp.permission_id WHERE p.kode_fitur = '${k}'`);
  ok(holders('pdc.sales') === 'admin,admin_pdc,pe,supervisor_pdc', 'Migrasi 073: pdc.sales = Admin, Admin PDC, Supervisor PDC, PE (120) — ' + holders('pdc.sales'));
  ok(holders('pdc.export') === 'admin,admin_pdc', 'Migrasi 073: pdc.export = Admin & Admin PDC — ' + holders('pdc.export'));

  // ---------------------------------------------------------------- toko PDC, akun PDC & order uji
  const rina = await login('rina.admin@primaderma.id');
  const KOTA = sql('SELECT id FROM cities ORDER BY id LIMIT 1');
  const r = await env.api(rina, 'pdc/simpan_toko', { nama_toko: 'Primaderma Center', kode: 'PDC', kota_id: KOTA,
    retailer_id: sql('SELECT id FROM retailers ORDER BY id LIMIT 1') });
  const PDC = sql("SELECT id FROM stores WHERE unit = 'pdc'");
  ok(r.ok && PDC !== '', 'Admin membuat toko PDC');
  for (const [email, role] of [['ba.pdc@primaderma.id', 'ba_pdc'], ['spv.pdc@primaderma.id', 'supervisor_pdc'], ['admin.pdc@primaderma.id', 'admin_pdc']]) {
    sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
      SELECT 'UJI ${role}', '${email}', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), ${KOTA}, 1, 0, NOW() FROM users WHERE email = 'rina.admin@primaderma.id'`);
  }
  const [A, B_] = sql('SELECT id FROM customers WHERE kode IS NOT NULL ORDER BY id LIMIT 2').split('\n');
  const [A_KODE, B_KODE] = [A, B_].map(id => sql(`SELECT kode FROM customers WHERE id = ${id}`));
  let id = 70000;
  const order = (date, hour, customer, total, items = [], name = 'PEMBELI UMUM') => {
    id++;
    sql(`INSERT INTO jubelio_orders (salesorder_id, salesorder_no, nama_pembeli, customer_id, store_id, tanggal, grand_total, disinkron_pada)
      VALUES (${id}, 'SO-${id}', '${name}', ${customer || 'NULL'}, ${PDC}, '${date} ${String(hour).padStart(2, '0')}:00:00', ${total}, NOW())`);
    for (const [kode, nama, qty, jumlah] of items) {
      sql(`INSERT INTO jubelio_order_items (salesorder_id, kode_barang, nama_barang, qty, harga, jumlah) VALUES (${id}, '${kode}', '${nama}', ${qty}, ${jumlah / qty}, ${jumlah})`);
    }
  };
  const SERUM = ['PDC-SERUM', 'SERUM UJI', 0, 0], TONER = ['PDC-TONER', 'TONER UJI', 0, 0];
  const it = (base, qty, jumlah) => [base[0], base[1], qty, jumlah];
  // periode lalu (1 bulan lalu tanggal 1 — selalu di dalam pembanding "Bulan ini"): customer A sekali, Rp 200.000
  order(PREV1, 10, A, 200000, [it(SERUM, 4, 200000)]);
  // bulan ini: A 2× (baru? tidak — pernah belanja bulan lalu), B 1× (customer baru), pembeli umum 1× + 20 transaksi kecil
  order(TODAY, 9, A, 100000, [it(SERUM, 2, 100000)]);
  order(TODAY, 10, A, 50000, [it(TONER, 1, 50000)]);
  order(TODAY, 11, B_, 300000, [it(SERUM, 6, 300000)]);
  order(TODAY, 12, null, 20000, [it(TONER, 1, 20000)], 'IBU TANPA NOMOR');
  for (let i = 0; i < 20; i++) order(TODAY, 8, null, 1000);

  // ---------------------------------------------------------------- hak akses
  const ba = await login('ba.pdc@primaderma.id');
  ok(await status(ba, '/pdc/penjualan') === 403 && await ba.locator('nav a[href$="/pdc/penjualan"]').count() === 0, 'BA PDC: tanpa menu & halaman Penjualan ditolak (403)');
  const tl = await login('bayu.tl@primaderma.id');
  ok(await status(tl, '/pdc/penjualan') === 403, 'TL lapangan: halaman Penjualan PDC ditolak (403)');

  const spv = await login('spv.pdc@primaderma.id');
  ok(await spv.locator('nav a[href$="/pdc/penjualan"]').count() > 0, 'Supervisor PDC: menu Penjualan tampil');
  await spv.goto(B + '/pdc/penjualan');
  ok(await spv.locator('[data-pdc-sales-period="bulan"]').count() === 1, 'Bawaan: periode Bulan ini');
  ok(/^Omzet Rp 490 rb ▲ Naik 145%$/.test(await text(spv, '[data-pdc-sales-kpi="omzet"]'))
    && await spv.locator('[data-pdc-sales-kpi="omzet"] [data-trend="145"]').count() === 1, 'Omzet Rp 490 rb, naik 145% dari Rp 200 rb — ' + await text(spv, '[data-pdc-sales-kpi="omzet"]'));
  ok(/Transaksi 24 /.test(await text(spv, '[data-pdc-sales-kpi="transaksi"]')), 'Transaksi 24 (termasuk pembeli umum)');
  ok(/^Customer 2 1 baru, 21 transaksi umum$/.test(await text(spv, '[data-pdc-sales-kpi="customer"]')),
    'Customer 2: 1 baru (B; A sudah belanja bulan lalu), 21 transaksi pembeli umum — ' + await text(spv, '[data-pdc-sales-kpi="customer"]'));
  // ringkasan: omzet naik 145% karena transaksi naik (1 → 24), rata-rata belanja justru turun
  ok(/^Omzet naik 145% terutama karena jumlah transaksi naik 2300%\. Rata-rata belanja justru turun 90%\.$/.test(await text(spv, '[data-pdc-sales-insight="naik"]')),
    'Ringkasan perubahan omzet — ' + await text(spv, '[data-pdc-sales-insight]'));
  ok(/Transaksi kasir dari Jubelio, terakhir \d+ \w{3} 12\.00\./.test(await text(spv, 'main')), 'Subjudul: waktu transaksi terakhir (12.00)');
  ok(await spv.locator('[data-pdc-sales-peak]').count() === 1, 'Grafik: label angka di batang tertinggi');
  const days = +TODAY.slice(8, 10);
  ok(await spv.locator('[data-pdc-sales-trend="hari"] .group').count() === days, `Grafik per hari: ${days} batang (1 s.d. hari ini)`);
  const items = await spv.$$eval('[data-pdc-sales-item]', ls => ls.map(l => l.dataset.pdcSalesItem));
  ok(items.join(',') === 'PDC-SERUM,PDC-TONER', 'Barang terlaris: SERUM (Rp 400 rb) lalu TONER — ' + items.join(','));
  ok(/8 pcs/.test(await text(spv, '[data-pdc-sales-item="PDC-SERUM"]')), 'SERUM: 8 pcs bulan ini');
  const buyers = await spv.$$eval('[data-pdc-sales-buyer]', ls => ls.map(l => l.dataset.pdcSalesBuyer));
  ok(buyers.join(',') === [B_KODE, A_KODE].join(','), 'Customer belanja terbesar: B lalu A — ' + buyers.join(','));
  ok(await spv.locator(`[data-pdc-sales-buyer="${B_KODE}"] a[href$="/customer/lihat/${B_}"]`).count() === 1, 'Nama customer membuka profilnya');
  ok(await spv.locator('[data-pdc-sales-order]').count() === 5 && await spv.locator('[data-pdc-sales-order]').first().getAttribute('data-pdc-sales-order') === 'SO-70005',
    'Transaksi terbaru: 5, terbaru di atas');
  ok(/IBU TANPA NOMOR Pembeli umum/.test(await text(spv, '[data-pdc-sales-order="SO-70005"]')), 'Transaksi tanpa customer: nama dari Jubelio + "Pembeli umum"');
  ok(/1× TONER UJI/.test(await text(spv, '[data-pdc-sales-order="SO-70005"]')), 'Transaksi memuat barangnya');
  ok(/^Lihat semua 24 transaksi$/.test(await text(spv, '[data-pdc-sales-all]')), 'Tautan "Lihat semua 24 transaksi"');
  await Promise.all([spv.waitForNavigation(), spv.click('[data-pdc-sales-all]')]);
  ok(/\/pdc\/penjualan\/transaksi\?periode=bulan$/.test(spv.url()) && await spv.locator('[data-pdc-sales-list="bulan"] [data-pdc-sales-order]').count() === 20
    && await spv.locator('nav[aria-label="Breadcrumb"] a[href$="/pdc/penjualan?periode=bulan"]').count() > 0
    && await spv.locator('[data-back][href$="/pdc/penjualan?periode=bulan"]').count() === 1, 'Semua transaksi: 20 per halaman, jejak & Kembali ke Penjualan periode yang sama');
  await spv.goto(B + '/pdc/penjualan/transaksi?periode=bulan&page=2');
  ok(await spv.locator('[data-pdc-sales-order]').count() === 4, 'Halaman 2: 4 transaksi sisanya');
  ok(await status(ba, '/pdc/penjualan/transaksi') === 403, 'BA PDC: daftar transaksi ditolak (403)');
  ok(await spv.locator('[data-pdc-sales-export]').count() === 0 && await status(spv, '/pdc/penjualan/ekspor') === 403, 'Supervisor PDC: tanpa ekspor (403)');

  await spv.goto(B + '/pdc/penjualan?periode=bulan-lalu');
  ok(/Omzet Rp 200 rb belum ada pembanding/.test(await text(spv, '[data-pdc-sales-kpi="omzet"]')) && /^Customer 1 1 baru$/.test(await text(spv, '[data-pdc-sales-kpi="customer"]'))
    && await spv.locator('[data-pdc-sales-insight]').count() === 0 && await spv.locator('[data-pdc-sales-all]').count() === 0,
    'Bulan lalu: Rp 200 rb, belum ada pembanding (tanpa ringkasan), A = customer baru saat itu, 1 transaksi tanpa "Lihat semua"');
  await spv.goto(B + `/pdc/penjualan?periode=pilih&dari=${TODAY}&sampai=${TODAY}`);
  ok(await spv.locator('[data-pdc-sales-period="pilih"]').count() === 1 && await spv.locator('[data-pdc-sales-custom-form]').count() === 1
    && /Transaksi 24 /.test(await text(spv, '[data-pdc-sales-kpi="transaksi"]')), 'Pilih tanggal: hari ini saja, form rentang terbuka');
  await spv.goto(B + '/pdc/penjualan?periode=pilih&dari=2026-12-31&sampai=2026-01-01');
  ok(await spv.locator('[data-pdc-sales-period="bulan"]').count() === 1, 'Rentang terbalik → kembali ke Bulan ini');
  await spv.goto(B + '/pdc/penjualan?periode=12-bulan');
  ok(await spv.locator('[data-pdc-sales-trend="bulan"] .group').count() === +TODAY.slice(5, 7), '12 bulan: grafik per bulan sejak Januari');

  // ---------------------------------------------------------------- ekspor (Admin PDC)
  const apdc = await login('admin.pdc@primaderma.id');
  await apdc.goto(B + '/pdc/penjualan');
  ok(await apdc.locator('[data-pdc-sales-export]').count() === 1, 'Admin PDC: tombol Ekspor Excel');
  const logs = () => +sql("SELECT COUNT(*) FROM export_logs WHERE jenis = 'pdc_penjualan/ekspor'");
  const res = await apdc.request.get(B + '/pdc/penjualan/ekspor?periode=bulan');
  const f = env.out('pdc_penjualan_' + Date.now() + '.xlsx');
  fs.writeFileSync(f, await res.body());
  const x = JSON.parse(execSync(JSON.stringify(env.PHP) + ' ' + JSON.stringify(env.XLSX_DUMP) + ' ' + JSON.stringify(f)).toString());
  fs.unlinkSync(f);
  ok(res.status() === 200 && x.header[0] === 'Tanggal' && x.rows.length === 24 && x.formulas === 0,
    'Ekspor: satu baris per barang, order tanpa barang tetap satu baris (24 baris) — ' + x.rows.length);
  ok(logs() === 1, 'Ekspor tercatat di Log Ekspor');

  // ---------------------------------------------------------------- Admin (dua unit)
  await rina.goto(B + '/pdc/penjualan');
  ok(await rina.locator('[data-pdc-sales-export]').count() === 1 && /Transaksi 24 /.test(await text(rina, '[data-pdc-sales-kpi="transaksi"]')), 'Admin: halaman Penjualan PDC + ekspor');

  ok(errors.length === 0, 'Tanpa error JavaScript' + (errors.length ? ' — ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

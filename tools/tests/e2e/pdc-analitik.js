// Analitik Primaderma Center — tahap A: barang (/pdc/analitik, keputusan 23 Des 2026 — docs/keputusan/2026-12-23-analitik-pdc.md):
// semua barang urut nominal / qty keluar, kontribusi, pembeli, diskon, naik/turun vs periode lalu, beli ulang & jeda, barang
// melambat, sering dibeli bersama, detail per barang (grafik, pembeli, penjual, pasangan). Izin pdc.sales. Data order fiktif.
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

const TODAY = env.today();
const PREV1 = env.month(-1) + '-01';
const OLD = env.month(-2) + '-05';
const days = (a, b) => (Date.parse(b) - Date.parse(a)) / 86400000;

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
  const status = async (p, url) => (await p.request.get(B + url)).status();
  const text = async (p, sel) => ((await p.locator(sel).first().textContent()) || '').replace(/\s+/g, ' ').trim();

  // ---------------------------------------------------------------- toko PDC, akun PDC & order fiktif
  const rina = await login('rina.admin@primaderma.id');
  const KOTA = sql('SELECT id FROM cities ORDER BY id LIMIT 1');
  await env.api(rina, 'pdc/simpan_toko', { nama_toko: 'Primaderma Center', kode: 'PDC', kota_id: KOTA,
    retailer_id: sql('SELECT id FROM retailers ORDER BY id LIMIT 1') });
  const PDC = sql("SELECT id FROM stores WHERE unit = 'pdc'");
  for (const [email, role] of [['ba.pdc@primaderma.id', 'ba_pdc'], ['spv.pdc@primaderma.id', 'supervisor_pdc']]) {
    sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
      SELECT 'UJI ${role}', '${email}', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), ${KOTA}, 1, 0, NOW() FROM users WHERE email = 'rina.admin@primaderma.id'`);
  }
  const [CA, CB, CC] = sql('SELECT id FROM customers WHERE kode IS NOT NULL ORDER BY id LIMIT 3').split('\n');
  let id = 80000;
  const order = (date, customer, items) => {
    id++;
    const total = items.reduce((s, x) => s + x[3], 0);
    sql(`INSERT INTO jubelio_orders (salesorder_id, salesorder_no, nama_pembeli, customer_id, store_id, tanggal, grand_total, disinkron_pada)
      VALUES (${id}, 'SO-${id}', 'UJI', ${customer || 'NULL'}, ${PDC}, '${date} 10:00:00', ${total}, NOW())`);
    for (const [kode, nama, qty, jumlah, diskon] of items) {
      sql(`INSERT INTO jubelio_order_items (salesorder_id, kode_barang, nama_barang, qty, harga, diskon, jumlah)
        VALUES (${id}, '${kode}', '${nama}', ${qty}, ${(jumlah + (diskon || 0)) / qty}, ${diskon || 0}, ${jumlah})`);
    }
  };
  const SERUM = (q, rp, d) => ['PDC-SERUM', 'PRIMADERMA SERUM UJI', q, rp, d];
  const TONER = (q, rp) => ['PDC-TONER', 'TONER UJI', q, rp];
  const MASKER = (q, rp) => ['PDC-MASKER', 'MASKER UJI', q, rp];
  order(OLD, CA, [SERUM(1, 50000)]);                                    // riwayat lama A (beli ulang)
  order(PREV1, CA, [SERUM(4, 200000)]); order(PREV1, CC, [MASKER(5, 100000)]); order(PREV1, CB, [TONER(3, 60000)]);
  order(TODAY, CA, [SERUM(2, 100000), TONER(1, 50000)]);
  order(TODAY, CB, [SERUM(6, 300000, 30000), TONER(1, 40000)]);
  order(TODAY, CC, [MASKER(1, 20000)]);
  order(TODAY, null, [TONER(1, 20000), ['', 'POUCH UJI', 2, 10000]]);

  // ---------------------------------------------------------------- hak akses & menu
  const spv = await login('spv.pdc@primaderma.id');
  const baPdc = await login('ba.pdc@primaderma.id');
  const ayu = await login('ayu.ba@primaderma.id');
  ok(await status(rina, '/pdc/analitik') === 200 && await status(spv, '/pdc/analitik') === 200
    && await status(baPdc, '/pdc/analitik') === 403 && await status(ayu, '/pdc/analitik') === 403,
    'Analitik: Admin & Supervisor PDC (pdc.sales) membuka; BA PDC & BA retail tidak');
  await spv.goto(B + '/pdc');
  ok(await spv.locator('aside a[href$="/pdc/analitik/laporan/produk"]').count() === 1, 'Menu Primaderma Center → Analitik');

  // ---------------------------------------------------------------- semua barang (bulan ini)
  await spv.goto(B + '/pdc/analitik');
  const order_ = async p => p.locator('[data-pdc-an-item]').evaluateAll(els => els.map(e => e.dataset.pdcAnItem).join(','));
  ok(await order_(spv) === 'PDC-SERUM,PDC-TONER,PDC-MASKER,#POUCH UJI', 'Urut nominal: serum, toner, masker, barang tanpa kode (#nama)');
  const kpi = k => text(spv, `[data-pdc-an-kpi="${k}"]`);
  ok(/^Qty keluar 14 pcs rata-rata 3,5 pcs per transaksi/.test(await kpi('qty')) && /Rp 540/.test(await kpi('nilai'))
    && /Jenis barang terjual 4/.test(await kpi('jenis')) && /Transaksi 4/.test(await kpi('transaksi')),
    'Ringkasan: qty 14 (3,5 per transaksi), nominal Rp 540 rb, 4 jenis, 4 transaksi');
  const row = '[data-pdc-an-item="PDC-SERUM"]';
  const cell = c => text(spv, `${row} [data-pdc-an-cell="${c}"]`);
  ok(await cell('qty') === '8' && /^Rp 400 rb diskon Rp 30\.000$/.test(await cell('nilai')) && /74,1%/.test(await cell('kontribusi')) && await cell('pembeli') === '2'
    && /Rp 30\.000/.test(await text(spv, row)) && /Rp 50\.000/.test(await text(spv, row)),
    'Serum: qty 8, Rp 400 rb, kontribusi 74,1%, 2 pembeli, diskon Rp 30.000, harga rata-rata Rp 50.000');
  ok(await spv.getAttribute(`${row} [data-pdc-an-cell="trend"] [data-trend]`, 'data-trend') === '100', 'Serum: nominal naik 100% dari periode lalu');
  const gap = Math.round((days(OLD, PREV1) + days(PREV1, TODAY)) / 2);
  ok(new RegExp(`^50% tiap ±${gap} hari$`).test(await cell('ulang')), `Beli ulang serum: 1 dari 2 pembeli (50%), jeda rata-rata ${gap} hari`);
  await Promise.all([spv.waitForURL(/urut=qty/), spv.click('[data-pdc-an-sort] a:has-text("Qty keluar")')]);   // tunggu halaman baru
  ok(/urut=qty/.test(spv.url()) && await order_(spv) === 'PDC-SERUM,PDC-TONER,#POUCH UJI,PDC-MASKER', 'Urut qty keluar: pouch (2) di atas masker (1)');
  ok(/urut=qty/.test(await spv.getAttribute('[data-pdc-sales-period] a:has-text("Bulan lalu")', 'href')), 'Ganti periode tetap mempertahankan urutan');
  ok(/MASKER UJI/.test(await text(spv, '[data-pdc-an-slow-item="PDC-MASKER"]')) && /5 → 1 pcs/.test(await text(spv, '[data-pdc-an-slow-item="PDC-MASKER"]'))
    && /turun 80%/.test(await text(spv, '[data-pdc-an-slow-item="PDC-MASKER"]')) && await spv.locator('[data-pdc-an-slow-item]').count() === 1,
    'Barang melambat: masker 5 → 1 pcs (turun 80%); toner & serum tidak');
  ok(await spv.locator('[data-pdc-an-pair]').count() === 1 && /2 transaksi/.test(await text(spv, '[data-pdc-an-pair="PDC-SERUM+PDC-TONER"]'))
    && /100% transaksi barang pertama/.test(await text(spv, '[data-pdc-an-pair="PDC-SERUM+PDC-TONER"]')),
    'Sering dibeli bersama: serum + toner (2 transaksi); toner + pouch hanya sekali, tidak tampil');

  // ---------------------------------------------------------------- detail barang
  await Promise.all([spv.waitForNavigation(), spv.click(`${row} a`)]);
  ok(/b=PDC-SERUM/.test(spv.url()) && /SERUM UJI/.test(await text(spv, 'h1')) && !/PRIMADERMA/.test(await text(spv, 'h1')),
    'Detail serum: judul nama ringkas');
  const dk = k => text(spv, `[data-pdc-an-kpi="${k}"]`);
  ok(/Qty keluar 8 pcs .?\s?Naik 100%/.test(await dk('qty')) && /2 pembeli/.test(await dk('transaksi')) && /Rp 50\.000/.test(await dk('harga'))
    && /50%/.test(await dk('ulang')) && new RegExp(`jeda rata-rata ${gap} hari`).test(await dk('ulang')),
    'Detail: qty 8 naik 100%, 2 pembeli, harga rata-rata, beli ulang 50% & jeda');
  ok(await spv.locator('[data-pdc-an-trend="qty"] [data-pdc-sales-peak]').count() === 1 && await spv.locator('[data-pdc-an-trend="nilai"]').count() === 1,
    'Grafik qty & nominal per hari');
  const buyers = await spv.locator('[data-pdc-an-buyer]').evaluateAll(els => els.map(e => e.textContent.replace(/\s+/g, ' ').trim()));
  ok(buyers.length === 2 && /^.+ 6 Rp 300\.000 1$/.test(buyers[0]) && /^.+ 2 Rp 100\.000 1$/.test(buyers[1]), 'Pembeli terbanyak: B (6 pcs) lalu A (2 pcs)');
  ok(/Tanpa penjual 8 pcs/.test(await text(spv, '[data-pdc-an-sellers]')), 'Penjual: order tanpa penjual dikelompokkan "Tanpa penjual"');
  ok(/TONER UJI 2 transaksi 100% transaksi barang ini/.test(await text(spv, '[data-pdc-an-with-item="PDC-TONER"]')), 'Dibeli bersama: toner');
  ok(/\/pdc\/analitik\?periode=bulan$/.test(await spv.getAttribute('[data-back]', 'href')), 'Kembali ke Analitik dengan periode yang sama');
  ok(await status(spv, '/pdc/analitik/barang?b=' + encodeURIComponent('#POUCH UJI')) === 200
    && await status(spv, '/pdc/analitik/barang?b=TIDAK-ADA') === 404 && await status(spv, '/pdc/analitik/barang') === 404,
    'Barang tanpa kode bisa dibuka; kunci tidak dikenal → 404');
  await spv.goto(B + '/pdc/analitik/barang?periode=bulan-lalu&b=PDC-MASKER');
  ok(/Qty keluar 5 pcs/.test(await dk('qty')) && /Beli ulang 0% belum ada pembelian ulang/.test(await dk('ulang')),
    'Detail periode lalu: masker 5 pcs, 1 pembeli belum membeli ulang (0%)');

  // ---------------------------------------------------------------- tautan dari Penjualan & aksesibilitas
  await spv.goto(B + '/pdc/penjualan?periode=bulan-lalu');
  ok(/\/pdc\/analitik\?periode=bulan-lalu$/.test(await spv.getAttribute('[data-pdc-sales-analytics]', 'href')), 'Penjualan → Analitik semua barang (periode ikut)');
  const phone = await login('spv.pdc@primaderma.id', { width: 390, height: 844 });
  for (const url of ['/pdc/analitik', '/pdc/analitik/barang?b=PDC-SERUM']) {
    await phone.goto(B + url);
    await phone.evaluate(AXE);
    const v = await phone.evaluate(async () => (await axe.run('main', { runOnly: ['wcag2a', 'wcag2aa'] })).violations.map(x => x.id));
    ok(v.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
      `axe + tanpa geser horizontal (HP) ${url}: ` + (v.join(', ') || '0 pelanggaran'));
  }
  ok(errors.length === 0, 'Tanpa galat JavaScript' + (errors.length ? ': ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

// Analitik PDC tab Online (/pdc/analitik/online — docs/keputusan/2026-12-25-pembeli-online-pdc.md §7). Data fiktif masuk lewat sinkron
// Jubelio tiruan (PF_JUBELIO_BASE di run.sh). Izin pdc.online: tab & submenu hanya untuk pemegangnya. Ringkasan per kanal, peta jam
// (+ banding kasir POS), peta area provinsi → kota → kecamatan (domisili pembeli, tautan ke /pdc/online), tren 12 bulan, produk terlaris.
const fs = require('fs');
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

const DIR = env.STORAGE + 'jubelio/';
const put = (name, data) => fs.writeFileSync(DIR + name + '.json', JSON.stringify(data));
const ago = (days, hour) => { const d = new Date(Date.now() - days * 86400000); d.setUTCHours(hour - 7, 0, 0, 0); return d.toISOString(); };
const SHOPEE = 'SHOPEE - Primaderma Official Store', TOPED = 'Shop | Tokopedia - Primaderma', TTS = 'TOKOPEDIA - Primaderma (TTS)';
const DAYS = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
const dow = days => new Date(Date.now() - days * 86400000).getUTCDay();   // 0 = Minggu (tanggal WIB = tanggal UTC di ago())

(async () => {
  fs.mkdirSync(DIR, { recursive: true });
  for (const f of fs.readdirSync(DIR)) fs.unlinkSync(DIR + f);

  // ---------------------------------------------------------------- data Jubelio tiruan (fiktif)
  const orders = [];
  function order(id, days, hour, store, detail) {
    const row = { salesorder_id: id, salesorder_no: 'SO-' + id, store_name: store, channel_name: store.split(' ')[0],
      transaction_date: ago(days, hour), last_modified: ago(days, hour + 1) };
    orders.push(row);
    put('sales_orders_' + id, Object.assign({ salesorder_id: id, salesorder_no: 'SO-' + id, transaction_date: row.transaction_date,
      last_modified: row.last_modified }, detail));
  }
  const item = (code, amount) => ({ item_code: code, item_name: 'Produk Uji ' + code, qty: 1, qty_in_base: 1, price: amount, amount });
  const area = (prov, city, kec) => ({ shipping_province: prov, shipping_city: city, shipping_area: kec });
  const ani = Object.assign({ buyer_id: 5001, username: 'ani.uji', customer_name: 'Ani Uji' }, area('Jawa Barat', 'Kota Bandung', 'Coblong'));
  const cica = Object.assign({ buyer_id: 7001, customer_name: 'C***a' }, area('Jawa Barat', 'Kab. Bandung', 'Cicalengka'));
  order(9301, 1, 10, 'JUBELIO-POS', { contact_id: 901, customer_name: 'Pos', customer_phone: '081270009301', grand_total: 50000,
    items: [item('K-1', 50000)] });
  order(9601, 2, 20, SHOPEE, Object.assign({ items: [item('K-1', 100000)] }, ani));          // 2 & 100 hari lalu = hari yang sama, jam 20
  order(9602, 40, 10, SHOPEE, Object.assign({ items: [item('K-2', 50000)] }, ani));
  order(9603, 5, 15, TOPED, Object.assign({ buyer_id: 6001, customer_name: 'B***i', items: [item('K-1', 75000)] },
    area('DKI Jakarta', 'Jakarta Selatan', 'Kebayoran Baru')));
  order(9604, 70, 10, TTS, Object.assign({ items: [item('K-3', 200000)] }, cica));
  order(9605, 100, 20, TTS, Object.assign({ items: [item('K-3', 300000)] }, cica));
  order(9606, 10, 10, SHOPEE, Object.assign({ buyer_id: 8001, username: 'dedi.uji', items: [item('K-4', 30000)] }, area('Antah', 'Kota Antah', 'Entah')));
  put('sales_orders_completed', { data: orders, totalCount: orders.length });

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
  const go = (p, sel) => Promise.all([p.waitForNavigation(), p.click(sel)]);
  const text = async (p, sel) => (await p.locator(sel).first().innerText()).replace(/\s+/g, ' ').trim();
  const rina = await login('rina.admin@primaderma.id');
  const KOTA = sql('SELECT id FROM cities ORDER BY id LIMIT 1');
  await env.api(rina, 'pdc/simpan_toko', { nama_toko: 'Primaderma Center', kode: 'PDC', kota_id: KOTA, retailer_id: sql('SELECT id FROM retailers ORDER BY id LIMIT 1') });
  for (const [u, role] of [['ba.pdc', 'ba_pdc'], ['spv.pdc', 'supervisor_pdc']]) {
    sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
      SELECT 'UJI ${u}', '${u}@primaderma.id', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), ${KOTA}, 1, 0, NOW() FROM users WHERE email = 'rina.admin@primaderma.id'`);
  }
  for (let i = 0; i < 4; i++) env.cron('jubelio');   // 31 hari terakhir + 3 potong riwayat
  ok(sql('SELECT COUNT(*) FROM online_orders') === '6' && sql("SELECT COUNT(*) FROM jubelio_order_items WHERE kode_barang = 'K-1'") === '1',
    'Sinkron tiruan: 6 pesanan online + 1 transaksi kasir berisi K-1');

  // ---------------------------------------------------------------- akses: tab & submenu ikut izin pdc.online
  const P = '/pdc/analitik/online?periode=12-bulan';
  const ba = await login('ba.pdc@primaderma.id');
  ok(await status(ba, P) === 403, 'BA PDC: 403');
  const spv = await login('spv.pdc@primaderma.id');
  await spv.goto(B + '/pdc/analitik');
  ok(await spv.locator('[data-pdc-an-tab="online"]').count() === 1 && await spv.locator('nav a[href$="/pdc/analitik/online"]').count() > 0,
    'Supervisor PDC: tab Online & submenu Analitik → Online');
  await go(spv, '[data-pdc-an-tab="online"]');
  ok(/\/pdc\/analitik\/online/.test(spv.url()) && await spv.getAttribute('[data-pdc-an-tab="online"]', 'aria-current') === 'page',
    'Tab Online terbuka & aktif');

  // ---------------------------------------------------------------- ringkasan & kanal
  await rina.goto(B + P);
  const kpi = async (p, k) => text(p, `[data-online-an-kpi="${k}"] p:nth-child(2)`);
  ok(await kpi(rina, 'pesanan') === '6' && await kpi(rina, 'pembeli') === '4' && /755/.test(await kpi(rina, 'omzet')),
    'Ringkasan 12 bulan: 6 pesanan, 4 pembeli, omzet Rp 755 rb');
  await go(rina, '[data-online-an-kanal] a:has-text("Shopee")');
  ok(/kanal=shopee/.test(rina.url()) && await kpi(rina, 'pesanan') === '3' && await kpi(rina, 'pembeli') === '2'
    && await rina.getAttribute('[data-online-an-kanal]', 'data-online-an-kanal') === 'shopee', 'Kanal Shopee: 3 pesanan, 2 pembeli');

  // ---------------------------------------------------------------- peta jam + banding kasir
  await rina.goto(B + P);
  const D2 = dow(2) || 7;   // 1 = Senin … 7 = Minggu
  ok(await rina.getAttribute('[data-online-an-heatmap]', 'data-online-an-heatmap') === '2'
    && /^2 \S+ 20\.00–20\.59: 2 pesanan$/.test(await text(rina, `[data-online-an-heat="${D2}-20"]`)) && await rina.locator('[data-online-an-heat]').count() === 5,
    'Peta jam online: 5 sel berisi, teramai 2 pesanan');
  ok((await text(rina, '[data-online-an-peak]')) === `Paling ramai ${DAYS[dow(2)]} 20.00–20.59 (2 pesanan)`, 'Sel teramai disebut');
  ok(await rina.locator('[data-online-an-pos]').count() === 0, 'Peta kasir belum tampil');
  await go(rina, '[data-online-an-compare="buka"]');
  ok(/banding=toko/.test(rina.url()) && await rina.getAttribute('[data-online-an-pos-heatmap]', 'data-online-an-pos-heatmap') === '1'
    && (await text(rina, '[data-online-an-pos-peak]')) === `Paling ramai ${DAYS[dow(1)]} 10.00–10.59 (1 transaksi)`,
    'Bandingkan dengan toko fisik: peta kasir POS tampil');
  await go(rina, '[data-online-an-kanal] a:has-text("Tokopedia")');
  ok(/banding=toko/.test(rina.url()) && /kanal=tokopedia/.test(rina.url()) && await kpi(rina, 'pesanan') === '3',
    'Ganti kanal: pilihan banding tetap');

  // ---------------------------------------------------------------- peta area bertingkat
  const KAB = sql("SELECT kabupaten_kode FROM online_buyers WHERE buyer_id = '5001'");
  const KEC = sql("SELECT kecamatan_kode FROM online_buyers WHERE buyer_id = '5001'");
  await rina.goto(B + P);
  const rows = async p => p.$$eval('[data-online-an-area-row]', r => r.map(x => x.getAttribute('data-online-an-area-row')));
  ok(JSON.stringify(await rows(rina)) === JSON.stringify(['32', '#Antah', '31']) && await rina.locator('[data-online-an-area-asli]').count() === 1,
    'Area provinsi (urut pembeli): Jawa Barat dulu; wilayah tak dikenal tampil dengan teks asli');
  ok(/^Jawa Barat/.test(await text(rina, '[data-online-an-area-row="32"]')) && /Rp 650 rb/.test(await text(rina, '[data-online-an-area-row="32"]')),
    'Jawa Barat: nama wilayah & omzet');
  await go(rina, '[data-online-an-area-row="32"] [data-online-an-area-drill]');
  ok(await rina.getAttribute('[data-online-an-area]', 'data-online-an-area') === 'kota' && (await rows(rina)).length === 2
    && /Jawa Barat/.test(await text(rina, '[data-online-an-area-crumbs]')), 'Klik provinsi → peringkat kota + jejak wilayah');
  await go(rina, `[data-online-an-area-row="${KAB}"] [data-online-an-area-drill]`);
  ok(await rina.getAttribute('[data-online-an-area]', 'data-online-an-area') === 'kecamatan'
    && JSON.stringify(await rows(rina)) === JSON.stringify([KEC]) && await rina.locator('[data-online-an-area-drill]').count() === 0,
    'Klik kota → kecamatan (tingkat terakhir, tanpa tautan turun)');
  await go(rina, '[data-online-an-area-sort="omzet"]');
  ok(/area=omzet/.test(rina.url()) && /kota=/.test(rina.url()) && await rina.getAttribute('[data-online-an-area-sort="omzet"]', 'aria-current') === 'true',
    'Urut area menurut omzet, tingkat tetap');
  await go(rina, `[data-online-an-area-row="${KEC}"] [data-online-an-area-buyers]`);
  ok(/\/pdc\/online\?/.test(rina.url()) && await rina.locator('[data-online-row]').count() === 1, 'Lihat pembeli → daftar Pembeli Online tersaring wilayah');
  await rina.goto(B + P + '&provinsi=abc&kota=32.73');
  ok(await rina.getAttribute('[data-online-an-area]', 'data-online-an-area') === 'provinsi', 'Kode wilayah tidak sah → kembali ke tingkat provinsi');

  // ---------------------------------------------------------------- tren & produk terlaris
  await rina.goto(B + P);
  const col = async (i) => rina.$$eval('[data-online-an-trend-row]', (r, i) => r.reduce((s, x) => s + Number(x.cells[i].innerText.replace(/\D/g, '')), 0), i);
  const busy = new Set([2, 5, 10, 40, 70, 100].map(d => new Date(Date.now() - d * 86400000).toISOString().slice(0, 7))).size;
  ok(await rina.locator('[data-online-an-trend-row]').count() === busy && await col(3) === 6 && await col(4) === 4,
    'Tren 12 bulan: tabel hanya bulan berpesanan, jumlah pesanan 6, pembeli baru 4');
  const items = await rina.$$eval('[data-online-an-item]', r => r.map(x => x.getAttribute('data-online-an-item')));
  ok(JSON.stringify(items) === JSON.stringify(['K-3', 'K-1', 'K-2', 'K-4']), 'Produk terlaris urut nilai');
  ok(/2 pcs online \(Shopee 1 · Tokopedia 1\) · toko fisik 1 pcs · online 67%/.test(await text(rina, '[data-online-an-item="K-1"]')),
    'Produk K-1: qty per kanal + banding kasir toko fisik');

  // ---------------------------------------------------------------- tanpa izin pdc.online
  sql(`DELETE rp FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id JOIN roles r ON r.id = rp.role_id
    WHERE p.kode_fitur = 'pdc.online' AND r.kode = 'supervisor_pdc'`);
  await spv.goto(B + '/pdc/analitik');
  ok(await spv.locator('[data-pdc-an-tab]').count() === 5 && await spv.locator('[data-pdc-an-tab="online"]').count() === 0
    && await spv.locator('nav a[href$="/pdc/analitik/online"]').count() === 0 && await status(spv, P) === 403,
    'Izin pdc.online dicabut: tab & submenu Online hilang, halaman 403');

  // ---------------------------------------------------------------- aksesibilitas & HP
  const phone = await login('rina.admin@primaderma.id', { width: 390, height: 844 });
  for (const url of [P + '&banding=toko', P + '&provinsi=32']) {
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

// Analitik Primaderma Center — tahap B: tab Transaksi (/pdc/analitik/transaksi, keputusan 23 Des 2026 —
// docs/keputusan/2026-12-23-analitik-pdc.md): filter nominal, jumlah barang, barang, penjual, pembeli baru/lama/umum, gender,
// usia, segmen, hari & jam; ringkasan vs periode lalu, peta panas, sebaran nominal, daftar transaksi & pelanggan, ekspor
// (pdc.export). Izin pdc.sales. Data order & data diri customer fiktif (DB uji).
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

const TODAY = env.today();
const PREV1 = env.month(-1) + '-01';
const OLD = env.month(-2) + '-05';
const T = '/pdc/analitik/transaksi';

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

  // ---------------------------------------------------------------- toko PDC, akun PDC, penjual & order fiktif
  const rina = await login('rina.admin@primaderma.id');
  const KOTA = sql('SELECT id FROM cities ORDER BY id LIMIT 1');
  await env.api(rina, 'pdc/simpan_toko', { nama_toko: 'Primaderma Center', kode: 'PDC', kota_id: KOTA,
    retailer_id: sql('SELECT id FROM retailers ORDER BY id LIMIT 1') });
  const PDC = sql("SELECT id FROM stores WHERE unit = 'pdc'");
  for (const [email, role] of [['ba.pdc@primaderma.id', 'ba_pdc'], ['spv.pdc@primaderma.id', 'supervisor_pdc']]) {
    sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
      SELECT 'UJI ${role}', '${email}', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), ${KOTA}, 1, 0, NOW() FROM users WHERE email = 'rina.admin@primaderma.id'`);
  }
  const [CA, CB, CC] = sql('SELECT id FROM customers WHERE kode IS NOT NULL ORDER BY id LIMIT 3').split(/\r?\n/);
  sql(`UPDATE customers SET gender = 'Perempuan', tanggal_lahir = DATE_SUB(CURDATE(), INTERVAL 30 YEAR) - INTERVAL 10 DAY WHERE id = ${CA}`);
  sql(`UPDATE customers SET gender = 'Laki-laki', tanggal_lahir = DATE_SUB(CURDATE(), INTERVAL 40 YEAR) - INTERVAL 10 DAY WHERE id = ${CB}`);
  sql(`UPDATE customers SET gender = NULL, tanggal_lahir = NULL WHERE id = ${CC}`);
  sql("INSERT INTO jubelio_salesmen (salesmen_id, nama, dilihat_pada) VALUES (501, 'SARI UJI', NOW())");
  let id = 81000;
  const order = (at, customer, total, items, sales) => {
    id++;
    sql(`INSERT INTO jubelio_orders (salesorder_id, salesorder_no, nama_pembeli, customer_id, store_id, tanggal, grand_total, salesmen_id,
      penjual_dibaca, disinkron_pada) VALUES (${id}, 'SO-${id}', 'UJI UMUM', ${customer || 'NULL'}, ${PDC}, '${at}', ${total}, ${sales || 'NULL'}, 1, NOW())`);
    for (const [kode, nama, qty] of items) {
      sql(`INSERT INTO jubelio_order_items (salesorder_id, kode_barang, nama_barang, qty, harga, diskon, jumlah)
        VALUES (${id}, '${kode}', '${nama}', ${qty}, ${total / qty}, 0, ${total})`);
    }
  };
  const SERUM = q => ['PDC-SERUM', 'SERUM UJI', q];
  const TONER = q => ['PDC-TONER', 'TONER UJI', q];
  order(`${OLD} 11:00:00`, CA, 100000, [SERUM(1)]);
  order(`${PREV1} 11:00:00`, CA, 150000, [SERUM(1)]);
  order(`${TODAY} 10:05:00`, CA, 250000, [SERUM(2), TONER(1)], 501);    // lama, perempuan 30 th, setia
  order(`${TODAY} 14:00:00`, CB, 120000, [SERUM(1)], 501);              // baru, laki-laki 40 th
  order(`${TODAY} 19:30:00`, CC, 600000, [['PDC-MASKER', 'MASKER UJI', 4]]);   // baru, data diri kosong, tanpa penjual
  order(`${TODAY} 10:40:00`, null, 50000, [TONER(1)]);                  // pembeli umum
  const DOW = (new Date(TODAY + 'T00:00:00Z').getUTCDay() + 6) % 7 + 1;   // 1 = Senin

  // ---------------------------------------------------------------- hak akses & tab
  const spv = await login('spv.pdc@primaderma.id');
  const baPdc = await login('ba.pdc@primaderma.id');
  const ayu = await login('ayu.ba@primaderma.id');
  ok(await status(rina, T) === 200 && await status(spv, T) === 200 && await status(baPdc, T) === 403 && await status(ayu, T) === 403,
    'Tab Transaksi: Admin & Supervisor PDC (pdc.sales); BA PDC & BA retail tidak');
  await spv.goto(B + '/pdc/analitik?periode=bulan-lalu');
  await Promise.all([spv.waitForNavigation(), spv.click('[data-pdc-an-tab="transaksi"]')]);
  ok(/\/pdc\/analitik\/transaksi\?periode=bulan-lalu$/.test(spv.url()) && await spv.getAttribute('[data-pdc-an-tab="transaksi"]', 'aria-current') === 'page',
    'Tab Barang → Transaksi (periode ikut)');
  ok(await spv.locator('[data-back]').count() === 0, 'Tab Transaksi tanpa tombol Kembali (setara tab Barang)');

  // ---------------------------------------------------------------- tanpa filter
  const kpi = async (p, k) => text(p, `[data-pdc-an-kpi="${k}"]`);
  const count = async p => Number((await text(p, '[data-pdc-an-kpi="transaksi"] p.tabular')).replace(/\D/g, ''));
  await spv.goto(B + T);
  ok(/^Transaksi 4/.test(await kpi(spv, 'transaksi')) && /Rp 1,02 jt/.test(await kpi(spv, 'omzet'))
    && /Pelanggan 3 yang punya nomor \+ 1 transaksi tanpa nomor/.test(await kpi(spv, 'pelanggan')),
    'Tanpa filter: 4 transaksi, omzet Rp 1,02 jt, 3 pelanggan + 1 transaksi tanpa nomor');
  ok(/Naik/.test(await kpi(spv, 'transaksi')) && await spv.locator('[data-pdc-an-share]').count() === 0,
    'Dibanding periode lalu (1 transaksi → naik); tanpa filter tidak ada "% dari"');
  ok(await spv.getAttribute(`[data-pdc-an-heat="${DOW}-10"]`, 'aria-label') === `${['', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'][DOW]} 10.00–10.59: 2 transaksi`
    && await spv.getAttribute('[data-pdc-an-heatmap]', 'data-pdc-an-heatmap') === '2' && await spv.locator('[data-pdc-an-heat]').count() === 3,
    'Peta panas: jam 10 hari ini = 2 transaksi (tertinggi), 3 kotak terisi');
  const buckets = await spv.locator('[data-pdc-an-bucket-n]').evaluateAll(els => els.map(e => e.textContent.trim()).join(','));
  ok(buckets === '1,1,1,1,0', 'Sebaran nominal: < 100 rb, 100–199 rb, 200–499 rb, 500–999 rb masing-masing 1; ≥ 1 jt 0');
  ok(await spv.locator('[data-pdc-an-filter]').evaluate(e => e.open) && await spv.locator('[data-pdc-an-chip]').count() === 0,
    'Panel filter terbuka saat belum ada filter');

  // ---------------------------------------------------------------- form filter: belanja minimal Rp200.000
  await spv.fill('[data-pdc-an-filter-form] input[name=min]', '200.000');
  await Promise.all([spv.waitForNavigation(), spv.click('[data-pdc-an-filter-form] button[type=submit]')]);
  ok(/min=200\.000/.test(spv.url()) && /^Transaksi 2/.test(await kpi(spv, 'transaksi')) && await text(spv, '[data-pdc-an-share]') === '50%'
    && /Rp 850 rb/.test(await kpi(spv, 'omzet')), 'Belanja ≥ Rp200.000: 2 transaksi (50% dari 4), omzet Rp 850 rb');
  ok(await text(spv, '[data-pdc-an-chip]') === 'Belanja ≥ Rp200.000' && !await spv.locator('[data-pdc-an-filter]').evaluate(e => e.open)
    && await spv.inputValue('[data-pdc-an-filter-form] input[name=min]') === '200.000', 'Label filter aktif; panel tertutup; isian tetap 200.000');
  ok(/min=200000/.test(await spv.getAttribute('[data-pdc-sales-period] a:has-text("Bulan lalu")', 'href')), 'Ganti periode mempertahankan filter');
  await Promise.all([spv.waitForNavigation(), spv.click('[data-pdc-an-list-tab="pelanggan"]')]);
  const custs = await spv.locator('[data-pdc-an-customer]').evaluateAll(els => els.map(e => e.dataset.pdcAnCustomer).join(','));
  ok(custs === `${CC},${CA}` && await text(spv, `[data-pdc-an-customer="${CC}"] [data-pdc-an-customer-total]`) === 'Rp 600.000'
    && /Belanja pertama/.test(await text(spv, `[data-pdc-an-customer="${CC}"]`)) && !/Belanja pertama/.test(await text(spv, `[data-pdc-an-customer="${CA}"]`)),
    'Daftar pelanggan: belanja terbesar dulu (C Rp 600.000 belanja pertama, lalu A)');
  ok(/Setia/.test(await text(spv, `[data-pdc-an-customer="${CA}"]`)) && /Perempuan · 30 th/.test(await text(spv, `[data-pdc-an-customer="${CA}"]`))
    && (await spv.getAttribute(`[data-pdc-an-customer="${CA}"] a`, 'href')).endsWith('/customer/lihat/' + CA),
    'Pelanggan A: segmen Setia, Perempuan 30 th, tautan ke profil');
  await Promise.all([spv.waitForNavigation(), spv.click('[data-pdc-an-chip] a')]);
  ok(!/min=/.test(spv.url()) && /lihat=pelanggan/.test(spv.url()) && await spv.locator('[data-pdc-an-customer]').count() === 3, 'Hapus label → filter hilang, daftar tetap Pelanggan');

  // ---------------------------------------------------------------- filter lain (lewat URL)
  const n = async q => { await spv.goto(B + T + '?' + q); return count(spv); };
  ok(await n('pembeli=baru') === 2 && await n('pembeli=lama') === 1 && await n('pembeli=umum') === 1 && await n('pembeli=nomor') === 3,
    'Pembeli: baru 2 (B, C), lama 1 (A), umum 1, punya nomor 3');
  ok(await n('gender=Perempuan') === 1 && await n('gender=kosong') === 1 && await n('usia=35') === 1 && await n('usia=kosong') === 1,
    'Gender perempuan 1, gender kosong 1 (C), usia 35–44 1 (B), usia kosong 1');
  ok(await n('segmen=setia') === 1 && await n('qty=3') === 2 && await n('barang=PDC-SERUM') === 2,
    'Segmen Setia 1 (A), ≥ 3 barang 2 (A & C), berisi serum 2');
  ok(await n('penjual=s501') === 2 && /Penjual: SARI UJI/.test(await text(spv, '[data-pdc-an-chips]')) && await n('penjual=-') === 2,
    'Penjual SARI UJI 2 transaksi (label bernama), tanpa penjual 2');
  ok(await n('jam_dari=14&jam_sampai=20') === 2 && await n(`hari=${DOW % 7 + 1}`) === 0, 'Jam 14–20: 2 transaksi; hari lain: 0');
  ok(await n('min=abc&hari=9&usia=99&penjual=x') === 4 && await spv.locator('[data-pdc-an-chip]').count() === 0, 'Masukan tidak sah diabaikan');
  await spv.goto(B + T);
  await Promise.all([spv.waitForNavigation(), spv.click(`[data-pdc-an-heat="${DOW}-10"]`)]);
  ok(await count(spv) === 2 && new RegExp(`hari=${DOW}`).test(spv.url()) && /Jam 10\.00–10\.59/.test(await text(spv, '[data-pdc-an-chips]')),
    'Klik kotak peta panas → saring hari & jam itu (2 transaksi)');
  await spv.goto(B + T);
  await Promise.all([spv.waitForNavigation(), spv.click('[data-pdc-an-bucket="3"]')]);
  ok(await count(spv) === 1 && /Belanja Rp500\.000–Rp999\.999/.test(await text(spv, '[data-pdc-an-chips]')), 'Klik sebaran nominal → saring Rp500.000–Rp999.999');
  await spv.goto(B + T);
  await Promise.all([spv.waitForNavigation(), spv.click('[data-pdc-an-quick]:has-text("Pelanggan baru")')]);
  ok(await count(spv) === 2 && /pembeli=baru/.test(spv.url()), 'Contoh cepat "Pelanggan baru"');

  // ---------------------------------------------------------------- ekspor (pdc.export: Admin & Admin PDC)
  ok(await spv.locator('[data-pdc-an-export]').count() === 0 && await status(spv, '/pdc/analitik/ekspor') === 403, 'Supervisor PDC tidak bisa ekspor');
  await rina.goto(B + T + '?min=200000');
  const href = await rina.getAttribute('[data-pdc-an-export]', 'href');
  const res = await rina.request.get(href);
  ok(/min=200000/.test(href) && res.status() === 200 && /spreadsheetml/.test(res.headers()['content-type'] || ''), 'Admin: ekspor transaksi hasil filter (Excel)');
  const res2 = await rina.request.get(B + '/pdc/analitik/ekspor?lihat=pelanggan&pembeli=baru');
  ok(res2.status() === 200 && /analitik_pdc_pelanggan_/.test(res2.headers()['content-disposition'] || ''), 'Admin: ekspor daftar pelanggan');
  ok(Number(sql("SELECT COUNT(*) FROM export_logs WHERE judul LIKE 'Analitik%'")) === 2, 'Ekspor tercatat di Log Ekspor');

  // ---------------------------------------------------------------- aksesibilitas (HP)
  const phone = await login('spv.pdc@primaderma.id', { width: 390, height: 844 });
  for (const url of [T, T + '?lihat=pelanggan&min=100000']) {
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

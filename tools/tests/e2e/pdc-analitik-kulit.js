// Analitik Primaderma Center — tab Profil kulit / progres sebelum–sesudah (PR 8B; dulu /pdc/analitik/kulit, tanpa migrasi, keputusan 23 Des 2026 —
// docs/keputusan/2026-12-23-progres-siklus-ringkasan-pdc.md): pasangan dua cek LineVu berjarak ≥ 14 hari, penilaian dari status
// LineVu, barang yang dibeli di antara dua cek, rekap per produk (≥ 3 pasangan), detail produk, dan kartu Bandingkan di profil
// (semua metrik + belanja di antara kedua tanggal). Izin pdc.sales. Data cek & order fiktif (DB uji).
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

const K = '/pdc/analitik/laporan/kulit';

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

  // ---------------------------------------------------------------- toko PDC, akun PDC, cek kulit & belanja fiktif
  const rina = await login('rina.admin@primaderma.id');
  const KOTA = sql('SELECT id FROM cities ORDER BY id LIMIT 1');
  await env.api(rina, 'pdc/simpan_toko', { nama_toko: 'Primaderma Center', kode: 'PDC', kota_id: KOTA,
    retailer_id: sql('SELECT id FROM retailers ORDER BY id LIMIT 1') });
  const PDC = sql("SELECT id FROM stores WHERE unit = 'pdc'");
  for (const [email, role] of [['ba.pdc@primaderma.id', 'ba_pdc'], ['spv.pdc@primaderma.id', 'supervisor_pdc']]) {
    sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
      SELECT 'UJI ${role}', '${email}', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), ${KOTA}, 1, 0, NOW() FROM users WHERE email = 'rina.admin@primaderma.id'`);
  }
  const SPV = sql("SELECT id FROM users WHERE email = 'spv.pdc@primaderma.id'");
  const [CA, CB, CC, CD, CE] = sql('SELECT id FROM customers WHERE kode IS NOT NULL ORDER BY id LIMIT 5').split(/\r?\n/);
  const skin = (customer, daysAgo, statuses) => {
    sql(`INSERT INTO skin_analyses (customer_id, store_id, dibuat_oleh, tanggal_pemeriksaan, persetujuan_pada, dibuat_pada)
      VALUES (${customer}, ${PDC}, ${SPV}, '${env.today(-daysAgo)}', NOW(), NOW())`);
    const id = sql(`SELECT MAX(id) FROM skin_analyses WHERE customer_id = ${customer}`);
    for (const [m, s] of Object.entries(statuses)) {
      sql(`INSERT INTO skin_analysis_results (analysis_id, metrik, rata_rata, status) VALUES (${id}, '${m}', 50, '${s}')`);
    }
    return id;
  };
  let oid = 87000;
  const buy = (customer, daysAgo, items) => {
    oid++;
    const total = items.reduce((t, i) => t + i[2], 0);
    sql(`INSERT INTO jubelio_orders (salesorder_id, salesorder_no, nama_pembeli, customer_id, store_id, tanggal, grand_total, penjual_dibaca,
      disinkron_pada) VALUES (${oid}, 'SO-${oid}', 'UJI', ${customer}, ${PDC}, '${env.today(-daysAgo)} 11:00:00', ${total}, 1, NOW())`);
    for (const [kode, nama, harga] of items) {
      sql(`INSERT INTO jubelio_order_items (salesorder_id, kode_barang, nama_barang, qty, harga, diskon, jumlah)
        VALUES (${oid}, '${kode}', '${nama}', 1, ${harga}, 0, ${harga})`);
    }
  };
  const SERUM = ['PDC-SERUM', 'SERUM UJI', 150000];
  const TONER = ['PDC-TONER', 'TONER UJI', 90000];
  const A1 = skin(CA, 40, { pores: 'Buruk', red: 'Normal' }); const A2 = skin(CA, 10, { pores: 'Normal', red: 'Normal' });   // 1 membaik
  skin(CB, 40, { pores: 'Normal', wrinkles: 'Buruk' }); skin(CB, 10, { pores: 'Baik', wrinkles: 'Normal' });                // 2 membaik
  skin(CC, 40, { pores: 'Normal' }); skin(CC, 10, { pores: 'Buruk' });                                                        // 1 memburuk
  skin(CD, 40, { pores: 'Normal' }); skin(CD, 10, { pores: 'Normal' });                                                       // tanpa belanja
  skin(CE, 40, { pores: 'Buruk' }); skin(CE, 35, { pores: 'Baik' });                                                          // jarak 5 hari
  buy(CA, 40, [SERUM]);                    // hari cek pertama: tidak dihitung
  buy(CA, 20, [SERUM, TONER]); buy(CB, 25, [SERUM]); buy(CC, 10, [SERUM]);   // hari cek kedua: dihitung
  buy(CE, 38, [SERUM]);

  // ---------------------------------------------------------------- akses & rekap
  const spv = await login('spv.pdc@primaderma.id');
  const baPdc = await login('ba.pdc@primaderma.id');
  ok(await status(spv, K) === 200 && await status(rina, K) === 200 && await status(baPdc, K) === 403 && await status(spv, K + '?b=TIDAK-ADA') === 404,
    'Tab Kulit: Supervisor PDC & Admin; BA PDC (tanpa pdc.sales) tidak; barang tak dikenal 404');
  await spv.goto(B + K);
  ok(await spv.locator('[data-an-tab="kulit"][aria-current="page"]').count() === 1 && await spv.locator('[data-pdc-sk-note]').count() === 1,
    'Tab Kulit aktif + catatan "Pengamatan, bukan uji klinis"');
  const kpi = async k => text(spv, `[data-pdc-sk-kpi="${k}"]`);
  ok(/^Pasangan cek 4 dari 4 pelanggan/.test(await kpi('pasangan')), 'Pasangan: 4 dari 4 pelanggan (cek berjarak 5 hari tidak dipasangkan)');
  ok(/^Membaik per pasangan 0,8 metrik memburuk 0,3 metrik/.test(await kpi('membaik')), 'Rata-rata membaik 0,8 & memburuk 0,3 metrik per pasangan');
  ok(/^Belanja di antara cek 67%/.test(await kpi('dengan')) && await text(spv, '[data-pdc-sk-without]') === '0%',
    'Dengan belanja di antaranya: 67% lebih banyak membaik; tanpa belanja 0%');
  ok(/^Produk dengan data cukup 1 .*\+ 1 produk belum cukup data/.test(await kpi('produk')), 'Produk cukup data: serum; toner belum cukup data');
  const row = '[data-pdc-sk-product="PDC-SERUM"]';
  ok(/SERUM UJI/.test(await text(spv, row)) && await text(spv, row + ' [data-pdc-sk-better]') === '1' && await text(spv, row + ' [data-pdc-sk-worse]') === '0,3'
    && await text(spv, row + ' [data-pdc-sk-net]') === '67%' && /Pori-pori/.test(await text(spv, row)),
    'Serum: 3 pasangan, membaik 1, memburuk 0,3, 67% lebih banyak membaik, paling sering membaik pori-pori');
  ok(await spv.locator('[data-pdc-sk-product="PDC-TONER"]').count() === 0, 'Toner (1 pasangan) tidak ditampilkan angkanya');

  // ---------------------------------------------------------------- detail produk
  await Promise.all([spv.waitForNavigation(), spv.click(row + ' a')]);
  ok(/b=PDC-SERUM/.test(spv.url()) && await spv.locator('[data-pdc-sk-pair]').count() === 3
    && /2 membaik · 0 tetap · 1 memburuk/.test(await text(spv, '[data-pdc-sk-metric="pores"]')),
    'Detail serum: 3 pelanggan; pori-pori 2 membaik, 1 memburuk');
  ok(/semua pasangan: 0,8 metrik/.test(await text(spv, '[data-pdc-sk-kpi="membaik"]')), 'Detail: pembanding semua pasangan');
  ok(/\/pdc\/analitik\/laporan\/kulit\?/.test(await spv.locator('[data-back]').getAttribute('href')), 'Detail: Kembali ke tab Profil kulit');
  await spv.goto(B + '/pdc/analitik/kulit?b=PDC-SERUM');
  ok(/\/pdc\/analitik\/laporan\/kulit\?b=PDC-SERUM$/.test(spv.url()) && await spv.locator('[data-pdc-sk-pair]').count() === 3,
    'Alamat lama /pdc/analitik/kulit?b= → tab Profil kulit, detail produk ikut (PR 8B)');
  await spv.goto(B + K + '?b=PDC-TONER');
  ok(await spv.locator('[data-pdc-sk-thin]').count() === 1, 'Produk 1 pasangan: peringatan belum cukup data');

  // ---------------------------------------------------------------- profil: kartu Bandingkan
  await spv.goto(B + K + '?b=PDC-SERUM');
  await Promise.all([spv.waitForNavigation(), spv.click(`[data-pdc-sk-pair="${CA}"] [data-pdc-sk-compare]`)]);
  ok(new RegExp(`tab=analisis&sebelum=${A1}&sesudah=${A2}`).test(spv.url()), 'Bandingkan → profil, tab Analisis kulit dengan dua cek pasangan itu');
  ok(/Membaik, 1 metrik/.test(await text(spv, '[data-skin-summary-count="membaik"]')) && /Tetap, 1 metrik/.test(await text(spv, '[data-skin-summary-count="tetap"]')),
    'Profil: ringkasan semua metrik (1 membaik, 1 tetap)');
  const between = await text(spv, '[data-skin-between]');
  ok(/SERUM UJI, TONER UJI/.test(between) && /Rp\s?240\.000/.test(between), 'Profil: belanja di antara kedua tanggal (serum & toner, Rp240.000)');
  ok(await spv.locator('[data-skin-between] li').count() === 1, 'Belanja di hari cek pertama tidak ikut (hanya 1 transaksi)');
  const tlKulit = await login('bayu.tl@primaderma.id');
  await tlKulit.goto(spv.url());
  ok(/SERUM UJI, TONER UJI/.test(await text(tlKulit, '[data-skin-between]')), 'TL lapangan: belanja di antara kedua tanggal juga tampil (sama dengan Riwayat belanja, 25 Des 2026)');
  ok(await status(tlKulit, '/analitik/laporan/kulit') === 403, 'TL (tanpa pdc.sales): tab Profil kulit ditolak');

  // ---------------------------------------------------------------- aksesibilitas (HP)
  const phone = await login('spv.pdc@primaderma.id', { width: 390, height: 844 });
  for (const url of [K, K + '?b=PDC-SERUM']) {
    await phone.goto(B + url);
    await phone.evaluate(AXE);
    const v = await phone.evaluate(async () => (await axe.run('main', { runOnly: ['wcag2a', 'wcag2aa'] })).violations.map(x => x.id));
    ok(v.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
      'axe + tanpa geser horizontal (HP) ' + url + ': ' + (v.join(', ') || '0 pelanggaran'));
  }
  ok(errors.length === 0, 'Tanpa galat JavaScript' + (errors.length ? ': ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

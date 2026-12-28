// Analitik Retail — Tahap C: toko & wilayah (tab Toko & tim /analitik/laporan/tim sejak PR 8A, dulu /analitik/toko; keputusan 24 Des 2026 §6 — docs/keputusan/2026-12-24-analitik-retail.md):
// ringkasan, penanda Menurun / Sepi, tabel toko (urut nilai / kunjungan tanpa muat ulang — revisi 26 Des 2026, konversi + data sedikit,
// vs periode lalu), per kota (kartu Tanpa BA & Per retailer dihapus 26 Des), ekspor Excel, wilayah TL vs Admin, detail toko (grafik, BA & kontribusi, produk terlaris, peluang produk, asal
// customer per kecamatan). Data LogBook fiktif di toko uji ber-retailer sendiri (saringan retailer = tanpa data demo).
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

const D = n => env.today(-n);   // n hari lalu
const RANGE = `periode=pilih&dari=${D(29)}&sampai=${D(0)}`;   // pembanding: 30 hari sebelumnya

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
  const cell = (p, row, c) => text(p, `${row} [data-an-cell="${c}"]`);
  const order = (p, sel, attr) => p.$$eval(sel, (r, a) => r.map(x => x.getAttribute(a)).join(','), attr);

  // ---------------------------------------------------------------- toko, produk, customer & LogBook fiktif
  const TL = sql("SELECT id FROM users WHERE email = 'bayu.tl@primaderma.id'");
  const TL_CITY = sql(`SELECT COALESCE((SELECT kota_id FROM user_cities WHERE user_id = ${TL} ORDER BY kota_id LIMIT 1), kota_id) FROM users WHERE id = ${TL}`);
  const FAR = sql(`SELECT id FROM cities WHERE id <> ${TL_CITY} AND id NOT IN (SELECT kota_id FROM user_cities WHERE user_id = ${TL}) ORDER BY id LIMIT 1`);
  const CITY = sql(`SELECT nama_kota FROM cities WHERE id = ${TL_CITY}`);
  const FAR_CITY = sql(`SELECT nama_kota FROM cities WHERE id = ${FAR}`);
  sql("INSERT INTO retailers (nama_retailer, status_aktif) VALUES ('RETAILER UJI TOKO', 1)");
  const RET = sql("SELECT id FROM retailers WHERE nama_retailer = 'RETAILER UJI TOKO'");
  const OTHER_RET = sql(`SELECT id FROM retailers WHERE id <> ${RET} ORDER BY id LIMIT 1`);
  const store = (nama, kode, kota, aktif, ret) => {
    sql(`INSERT INTO stores (nama_toko, kode, kota_id, retailer_id, status_aktif, unit) VALUES ('${nama}', '${kode}', ${kota}, ${ret || RET}, ${aktif}, 'lapangan')`);
    return sql(`SELECT id FROM stores WHERE kode = '${kode}'`);
  };
  const T1 = store('TOKO UJI TK SATU', 'UJITK1', TL_CITY, 1);
  const T2 = store('TOKO UJI TK DUA', 'UJITK2', TL_CITY, 1);
  const T3 = store('TOKO UJI TK TIGA', 'UJITK3', TL_CITY, 0);
  const T4 = store('TOKO UJI TK LUAR', 'UJITK4', FAR, 1);
  const T5 = store('TOKO UJI TK PEMBANDING', 'UJITK5', TL_CITY, 1, OTHER_RET);   // retailer lain: hanya untuk peluang produk
  const AYU = sql("SELECT id FROM users WHERE email = 'ayu.ba@primaderma.id'");
  const PUTRI = sql("SELECT id FROM users WHERE email = 'putri.ba@primaderma.id'");
  for (const s of [T1, T2, T4, T5]) sql(`INSERT INTO store_ba (store_id, user_id, ditetapkan_oleh, ditetapkan_pada) VALUES (${s}, ${AYU}, ${AYU}, NOW())`);
  const product = (kode, nama, harga) => {
    sql(`INSERT INTO products (kode_barang, nama_produk, jenis, satuan, harga, batas_stok_minimum, status_aktif) VALUES ('${kode}', '${nama}', 'Jual', 'pcs', ${harga}, 0, 1)`);
    return sql(`SELECT id FROM products WHERE kode_barang = '${kode}'`);
  };
  const A = product('UJI-TK-A', 'SERUM UJI TOKO', 100000);
  const Bp = product('UJI-TK-B', 'TONER UJI TOKO', 50000);
  const C = product('UJI-TK-C', 'KRIM UJI PELUANG', 1000000);
  const S = sql("SELECT id FROM products WHERE jenis = 'Sample' ORDER BY id LIMIT 1");
  const kec = cond => sql(`SELECT IFNULL((SELECT k.kode FROM wil_kecamatan k JOIN wil_kabupaten b ON b.kode = k.kabupaten_kode WHERE ${cond} ORDER BY k.kode LIMIT 1), '')`);
  const HOME = `b.nama IN (CONCAT('Kabupaten ', '${CITY}'), CONCAT('Kota ', '${CITY}'))`;
  const KEC_HOME = kec(HOME);
  const KEC_AWAY = kec(`NOT (${HOME})`);
  const customer = (no, kecamatan) => {
    sql(`INSERT INTO customers (nama_customer, no_hp, kecamatan_kode, dibuat_pada) VALUES ('UJI TOKO ${no}', '08130099${no}', ${kecamatan ? `'${kecamatan}'` : 'NULL'}, NOW())`);
    return sql(`SELECT id FROM customers WHERE no_hp = '08130099${no}'`);
  };
  const [C1, C2, C3, C4, C5] = [['0001', KEC_HOME], ['0002', KEC_HOME], ['0003', KEC_AWAY], ['0004', null], ['0005', null]].map(c => customer(...c));
  const logbook = (date, storeId, ba, cust, items, baru) => {
    sql(`INSERT IGNORE INTO visits (ba_id, store_id, tanggal) VALUES (${ba}, ${storeId}, '${date}')`);
    const visit = sql(`SELECT id FROM visits WHERE ba_id = ${ba} AND store_id = ${storeId} AND tanggal = '${date}'`);
    const buys = items.filter(i => i[1] === 'Purchase');
    sql(`INSERT INTO logbooks (visit_id, tanggal, customer_id, nama_customer, no_hp, jam_kunjungan, topik_edukasi, status_validasi,
      pertama, membeli, terjual, nilai, sample, tester, dibuat_pada) SELECT ${visit}, '${date}', id, nama_customer, no_hp, '10:00',
      'Uji toko', 'Valid', ${baru ? 1 : 0}, ${buys.length ? 1 : 0}, ${buys.reduce((s, i) => s + i[2], 0)},
      ${buys.reduce((s, i) => s + i[2] * i[3], 0)}, ${items.filter(i => i[1] === 'Sample').reduce((s, i) => s + i[2], 0)}, 0, NOW()
      FROM customers WHERE id = ${cust}`);
    const lb = sql('SELECT MAX(id) FROM logbooks');
    for (const [prod, jenis, qty, harga] of items) {
      sql(`INSERT INTO logbook_items (logbook_id, produk_id, jenis_item, jumlah, harga_satuan) VALUES (${lb}, ${prod}, '${jenis}', ${qty}, ${harga || 'NULL'})`);
    }
  };
  const buy = (prod, qty, harga) => [prod, 'Purchase', qty, harga];
  logbook(D(10), T1, AYU, C1, [buy(A, 2, 100000)], true);
  logbook(D(10), T1, AYU, C2, [[S, 'Sample', 1, null]], true);
  logbook(D(5), T1, AYU, C3, [buy(Bp, 1, 50000)]);
  logbook(D(5), T1, PUTRI, C4, [buy(A, 1, 100000)]);                 // BA yang tidak ditugaskan di toko ini
  for (let i = 0; i < 5; i++) logbook(D(40), T1, AYU, C5, [buy(A, 1, 100000)]);   // periode lalu: 5 kunjungan, Rp500 rb → turun 30%
  logbook(D(40), T2, AYU, C5, [buy(Bp, 1, 50000)]);                  // periode ini kosong → Sepi
  logbook(D(3), T4, AYU, C5, [buy(A, 4, 100000)], true);
  logbook(D(3), T5, AYU, C5, [buy(C, 50, 1000000)]);                 // produk terlaris di kota yang belum dijual di toko satu

  const rina = await login('rina.admin@primaderma.id');
  const bayu = await login('bayu.tl@primaderma.id');
  const sinta = await login('sinta.mr@primaderma.id');
  const ayu = await login('ayu.ba@primaderma.id');

  // ---------------------------------------------------------------- hak akses & tab
  ok(await status(rina, '/analitik/laporan/tim') === 200 && await status(bayu, '/analitik/laporan/tim') === 200 && await status(sinta, '/analitik/laporan/tim') === 200
    && await status(ayu, '/analitik/laporan/tim') === 403 && await status(ayu, '/analitik/toko/' + T1) === 403, 'Toko: izin performa.view (BA tidak)');
  ok(await status(bayu, '/analitik/toko/' + T4) === 404 && await status(rina, '/analitik/toko/999999') === 404,
    'Detail: toko di luar wilayah TL / tidak dikenal → 404');
  await rina.goto(B + '/analitik/sample?' + RANGE + '&retailer=' + RET);
  const tab = rina.locator('[data-an-tab="tim"]');
  ok(new RegExp('analitik/laporan/tim\\?.*retailer=' + RET).test(await tab.getAttribute('href')), 'Tab Toko & tim membawa periode & saringan');
  await Promise.all([rina.waitForURL(/analitik\/laporan\/tim/), tab.click()]);
  ok(await rina.getAttribute('[data-an-tabs]', 'data-an-tabs') === 'tim'
    && await rina.locator('#sidebar a[href$="/analitik/laporan/tim"][aria-current="page"]').count() === 1, 'Tab Toko & tim aktif, submenu Toko & tim tersorot');
  await rina.goto(B + '/analitik/toko?' + RANGE + '&retailer=' + RET);
  ok(new RegExp('/analitik/laporan/tim\\?.*retailer=' + RET + '$').test(rina.url()), 'Alamat lama /analitik/toko → tab Toko & tim, saringan ikut');

  // ---------------------------------------------------------------- ringkasan, penanda, tabel (retailer uji)
  ok(/^Toko aktif ?3/.test(await text(rina, '[data-an-kpi="aktif"]')) && /2 ada kunjungan · 1 sepi/.test(await text(rina, '[data-an-kpi="aktif"]')),
    'Ringkasan: 3 toko aktif, 2 ada kunjungan, 1 sepi');
  ok(/^Kunjungan ?5/.test(await text(rina, '[data-an-kpi="kunjungan"]')) && /1,3 per hari kerja · 3 customer baru/.test(await text(rina, '[data-an-kpi="kunjungan"]'))
    && /80%/.test(await text(rina, '[data-an-kpi="konversi"]')) && /4 dari 5 kunjungan membeli/.test(await text(rina, '[data-an-kpi="konversi"]'))
    && /harga toko mitra · Rp 250 rb per toko/.test(await text(rina, '[data-an-kpi="nilai"]')), 'Kunjungan 5 (1,3 per hari kerja, 3 baru), konversi 80% (4 dari 5), Rp 250 rb per toko');
  ok(await text(rina, '[data-an-lead] p:first-child') === '5 kunjungan BA di 3 toko aktif, 8 dari 10 kunjungan berujung pembelian senilai '
    + 'Rp 750 rb. 1 toko punya BA bertugas tetapi tidak ada LogBook. 1 toko nilainya turun ≥ 30% dari periode lalu.'
    && /dibanding/.test(await text(rina, '[data-an-lead] p:last-child')),
    'Kalimat ringkasan: kunjungan, toko aktif, 8 dari 10 membeli, nilai, sepi & menurun (pengganti kartu Menurun), ada pembanding');
  ok(await rina.locator('[data-an-falling]').count() === 0 && await rina.locator('[data-an-quiet-item]').count() === 1
    && await rina.locator(`[data-an-quiet-item="${T2}"]`).count() === 1 && /1 BA/.test(await text(rina, `[data-an-quiet-item="${T2}"]`)),
    'Tanpa kartu Menurun; Sepi: toko dua berjajar di bawah tabel (bukan baris tabel)');
  ok(await rina.locator('[data-an-orphans], [data-an-orphan], [data-an-assign]').count() === 0, 'Kartu Tanpa BA tidak ditampilkan lagi');
  ok(await order(rina, '[data-an-store]', 'data-an-store') === [T4, T1].join(','), 'Urut nilai: luar (Rp400 rb), satu; toko sepi & tanpa BA tidak di tabel');
  const t1 = `[data-an-store="${T1}"]`;
  ok(await cell(rina, t1, 'kunjungan') === '4' && /^3 hari · 1,3\/hari/.test(await cell(rina, t1, 'hari')) && await cell(rina, t1, 'baru') === '2'
    && /^75% 3 dari 4 · sedikit$/.test(await cell(rina, t1, 'konversi')) && /350/.test(await cell(rina, t1, 'nilai'))
    && /87\.500/.test(await rina.getAttribute(`${t1} [data-an-cell="per"] span`, 'title')) && await cell(rina, t1, 'sample') === '1 pcs',
    'Toko satu: 4 kunjungan, 3 hari kerja, 2 baru, konversi 75% (data sedikit), Rp350 rb, Rp87.500 per kunjungan, 1 pcs sample');
  ok(await rina.locator(`${t1} [data-an-flag="menurun"]`).count() === 1 && await rina.locator(`[data-an-store="${T2}"]`).count() === 0,
    'Tanda Menurun di baris toko satu; toko sepi tidak di tabel');
  // Urut Kunjungan tanpa muat ulang: penanda di window tetap ada (tidak ada navigasi), alamat & tautan ekspor ikut ?urut=
  await rina.evaluate(() => { window.__anNoReload = 1; });
  await rina.click('[data-an-sort-by="kunjungan"]');
  ok(await order(rina, '[data-an-store]', 'data-an-store') === [T1, T4].join(',') && await rina.getAttribute('[data-an-sort]', 'data-an-sort') === 'kunjungan'
    && await rina.evaluate(() => window.__anNoReload === 1), 'Urut kunjungan tanpa muat ulang: satu, luar');
  ok(/urut=kunjungan/.test(rina.url()) && /urut=kunjungan/.test(await rina.getAttribute('[data-an-export]', 'href'))
    && await rina.getAttribute('[data-an-sort-by="kunjungan"]', 'aria-current') === 'true'
    && await rina.getAttribute('[data-an-sort-by="nilai"]', 'aria-current') === null
    && await rina.locator('[data-an-area] input[name="urut"][value="kunjungan"]').count() === 1, 'Alamat, ekspor, saringan & tab aktif ikut urut kunjungan');
  await rina.click('[data-an-sort-by="konversi"]');
  ok(await order(rina, '[data-an-store]', 'data-an-store') === [T4, T1].join(',') && /urut=konversi/.test(rina.url())
    && await rina.evaluate(() => window.__anNoReload === 1), 'Urut konversi tanpa muat ulang: luar (100%), satu (75%)');
  await rina.click('[data-an-sort-by="nilai"]');
  ok(await order(rina, '[data-an-store]', 'data-an-store') === [T4, T1].join(',') && !/urut=/.test(rina.url())
    && await rina.locator('[data-an-area] input[name="urut"]').count() === 0 && await rina.evaluate(() => window.__anNoReload === 1),
    'Kembali ke urut nilai tanpa muat ulang; ?urut dihapus');
  await rina.goto(B + '/analitik/laporan/tim?' + RANGE + '&retailer=' + RET + '&urut=kunjungan');
  ok(await order(rina, '[data-an-store]', 'data-an-store') === [T1, T4].join(','), 'Tautan langsung ?urut=kunjungan tetap terurut dari server');
  ok(await order(rina, '[data-an-group="kota"] [data-an-group-row]', 'data-an-group-row') === [FAR_CITY, CITY].join(',')
    && await cell(rina, `[data-an-group="kota"] [data-an-group-row="${CITY}"]`, 'aktif') === '2'
    && await cell(rina, `[data-an-group="kota"] [data-an-group-row="${CITY}"]`, 'kunjungan') === '4', 'Per kota: kota luar (nilai terbesar) lalu kota TL (2 toko, 4 kunjungan)');
  ok(await rina.locator('[data-an-group="retailer"]').count() === 0, 'Per retailer tidak ditampilkan lagi');

  // ---------------------------------------------------------------- wilayah & ekspor
  await bayu.goto(B + '/analitik/laporan/tim?' + RANGE + '&retailer=' + RET);
  ok(await order(bayu, '[data-an-store]', 'data-an-store') === String(T1) && /^Toko aktif ?2/.test(await text(bayu, '[data-an-kpi="aktif"]')),
    'TL: hanya toko di kotanya');
  await sinta.goto(B + '/analitik/laporan/tim?' + RANGE + '&retailer=' + RET);
  ok(await sinta.locator('[data-an-store]').count() === 2 && await sinta.locator('[data-an-export]').count() === 1
    && await status(sinta, '/analitik/ekspor_toko') === 200, 'Manager Retail: nasional, dengan ekspor (laporan.export, migrasi 121)');
  await rina.goto(B + '/analitik/laporan/tim?' + RANGE + '&retailer=' + RET);
  const href = await rina.getAttribute('[data-an-export]', 'href');
  const res = await rina.request.get(href);
  ok(new RegExp('retailer=' + RET).test(href) && res.status() === 200 && /spreadsheetml/.test(res.headers()['content-type'] || '')
    && /analitik_toko_/.test(res.headers()['content-disposition'] || '')
    && Number(sql("SELECT COUNT(*) FROM export_logs WHERE judul = 'Analitik toko Retail'")) === 2, 'Admin: ekspor Excel tabel toko, tercatat di Log Ekspor (MR + Admin)');

  // ---------------------------------------------------------------- detail toko
  await Promise.all([rina.waitForURL(/analitik\/toko\/\d+/), rina.click(`${t1} a`)]);
  ok(new RegExp('/analitik/toko/' + T1 + '\\?.*retailer=' + RET).test(rina.url()), 'Detail membawa periode & saringan');
  ok(/^Kunjungan ?4/.test(await text(rina, '[data-an-kpi="kunjungan"]')) && /Turun 20%/.test(await text(rina, '[data-an-kpi="kunjungan"]'))
    && /Turun 30%/.test(await text(rina, '[data-an-kpi="nilai"]')) && /75%/.test(await text(rina, '[data-an-kpi="konversi"]'))
    && /^Customer baru ?2/.test(await text(rina, '[data-an-kpi="baru"]')), 'Detail: 4 kunjungan (turun 20%), nilai turun 30%, konversi 75%, 2 customer baru');
  ok(await rina.locator('[data-an-trend="kunjungan"]').count() === 1 && await rina.locator('[data-an-trend="nilai"]').count() === 1, 'Grafik kunjungan & nilai');
  ok(await order(rina, '[data-an-ba]', 'data-an-ba') === [AYU, PUTRI].join(',') && /^.*71%/.test(await text(rina, `[data-an-ba="${AYU}"]`))
    && /tidak ditugaskan/.test(await text(rina, `[data-an-ba="${PUTRI}"]`)) && /29%/.test(await text(rina, `[data-an-ba="${PUTRI}"]`)),
    'BA: Ayu 71% (ditugaskan), Putri 29% (tidak ditugaskan)');
  ok(await order(rina, '[data-an-top-item]', 'data-an-top-item') === [A, Bp].join(',')
    && new RegExp('/analitik/produk/' + A + '\\?.*toko=' + T1).test(await rina.getAttribute(`[data-an-top-item="${A}"] a`, 'href')),
    'Produk terlaris: serum, toner (tautan ke Analitik produk toko ini)');
  ok(await rina.locator(`[data-an-chance="${C}"]`).count() === 1 && await rina.locator(`[data-an-chance="${A}"], [data-an-chance="${Bp}"]`).count() === 0,
    'Peluang produk: krim terlaris di kota (belum terjual di sini), tanpa produk yang sudah terjual');
  ok(KEC_HOME !== '' && KEC_AWAY !== '' && await rina.getAttribute('[data-an-origin]', 'data-an-origin') === '4'
    && /2 · 67%/.test(await text(rina, '[data-an-origin-share="sama"]')) && /1 · 33%/.test(await text(rina, '[data-an-origin-share="luar"]'))
    && /^1 customer belum diisi/.test(await text(rina, '[data-an-origin-share="tanpa"]')) && await rina.locator('[data-an-district]').count() === 2,
    `Asal customer: 4 customer, ${CITY} 67%, luar 33%, 1 tanpa kecamatan, 2 kecamatan`);
  ok(new RegExp('/analitik/laporan/tim\\?.*retailer=' + RET).test(await rina.getAttribute('[data-back]', 'href')), 'Kembali ke tab Toko & tim dengan saringan yang sama');

  // ---------------------------------------------------------------- aksesibilitas & HP
  const phone = await login('rina.admin@primaderma.id', { width: 390, height: 844 });
  for (const url of ['/analitik/laporan/tim?' + RANGE + '&retailer=' + RET, '/analitik/toko/' + T1 + '?' + RANGE]) {
    await phone.goto(B + url);
    await phone.evaluate(AXE);
    const v = await phone.evaluate(async () => (await axe.run('main', { runOnly: ['wcag2a', 'wcag2aa'] })).violations.map(x => x.id));
    ok(v.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
      `axe + tanpa geser horizontal (HP) ${url.split('?')[0]}: ` + (v.join(', ') || '0 pelanggaran'));
  }
  ok(errors.length === 0, 'Tanpa galat JavaScript' + (errors.length ? ': ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

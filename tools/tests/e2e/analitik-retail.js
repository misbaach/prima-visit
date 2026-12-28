// Analitik Retail — Tahap A: produk (/analitik, keputusan 24 Des 2026 — docs/keputusan/2026-12-24-analitik-retail.md): semua
// produk urut nilai / unit (tanpa muat ulang — revisi 26 Des 2026), kontribusi, kunjungan & pembeli, sebaran toko, vs periode lalu, beli ulang & jeda (+ "data sedikit"),
// produk melambat, sering dibeli bersama, detail produk (grafik, per kota / toko / BA, profil pembeli, sample sebelum membeli),
// saringan kota / retailer / toko dalam wilayah (TL vs MR), ekspor Excel, tautan dari Laporan Penjualan. Izin performa.view.
// Data LogBook fiktif di dua toko uji.
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

const THIS = env.month(0) + '-01';     // selalu di periode "Bulan ini"
const PREV1 = env.month(-1) + '-01';   // selalu di periode pembanding
const OLD = env.month(-3) + '-10';     // riwayat lama (beli ulang)
const YEAR = Number(env.today().slice(0, 4));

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
  const cell = (p, id, c) => text(p, `[data-an-item="${id}"] [data-an-cell="${c}"]`);

  // ---------------------------------------------------------------- toko, produk, customer & LogBook fiktif
  const TL = sql("SELECT id FROM users WHERE email = 'bayu.tl@primaderma.id'");
  const TL_CITY = sql(`SELECT COALESCE((SELECT kota_id FROM user_cities WHERE user_id = ${TL} ORDER BY kota_id LIMIT 1), kota_id) FROM users WHERE id = ${TL}`);
  const FAR = sql(`SELECT id FROM cities WHERE id <> ${TL_CITY} AND id NOT IN (SELECT kota_id FROM user_cities WHERE user_id = ${TL}) ORDER BY id LIMIT 1`);
  const RET = sql('SELECT id FROM retailers ORDER BY id LIMIT 1');
  const store = (nama, kode, kota) => {
    sql(`INSERT INTO stores (nama_toko, kode, kota_id, retailer_id, status_aktif, unit) VALUES ('${nama}', '${kode}', ${kota}, ${RET}, 1, 'lapangan')`);
    return sql(`SELECT id FROM stores WHERE kode = '${kode}'`);
  };
  const T = store('TOKO UJI ANALITIK', 'UJIAN1', TL_CITY);
  const U = store('TOKO UJI LUAR', 'UJIAN2', FAR);
  const product = (kode, nama, jenis, harga) => {
    sql(`INSERT INTO products (kode_barang, nama_produk, jenis, satuan, harga, batas_stok_minimum, status_aktif)
      VALUES ('${kode}', '${nama}', '${jenis}', 'pcs', ${harga === null ? 'NULL' : harga}, 0, 1)`);
    return sql(`SELECT id FROM products WHERE kode_barang = '${kode}'`);
  };
  const A = product('UJI-AN-A', 'SERUM UJI ANALITIK', 'Jual', 100000);
  const Bp = product('UJI-AN-B', 'TONER UJI ANALITIK', 'Jual', 50000);
  const C = product('UJI-AN-C', 'MASKER UJI ANALITIK', 'Jual', 20000);
  const S = product('UJI-AN-S', 'SAMPLE UJI ANALITIK', 'Sample', null);
  const customer = (no, gender, born, kulit, needs) => {
    sql(`INSERT INTO customers (nama_customer, no_hp, gender, tanggal_lahir, tipe_kulit, kebutuhan_kulit, dibuat_pada)
      VALUES ('UJI ANALITIK ${no}', '08130077${no}', ${gender ? `'${gender}'` : 'NULL'}, ${born ? `'${born}'` : 'NULL'},
      ${kulit ? `'${kulit}'` : 'NULL'}, ${needs ? `'${needs}'` : 'NULL'}, NOW())`);
    return sql(`SELECT id FROM customers WHERE no_hp = '08130077${no}'`);
  };
  const C1 = customer('0001', 'Perempuan', `${YEAR - 28}-06-15`, 'Berminyak', 'Jerawat,Kusam');
  const C2 = customer('0002', 'Perempuan', `${YEAR - 40}-06-15`, 'Berminyak', 'Jerawat');
  const C3 = customer('0003', 'Laki-laki', null, null, null);
  const C4 = customer('0004', 'Perempuan', null, 'Kering', null);
  const BA = sql("SELECT id FROM users WHERE email = 'ayu.ba@primaderma.id'");
  const logbook = (date, storeId, cust, items) => {
    sql(`INSERT IGNORE INTO visits (ba_id, store_id, tanggal) VALUES (${BA}, ${storeId}, '${date}')`);
    const visit = sql(`SELECT id FROM visits WHERE ba_id = ${BA} AND store_id = ${storeId} AND tanggal = '${date}'`);
    const buy = items.filter(i => i[1] === 'Purchase');
    sql(`INSERT INTO logbooks (visit_id, tanggal, customer_id, nama_customer, no_hp, jam_kunjungan, topik_edukasi, status_validasi,
      pertama, membeli, terjual, nilai, sample, tester, dibuat_pada) SELECT ${visit}, '${date}', id, nama_customer, no_hp, '10:00',
      'Uji analitik', 'Valid', 0, ${buy.length ? 1 : 0}, ${buy.reduce((s, i) => s + i[2], 0)}, ${buy.reduce((s, i) => s + i[2] * i[3], 0)},
      ${items.filter(i => i[1] === 'Sample').reduce((s, i) => s + i[2], 0)}, 0, NOW() FROM customers WHERE id = ${cust}`);
    const lb = sql('SELECT MAX(id) FROM logbooks');
    for (const [prod, jenis, qty, harga] of items) {
      sql(`INSERT INTO logbook_items (logbook_id, produk_id, jenis_item, jumlah, harga_satuan) VALUES (${lb}, ${prod}, '${jenis}', ${qty}, ${harga === null ? 'NULL' : harga})`);
    }
  };
  const buy = (prod, qty, harga) => [prod, 'Purchase', qty, harga];
  logbook(THIS, T, C1, [buy(A, 2, 100000), buy(Bp, 1, 50000)]);
  logbook(THIS, T, C2, [buy(A, 1, 100000), buy(Bp, 1, 50000)]);
  logbook(THIS, T, C3, [buy(A, 1, 100000), buy(Bp, 1, 50000), [S, 'Sample', 1, null]]);
  logbook(THIS, T, C4, [buy(C, 1, 20000)]);
  logbook(PREV1, T, C1, [buy(A, 1, 100000)]);
  logbook(PREV1, T, C4, [buy(C, 6, 20000)]);
  logbook(OLD, T, C2, [buy(A, 1, 100000)]);
  logbook(THIS, U, C1, [buy(A, 5, 100000)]);   // toko di luar wilayah TL

  // ---------------------------------------------------------------- hak akses & menu
  const rina = await login('rina.admin@primaderma.id');
  const bayu = await login('bayu.tl@primaderma.id');
  const sinta = await login('sinta.mr@primaderma.id');
  const ayu = await login('ayu.ba@primaderma.id');
  ok(await status(rina, '/analitik') === 200 && await status(bayu, '/analitik') === 200 && await status(sinta, '/analitik') === 200
    && await status(ayu, '/analitik') === 403, 'Analitik: Admin, TL & Manager Retail boleh; BA tidak (izin performa.view)');
  await rina.goto(B + '/analitik');
  ok(await rina.locator('#sidebar a[href$="/analitik/laporan/produk"][aria-current="page"]').count() === 1
    && await rina.locator('#sidebar a[href$="/pdc/analitik/laporan"]').count() === 0, 'Submenu Analitik › Produk di sidebar Retail tersorot');
  await ayu.goto(B + '/dashboard');
  ok(await ayu.locator('nav a[href$="/analitik"]').count() === 0, 'BA: tanpa menu Analitik');
  ok(await status(rina, '/analitik/produk/' + S) === 404 && await status(rina, '/analitik/produk/999999') === 404,
    'Detail: produk Sample / tidak dikenal → 404');

  // ---------------------------------------------------------------- tabel produk (toko uji)
  await rina.goto(B + '/analitik?toko=' + T);
  ok(await rina.locator('[data-an-filter="toko"]').inputValue() === String(T), 'Saringan toko terpilih');
  ok(/8/.test(await text(rina, '[data-an-kpi="qty"]')) && /570/.test(await text(rina, '[data-an-kpi="nilai"]'))
    && /3/.test(await text(rina, '[data-an-kpi="jenis"]')) && /4/.test(await text(rina, '[data-an-kpi="kunjungan"]'))
    && /142\.500/.test(await text(rina, '[data-an-kpi="kunjungan"]')), 'Ringkasan: 8 pcs, Rp570 rb, 3 produk, 4 kunjungan (rata-rata Rp142.500)');
  const order = await rina.$$eval('[data-an-item]', r => r.map(x => x.dataset.anItem).join(','));
  ok(order === [A, Bp, C].join(','), 'Urut nilai: serum, toner, masker');
  ok(await cell(rina, A, 'qty') === '4' && /400/.test(await cell(rina, A, 'nilai')) && /70,2%/.test(await cell(rina, A, 'kontribusi'))
    && await cell(rina, A, 'kunjungan') === '3' && await cell(rina, A, 'pembeli') === '3' && /^1 dari 1 toko aktif/.test(await cell(rina, A, 'toko')),
    'Serum: 4 pcs, Rp400 rb, kontribusi 70,2%, 3 kunjungan · 3 pembeli, 1 dari 1 toko aktif');
  const trend = (k) => text(rina, `[data-an-item="${A}"] [data-an-cell="trend"] [data-an-sort-only="${k}"]`);
  ok(/300%/.test(await trend('nilai')) && /Naik|naik/.test(await trend('nilai'))
    && await rina.locator(`[data-an-item="${A}"] [data-an-sort-only="qty"].hidden`).count() === 1, 'Serum vs periode lalu: naik 300% (nilai; kolom unit tersembunyi)');
  ok(/67%/.test(await cell(rina, A, 'ulang')) && /data sedikit \(3 pembeli\)/.test(await cell(rina, A, 'ulang')),
    'Beli ulang serum 67% (2 dari 3 pembeli) dengan tanda data sedikit');
  // Urut Unit tanpa muat ulang: penanda window tetap ada, baris mengikuti data-rank-qty, kolom vs periode lalu berganti ke unit
  await rina.evaluate(() => { window.__anNoReload = 1; });
  await rina.click('[data-an-sort-by="qty"]');
  const byRank = await rina.$$eval('[data-an-item]', r => r.map(x => Number(x.dataset.rankQty)).every((n, i) => n === i + 1));
  ok(byRank && await rina.getAttribute('[data-an-sort]', 'data-an-sort') === 'qty' && await rina.evaluate(() => window.__anNoReload === 1)
    && await rina.getAttribute('[data-an-sort-by="qty"]', 'aria-current') === 'true'
    && await rina.locator(`[data-an-item="${A}"] [data-an-sort-only="nilai"].hidden`).count() === 1, 'Urut unit tanpa muat ulang (baris & kolom vs periode lalu ikut)');
  ok(/urut=qty/.test(rina.url()) && /urut=qty/.test(await rina.getAttribute('[data-an-export]', 'href'))
    && await rina.locator('[data-an-area] input[name="urut"][value="qty"]').count() === 1, 'Alamat, ekspor & saringan ikut urut unit');
  await rina.click('[data-an-sort-by="nilai"]');
  ok(!/urut=/.test(rina.url()) && await rina.getAttribute('[data-an-sort]', 'data-an-sort') === 'nilai' && await rina.evaluate(() => window.__anNoReload === 1),
    'Kembali ke urut nilai tanpa muat ulang');
  await rina.goto(B + '/analitik?toko=' + T + '&urut=qty');
  ok(await rina.$$eval('[data-an-item]', r => r.map(x => x.dataset.anItem).join(',')) === [A, Bp, C].join(',')
    && await rina.getAttribute('[data-an-sort]', 'data-an-sort') === 'qty', 'Tautan langsung ?urut=qty tetap terurut dari server');
  ok(await rina.locator(`[data-an-slow-item="${C}"]`).count() === 1 && /6 → 1/.test(await text(rina, `[data-an-slow-item="${C}"]`))
    && /turun 83%/.test(await text(rina, `[data-an-slow-item="${C}"]`)), 'Melambat: masker 6 → 1 pcs, turun 83%');
  const pair = `[data-an-pair="${Math.min(A, Bp)}+${Math.max(A, Bp)}"]`;
  ok(await rina.locator(pair).count() === 1 && /3 kunjungan/.test(await text(rina, pair)), 'Sering dibeli bersama: serum + toner, 3 kunjungan');

  // ---------------------------------------------------------------- wilayah: Admin / MR nasional, TL kotanya, saringan kota
  await rina.goto(B + '/analitik');
  ok(await cell(rina, A, 'qty') === '9' && /^2 dari/.test(await cell(rina, A, 'toko')), 'Admin tanpa saringan: serum 9 pcs dari 2 toko');
  await sinta.goto(B + '/analitik');
  ok(await cell(sinta, A, 'qty') === '9', 'Manager Retail nasional: serum 9 pcs');
  await bayu.goto(B + '/analitik?toko=' + U);
  ok(await cell(bayu, A, 'qty') === '4' && await bayu.locator(`[data-an-filter="toko"] option[value="${U}"]`).count() === 0,
    'TL: hanya toko di kotanya — toko luar wilayah tidak bisa dipilih & diabaikan');
  await rina.goto(B + '/analitik?kota=' + FAR);
  ok(await cell(rina, A, 'qty') === '5' && await rina.locator('[data-an-clear]').count() === 1, 'Saringan kota luar: serum 5 pcs + Hapus saringan');

  // ---------------------------------------------------------------- detail produk
  await rina.goto(B + '/analitik?toko=' + T);
  await Promise.all([rina.waitForURL(/analitik\/produk\//), rina.click(`[data-an-item="${A}"] a`)]);
  ok(new RegExp('/analitik/produk/' + A + '\\?.*toko=' + T).test(rina.url()), 'Detail membawa saringan toko');
  ok(/4/.test(await text(rina, '[data-an-kpi="qty"]')) && /Naik 300%/.test(await text(rina, '[data-an-kpi="nilai"]'))
    && /3 pembeli/.test(await text(rina, '[data-an-kpi="kunjungan"]')) && /67%/.test(await text(rina, '[data-an-kpi="ulang"]')),
    'Detail: 4 pcs, nilai naik 300%, 3 pembeli, beli ulang 67%');
  ok(/data sedikit \(3 pembeli\)/.test(await text(rina, '[data-an-kpi="ulang"]')), 'Detail: beli ulang bertanda data sedikit');
  ok(await rina.locator('[data-an-trend="qty"]').count() === 1 && await rina.locator('[data-an-trend="nilai"]').count() === 1, 'Grafik unit & nilai');
  ok(await rina.locator('[data-an-city-table] [data-an-row]').count() === 1 && await rina.locator(`[data-an-store-table] [data-an-row="${T}"]`).count() === 1
    && await rina.locator(`[data-an-ba="${BA}"]`).count() === 1 && /4 pcs/.test(await text(rina, `[data-an-ba="${BA}"]`)),
    'Per kota (1), toko teratas (toko uji), per BA (4 pcs)');
  ok(await rina.getAttribute('[data-an-buyers]', 'data-an-buyers') === '3'
    && /Perempuan ?2 · 67%/.test(await text(rina, '[data-an-profile="gender"]')) && /Laki-laki ?1 · 33%/.test(await text(rina, '[data-an-profile="gender"]'))
    && /25–34 tahun ?1/.test(await text(rina, '[data-an-profile="usia"]')) && /Belum diisi ?1/.test(await text(rina, '[data-an-profile="usia"]'))
    && /^Berminyak ?2/.test(await text(rina, '[data-an-profile="kulit"]')) && /^Jerawat ?2 · 67% ?Kusam ?1/.test(await text(rina, '[data-an-profile="kebutuhan"]')),
    'Profil pembeli: gender, usia, tipe kulit, kebutuhan kulit');
  ok(await rina.locator(`[data-an-with-item="${Bp}"]`).count() === 1, 'Detail: sering dibeli bersama toner');
  ok(await rina.getAttribute('[data-an-samples]', 'data-an-samples') === '1' && await rina.locator(`[data-an-sample="${S}"]`).count() === 1,
    'Sample sebelum membeli: 1 pembeli pertama, menerima sample uji');
  ok(new RegExp('/analitik\\?.*toko=' + T).test(await rina.getAttribute('[data-back]', 'href')), 'Kembali ke Analitik dengan saringan yang sama');

  // ---------------------------------------------------------------- ekspor & Laporan Penjualan
  ok(await bayu.locator('[data-an-export]').count() === 1, 'TL (laporan.export): tombol ekspor');
  ok(await sinta.locator('[data-an-export]').count() === 1 && await status(sinta, '/analitik/ekspor') === 200, 'MR (laporan.export, migrasi 121): tombol ekspor');
  await rina.goto(B + '/analitik?toko=' + T);
  const href = await rina.getAttribute('[data-an-export]', 'href');
  const res = await rina.request.get(href);
  ok(new RegExp('toko=' + T).test(href) && res.status() === 200 && /spreadsheetml/.test(res.headers()['content-type'] || '')
    && /analitik_produk_/.test(res.headers()['content-disposition'] || ''), 'Admin: ekspor Excel tabel produk (saringan sama)');
  ok(Number(sql("SELECT COUNT(*) FROM export_logs WHERE judul = 'Analitik produk Retail'")) === 2, 'Ekspor tercatat di Log Ekspor (MR + Admin)');
  await rina.goto(B + '/laporan/penjualan?periode=90&tab=produk&toko=' + T);
  const link = rina.locator(`[data-sales-analytics][href*="/analitik/produk/${A}?"]`);
  ok(await link.count() === 1 && /periode=pilih/.test(await link.getAttribute('href')) && new RegExp('toko=' + T).test(await link.getAttribute('href')),
    'Laporan Penjualan tab Per produk: nama produk menautkan ke Analitik produk (rentang & toko sama)');

  // ---------------------------------------------------------------- aksesibilitas & HP
  const phone = await login('rina.admin@primaderma.id', { width: 390, height: 844 });
  for (const url of ['/analitik?toko=' + T, '/analitik/produk/' + A + '?toko=' + T]) {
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

// Analitik Retail — Tahap B: sample & tester (/analitik/sample, keputusan 24 Des 2026 §5 — docs/keputusan/2026-12-24-analitik-retail.md):
// ringkasan (pcs, langsung membeli, membeli ≤ 30 hari hanya dari pemberian matang, pcs per pembeli), pembanding kunjungan tanpa sample
// & tester (customer baru / lama), per produk sample (+ produk aslinya dari tautan Data Master — migrasi 107, produk Jual sesudahnya),
// BA & toko paling boros, tester, stok sample per toko, wilayah TL vs Admin, catatan sample belum ditautkan. Data LogBook fiktif.
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

const D = n => env.today(-n);   // n hari lalu
const RANGE = `periode=pilih&dari=${D(70)}&sampai=${D(0)}`;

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
  sql("INSERT INTO retailers (nama_retailer, status_aktif) VALUES ('RETAILER UJI SAMPLE', 1)");
  const RET = sql("SELECT id FROM retailers WHERE nama_retailer = 'RETAILER UJI SAMPLE'");   // saringan: hanya dua toko uji (tanpa data demo)
  const store = (nama, kode, kota) => {
    sql(`INSERT INTO stores (nama_toko, kode, kota_id, retailer_id, status_aktif, unit) VALUES ('${nama}', '${kode}', ${kota}, ${RET}, 1, 'lapangan')`);
    return sql(`SELECT id FROM stores WHERE kode = '${kode}'`);
  };
  const T = store('TOKO UJI SAMPLE', 'UJISA1', TL_CITY);
  const U = store('TOKO UJI SAMPLE LUAR', 'UJISA2', FAR);
  const product = (kode, nama, jenis, harga) => {
    sql(`INSERT INTO products (kode_barang, nama_produk, jenis, satuan, harga, batas_stok_minimum, status_aktif)
      VALUES ('${kode}', '${nama}', '${jenis}', 'pcs', ${harga === null ? 'NULL' : harga}, 0, 1)`);
    return sql(`SELECT id FROM products WHERE kode_barang = '${kode}'`);
  };
  const A = product('UJI-SA-A', 'SERUM UJI SAMPLE', 'Jual', 100000);
  const Bp = product('UJI-SA-B', 'TONER UJI SAMPLE', 'Jual', 50000);
  const S1 = product('UJI-SA-S1', 'SAMPLE SERUM UJI', 'Sample', null);
  const S2 = product('UJI-SA-S2', 'SAMPLE LAIN UJI', 'Sample', null);
  const X = product('UJI-SA-X', 'TESTER SERUM UJI', 'Tester', null);
  const customer = no => {
    sql(`INSERT INTO customers (nama_customer, no_hp, dibuat_pada) VALUES ('UJI SAMPLE ${no}', '08130088${no}', NOW())`);
    return sql(`SELECT id FROM customers WHERE no_hp = '08130088${no}'`);
  };
  const [C1, C2, C3, C4, C5, C6] = ['0001', '0002', '0003', '0004', '0005', '0006'].map(customer);
  const BA = sql("SELECT id FROM users WHERE email = 'ayu.ba@primaderma.id'");
  const sum = (items, jenis, f) => items.filter(i => i[1] === jenis).reduce((s, i) => s + f(i), 0);
  const logbook = (date, storeId, cust, items, baru) => {
    sql(`INSERT IGNORE INTO visits (ba_id, store_id, tanggal) VALUES (${BA}, ${storeId}, '${date}')`);
    const visit = sql(`SELECT id FROM visits WHERE ba_id = ${BA} AND store_id = ${storeId} AND tanggal = '${date}'`);
    const bought = sum(items, 'Purchase', i => i[2]);
    sql(`INSERT INTO logbooks (visit_id, tanggal, customer_id, nama_customer, no_hp, jam_kunjungan, topik_edukasi, status_validasi,
      pertama, membeli, terjual, nilai, sample, tester, dibuat_pada) SELECT ${visit}, '${date}', id, nama_customer, no_hp, '10:00',
      'Uji sample', 'Valid', ${baru ? 1 : 0}, ${bought ? 1 : 0}, ${bought}, ${sum(items, 'Purchase', i => i[2] * i[3])},
      ${sum(items, 'Sample', i => i[2])}, ${sum(items, 'Tester', i => i[2])}, NOW() FROM customers WHERE id = ${cust}`);
    const lb = sql('SELECT MAX(id) FROM logbooks');
    for (const [prod, jenis, qty, harga] of items) {
      sql(`INSERT INTO logbook_items (logbook_id, produk_id, jenis_item, jumlah, harga_satuan) VALUES (${lb}, ${prod}, '${jenis}', ${qty}, ${harga || 'NULL'})`);
    }
  };
  const buy = (prod, qty) => [prod, 'Purchase', qty, prod === A ? 100000 : 50000];
  const gift = (prod, qty) => [prod, 'Sample', qty, null];
  logbook(D(60), T, C1, [gift(S1, 2), buy(A, 1)], true);   // langsung membeli produk aslinya
  logbook(D(60), T, C2, [gift(S1, 2)]);                    // membeli toner 10 hari kemudian
  logbook(D(60), T, C3, [gift(S2, 3)]);                    // baru membeli 40 hari kemudian (di luar jendela)
  logbook(D(55), T, C4, [gift(S1, 1), gift(S2, 1)]);       // membeli serum di toko lain 15 hari kemudian
  logbook(D(5), T, C5, [gift(S1, 2)], true);               // masih berjalan
  logbook(D(50), T, C2, [buy(Bp, 1)]);
  logbook(D(25), T, C1, [buy(A, 1)]);
  logbook(D(20), T, C3, [[X, 'Tester', 1, null], buy(A, 1)]);
  logbook(D(20), T, C6, [], true);
  logbook(D(40), U, C4, [buy(A, 1)]);
  logbook(D(60), U, C5, [gift(S2, 5)]);                    // toko luar: 5 pcs tanpa pembeli
  const move = (prod, qty, date) => sql(`INSERT INTO stock_movements (produk_id, store_id, jenis_pergerakan, jumlah, sumber, dicatat_oleh, waktu)
    VALUES (${prod}, ${T}, 'Masuk', ${qty}, 'Penambahan Manual', ${BA}, '${date} 09:00:00')`);
  move(S1, 20, D(10)); move(S1, 50, D(100)); move(X, 4, D(10));
  sql(`INSERT INTO store_stocks (store_id, produk_id, stok) VALUES (${T}, ${S1}, 13), (${T}, ${S2}, 2), (${T}, ${A}, 40)`);

  const rina = await login('rina.admin@primaderma.id');
  const bayu = await login('bayu.tl@primaderma.id');
  const sinta = await login('sinta.mr@primaderma.id');
  const ayu = await login('ayu.ba@primaderma.id');

  // ---------------------------------------------------------------- Data Master: tautan sample → produk Jual (migrasi 107)
  const form = (id, kode, nama, jenis, link) => ({ id, kode_barang: kode, nama_produk: nama, jenis, satuan: 'pcs', harga: jenis === 'Jual' ? '100.000' : '',
    batas_stok_minimum: 0, status_aktif: 1, produk_jual_id: link });
  let x = await env.api(rina, 'master/simpan/produk', form(S1, 'UJI-SA-S1', 'SAMPLE SERUM UJI', 'Sample', S2));
  ok(!x.ok && x.errors && x.errors.produk_jual_id && sql(`SELECT IFNULL(produk_jual_id, '-') FROM products WHERE id = ${S1}`) === '-',
    'Data Master: tautan ke produk yang bukan Jual ditolak');
  x = await env.api(rina, 'master/simpan/produk', form(S1, 'UJI-SA-S1', 'SAMPLE SERUM UJI', 'Sample', A));
  ok(x.ok && sql(`SELECT produk_jual_id FROM products WHERE id = ${S1}`) === String(A), 'Data Master: sample ditautkan ke produk Jual aslinya');
  x = await env.api(rina, 'master/simpan/produk', form(A, 'UJI-SA-A', 'SERUM UJI SAMPLE', 'Jual', S1));
  ok(x.ok && sql(`SELECT IFNULL(produk_jual_id, '-') FROM products WHERE id = ${A}`) === '-', 'Data Master: produk Jual tidak menyimpan tautan');
  sql(`UPDATE products SET produk_jual_id = ${A} WHERE id = ${X}`);
  await rina.goto(B + '/master/produk');
  ok(await rina.locator(`#crud-modal select[name="produk_jual_id"] option[value="${A}"]`).count() === 1
    && await rina.locator(`#crud-modal select[name="produk_jual_id"] option[value="${S1}"]`).count() === 0
    && /"produk_jual_id":"?\d/.test(await rina.locator(`[data-fill*='"kode_barang":"UJI-SA-S1"']`).getAttribute('data-fill')),
    'Form produk: pilihan hanya produk Jual, nilai tautan terisi saat Ubah');

  // ---------------------------------------------------------------- hak akses & tab
  ok(await status(rina, '/analitik/sample') === 200 && await status(bayu, '/analitik/sample') === 200
    && await status(sinta, '/analitik/sample') === 200 && await status(ayu, '/analitik/sample') === 403, 'Sample & tester: izin performa.view (BA tidak)');
  await rina.goto(B + '/analitik?' + RANGE + '&toko=' + T);
  const tab = rina.locator('[data-an-tab="sample"]');
  ok(await rina.getAttribute('[data-an-tabs]', 'data-an-tabs') === 'produk' && new RegExp('analitik/sample\\?.*toko=' + T).test(await tab.getAttribute('href')),
    'Tab Produk | Sample & tester membawa periode & saringan');
  await Promise.all([rina.waitForURL(/analitik\/sample/), tab.click()]);
  ok(await rina.getAttribute('[data-an-tabs]', 'data-an-tabs') === 'sample'
    && await rina.locator('#sidebar a[href$="/analitik/sample"][aria-current="page"]').count() === 1, 'Tab Sample aktif, submenu Sample & tester tersorot');

  // ---------------------------------------------------------------- ringkasan & pembanding (toko uji)
  ok(/11/.test(await text(rina, '[data-an-kpi="pcs"]')) && /5 kunjungan · 5 customer/.test(await text(rina, '[data-an-kpi="pcs"]')),
    'Ringkasan: 11 pcs, 5 kunjungan, 5 customer');
  ok(/20%/.test(await text(rina, '[data-an-kpi="langsung"]')) && /75%/.test(await text(rina, '[data-an-kpi="beli"]'))
    && /dari 4 pemberian/.test(await text(rina, '[data-an-kpi="beli"]')) && /^Pcs per 1 pembeli ?3 ?pcs/.test(await text(rina, '[data-an-kpi="per"]')),
    'Langsung membeli 20%, membeli ≤ 30 hari 75% (dari 4 pemberian matang), 3 pcs per pembeli');
  ok(/^1 pemberian/.test(await text(rina, '[data-an-running-note]')), 'Catatan: 1 pemberian masih berjalan');
  const cmp = k => `[data-an-compare-row="${k}"]`;
  ok(/50%.*1 dari 2/.test(await cell(rina, cmp('baru'), 'sample')) && /0%.*0 dari 1/.test(await cell(rina, cmp('baru'), 'tanpa'))
    && /0%.*0 dari 3/.test(await cell(rina, cmp('lama'), 'sample')) && /100%.*2 dari 2/.test(await cell(rina, cmp('lama'), 'tanpa')),
    'Pembanding: baru 50% vs 0%, lama 0% vs 100% (kunjungan bertester tidak ikut)');

  // ---------------------------------------------------------------- per produk sample
  const s1 = `[data-an-sample="${S1}"]`, s2 = `[data-an-sample="${S2}"]`;
  ok(await order(rina, '[data-an-sample]', 'data-an-sample') === [S1, S2].join(','), 'Urut pcs: sample serum (7) lalu sample lain (4)');
  ok(await cell(rina, s1, 'pcs') === '7' && await cell(rina, s1, 'pemberian') === '4' && await cell(rina, s1, 'langsung') === '25%'
    && /^100%.*data sedikit \(3 pemberian\)/.test(await cell(rina, s1, 'beli')) && await cell(rina, s1, 'per') === '1,7 pcs',
    'Sample serum: 7 pcs, 4 pemberian, langsung 25%, ≤ 30 hari 100% (data sedikit), 1,7 pcs per pembeli');
  ok(/^67%/.test(await cell(rina, s1, 'asli')) && /SERUM UJI SAMPLE/i.test(await cell(rina, s1, 'asli')),
    'Sample serum: 67% membeli produk aslinya (serum)');
  ok(/^SERUM UJI SAMPLE · 2× ?TONER UJI SAMPLE · 1×$/i.test(await cell(rina, s1, 'after')), 'Sesudah sample serum: serum 2×, toner 1×');
  ok(await cell(rina, s2, 'pcs') === '4' && await cell(rina, s2, 'langsung') === '0%' && /^50%/.test(await cell(rina, s2, 'beli'))
    && await cell(rina, s2, 'per') === '4 pcs' && /belum ditautkan/.test(await cell(rina, s2, 'asli')),
    'Sample lain: 4 pcs, 0% langsung, 50% ≤ 30 hari, 4 pcs per pembeli, belum ditautkan');

  // ---------------------------------------------------------------- tester & stok
  ok(/^Memakai tester ?100%.*1 dari 1/.test(await text(rina, '[data-an-tester-side="pakai"]'))
    && /^Tanpa tester ?38%.*3 dari 8/.test(await text(rina, '[data-an-tester-side="tanpa"]')), 'Tester: 100% vs 38% langsung membeli');
  ok(/100% membeli.*1 kunjungan · 100% membeli SERUM UJI SAMPLE/i.test(await text(rina, `[data-an-tester-item="${X}"]`)),
    'Per produk tester: 1 kunjungan, 100% membeli produk aslinya');
  const st = `[data-an-stock-row="${T}"]`;
  ok(await cell(rina, st, 'masuk') === '20' && await cell(rina, st, 'pakai') === '11' && await cell(rina, st, 'selisih') === '+9'
    && await cell(rina, st, 'sisa') === '15', 'Stok sample toko uji: masuk 20 (periode, tanpa tester), terpakai 11, selisih +9, sisa 15');

  // ---------------------------------------------------------------- wilayah, paling boros, catatan tautan
  await rina.goto(B + '/analitik/sample?' + RANGE + '&retailer=' + RET);
  ok(await order(rina, '[data-an-waste="toko"] [data-an-waste-item]', 'data-an-waste-item') === [U, T].join(',')
    && /belum ada pembeli/.test(await text(rina, `[data-an-waste="toko"] [data-an-waste-item="${U}"]`)),
    'Admin (retailer uji): toko paling boros dulu — toko luar (5 pcs tanpa pembeli), lalu toko uji');
  ok(await order(rina, '[data-an-stock-row]', 'data-an-stock-row') === [T, U].join(',') && await cell(rina, `[data-an-stock-row="${U}"]`, 'selisih') === '-5',
    'Stok: selisih terbesar dulu (toko luar −5)');
  ok(/16 pcs · 6 pemberian · 60% membeli/.test(await text(rina, `[data-an-waste="ba"] [data-an-waste-item="${BA}"]`)),
    'Per BA (dua toko): 16 pcs, 6 pemberian, 60% membeli');
  ok(await rina.locator('[data-an-unlinked] a[href$="/master/produk"]').count() === 1, 'Catatan sample belum ditautkan + tautan Data Master (Admin)');
  await bayu.goto(B + '/analitik/sample?' + RANGE + '&retailer=' + RET);
  ok(/11/.test(await text(bayu, '[data-an-kpi="pcs"]')) && await bayu.locator(`[data-an-waste-item="${U}"]`).count() === 0,
    'TL: hanya toko di kotanya (11 pcs, tanpa toko luar)');
  await sinta.goto(B + '/analitik/sample?' + RANGE);
  ok(await sinta.locator('[data-an-unlinked] a').count() === 0 && /Minta Admin/.test(await text(sinta, '[data-an-unlinked]')),
    'Manager Retail (tanpa master.produk): catatan tanpa tautan Data Master');
  await rina.goto(B + `/analitik/sample?periode=pilih&dari=${D(10)}&sampai=${D(0)}&toko=${T}`);
  ok(/semua pemberian masih berjalan/.test(await text(rina, '[data-an-kpi="beli"]')) && /masih berjalan/.test(await cell(rina, s1, 'beli')),
    'Periode baru: semua pemberian masih berjalan');

  // ---------------------------------------------------------------- aksesibilitas & HP
  const phone = await login('rina.admin@primaderma.id', { width: 390, height: 844 });
  await phone.goto(B + '/analitik/sample?' + RANGE);
  await phone.evaluate(AXE);
  const v = await phone.evaluate(async () => (await axe.run('main', { runOnly: ['wcag2a', 'wcag2aa'] })).violations.map(x => x.id));
  ok(v.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
    'axe + tanpa geser horizontal (HP) /analitik/sample: ' + (v.join(', ') || '0 pelanggaran'));
  ok(errors.length === 0, 'Tanpa galat JavaScript' + (errors.length ? ': ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

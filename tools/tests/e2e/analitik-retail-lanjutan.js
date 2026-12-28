// Analitik Retail tahap D–G (keputusan 25 Des 2026 — docs/keputusan/2026-12-25-analitik-retail-lanjutan.md, migrasi 109):
// Pelanggan (ringkasan, kohort datang lagi + membeli, wilayah TL, profil × produk, belanja di > 1 toko, Ajak kembali), Buat follow up
// dari pencarian (BA terakhir, dilewati: nomor / jangan dihubungi / tanpa BA aktif / follow up terbuka), Produktivitas BA (peta
// panas jam 07–22, topik edukasi — hadir × LogBook dihapus 26 Des), Follow up (kembali membeli ≤ 14 hari per pemicu & BA), Stok (hampir habis, tidak bergerak,
// lama permohonan — pola selisih opname dihapus 26 Des). Data fiktif di toko uji ber-retailer sendiri (saringan retailer = tanpa data demo).
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

const D = n => env.today(-n);   // n hari lalu
const RANGE = `periode=pilih&dari=${D(29)}&sampai=${D(0)}`;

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

  // ---------------------------------------------------------------- toko, produk, customer & LogBook fiktif
  const TL = sql("SELECT id FROM users WHERE email = 'bayu.tl@primaderma.id'");
  const TL_CITY = sql(`SELECT COALESCE((SELECT kota_id FROM user_cities WHERE user_id = ${TL} ORDER BY kota_id LIMIT 1), kota_id) FROM users WHERE id = ${TL}`);
  const FAR = sql(`SELECT id FROM cities WHERE id <> ${TL_CITY} AND id NOT IN (SELECT kota_id FROM user_cities WHERE user_id = ${TL}) ORDER BY id LIMIT 1`);
  sql("INSERT INTO retailers (nama_retailer, status_aktif) VALUES ('RETAILER UJI LANJUT', 1)");
  const RET = sql("SELECT id FROM retailers WHERE nama_retailer = 'RETAILER UJI LANJUT'");
  const Q = RANGE + '&retailer=' + RET;
  const store = (nama, kode, kota) => {
    sql(`INSERT INTO stores (nama_toko, kode, kota_id, retailer_id, status_aktif, unit) VALUES ('${nama}', '${kode}', ${kota}, ${RET}, 1, 'lapangan')`);
    return sql(`SELECT id FROM stores WHERE kode = '${kode}'`);
  };
  const T1 = store('TOKO UJI LJ SATU', 'UJILJ1', TL_CITY);
  const T2 = store('TOKO UJI LJ DUA', 'UJILJ2', TL_CITY);
  const T4 = store('TOKO UJI LJ LUAR', 'UJILJ4', FAR);
  const AYU = sql("SELECT id FROM users WHERE email = 'ayu.ba@primaderma.id'");
  const PUTRI = sql("SELECT id FROM users WHERE email = 'putri.ba@primaderma.id'");
  const ADMIN = sql("SELECT id FROM users WHERE email = 'rina.admin@primaderma.id'");
  // BA fiktif tanpa LogBook demo (hadir × LogBook & pemilik follow up dari Analitik)
  sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, status_aktif) SELECT 'NOVI UJI LANJUT', 'novi.uji@primaderma.id', 'x', id, 1
    FROM roles WHERE kode = 'ba'`);
  const NOVI = sql("SELECT id FROM users WHERE email = 'novi.uji@primaderma.id'");
  for (const s of [T1, T2, T4]) sql(`INSERT INTO store_ba (store_id, user_id, ditetapkan_oleh, ditetapkan_pada) VALUES (${s}, ${AYU}, ${AYU}, NOW())`);
  const product = (kode, nama, harga) => {
    sql(`INSERT INTO products (kode_barang, nama_produk, jenis, satuan, harga, batas_stok_minimum, status_aktif) VALUES ('${kode}', '${nama}', 'Jual', 'pcs', ${harga}, 0, 1)`);
    return sql(`SELECT id FROM products WHERE kode_barang = '${kode}'`);
  };
  const A = product('UJI-LJ-A', 'SERUM UJI LANJUT', 100000);
  const Bp = product('UJI-LJ-B', 'TONER UJI LANJUT', 50000);
  const S = sql("SELECT id FROM products WHERE jenis = 'Sample' ORDER BY id LIMIT 1");
  const customer = (no, gender, kulit, hp) => {
    sql(`INSERT INTO customers (nama_customer, no_hp, gender, tanggal_lahir, tipe_kulit, dibuat_pada) VALUES ('UJI LANJUT ${no}',
      '${hp || '08130077' + no}', ${gender ? `'${gender}'` : 'NULL'}, '1995-06-01', '${kulit}', NOW())`);
    return sql(`SELECT id FROM customers WHERE nama_customer = 'UJI LANJUT ${no}'`);
  };
  const C1 = customer('0001', 'Perempuan', 'Berminyak');
  const C2 = customer('0002', 'Laki-laki', 'Kering');
  const C3 = customer('0003', 'Perempuan', 'Kombinasi');
  const C4 = customer('0004', 'Perempuan', 'Normal', '12');                 // nomor tidak sah
  const C5 = customer('0005', 'Laki-laki', 'Normal');                       // meminta tidak dihubungi
  const C6 = customer('0006', 'Perempuan', 'Normal');                       // BA terakhir nonaktif tanpa pengganti
  const C7 = customer('0007', 'Perempuan', 'Normal');                       // masih punya follow up terbuka
  sql(`INSERT INTO pdc_customer_contact (customer_id, jangan_hubungi_pada, jangan_hubungi_oleh) VALUES (${C5}, NOW(), ${ADMIN})`);
  const logbook = (date, storeId, ba, cust, o) => {
    sql(`INSERT IGNORE INTO visits (ba_id, store_id, tanggal) VALUES (${ba}, ${storeId}, '${date}')`);
    const visit = sql(`SELECT id FROM visits WHERE ba_id = ${ba} AND store_id = ${storeId} AND tanggal = '${date}'`);
    const buys = (o.items || []).filter(i => i[1] === 'Purchase');
    sql(`INSERT INTO logbooks (visit_id, tanggal, customer_id, nama_customer, no_hp, jam_kunjungan, topik_edukasi, status_validasi,
      pertama, membeli, terjual, nilai, sample, tester, dibuat_pada) SELECT ${visit}, '${date}', id, nama_customer, no_hp,
      ${o.jam ? `'${o.jam}'` : 'NULL'}, '${o.topik || 'Uji lanjut'}', 'Valid', 0, ${buys.length ? 1 : 0}, ${buys.reduce((s, i) => s + i[2], 0)},
      ${buys.reduce((s, i) => s + i[2] * i[3], 0)}, ${(o.items || []).filter(i => i[1] === 'Sample').length}, 0, NOW()
      FROM customers WHERE id = ${cust}`);
    const lb = sql('SELECT MAX(id) FROM logbooks');
    for (const [prod, jenis, qty, harga] of o.items || []) {
      sql(`INSERT INTO logbook_items (logbook_id, produk_id, jenis_item, jumlah, harga_satuan) VALUES (${lb}, ${prod}, '${jenis}', ${qty}, ${harga || 'NULL'})`);
    }
  };
  const buy = (prod, harga) => [[prod, 'Purchase', 1, harga]];
  logbook(D(100), T1, AYU, C1, { items: buy(A, 100000), jam: '11:00' });   // kohort: pertama D-100, datang lagi + membeli 20 hari kemudian
  logbook(D(80), T2, AYU, C1, { items: buy(A, 100000), jam: '11:00' });
  logbook(D(10), T1, AYU, C1, { items: buy(A, 100000), jam: '10:15', topik: 'Jerawat, Mencerahkan kulit' });
  logbook(D(10), T1, NOVI, C2, { items: [[S, 'Sample', 1, null]], jam: '10:40', topik: 'jerawat' });
  logbook(D(70), T4, AYU, C3, { items: buy(A, 100000), jam: '15:00' });    // pertama di toko luar wilayah TL
  logbook(D(5), T1, AYU, C3, { items: buy(Bp, 50000), jam: '14:00', topik: 'Mencerahkan   kulit' });
  logbook(D(20), T1, AYU, C4, { items: buy(A, 100000), jam: '14:00' });
  logbook(D(15), T1, AYU, C5, { items: buy(Bp, 50000), jam: '14:00' });
  logbook(D(12), T2, PUTRI, C6, { jam: '16:00' });
  logbook(D(8), T1, NOVI, C7, { jam: '06:30' });   // di luar jam peta panas 07–22
  sql(`INSERT INTO retail_followups (customer_id, ba_id, sumber, store_id, tanggal_rencana, status, dibuat_oleh, dibuat_pada, diubah_pada)
    VALUES (${C7}, ${AYU}, 'manual', ${T1}, '${D(-3)}', 'direncanakan', ${AYU}, NOW(), NOW())`);
  // follow up terkirim: C1 kembali membeli (D-10) dalam 14 hari setelah D-20; C6 tidak; C3 masih berjalan (D-3)
  const sent = (cust, sumber, st, day) => sql(`INSERT INTO retail_followups (customer_id, ba_id, sumber, store_id, tanggal_rencana, status,
    terkirim_oleh, terkirim_pada, dibuat_oleh, dibuat_pada, diubah_pada) VALUES (${cust}, ${AYU}, '${sumber}', ${T1}, '${D(day)}', '${st}',
    ${AYU}, '${D(day)} 09:00:00', ${AYU}, '${D(day)} 08:00:00', NOW())`);
  sent(C1, 'lama', 'membeli', 20);
  sent(C6, 'manual', 'terkirim', 25);
  sent(C3, 'analitik', 'dibalas', 3);
  // stok: serum toko satu 3 pcs, keluar 30 pcs → 3 hari; serum toko dua habis padahal laku; toner toko satu diam sejak D-90;
  // sample toko satu 2 pcs, keluar 10 pcs → 6 hari
  sql(`INSERT INTO store_stocks (store_id, produk_id, stok) VALUES (${T1}, ${A}, 3), (${T1}, ${Bp}, 40), (${T2}, ${A}, 0), (${T1}, ${S}, 2)`);
  const move = (st, prod, jenis, qty, day, sumber) => sql(`INSERT INTO stock_movements (produk_id, store_id, jenis_pergerakan, jumlah,
    sumber, dicatat_oleh, waktu) VALUES (${prod}, ${st}, '${jenis}', ${qty}, '${sumber || 'LogBook'}', ${AYU}, '${D(day)} 10:00:00')`);
  move(T1, A, 'Keluar', 30, 10); move(T2, A, 'Keluar', 5, 12); move(T1, Bp, 'Masuk', 40, 90, 'Penambahan Manual'); move(T1, S, 'Keluar', 10, 5);
  const letter = (nomor, st, made, decided, received) => sql(`INSERT INTO stock_requests (nomor, ba_id, store_id, keperluan, status, tahap,
    dibuat_pada, diputuskan_pada, diterima_pada) VALUES ('${nomor}', ${AYU}, ${st}, 'Uji lanjut', 'Disetujui', 'TOKO',
    '${D(made)} 08:00:00', '${D(decided)} 08:00:00', ${received === null ? 'NULL' : `'${D(received)} 08:00:00'`})`);
  letter('UJI/LJ/1', T1, 20, 18, 15);
  letter('UJI/LJ/2', T2, 25, 20, null);

  const rina = await login('rina.admin@primaderma.id');
  const bayu = await login('bayu.tl@primaderma.id');
  const sinta = await login('sinta.mr@primaderma.id');
  const ayu = await login('ayu.ba@primaderma.id');

  // ---------------------------------------------------------------- hak akses & tab
  const TABS = ['pelanggan', 'produktivitas', 'follow-up', 'stok'];
  let codes = [];
  for (const t of TABS) codes.push(await status(rina, '/analitik/' + t), await status(bayu, '/analitik/' + t), await status(sinta, '/analitik/' + t));
  ok(codes.every(c => c === 200), 'Admin, TL & MR membuka keempat tab baru');
  codes = [];
  for (const t of TABS.concat(['follow-up/buat'])) codes.push(await status(ayu, '/analitik/' + t));
  ok(codes.every(c => c === 403), 'BA tidak boleh membuka Analitik maupun Buat follow up');
  await rina.goto(B + '/analitik/laporan/tim?' + Q);
  ok(await rina.$$eval('[data-an-tab]', a => a.map(x => x.getAttribute('data-an-tab')).join()) === 'laporan,produk,waktu,pelanggan,tim,follow-up,kulit,sample,stok',
    'Sembilan tab Analitik Admin: tujuh bersama PDC (… Toko & tim, Follow up & kampanye, Profil kulit) + Sample & tester, Stok (PR 8B)');
  const tab = rina.locator('[data-an-tab="stok"]');
  ok(new RegExp('analitik/stok\\?.*retailer=' + RET).test(await tab.getAttribute('href')), 'Tab dari Toko & tim membawa periode & saringan wilayah');

  // ---------------------------------------------------------------- Pelanggan
  await rina.goto(B + '/analitik/pelanggan?' + Q);
  ok(await rina.getAttribute('[data-an-tabs]', 'data-an-tabs') === 'pelanggan', 'Tab Pelanggan aktif');
  ok(/^Customer dilayani ?7/.test(await text(rina, '[data-an-kpi="dilayani"]')) && /^Customer baru ?5/.test(await text(rina, '[data-an-kpi="baru"]'))
    && /^Customer kembali ?2/.test(await text(rina, '[data-an-kpi="kembali"]')), 'Ringkasan: 7 dilayani, 5 baru, 2 kembali');
  ok(/^Datang lagi ≤ 60 hari ?50%/.test(await text(rina, '[data-an-kpi="rate"]')) && /dari 2 customer baru/.test(await text(rina, '[data-an-kpi="rate"]')),
    'Kohort Admin: ≤ 60 hari 1 dari 2 = 50% (customer yang pertama di toko luar ikut)');
  ok(/^50%.*beli 50%/.test(await text(rina, '[data-an-cohort-total] [data-an-rate="30"]'))
    && /^100%/.test(await text(rina, '[data-an-cohort-total] [data-an-rate="90"]')), 'Kohort total: ≤ 30 hari 50% (beli 50%), ≤ 90 hari 100%');
  ok(await rina.locator('[data-an-trend-month]').count() === 12, 'Tren baru / kembali / loyal 12 bulan');
  ok(/^Perempuan.*3 pembeli/.test(await text(rina, '[data-an-dim="gender"] [data-an-group]'))
    && /SERUM UJI LANJUT.*67%/i.test(await text(rina, '[data-an-dim="gender"] [data-an-group="Perempuan"]')), 'Profil: Perempuan 3 pembeli, serum 67%');
  ok(await rina.getAttribute('[data-an-multi]', 'data-an-multi') === '2' && await rina.locator('[data-an-pair]').count() === 2
    && await rina.locator(`[data-an-multi-customer="${C1}"], [data-an-multi-customer="${C3}"]`).count() === 2,
    'Belanja di > 1 toko: 2 customer, 2 pasangan toko');
  ok(await rina.getAttribute('[data-an-finder]', 'data-an-finder') === '7'
    && await rina.$$eval('[data-an-find-row]', r => r[0].getAttribute('data-an-find-row')) === C4
    && await rina.locator(`[data-an-find-row="${C5}"] [data-an-dnc]`).count() === 1, 'Ajak kembali: 7 customer, paling lama tidak datang dulu, tanda jangan dihubungi');
  await rina.selectOption('[data-an-find="produk"]', A);
  await Promise.all([rina.waitForURL(/produk=/), rina.click('[data-an-find-form] button[type=submit]')]);
  ok(await rina.getAttribute('[data-an-finder]', 'data-an-finder') === '2' && new RegExp('retailer=' + RET).test(rina.url()),
    'Saring membeli serum: 2 customer, saringan wilayah tetap');
  await rina.goto(B + '/analitik/pelanggan?' + Q + '&sekali=1&gender=Laki-laki');
  ok(await rina.getAttribute('[data-an-finder]', 'data-an-finder') === '2', 'Saring sekali datang + laki-laki: 2 customer');
  await bayu.goto(B + '/analitik/pelanggan?' + Q);
  ok(/^Datang lagi ≤ 60 hari ?100%/.test(await text(bayu, '[data-an-kpi="rate"]')) && /dari 1 customer baru/.test(await text(bayu, '[data-an-kpi="rate"]')),
    'Kohort TL: customer yang pertama datang di kota lain tidak dihitung (1 dari 1)');

  // ---------------------------------------------------------------- Buat follow up dari pencarian
  sql(`UPDATE users SET status_aktif = 0 WHERE id = ${PUTRI}`);
  await rina.goto(B + '/analitik/pelanggan?' + Q + '&sekali=1');
  await Promise.all([rina.waitForURL(/analitik\/follow-up\/buat/), rina.click('[data-an-campaign]')]);
  ok(new RegExp('sekali=1').test(rina.url()) && new RegExp('retailer=' + RET).test(rina.url()), 'Buat follow up membawa saringan');
  ok(/^1 follow up dari 5 customer/.test(await text(rina, '[data-an-fu-count]')), 'Rencana: 1 follow up dari 5 customer');
  const skips = await rina.$$eval('[data-an-fu-skip]', r => r.map(x => x.getAttribute('data-an-fu-skip')).sort().join(','));
  ok(skips === 'jangan,nomor,tanpa_ba,terbuka', 'Dilewati: jangan dihubungi, nomor tidak sah, tanpa BA aktif, follow up terbuka');
  ok(await rina.locator(`[data-an-fu-owner="${NOVI}"]`).count() === 1 && await rina.locator(`[data-an-fu-sample="${C2}"]`).count() === 1
    && /TOKO UJI LJ SATU|Toko Uji Lj Satu/i.test(await text(rina, '[data-an-fu-message]')), 'Masuk ke BA terakhir (Novi); pratinjau pesan dengan toko kunjungan terakhir');
  await rina.click('[data-an-fu-create] button[type=submit]');
  await rina.waitForURL(/follow-up\/pantau/, { timeout: 10000 }).catch(() => {});
  const made = sql(`SELECT CONCAT_WS('|', ba_id, store_id, status, (SELECT jenis FROM retail_wa_templates t WHERE t.id = f.template_id), dibuat_oleh,
    pesan IS NULL) FROM retail_followups f WHERE customer_id = ${C2} AND sumber = 'analitik'`);
  ok(made === [NOVI, T1, 'direncanakan', 'lama', ADMIN, 1].join('|') && /follow-up\/pantau/.test(rina.url()),
    'Tersimpan: sumber analitik, milik Novi, toko satu, template Lama tidak datang, pesan dirangkai saat dibuka');
  await rina.goto(B + '/follow-up?toko=' + T1);
  ok(await rina.locator('[data-fu-source="analitik"]').count() === 1, 'Daftar follow up: berlabel Dari Analitik');
  sql(`UPDATE users SET status_aktif = 1 WHERE id = ${PUTRI}`);
  ok(await status(bayu, '/analitik/follow-up/buat?' + Q) === 200, 'TL boleh membuat follow up dari Analitik (wilayahnya)');

  // ---------------------------------------------------------------- Produktivitas BA (tab Toko & tim sejak PR 8A)
  await rina.goto(B + '/analitik/produktivitas?' + Q);
  ok(/\/analitik\/laporan\/tim\?/.test(rina.url()) && await rina.locator('[data-an-team="retail"]').count() === 1, 'Alamat lama Produktivitas BA → tab Toko & tim');
  const dow = sql(`SELECT DAYOFWEEK('${D(10)}')`);
  ok(/^2/.test(await text(rina, `[data-an-heat="${dow}-10"]`)) && /^Jam paling ramai ?14\.00/.test(await text(rina, '[data-an-kpi="jam"]')),
    'Peta panas: 2 kunjungan jam 10 di hari D-10; jam paling ramai 14.00');
  const hours = await rina.$$eval(`[data-an-heat-day="${dow}"] [data-an-heat]`, c => c.map(x => x.getAttribute('data-an-heat').split('-')[1]));
  ok(hours.join() === Array.from({ length: 16 }, (_, i) => String(i + 7)).join() && await rina.getAttribute('[data-an-heat-out]', 'data-an-heat-out') === '1',
    'Peta panas: selalu kolom jam 07–22; 1 kunjungan jam 06.30 dihitung di luar rentang');
  ok(await rina.locator('[data-an-ba], [data-an-attendance], [data-an-unlinked], [data-an-kpi="kosong"], [data-an-kpi="per_hari"]').count() === 0,
    'Hadir & LogBook per BA serta ringkasannya tidak ditampilkan lagi');
  ok(/^2$/.test(await text(rina, '[data-an-topic="jerawat"] [data-an-cell="n"]')) && /^50%/.test(await text(rina, '[data-an-topic="jerawat"] [data-an-cell="konversi"]'))
    && /^100%/.test(await text(rina, '[data-an-topic="mencerahkan kulit"] [data-an-cell="konversi"]')), 'Topik: jerawat 2 kunjungan 50%, mencerahkan kulit 100%');
  const rowSum = await rina.$$eval(`[data-an-heat-day="${dow}"] [data-an-heat] [aria-hidden]`, c => c.reduce((s, x) => s + (Number(x.textContent) || 0), 0));
  ok(await text(rina, `[data-an-heat-total="${dow}"]`) === String(rowSum) && rowSum >= 2
    && await rina.locator('[data-an-topic="jerawat"] [data-an-few]').count() === 1,
    'Peta panas: kolom Jml = kunjungan hari itu (jam 07–22); topik < 5 kunjungan bertanda data sedikit');
  await rina.goto(B + '/analitik/laporan/tim?' + Q + '&topik=beli');
  const topics = await rina.$$eval('[data-an-topic]', r => r.map(x => x.dataset.anTopic));
  ok(topics.indexOf('mencerahkan kulit') < topics.indexOf('jerawat') && await rina.getAttribute('[data-an-topic-sort]', 'data-an-topic-sort') === 'beli'
    && await rina.locator('[data-an-area] input[name="topik"][value="beli"]').count() === 1,
    'Urut topik Yang membeli (?topik=beli): 100% sebelum 50%, saringan wilayah membawa urutan topik');

  // ---------------------------------------------------------------- Follow up
  await rina.goto(B + '/analitik/follow-up?' + Q);
  ok(rina.url().endsWith('/analitik/laporan/follow-up?' + Q) && await rina.getAttribute('[data-an-tabs]', 'data-an-tabs') === 'follow-up',
    'Alamat lama /analitik/follow-up → tab Follow up & kampanye, periode & saringan ikut (PR 8B)');
  ok(/^Follow up terkirim ?3/.test(await text(rina, '[data-an-kpi="terkirim"]')) && /1 masih berjalan/.test(await text(rina, '[data-an-kpi="terkirim"]'))
    && /^Kembali membeli ≤ 14 hari ?50%/.test(await text(rina, '[data-an-kpi="persen"]')) && /100/.test(await text(rina, '[data-an-kpi="nilai"]'))
    && /2 dibalas · 1 ditandai membeli/.test(await text(rina, '[data-an-kpi="dibalas"]')), 'Ringkasan: 3 terkirim (1 berjalan), 50% kembali membeli, Rp100 rb');
  ok(await rina.$$eval('[data-an-fu-group="sumber"] [data-an-fu-row]', r => r.map(x => x.getAttribute('data-an-fu-row')).join(',')) === 'manual,lama,analitik'
    && /^100%/.test(await text(rina, '[data-an-fu-row="lama"] [data-an-cell="persen"]')), 'Per pemicu: manual, lama (100%), analitik');
  ok(await rina.locator(`[data-an-fu-group="ba"] [data-an-fu-row="${AYU}"]`).count() === 1, 'Per BA: Ayu');
  await rina.goto(B + '/analitik/follow-up/buat?' + Q);
  ok((await rina.textContent('#sidebar [data-sb-fold][open] a[aria-current="page"]')).trim() === 'Follow up & kampanye',
    'Buat follow up dari Ajak kembali: submenu "Follow up & kampanye" aktif');

  // ---------------------------------------------------------------- Stok
  await rina.goto(B + '/analitik/stok?' + Q);
  ok(await rina.locator('[data-an-low-item]').count() === 3 && await rina.$$eval('[data-an-low-item]', r => r[0].getAttribute('data-an-low-item')) === `${T2}-${A}`
    && /^3 hari/.test(await text(rina, `[data-an-low-item="${T1}-${A}"] [data-an-cell="sisa"]`))
    && /^6 hari/.test(await text(rina, `[data-an-low-item="${T1}-${S}"] [data-an-cell="sisa"]`)), 'Hampir habis: serum toko dua (habis), toko satu 3 hari, sample 6 hari');
  ok(/^3 produk di 2 toko akan habis dalam 14 hari, 1 sudah habis\. Sebagian besar adalah produk jual \(2 dari 3\)\./.test(await text(rina, '[data-an-lead] p')),
    'Kalimat ringkasan: 3 produk di 2 toko, 1 habis, sebagian besar produk jual');
  ok(await rina.getAttribute('[data-an-low-kind]', 'data-an-low-kind') === 'semua'
    && await rina.locator('[data-an-low-kind] a').count() === 3, 'Saring jenis: Semua, Produk jual, Sample');
  await rina.click('[data-an-low-kind] a:has-text("Sample")');
  ok(await rina.getAttribute('[data-an-low-kind]', 'data-an-low-kind') === 'Sample' && /jenis=Sample/.test(rina.url())
    && (await rina.$$eval('[data-an-low-item]', r => r.map(x => x.getAttribute('data-an-low-item')))).join() === `${T1}-${S}`
    && await rina.locator('[data-an-area] input[name="jenis"][value="Sample"]').count() === 1,
    '?jenis=Sample: hanya sample toko satu, saringan wilayah membawa jenis');
  ok(/^Total ?45 pcs ?1 ?2/.test(await text(rina, '[data-an-stock-total]')), 'Per toko: baris Total keluar 45 pcs, 1 habis, 2 hampir habis');
  ok(await rina.getAttribute('[data-an-idle]', 'data-an-idle') === '1' && /TONER UJI LANJUT/i.test(await text(rina, '[data-an-idle-item]')),
    'Stok tidak bergerak: toner toko satu');
  ok(/^1$/.test(await text(rina, `[data-an-stock-store="${T2}"] [data-an-cell="habis"]`)), 'Per toko: toko dua 1 produk habis padahal laku');
  ok(await rina.locator('[data-an-gaps], [data-an-gap-recap]').count() === 0, 'Pola selisih opname tidak ditampilkan lagi (Admin)');
  ok(await rina.getAttribute('[data-an-requests]', 'data-an-requests') === '2' && /^5 hari/.test(await text(rina, '[data-an-req-total] [data-an-cell="total"]'))
    && await rina.getAttribute('[data-an-late]', 'data-an-late') === '1', 'Permohonan: 2 surat, total 5 hari, 1 tertahan > 7 hari');
  const sx = await rina.request.get(await rina.getAttribute('[data-an-export]', 'href'));
  const sf = env.out('stok_' + Date.now() + '.xlsx');
  require('fs').writeFileSync(sf, await sx.body());
  const sj = JSON.parse(require('child_process').execFileSync(env.PHP, [env.XLSX_DUMP, sf]).toString());
  require('fs').unlinkSync(sf);
  const sr = sj.rows.filter(r => r[2] === 'SERUM UJI LANJUT').map(r => r.slice(4).map(Number).join());
  ok(sx.status() === 200 && sj.header.join('|') === 'Toko|Kota|Produk|Jenis|Stok (pcs)|Keluar di periode (pcs)|Keluar per hari|Sisa hari|Nilai stok (Rp)'
    && sr.indexOf('3,30,1,3,300000') >= 0 && sr.indexOf('0,5,0.17,0,0') >= 0, 'Ekspor Excel stok: per toko × produk, kecepatan & nilai stok');
  sql(`INSERT INTO user_permissions (user_id, permission_id, boleh_akses) SELECT u.id, p.id, 0 FROM users u JOIN permissions p ON p.kode_fitur = 'laporan.export'
    WHERE u.email = 'rina.admin@primaderma.id' ON DUPLICATE KEY UPDATE boleh_akses = 0`);
  await rina.goto(B + '/analitik/stok?' + Q);
  ok(await rina.locator('[data-an-export]').count() === 0 && await status(rina, '/analitik/ekspor_stok?' + Q) === 403,
    'Tanpa laporan.export: tombol ekspor stok tidak ada, alamat ekspor ditolak (403)');
  env.ungrant('rina.admin@primaderma.id', ['laporan.export']);

  // ---------------------------------------------------------------- aksesibilitas & HP
  const phone = await login('rina.admin@primaderma.id', { width: 390, height: 844 });
  for (const url of ['/analitik/pelanggan', '/analitik/laporan/tim', '/analitik/laporan/follow-up', '/analitik/stok', '/analitik/follow-up/buat']) {
    await phone.goto(B + url + '?' + Q);
    await phone.evaluate(AXE);
    const v = await phone.evaluate(async () => (await axe.run('main', { runOnly: ['wcag2a', 'wcag2aa'] })).violations.map(x => x.id));
    ok(v.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
      `axe + tanpa geser horizontal (HP) ${url}: ` + (v.join(', ') || '0 pelanggaran'));
  }
  ok(errors.length === 0, 'Tanpa galat JavaScript' + (errors.length ? ': ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

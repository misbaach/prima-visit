// Laporan Analitik gabungan PR 1 (keputusan 27 Des 2026 — docs/keputusan/2026-12-27-analitik-gabungan.md, migrasi 117):
// kanal per izin (Admin & MR: Retail + PDC + Online, TL: Retail kotanya, Admin & Supervisor PDC: PDC + Online, BA: ditolak),
// angka per kanal, pembeli dihitung sekali lintas kanal (Data Customer + tautan online), tren 6 bulan, tab & menu.
// PR 2A (migrasi 118): penanda berlaku Semua / Offline / Online + kartu dampak bertumpuk per grup; tambah penanda hanya Admin & MR,
// Admin PDC tanpa penanda & dampak. PR 2B: Yang perlu diperhatikan (semua peran) + pelanggan lama per kanal (analitik.dampak).
// PR 3: produk teratas lintas kanal, butir pembeli online di Yang perlu diperhatikan (izin nama: pdc.online), Arti istilah, Unduh PDF.
// PR 4 (migrasi 119): Direktur & Manager PE tampilan eksekutif (kesimpulan, Hal penting), langsung ke Analitik. PE: pe-pantau.js.
// PR 6: tab Produk (semua barang lintas kanal, cari & urut, rincian per kanal) & Waktu (peta hari × jam per sumber, per hari).
// PR 7A: tab Pelanggan (belanja di > 1 tempat, pelanggan lama, Online: mulai menghilang & area; nama hanya bagi pdc.online).
// Data fiktif di Maret 2024 (pembanding Februari 2024) agar tidak tercampur data demo.
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };
const RANGE = 'periode=pilih&dari=2024-03-01&sampai=2024-03-31';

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
  const text = async (p, sel) => ((await p.locator(sel).first().textContent()) || '').replace(/\s+/g, ' ').trim();
  const kpi = async (p, k) => text(p, `[data-al-kpi="${k}"] p:nth-child(2)`);

  // ---------------------------------------------------------------- data fiktif tiga kanal
  const TL = sql("SELECT id FROM users WHERE email = 'bayu.tl@primaderma.id'");
  const TL_CITY = sql(`SELECT COALESCE((SELECT kota_id FROM user_cities WHERE user_id = ${TL} ORDER BY kota_id LIMIT 1), kota_id) FROM users WHERE id = ${TL}`);
  const FAR = sql(`SELECT id FROM cities WHERE id <> ${TL_CITY} AND id NOT IN (SELECT kota_id FROM user_cities WHERE user_id = ${TL}) ORDER BY id LIMIT 1`);
  const store = (kode, kota) => {
    sql(`INSERT INTO stores (nama_toko, kode, kota_id, retailer_id, status_aktif, unit) SELECT 'TOKO UJI LAPORAN ${kode}', '${kode}', ${kota}, id, 1,
      'lapangan' FROM retailers ORDER BY id LIMIT 1`);
    return sql(`SELECT id FROM stores WHERE kode = '${kode}'`);
  };
  const NEAR = store('UJIAL1', TL_CITY);
  const AWAY = store('UJIAL2', FAR);
  const AYU = sql("SELECT id FROM users WHERE email = 'ayu.ba@primaderma.id'");
  sql("INSERT INTO products (kode_barang, nama_produk, jenis, satuan, harga, batas_stok_minimum, status_aktif) VALUES ('UJI-AL-A', 'SERUM UJI LAPORAN', 'Jual', 'pcs', 100000, 0, 1)");
  const A = sql("SELECT id FROM products WHERE kode_barang = 'UJI-AL-A'");
  const S = sql("SELECT id FROM products WHERE jenis = 'Sample' ORDER BY id LIMIT 1");
  const customer = no => {
    sql(`INSERT INTO customers (nama_customer, no_hp, tipe_kulit, dibuat_pada) VALUES ('UJI LAPORAN ${no}', '08135500${no}', 'Normal', NOW())`);
    return sql(`SELECT id FROM customers WHERE nama_customer = 'UJI LAPORAN ${no}'`);
  };
  const [C1, C2, C3] = ['0001', '0002', '0003'].map(customer);
  const logbook = (date, storeId, cust, items) => {
    sql(`INSERT IGNORE INTO visits (ba_id, store_id, tanggal) VALUES (${AYU}, ${storeId}, '${date}')`);
    const visit = sql(`SELECT id FROM visits WHERE ba_id = ${AYU} AND store_id = ${storeId} AND tanggal = '${date}'`);
    sql(`INSERT INTO logbooks (visit_id, tanggal, customer_id, nama_customer, no_hp, jam_kunjungan, topik_edukasi, status_validasi, pertama, membeli,
      sample, tester, dibuat_pada) SELECT ${visit}, '${date}', id, nama_customer, no_hp, '10:00', 'Uji laporan', 'Valid', 0, 1, 0, 0, NOW() FROM customers WHERE id = ${cust}`);
    const lb = sql('SELECT MAX(id) FROM logbooks');
    for (const [prod, jenis, qty, harga] of items) {
      sql(`INSERT INTO logbook_items (logbook_id, produk_id, jenis_item, jumlah, harga_satuan) VALUES (${lb}, ${prod}, '${jenis}', ${qty}, ${harga || 'NULL'})`);
    }
  };
  logbook('2024-03-05', NEAR, C1, [[A, 'Purchase', 2, 100000]]);
  logbook('2024-03-06', NEAR, C2, [[A, 'Purchase', 1, 50000], [S, 'Sample', 1, null]]);   // sample tidak dihitung
  logbook('2024-03-07', AWAY, C3, [[A, 'Purchase', 3, 100000]]);                         // di luar wilayah TL
  logbook('2024-02-15', NEAR, C1, [[A, 'Purchase', 1, 100000]]);                         // periode pembanding
  const PDC = sql("SELECT id FROM stores WHERE unit = 'pdc' ORDER BY id LIMIT 1");
  const pos = (id, cust, total, qty) => {
    sql(`INSERT INTO jubelio_orders (salesorder_id, salesorder_no, nama_pembeli, customer_id, store_id, tanggal, grand_total, penjual_dibaca,
      disinkron_pada) VALUES (${id}, 'SO-${id}', 'UJI LAPORAN', ${cust || 'NULL'}, ${PDC || 'NULL'}, '2024-03-08 10:00:00', ${total}, 1, NOW())`);
    sql(`INSERT INTO jubelio_order_items (salesorder_id, kode_barang, nama_barang, qty, harga, diskon, jumlah)
      VALUES (${id}, 'UJI-AL-A', 'SERUM UJI LAPORAN', ${qty}, ${total / qty}, 0, ${total})`);
  };
  pos(93001, C1, 150000, 2);   // C1 juga belanja di Retail → dihitung sekali
  pos(93002, null, 80000, 1);  // pembeli umum: barang & omzet dihitung, pembeli tidak
  const online = (platform, bid, cust, order, total, qty) => {
    sql(`INSERT INTO online_buyers (platform, buyer_id, username, customer_id, pesanan_pertama, pesanan_terakhir, jumlah_pesanan, total_belanja,
      dibuat_pada) VALUES ('${platform}', '${bid}', 'uji.${bid}', ${cust || 'NULL'}, '2024-03-09 10:00:00', '2024-03-09 10:00:00', 1, ${total}, NOW())`);
    const id = sql(`SELECT id FROM online_buyers WHERE buyer_id = '${bid}'`);
    sql(`INSERT INTO online_orders (salesorder_id, salesorder_no, platform, online_buyer_id, tanggal, nilai_barang, disinkron_pada)
      VALUES (${order}, 'SO-${order}', '${platform}', ${id}, '2024-03-09 10:00:00', ${total}, NOW())`);
    sql(`INSERT INTO online_order_items (salesorder_id, kode_barang, nama_barang, qty, harga, jumlah) VALUES (${order}, 'UJI-AL-A', 'SERUM', ${qty}, ${total / qty}, ${total})`);
  };
  online('shopee', 'al9001', C2, 93101, 120000, 2);   // ditautkan ke C2 (juga pembeli Retail)
  online('tokopedia', 'al9002', null, 93102, 60000, 1);
  // PR 3: pembeli Shopee 3 hari belanja tiap 10 hari di Juni 2023 (di luar tren 6 bulan) → kini mulai menghilang
  sql(`INSERT INTO online_buyers (platform, buyer_id, username, pesanan_pertama, pesanan_terakhir, jumlah_pesanan, total_belanja, dibuat_pada)
    VALUES ('shopee', 'al9003', 'uji.al9003', '2023-06-01 10:00:00', '2023-06-21 10:00:00', 3, 90000, NOW())`);
  const GONE = sql("SELECT id FROM online_buyers WHERE buyer_id = 'al9003'");
  ['2023-06-01', '2023-06-11', '2023-06-21'].forEach((d, i) => {
    sql(`INSERT INTO online_orders (salesorder_id, salesorder_no, platform, online_buyer_id, tanggal, nilai_barang, disinkron_pada)
      VALUES (${93103 + i}, 'SO-${93103 + i}', 'shopee', ${GONE}, '${d} 10:00:00', 30000, NOW())`);
    sql(`INSERT INTO online_order_items (salesorder_id, kode_barang, nama_barang, qty, harga, jumlah) VALUES (${93103 + i}, 'UJI-AL-A', 'SERUM', 1, 30000, 30000)`);
  });

  // ---------------------------------------------------------------- Admin: semua kanal
  const rina = await login('rina.admin@primaderma.id');
  await rina.goto(B + '/analitik/laporan?' + RANGE);
  ok(await rina.getAttribute('[data-an-tab="laporan"]', 'aria-current') === 'page', 'Admin: tab Laporan aktif di tab Analitik Retail');
  ok(await rina.$$eval('[data-al-kanal-tab]', a => a.map(x => x.getAttribute('data-al-kanal-tab')).join()) === 'semua,offline,online',
    'Admin: bilah kanal Semua | Offline | Online');
  ok(await kpi(rina, 'barang') === '12', 'Admin: 12 barang (Retail 6 + PDC 3 + Shopee 2 + Tokopedia 1; sample tidak dihitung)');
  ok(await kpi(rina, 'pembeli') === '4' && /2 belanja di lebih dari satu kanal/.test(await text(rina, '[data-al-kpi="pembeli"]')),
    'Admin: 4 pembeli unik (C1 Retail+PDC, C2 Retail+Shopee tertaut, C3, pembeli Tokopedia), 2 lintas kanal');
  ok(/410/.test(await kpi(rina, 'omzet')) && /550/.test(await kpi(rina, 'retail')) && await rina.locator('[data-al-kpi="pesanan"]').count() === 0,
    'Admin: Omzet langsung Rp 410 rb, Penjualan Retail Rp 550 rb, tanpa ubin Pesanan');
  ok(await text(rina, '[data-al-share-row="retail"] [data-al-share-pct]') === '50%' && await text(rina, '[data-al-share-row="pdc"] [data-al-share-qty]') === '3',
    'Porsi kanal: Retail 50%, PDC 3 barang');
  ok(await rina.getAttribute('[data-al-trend-month="2024-03"]', 'data-al-trend-qty') === '12'
    && await rina.getAttribute('[data-al-trend-month="2024-02"]', 'data-al-trend-qty') === '1'
    && await rina.locator('[data-al-trend-month]').count() === 6, 'Tren 6 bulan: Okt 2023–Mar 2024, Maret 12, Februari 1');
  ok(/12 barang terjual ke 4 pembeli/.test(await text(rina, '[data-al-lead]')) && /Online menyumbang 25%/.test(await text(rina, '[data-al-lead]')),
    'Kalimat ringkasan: 12 barang ke 4 pembeli, online 25%');
  // ---------------------------------------------------------------- Revisi UI R1: kepala, kalimat utama berkartu, angka berlabel
  ok(/naik 1100% dari periode lalu/.test(await text(rina, '[data-al-lead]')) && !/sendiri/.test(await text(rina, '[data-al-lead]'))
    && await rina.locator('[data-al-running]').count() === 0 && /Nasional · 4 kanal/.test(await text(rina, 'main h1 + p')),
    'R1: naik berwarna "dari periode lalu"; kanal terbesar Retail (offline) → tanpa "sendiri"; periode lampau tanpa "berjalan"; cakupan ringkas');
  ok(/^Volume\s*Barang terjual$/i.test(await text(rina, '[data-al-kpi="barang"] p:first-child'))
    && /^Nilai di toko mitra/i.test(await text(rina, '[data-al-kpi="retail"] p:first-child'))
    && /harga jual toko, bukan uang masuk/.test(await text(rina, '[data-al-kpi="retail"]'))
    && /^belum ada pembanding$/.test(await text(rina, '[data-al-kpi="omzet"] p:nth-child(3)')),
    'R1: angka berlabel kelompok (Volume … Nilai di toko mitra); tanpa pembanding → keterangan di baris sendiri');
  ok(await rina.evaluate(() => getComputedStyle(document.querySelector('[data-an-tabs]').previousElementSibling).borderBottomWidth) === '0px',
    'R1: kepala halaman tanpa garis bila langsung diikuti tab bergaris bawah');
  // ---------------------------------------------------------------- Revisi UI R2: asal penjualan & tren per hari
  const shopee = await rina.getAttribute('[data-al-share-row="shopee"] [data-al-share-link]', 'href');
  ok(await text(rina, '[data-al-share-group="offline"]') === '75%' && await text(rina, '[data-al-share-group="online"]') === '25%'
    && /kanal=shopee/.test(shopee) && /dari=2024-03-01/.test(shopee) && /Klik kanal untuk melihat rinciannya/.test(await text(rina, '[data-al-share]'))
    && await text(rina, '[data-al-share-row="pdc"] [data-al-share-link] + span') === 'kasir Jubelio',
    'R2: porsi Offline 75% / Online 25%; nama kanal → Laporan berfilter kanal, periode sama; sumber data di bawah nama kanal');
  const shown = (m, i) => rina.$eval(`[data-al-trend-month="${m}"] > span:nth-child(${i})`,
    e => getComputedStyle(e).display === 'none' ? '' : e.textContent.trim());
  ok(await rina.getAttribute('[data-al-trend-month="2024-03"]', 'data-al-trend-avg') === '0.4'
    && await shown('2024-03', 1) === '0,4' && await shown('2024-03', 2) === '' && await shown('2024-02', 1) === '< 0,1'
    && (await rina.$$eval('[data-al-trend-days]', a => a.map(e => e.textContent.trim()).join())) === '31 hari,30 hari,31 hari,31 hari,29 hari,31 hari',
    'R2: tren bawaan rata-rata per hari (Maret 12 ÷ 31 = 0,4), label jumlah hari tiap bulan (Feb 2024 29 hari); 1 ÷ 29 → "< 0,1", bukan 0');
  await rina.click('label[for="al-trend-sum"]');
  ok(await shown('2024-03', 2) === '12' && await shown('2024-03', 1) === '', 'R2: pilihan Total tanpa muat ulang → Maret 12');
  await rina.goto(B + '/analitik/laporan?periode=bulan-ini');
  ok(/berjalan\s*\d+ dari \d+ hari/.test(await text(rina, '[data-al-running]')), 'R1: periode sampai hari ini → "<Bulan> berjalan · N dari M hari"');
  ok(/^1–\d+ [A-Z][a-z]{2}$/.test((await rina.$$eval('[data-al-trend-days]', a => a.map(e => e.textContent.trim()))).pop()),
    'R2: bulan berjalan berlabel "1–N <Bln>" (dibagi hari yang sudah lewat)');
  await rina.goto(B + '/analitik/laporan?' + RANGE);
  ok(await rina.locator('[data-al-item]').count() === 1 && await rina.getAttribute('[data-al-item]', 'data-al-item') === 'UJI-AL-A'
    && await text(rina, '[data-al-item-qty]') === '12' && /SERUM UJI LAPORAN/.test(await text(rina, '[data-al-item]'))
    && await text(rina, '[data-al-item-per]') === 'Retail 6 · Primaderma Center 3 · Shopee 2 · Tokopedia 1',
    'Produk teratas: kode barang sama digabung lintas kanal (12 = Retail 6 + PDC 3 + Shopee 2 + Tokopedia 1), nama produk Prima Field');
  ok(await rina.locator('[data-al-term], [data-al-source]').count() === 0 && await rina.locator('[data-al-attn^="pembeli:"]').count() === 0
    && await rina.locator('[data-al-pdf][data-print]').count() === 1,
    'R4: tanpa Arti istilah & catatan sumber; Maret 2024 tanpa butir pembeli online (keadaan hari ini); tombol Unduh PDF');
  const itemsMore = await rina.getAttribute('[data-al-items-more]', 'href');
  ok(/\/analitik\/laporan\/produk\?/.test(itemsMore) && /dari=2024-03-01/.test(itemsMore) && !/kanal=/.test(itemsMore)
    && /semua kanal$/.test(await text(rina, '#al-items-title + p'))
    && await rina.$eval('[data-al-item] > span:first-child', e => e.textContent.trim() + ' ' + e.className.includes('bg-accent')) === '1 true',
    'R4: Produk teratas "semua kanal", peringkat 1 berwarna aksen, tautan Lihat tab Produk membawa periode');
  await rina.emulateMedia({ media: 'print' });
  ok(await rina.isVisible('[data-al-print-period]') && !(await rina.isVisible('[data-al-kanal-tab="semua"]'))
    && /^Periode 1 Mar 2024 – 31 Mar 2024 dibanding/.test(await text(rina, '[data-al-print-period]')),
    'Cetak: baris periode tampil, tab & bilah kanal disembunyikan');
  ok(await rina.$eval('body', e => getComputedStyle(e).printColorAdjust) === 'exact'
    && await rina.$eval('[data-al-trend]', e => getComputedStyle(e).breakInside) === 'avoid'
    && await rina.isHidden('[data-al-trend-switch]') && !/Klik kanal/.test(await rina.$eval('[data-al-share]', e => e.innerText)),
    'Cetak: warna grafik ikut tanpa "Grafis latar belakang", kartu tidak terbelah, pilihan tren & petunjuk klik disembunyikan');
  await rina.emulateMedia({ media: 'screen' });
  await rina.goto(B + '/analitik/laporan?kanal=online');
  const goneHref = await rina.getAttribute('[data-al-attn="pembeli:menghilang"] a', 'href');
  await rina.goto(B + '/analitik/laporan?kanal=shopee');
  ok(await text(rina, '[data-al-attn="pembeli:menghilang"] p') === 'Pembeli online mulai menghilang'
    && /^\d+$/.test(await text(rina, '[data-al-attn="pembeli:menghilang"] [data-al-attn-badge="netral"]'))
    && /\/pdc\/online\?pembeli=menghilang&urut=belanja$/.test(goneHref)
    && /pembeli=menghilang&kanal=shopee&urut=belanja$/.test(await rina.getAttribute('[data-al-attn="pembeli:menghilang"] a', 'href')),
    'Bulan ini: pembeli online mulai menghilang di Yang perlu diperhatikan (jumlah di lencana), tombol ke daftar Pembeli Online (kanal ikut bila satu platform)');
  await rina.goto(B + '/analitik/laporan?' + RANGE);
  await rina.click('[data-al-kanal-tab="online"]');
  ok(/kanal=online/.test(rina.url()) && /periode=pilih/.test(rina.url()) && await kpi(rina, 'barang') === '3'
    && await rina.locator('[data-al-sub]').count() === 3, 'Pilih Online: periode ikut, 3 barang, sub-kanal Semua online · Shopee · Tokopedia');
  await rina.click('[data-al-sub="tokopedia"]');
  ok(await kpi(rina, 'barang') === '1' && await rina.getAttribute('[data-al-sub="tokopedia"]', 'aria-current') === 'true', 'Sub-kanal Tokopedia: 1 barang');

  // ---------------------------------------------------------------- penanda semua kanal: 7 hari sebelum (29 Feb–6 Mar) vs sesudah (7–13 Mar)
  await rina.goto(B + '/analitik/laporan?' + RANGE);
  ok(await rina.locator('[data-online-marks-empty]').count() === 1 && await rina.locator('[data-online-compare]').count() === 0,
    'Admin: kartu Penanda kosong, belum ada grafik dampak');
  let r = await env.api(rina, 'analitik/laporan/penanda', { jenis: 'harga', judul: 'Harga naik uji', mulai: '2024-03-07', sampai: '', kode_barang: '', berlaku: 'semua' });
  const side = async (p, k) => text(p, `[data-online-compare-side="${k}"] [data-online-compare-split]`);
  await rina.goto(B + '/analitik/laporan?' + RANGE + '&hari=7');
  ok(r.ok && sql("SELECT berlaku FROM online_markers WHERE judul = 'Harga naik uji'") === 'semua'
    && /· Semua kanal ·/.test(await text(rina, '[data-online-mark]')) && await rina.locator('[data-online-compare]').count() === 1,
    'Admin: penanda berlaku semua kanal tersimpan, tampil di daftar & langsung di grafik dampak');
  ok(/pesanan per hari naik 150%\.$/.test(await text(rina, '[data-online-compare-headline]'))
    && await text(rina, '[data-online-compare-story]') === 'Offline naik 50%, Online belum ada pembanding.'
    && await side(rina, 'sebelum') === 'Offline 0,3 · Online 0' && await side(rina, 'sesudah') === 'Offline 0,4 · Online 0,3'
    && await text(rina, '[data-online-compare-stat="offline"]') === '▲ 50% pesanan offline',
    'Dampak semua kanal: 2 → 5 pesanan dalam 7 hari (naik 150%), dirinci Offline (Retail + PDC) & Online');
  ok(await rina.locator('[data-online-compare-stat="omzet"]').count() === 0
    && /LogBook BA \(Retail\), transaksi kasir Primaderma Center, pesanan online/.test(await text(rina, '[data-online-compare-note]'))
    && !/Rp/.test(await text(rina, '[data-online-compare-side="sesudah"]')),
    'Retail ikut: omzet & rata-rata per pesanan tidak tampil (nilai LogBook bukan omzet langsung); sumber ketiga kanal disebut');
  ok(await rina.locator('[data-online-compare-day="2024-03-05"] div.bg-brand-pink-200').count() === 1
    && await rina.locator('[data-online-compare-day="2024-03-09"] div.bg-accent').count() === 1
    && await rina.locator('[data-online-compare-key]').count() === 2 && await rina.locator('[data-online-compare-day] span[style*=flex]').count() === 0,
    'R3: batang satu warna (muda = sebelum, aksen = sesudah), keterangan Sebelum / Sesudah; rincian Offline / Online tetap di kartu');
  // PR 2B: pelanggan lama Maret — C1 (Retail Feb + Mar, PDC) & C2 (Retail + Shopee tertaut) lama; C3 & pembeli Tokopedia baru
  ok(await text(rina, '[data-al-loyal-headline]') === '5 dari 10 pembeli adalah pelanggan lama'
    && /^Pelanggan lama\s*2\s*sudah/.test(await text(rina, '[data-al-loyal-stat="lama"]')) && /^Pembeli baru\s*2\s*baru/.test(await text(rina, '[data-al-loyal-stat="baru"]'))
    && await rina.locator('[data-al-loyal-row="retail"] [role=img] span.bg-brand-mint-700').count() === 3
    && await text(rina, '[data-al-loyal-row="retail"] [data-al-loyal-ten]') === '3 dari 10'
    && await text(rina, '[data-al-loyal-row="pdc"] [data-al-loyal-ten]') === '0 dari 10'
    && await text(rina, '[data-al-loyal-change]') === 'periode lalu 0% · ▲ 50 poin',
    'Pelanggan lama: 5 dari 10 (2 lama, 2 baru), per kanal dari pesanan kanal itu (Retail 1 dari 3 → 3 dari 10, 3 titik warna Retail; PDC 0), periode lalu 0% · ▲ 50 poin');
  ok(/^Setelah “Harga naik uji”, pesanan per hari naik 150%$/.test(await text(rina, '[data-al-attn="dampak"] p'))
    && await text(rina, '[data-al-attn="dampak"] [data-al-attn-badge="naik"]') === '▲150%'
    && await rina.locator('[data-al-attn="toko"]').count() === 1 && await rina.locator('[data-al-attn^="kanal:"]').count() === 0,
    'Yang perlu diperhatikan: toko sepi (Retail) & dampak penanda yang sudah bisa disimpulkan; tidak ada kanal yang turun');
  await rina.goto(B + '/analitik/laporan?periode=pilih&dari=2024-04-01&sampai=2024-04-30');
  ok(await rina.$$eval('[data-al-attn^="kanal:"]', a => a.map(x => x.getAttribute('data-al-attn')).join()) === 'kanal:retail,kanal:pdc,kanal:shopee,kanal:tokopedia'
    && await text(rina, '[data-al-attn="kanal:retail"] p') === 'Barang terjual Retail turun 100%'
    && await text(rina, '[data-al-attn="kanal:retail"] [data-al-attn-badge="turun"]') === '▼100%'
    && !/terbesar/.test(await text(rina, '[data-al-attn^="kanal:"]'))
    && /kanal=retail/.test(await rina.getAttribute('[data-al-attn="kanal:retail"] a', 'href'))
    && await text(rina, '[data-al-loyal-headline]') === 'Belum ada pembeli di periode ini.',
    'April 2024 (kosong) dibanding Maret: keempat kanal turun 100% (lencana ▼100%, seri → tanpa "terbesar") dengan tautan ke kanalnya; kartu pelanggan lama tanpa pembeli');
  await rina.goto(B + '/analitik/laporan?' + RANGE + '&hari=7&kanal=online');
  ok(await rina.locator('[data-online-compare-split]').count() === 0 && /Rp 26 rb\/hari/.test(await text(rina, '[data-online-compare-side="sesudah"]'))
    && !/LogBook/.test(await text(rina, '[data-online-compare-note]'))
    && await rina.inputValue('[data-online-compare-form] input[name=kanal]') === 'online',
    'Pilih Online: penanda semua kanal dihitung dari Online saja, omzet tampil lagi, form Bandingkan membawa kanal');

  // ---------------------------------------------------------------- MR: Retail nasional saja (migrasi 122), menu ke Laporan
  const sinta = await login('sinta.mr@primaderma.id');
  await sinta.goto(B + '/analitik/laporan?' + RANGE + '&kanal=online');
  ok(await kpi(sinta, 'barang') === '6' && await text(sinta, 'h1 + p') === 'Nasional · Retail' && await sinta.locator('[data-al-kanal-tab]').count() === 0
    && await sinta.locator('[data-al-kpi="omzet"]').count() === 0 && await sinta.locator('[data-al-share]').count() === 0,
    'MR (migrasi 122): Retail nasional saja (6 barang), ?kanal=online diabaikan, tanpa bilah kanal, Omzet langsung & porsi kanal');
  ok(/\/analitik\/laporan$/.test(await sinta.getAttribute('a[href$="/analitik/laporan"]', 'href') || ''), 'MR: menu Analitik membuka Laporan');
  r = await env.api(sinta, 'analitik/laporan/penanda', { jenis: 'promo', judul: 'Promo online uji', mulai: '2024-03-09', sampai: '', kode_barang: '', berlaku: 'online' });
  ok(await sinta.$$eval('#mark-berlaku option', o => o.map(x => x.value).join()) === 'semua,offline' && !r.ok
    && sql("SELECT COUNT(*) FROM online_markers WHERE judul = 'Promo online uji'") === '0', 'MR: penanda hanya Semua kanal / Offline, Online ditolak server');
  r = await env.api(rina, 'analitik/laporan/penanda', { jenis: 'promo', judul: 'Promo online uji', mulai: '2024-03-09', sampai: '', kode_barang: '', berlaku: 'online' });
  ok(r.ok && sql("SELECT berlaku FROM online_markers WHERE judul = 'Promo online uji'") === 'online', 'Admin: boleh menambah penanda berlaku Online');
  await rina.goto(B + '/analitik/laporan?' + RANGE + '&hari=7');
  const cross = await rina.evaluate(() => {
    document.querySelector('[data-online-compare-chart]').scrollIntoView({ block: 'center' });   // elementFromPoint hanya di layar
    const dashed = [...document.querySelectorAll('[data-online-compare-chart] .border-dashed')];
    dashed.forEach(l => { l.style.pointerEvents = 'auto'; });   // garis pointer-events-none: tanpa ini elementFromPoint menembusnya
    const lines = dashed.map(l => l.getBoundingClientRect());
    let n = 0, hidden = 0;
    for (const f of document.querySelectorAll('[data-online-compare-flag]')) {
      const b = f.getBoundingClientRect(), y = b.top + b.height / 2;
      for (const l of lines) {
        const x = l.left + l.width / 2;
        if (x <= b.left + 3 || x >= b.right - 3 || l.top > y || l.bottom < y) continue;
        n++; if (f.contains(document.elementFromPoint(x, y))) hidden++;
      }
    }
    return [n, hidden];
  });
  ok(cross[0] > 0 && cross[0] === cross[1], 'Grafik dampak: garis penanda lain lewat di belakang label, teks label tidak tercoret (' + cross.join('/') + ')');
  // Pengaman nama pembeli online (analitik.online tanpa pdc.online): tak ada peran bawaan seperti itu lagi → dibuka per akun MR sementara
  const mrOnline = on => (on ? env.grant : env.ungrant)('sinta.mr@primaderma.id', ['analitik.online']);
  await sinta.goto(B + '/analitik/laporan?kanal=online');
  const mrGone = sinta.locator('[data-al-attn]', { hasText: 'mulai menghilang' });
  const mrGoneBefore = await mrGone.count();
  mrOnline(true);
  await sinta.goto(B + '/analitik/laporan?kanal=online');
  ok(mrGoneBefore === 0 && await mrGone.count() === 1 && await mrGone.getAttribute('data-al-attn') === 'info' && await mrGone.locator('a').count() === 0,
    'MR tanpa Online: tanpa butir pembeli online; dengan analitik.online tanpa pdc.online: jumlah mulai menghilang tanpa tombol ke daftar nama');
  mrOnline(false);

  // ---------------------------------------------------------------- TL: Retail kotanya saja
  const bayu = await login('bayu.tl@primaderma.id');
  await bayu.goto(B + '/analitik/laporan?' + RANGE + '&kanal=online');
  ok(await bayu.locator('[data-al-kanal-tab]').count() === 0 && await kpi(bayu, 'barang') === '3' && await kpi(bayu, 'pembeli') === '2',
    'TL: tanpa bilah kanal, ?kanal=online diabaikan, 3 barang & 2 pembeli di toko wilayahnya');
  ok(await bayu.locator('[data-al-kpi="omzet"]').count() === 0 && await kpi(bayu, 'pesanan') === '2' && /250/.test(await kpi(bayu, 'retail'))
    && await bayu.locator('[data-al-share]').count() === 0, 'TL: tanpa Omzet langsung & porsi kanal; Pesanan 2, Penjualan Retail Rp 250 rb');
  ok(!/Nasional/.test(await text(bayu, 'h1 + p')), 'TL: cakupan bukan Nasional');
  await bayu.goto(B + '/analitik/laporan?' + RANGE + '&hari=7');
  r = await env.api(bayu, 'analitik/laporan/penanda', { jenis: 'lain', judul: 'Coba TL', mulai: '2024-03-10', sampai: '', kode_barang: '', berlaku: 'semua' });
  ok(await bayu.locator('[data-online-mark]').count() === 1 && /turun 100%\.$/.test(await text(bayu, '[data-online-compare-headline]'))
    && await bayu.locator('[data-online-mark-add]').count() === 0 && !r.ok && sql("SELECT COUNT(*) FROM online_markers WHERE judul = 'Coba TL'") === '0',
    'TL: hanya penanda semua kanal (promo Online tidak), dampak dari toko wilayahnya (2 → 0 pesanan), tidak bisa menambah penanda');
  ok(/^5 dari 10 pembeli/.test(await text(bayu, '[data-al-loyal-headline]')) && await bayu.locator('[data-al-loyal-row]').count() === 0,
    'TL: pelanggan lama dari toko kotanya (C1 lama, C2 baru → 5 dari 10), tanpa rincian per kanal');
  ok(await text(bayu, '[data-al-item-qty]') === '3' && await bayu.locator('[data-al-item-per]').count() === 0
    && /Barang terjual · Retail$/.test(await text(bayu, '#al-items-title + p')),
    'TL: produk teratas dari toko kotanya (3), tanpa rincian kanal, subjudul menyebut kanalnya');

  // ---------------------------------------------------------------- Admin PDC & Supervisor PDC: PDC + Online
  for (const [email, role] of [['admin.pdc@primaderma.id', 'admin_pdc'], ['spv.pdc@primaderma.id', 'supervisor_pdc']]) {
    sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
      SELECT 'UJI ${role}', '${email}', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), kota_id, 1, 0, NOW() FROM users
      WHERE email = 'rina.admin@primaderma.id' AND NOT EXISTS (SELECT 1 FROM users WHERE email = '${email}')`);
    const p = await login(email);
    await p.goto(B + '/analitik/laporan?' + RANGE + '&kanal=retail');
    ok(/\/pdc\/analitik\/laporan\?/.test(p.url()) && await p.getAttribute('[data-an-tab="laporan"]', 'aria-current') === 'page',
      `${email}: dialihkan ke /pdc/analitik/laporan, tab Laporan Analitik PDC aktif`);
    ok(await p.$$eval('[data-al-kanal-tab]', a => a.map(x => x.textContent.trim()).join('|')) === 'Semua|Primaderma Center|Online'
      && await kpi(p, 'barang') === '6' && await kpi(p, 'pembeli') === '3' && await p.locator('[data-al-kpi="retail"]').count() === 0,
      `${email}: Semua | Primaderma Center | Online, ?kanal=retail diabaikan, 6 barang, 3 pembeli, tanpa Retail`);
    ok(role === 'admin_pdc' ? await p.locator('[data-online-marks]').count() === 0
      : await p.locator('[data-online-mark]').count() === 2 && await p.locator('[data-online-compare]').count() === 1
        && await p.locator('[data-online-mark-add]').count() === 0,
      role === 'admin_pdc' ? 'Admin PDC: tanpa penanda & kartu dampak (analitik.dampak)' : 'Supervisor PDC: penanda & dampak terlihat, tanpa Tambah penanda');
    ok(await text(p, '[data-al-item-qty]') === '6' && await text(p, '[data-al-item-per]') === 'Primaderma Center 3 · Shopee 2 · Tokopedia 1'
      && /\/pdc\/analitik\/laporan\/produk\?/.test(await p.getAttribute('[data-al-items-more]', 'href')),
      `${email}: produk teratas tanpa Retail (6), tautan ke tab Produk PDC`);
    const loyal = await p.locator('[data-al-loyal]').count();
    const attn = await p.locator('[data-al-attention]').count();
    const rows = await p.$$eval('[data-al-loyal-row]', a => a.map(x => x.getAttribute('data-al-loyal-row')).join());
    ok(role === 'admin_pdc' ? loyal === 0 && attn === 1 : loyal === 1 && rows === 'pdc,shopee,tokopedia',
      role === 'admin_pdc' ? 'Admin PDC: tanpa kartu pelanggan lama' : 'Supervisor PDC: kartu pelanggan lama per kanal PDC · Shopee · Tokopedia');
  }

  // ---------------------------------------------------------------- PR 4: Direktur & Manager PE (eksekutif, migrasi 119)
  for (const [email, role] of [['direktur@primaderma.id', 'direktur'], ['manager.pe@primaderma.id', 'manager_pe']]) {
    sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
      SELECT 'UJI ${role}', '${email}', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), kota_id, 1, 0, NOW() FROM users
      WHERE email = 'rina.admin@primaderma.id' AND NOT EXISTS (SELECT 1 FROM users WHERE email = '${email}')`);
    const p = await login(email);
    const home = p.url();
    const menu = await p.$$eval('#sidebar a[href]:not([aria-label^="Prima Field"])', a => a.map(x => new URL(x.href).pathname.replace(/^.*index\.php/, '')));
    await p.goto(B + '/analitik/laporan?' + RANGE);
    ok(/\/analitik\/laporan$/.test(home) && menu.includes('/analitik/laporan') && !menu.includes('/dashboard')
      && !menu.includes('/logbook') && await p.locator('[data-an-tab]').count() === 0 && await kpi(p, 'barang') === '12'
      && /^Nasional/.test(await text(p, 'h1 + p')),
      `${role}: setelah login langsung ke Laporan Analitik, nasional 12 barang semua kanal, tanpa tab rinci, tanpa Dashboard & menu kerja`);
    ok(await text(p, '[data-al-conclusion] p:last-child') === 'Penjualan naik 1100%. Offline naik 800%, Online belum ada pembanding.'
      && await p.locator('[data-al-lead]').count() === 0 && await p.locator('[data-al-items]').count() === 0
      && await text(p, '#al-attn-title') === 'Hal penting' && await p.locator('[data-al-attention] a').count() === 0,
      `${role}: tampilan eksekutif — kesimpulan (total, Offline, Online), Hal penting tanpa tombol, tanpa produk teratas`);
    r = await env.api(p, 'analitik/laporan/penanda', { jenis: 'lain', judul: 'Coba ' + role, mulai: '2024-03-12', sampai: '', kode_barang: '', berlaku: 'semua' });
    const canMark = role !== 'direktur';
    ok(await p.locator('[data-online-compare]').count() === 1 && await p.locator('[data-al-loyal]').count() === 1
      && (await p.locator('[data-online-mark-add]').count() === 1) === canMark && r.ok === canMark
      && (await p.request.get(B + '/logbook')).status() === 403,
      `${role}: kartu dampak & pelanggan lama terlihat; ` + (canMark ? 'boleh menambah penanda' : 'tidak bisa menambah penanda') + '; LogBook ditolak');
  }

  // ---------------------------------------------------------------- PR 6: tab Produk & Waktu
  await rina.goto(B + '/analitik/laporan/produk?' + RANGE);
  const item = '[data-ap-item="UJI-AL-A"]';
  ok(await rina.getAttribute('[data-an-tab="produk"]', 'aria-current') === 'page' && await text(rina, item + ' [data-ap-qty]') === '12'
    && await text(rina, item + ' [data-ap-per]') === 'R 6 · PDC 3 · S 2 · T 1'
    && /1100%/.test(await text(rina, item + ' [data-ap-trend]'))
    && await rina.$$eval(item + ' [data-ap-detail]', a => a.map(x => x.dataset.apDetail).join()) === 'Retail,Primaderma Center,Online'
    && new URL(await rina.getAttribute(item + ' [data-ap-detail="Retail"]', 'href')).pathname.endsWith('/analitik/produk/' + A),
    'Tab Produk (Admin): SERUM UJI 12 barang = Retail 6 · PDC 3 · Shopee 2 · Tokopedia 1, naik 1100%, rincian Retail / PDC / Online');
  // revisi UI 28 Des 2026: ringkasan, kolom selisih & porsi, laci rincian, Gabungkan varian, A–Z, Ekspor Excel
  ok(/^\d+ produk terjual [\d.]+ barang\./.test(await text(rina, '[data-ap-lead] p')) && await text(rina, item + ' [data-ap-diff]') === '+11'
    && /%$/.test(await text(rina, item + ' [data-ap-share]')) && await rina.locator(item + ' [data-ap-trend] [data-ap-small]').count() === 1
    && !(await rina.isVisible(item + ' [data-ap-drawer]')), 'Tab Produk: kalimat ringkasan, selisih +11, porsi, basis kecil (lalu 1 barang), laci rincian tertutup');
  await rina.click(item + ' [data-ap-open]');
  ok(await rina.isVisible(item + ' [data-ap-detail="Online"]'), 'Klik baris → laci rincian per kanal terbuka');
  await Promise.all([rina.waitForURL(/varian=1/), rina.click('text=Gabungkan varian')]);
  await Promise.all([rina.waitForURL(/urut=az/), rina.click('[data-ap-sort="az"]')]);
  ok(/varian=1/.test(rina.url()) && await rina.isChecked('[data-ap-variant]') && /varian=1&?.*urut=az|urut=az.*varian=1/.test(await rina.getAttribute('[data-ap-export]', 'href')),
    'Gabungkan varian & urut A–Z tersimpan di alamat dan tautan Ekspor Excel');
  await rina.goto(B + '/analitik/laporan/produk?' + RANGE);
  const xr = await rina.request.get(await rina.getAttribute('[data-ap-export]', 'href'));
  const xf = env.out('ap_' + Date.now() + '.xlsx');
  require('fs').writeFileSync(xf, await xr.body());
  const xj = JSON.parse(require('child_process').execFileSync(env.PHP, [env.XLSX_DUMP, xf]).toString());
  require('fs').unlinkSync(xf);
  const xa = xj.rows.find(r => r[1] === 'UJI-AL-A');
  ok(xj.header.join('|') === 'No.|Kode|Produk|Retail|Primaderma Center|Shopee|Tokopedia|Barang|Periode lalu|Selisih|Porsi (%)'
    && xa && xa.slice(3, 10).map(Number).join() === '6,3,2,1,12,1,11', 'Ekspor Excel tab Produk: kolom per kanal, barang, periode lalu, selisih, porsi');
  sql(`INSERT INTO user_permissions (user_id, permission_id, boleh_akses) SELECT u.id, p.id, 0 FROM users u JOIN permissions p ON p.kode_fitur = 'laporan.export'
    WHERE u.email = 'rina.admin@primaderma.id' ON DUPLICATE KEY UPDATE boleh_akses = 0`);
  await rina.goto(B + '/analitik/laporan/produk?' + RANGE);
  ok(await rina.locator('[data-ap-export]').count() === 0 && (await rina.request.get(B + '/analitik/laporan/produk/ekspor?' + RANGE)).status() === 403,
    'Tanpa laporan.export: tombol Ekspor Excel tidak ada, alamat ekspor ditolak (403)');
  env.ungrant('rina.admin@primaderma.id', ['laporan.export']);
  await rina.goto(B + '/analitik/laporan/produk?' + RANGE + '&kanal=online&urut=turun');
  const onlineQty = await text(rina, item + ' [data-ap-qty]');
  await rina.goto(B + '/analitik/laporan/produk?' + RANGE + '&cari=tidak-ada-produk-ini');
  ok(onlineQty === '3' && await rina.locator('[data-ap-item]').count() === 0 && await text(rina, '[data-ap-total]') === '0',
    'Tab Produk: kanal Online 3 barang; pencarian tanpa hasil → kosong');
  await rina.goto(B + '/analitik/laporan/waktu?' + RANGE);
  const day = async (p, d) => text(p, `[data-aw-day="${d}"] [data-aw-day-n]`);
  ok(await rina.getAttribute('[data-an-tab="waktu"]', 'aria-current') === 'page'
    && await rina.$$eval('[data-aw-source]', a => a.map(x => x.dataset.awSource).join()) === 'online,retail,pdc'
    && await text(rina, '[data-aw-source="retail"] [data-aw-peak]') === 'Paling ramai Selasa 10.00 · 1 LogBook'
    && /^2\D/.test(await text(rina, '[data-aw-pdc-heat="5-10"]')) && /^2\D/.test(await text(rina, '[data-aw-online-heat="6-10"]'))
    && await day(rina, 'retail-2') === '1' && await day(rina, 'pdc-5') === '2' && await day(rina, 'online-6') === '2',
    'Tab Waktu (Admin): peta Online dulu, lalu Retail (jam kunjungan LogBook) & PDC; PDC Jumat 10.00 = 2, Online Sabtu 10.00 = 2; per hari');
  ok((await text(rina, '[data-aw-lead]')).includes('Primaderma Center paling ramai Jumat pagi (10.00)')
    && (await text(rina, '[data-aw-lead]')).includes('Retail paling ramai Selasa pagi (10.00), hari teramai Sel & Rab & Kam')
    && await text(rina, '[data-aw-fair]') === '1–31 Mar 2024: Jum, Sab, Min muncul 5 kali, hari lain 4 kali'
    && await text(rina, '[data-aw-day-src="retail"] [data-aw-day-best]') === 'Paling ramai Sel & Rab & Kam (1 LogBook) · rata-rata 0,1 per hari'
    && await text(rina, '[data-aw-day-src="pdc"] [data-aw-day-total]') === '2',
    'Tab Waktu: kalimat ringkas per sumber, Maret 2024 = Jum/Sab/Min 5 kali, hari teramai + rata-rata per hari (3 LogBook / 31 hari)');
  ok(await rina.locator('[data-aw-source="retail"] [data-aw-few]').count() === 1 && await rina.locator('[data-aw-retail-luar]').count() === 7
    && await rina.locator('[data-aw-online-luar]').count() === 0 && await text(rina, '[data-aw-online-total]') === '2 pesanan'
    && (await text(rina, '[data-aw-axis]')).startsWith('Retail dan Primaderma Center memakai sumbu jam yang sama (08–21)'),
    'Tab Waktu: Retail < 50 LogBook bertanda "data sedikit"; peta toko fisik sumbu 08–21 + kolom Luar, Online 00–23 tanpa Luar');
  sql("UPDATE jubelio_orders SET tanggal = '2024-03-08 22:00:00' WHERE salesorder_id = 93002");
  await rina.goto(B + '/analitik/laporan/waktu?' + RANGE);
  const luar = await text(rina, '[data-aw-pdc-luar="5"]');
  sql("UPDATE jubelio_orders SET tanggal = '2024-03-08 10:00:00' WHERE salesorder_id = 93002");
  ok(/^1\D/.test(luar) && /^1\D/.test(await text(rina, '[data-aw-pdc-heat="5-10"]')) && await day(rina, 'pdc-5') === '2'
    && await rina.locator('[data-aw-pdc-heat="5-22"]').count() === 0,
    'Tab Waktu: transaksi PDC 22.00 masuk kolom Luar Jumat, tetap terhitung di hari Jumat');
  await bayu.goto(B + '/analitik/laporan/waktu?' + RANGE);
  ok(await bayu.$$eval('[data-aw-source]', a => a.map(x => x.dataset.awSource).join()) === 'retail'
    && await bayu.locator('[data-aw-retail-heat="4-10"]').count() === 0 && await day(bayu, 'retail-3') === '1'
    && await day(bayu, 'retail-4') === '0',
    'Tab Waktu (TL): hanya Retail kotanya — LogBook toko kota lain (Kamis) tidak ikut');
  const apdc = await login('admin.pdc@primaderma.id');
  await apdc.goto(B + '/analitik/laporan/produk?' + RANGE);
  ok(/\/pdc\/analitik\/laporan\/produk\?/.test(apdc.url()) && await apdc.getAttribute('[data-an-tab="produk"]', 'aria-current') === 'page'
    && await text(apdc, item + ' [data-ap-qty]') === '6' && await apdc.locator('[data-an-tab="waktu"]').count() === 1
    && await apdc.locator('#sidebar a[href*="pdc/analitik/laporan/waktu"]').count() > 0,
    'Admin PDC: tab Produk dialihkan ke alamat PDC (PDC 3 + Online 3 = 6), tab & submenu Waktu ada');

  // ---------------------------------------------------------------- PR 7A: tab Pelanggan
  sql("UPDATE online_buyers SET kabupaten_kode = '32.73', provinsi = 'JAWA BARAT' WHERE buyer_id = 'al9002'");
  const src = async p => p.$$eval('[data-ac-src]', a => a.map(x => x.dataset.acSrc + ' ' + x.querySelector('[data-ac-src-n]').textContent.trim()));
  const more = async p => p.$$eval('[data-ac-more] a', a => a.map(x => new URL(x.href).pathname.replace(/^.*index\.php/, '')).join());
  await rina.goto(B + '/analitik/laporan/pelanggan?' + RANGE);
  ok(await rina.getAttribute('[data-an-tab="pelanggan"]', 'aria-current') === 'page'
    && await text(rina, '[data-ac-lintas]') === '2 dari 4 pembeli belanja di 2 tempat atau lebih.'
    && (await src(rina)).join(' · ') === 'retail 3 · pdc 1 · online 2' && await text(rina, '[data-ac-total]') === '4'
    && /^4 pembeli periode ini, 5 dari 10 pelanggan lama \(periode lalu 0%\)\. \d+ pembeli online sudah lewat/.test(await text(rina, '[data-ac-lead]'))
    && await rina.locator('[data-al-loyal]').count() === 1,
    'Tab Pelanggan (Admin): kalimat ringkasan, 2 dari 4 pembeli di 2 tempat (C1 Retail & PDC, C2 Retail & Online tertaut), per kanal 3 · 1 · 2, pelanggan lama');
  ok(await rina.locator(`[data-online-an-gone-row="${GONE}"]`).count() === 1 && await rina.locator('[data-online-an-area-buyers]').count() > 0
    && await more(rina) === '/analitik/pelanggan,/pdc/analitik/pelanggan,/pdc/online',
    'Tab Pelanggan (Admin): mulai menghilang dengan nama, area dengan tautan jumlah pembeli, rincian Pelanggan Retail · PDC · daftar Online');
  await sinta.goto(B + '/analitik/laporan/pelanggan?' + RANGE);
  ok(await sinta.locator('[data-ac-overlap]').count() === 0 && await sinta.locator('[data-online-an-gone]').count() === 0
    && await sinta.locator('[data-online-an-area]').count() === 0 && await more(sinta) === '/analitik/pelanggan',
    'Tab Pelanggan (MR, migrasi 122): Retail saja — tanpa lintas tempat, pembeli online menghilang & area; rincian Retail');
  mrOnline(true);
  await sinta.goto(B + '/analitik/laporan/pelanggan?' + RANGE);
  ok(await sinta.locator('[data-online-an-gone-row]').count() === 0 && await sinta.locator('[data-online-an-gone-all]').count() === 0
    && await sinta.locator('[data-online-an-gone-private]').count() === 1 && await sinta.locator('[data-online-an-area]').count() === 1
    && await sinta.locator('[data-online-an-area-buyers]').count() === 0,
    'Tab Pelanggan (analitik.online tanpa pdc.online, izin sementara): menghilang & area tanpa nama maupun tautan daftar pembeli');
  mrOnline(false);
  await bayu.goto(B + '/analitik/laporan/pelanggan?' + RANGE);
  ok(await bayu.locator('[data-ac-overlap]').count() === 0 && /^5 dari 10 pembeli/.test(await text(bayu, '[data-al-loyal-headline]'))
    && await bayu.locator('[data-online-an-gone]').count() === 0,
    'Tab Pelanggan (TL): Retail kotanya saja — tanpa kartu lintas tempat & kartu Online, pelanggan lama 5 dari 10');
  await apdc.goto(B + '/analitik/laporan/pelanggan?' + RANGE);
  ok(/\/pdc\/analitik\/laporan\/pelanggan\?/.test(apdc.url()) && await apdc.getAttribute('[data-an-tab="pelanggan"]', 'aria-current') === 'page'
    && await text(apdc, '[data-ac-lintas]') === '0 dari 3 pembeli belanja di 2 tempat atau lebih.' && await text(apdc, '[data-ac-total]') === '3'
    && await apdc.locator('[data-al-loyal]').count() === 0 && await apdc.locator(`[data-online-an-gone-row="${GONE}"]`).count() === 1
    && await apdc.locator('#sidebar a[href*="pdc/analitik/laporan/pelanggan"]').count() > 0,
    'Admin PDC: tab Pelanggan di alamat PDC, 0 dari 3 pembeli di 2 tempat, tanpa pelanggan lama (analitik.dampak), menghilang bernama, submenu');

  // ---------------------------------------------------------------- PR 8A: satu daftar tab + Toko & tim
  const tabs = async p => p.$$eval('[data-an-tab]', a => a.map(x => x.getAttribute('data-an-tab')).join());
  await apdc.goto(B + '/analitik/laporan/tim?' + RANGE);
  ok(/\/pdc\/analitik\/laporan\/tim\?/.test(apdc.url()) && await apdc.getAttribute('[data-an-tab="tim"]', 'aria-current') === 'page'
    && await apdc.locator('[data-an-team="pdc"] [data-pdc-perf]').count() === 1 && await apdc.locator('[data-an-team="retail"]').count() === 0
    && await apdc.locator('[data-an-area]').count() === 0 && (await tabs(apdc)).startsWith('laporan,produk,waktu,pelanggan,tim,'),
    'Admin PDC: tab Toko & tim di alamat PDC, kinerja per penjual saja (tanpa saringan wilayah); tab diawali lima tab bersama Retail');
  await rina.goto(B + '/pdc/analitik/laporan/tim?' + RANGE);
  ok(await rina.locator('[data-an-team="retail"] [data-an-store]').count() > 0 && await rina.locator('[data-an-team="pdc"] [data-pdc-perf]').count() === 1
    && await tabs(rina) === 'laporan,produk,waktu,pelanggan,tim,follow-up,kulit,transaksi,siklus',
    'Admin di unit PDC: toko Retail + produktivitas BA + kinerja penjual; sembilan tab PDC');
  await bayu.goto(B + '/analitik/laporan/tim?' + RANGE);
  ok(await bayu.locator('[data-an-team="retail"] [data-an-heatmap]').count() === 1 && await bayu.locator('[data-an-team="pdc"]').count() === 0,
    'TL: Toko & tim Retail kotanya (toko + produktivitas BA), tanpa penjual PDC');

  // ---------------------------------------------------------------- PR 8B: Follow up & kampanye + Profil kulit
  await apdc.goto(B + '/analitik/laporan/follow-up?' + RANGE);
  ok(/\/pdc\/analitik\/laporan\/follow-up\?/.test(apdc.url()) && await apdc.getAttribute('[data-an-tab="follow-up"]', 'aria-current') === 'page'
    && await apdc.locator('[data-an-team="pdc"] [data-pdc-kp-list]').count() === 1 && await apdc.locator('[data-an-team="retail"], [data-an-area]').count() === 0,
    'Admin PDC: tab Follow up & kampanye di alamat PDC, kampanye saja (tanpa saringan wilayah)');
  await bayu.goto(B + '/analitik/laporan/follow-up?' + RANGE);
  ok(await bayu.locator('[data-an-team="retail"] [data-an-fu-group="sumber"]').count() === 1 && await bayu.locator('[data-an-team="pdc"]').count() === 0
    && await tabs(bayu) === 'laporan,produk,waktu,pelanggan,tim,follow-up,sample,stok' && (await bayu.request.get(B + '/analitik/laporan/kulit')).status() === 403,
    'TL: follow up WA Retail saja; tanpa tab Profil kulit (pdc.sales), alamatnya ditolak');
  await rina.goto(B + '/analitik/laporan/kulit?' + RANGE);
  ok(await rina.getAttribute('[data-an-tab="kulit"]', 'aria-current') === 'page' && await rina.locator('[data-pdc-sk-products]').count() === 1
    && /\/analitik\/laporan\/produk\?periode=pilih/.test(await rina.getAttribute('[data-an-tab="produk"]', 'href')),
    'Admin di unit Retail: tab Profil kulit (data Primaderma Center), periode ikut pindah tab');

  // ---------------------------------------------------------------- BA: ditolak
  const ayu = await login('ayu.ba@primaderma.id');
  ok((await ayu.request.get(B + '/analitik/laporan')).status() === 403 && (await ayu.request.get(B + '/pdc/analitik/laporan')).status() === 403,
    'BA: Laporan Analitik ditolak (403)');

  // ---------------------------------------------------------------- aksesibilitas & HP
  const phone = await login('rina.admin@primaderma.id', { width: 390, height: 844 });
  for (const url of ['/analitik/laporan?' + RANGE, '/analitik/laporan?' + RANGE + '&kanal=offline', '/pdc/analitik/laporan?' + RANGE,
    '/analitik/laporan/produk?' + RANGE, '/analitik/laporan/waktu?' + RANGE, '/analitik/laporan/pelanggan?' + RANGE,
    '/analitik/laporan/tim?' + RANGE, '/pdc/analitik/laporan/tim?' + RANGE, '/analitik/laporan/follow-up?' + RANGE,
    '/pdc/analitik/laporan/kulit?' + RANGE]) {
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

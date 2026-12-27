// Laporan Pembeli Online (/pdc/online/laporan, seri v2 PR 4 — dulu tab Online Analitik PDC; alamat lama dialihkan). Data fiktif masuk
// lewat sinkron Jubelio tiruan (PF_JUBELIO_BASE di run.sh). Izin pdc.online. Ringkasan per kanal (pembeli kembali vs baru), mulai
// menghilang, peta jam (+ banding kasir POS), peta area provinsi → kota → kecamatan (domisili pembeli, tautan ke /pdc/online), tren
// 12 bulan, 5 produk terlaris, glosarium; PR 5: rekomendasi, Unduh PDF (cetak browser), penanda + grafik sebelum / sesudah (migrasi 115;
// PR E: 7 / 10 / 14 hari, kalimat judul, hanya hari dengan harga yang sama dibandingkan); PR F: pelanggan lama per 10 pembeli.
const fs = require('fs');
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

const DIR = env.STORAGE + 'jubelio/';
const put = (name, data) => fs.writeFileSync(DIR + name + '.json', JSON.stringify(data));
// tanggal WIB (bukan UTC): antara 00.00–07.00 WIB tanggal UTC masih kemarin, pesanan fiktif jadi bergeser sehari dari env.today()
const wib = days => new Date(Date.now() + 7 * 3600e3 - days * 86400000);
const ago = (days, hour) => { const d = wib(days); d.setUTCHours(hour - 7, 0, 0, 0); return d.toISOString(); };
const SHOPEE = 'SHOPEE - Primaderma Official Store', TOPED = 'Shop | Tokopedia - Primaderma', TTS = 'TOKOPEDIA - Primaderma (TTS)';
const DAYS = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
const dow = days => wib(days).getUTCDay();   // 0 = Minggu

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
  const running = (id, days, status) => ({ salesorder_id: id, salesorder_no: 'SO-' + id, store_name: SHOPEE, channel_name: 'SHOPEE',
    transaction_date: ago(days, 11), internal_status: status, channel_status: status === 'PROCESSING' ? 'Ready To Ship' : 'Cancelled' });
  put('sales_orders', { data: [running(9701, 3, 'PROCESSING'), running(9702, 3, 'CANCELED')], totalCount: 2 });   // migrasi 116
  put('sales_orders_9701', { salesorder_id: 9701, salesorder_no: 'SO-9701', transaction_date: ago(3, 11), items: [item('K-1', 50000)] });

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

  // ---------------------------------------------------------------- akses, tab & alamat lama
  const P = '/pdc/online/laporan?periode=12-bulan';
  const ba = await login('ba.pdc@primaderma.id');
  ok(await status(ba, P) === 403, 'BA PDC: 403');
  const spv = await login('spv.pdc@primaderma.id');
  await spv.goto(B + '/pdc/analitik');
  ok(await spv.locator('[data-pdc-an-tab]').count() === 7 && await spv.locator('[data-pdc-an-tab="online"]').count() === 0
    && await spv.locator('nav a[href*="/pdc/analitik/online"]').count() === 0, 'Analitik PDC: tab & submenu Online sudah tidak ada');
  await spv.goto(B + '/pdc/online');
  await go(spv, '[data-online-tab="laporan"]');
  ok(/\/pdc\/online\/laporan$/.test(spv.url()) && await spv.getAttribute('[data-online-tab="laporan"]', 'aria-current') === 'page'
    && await spv.locator('[data-online-tab]').first().getAttribute('data-online-tab') === 'laporan',
    'Supervisor PDC: tab Laporan (pertama) dari Pembeli Online, aktif');
  await spv.goto(B + '/pdc/analitik/online?periode=12-bulan&kanal=shopee');
  ok(/\/pdc\/online\/laporan\?periode=12-bulan&kanal=shopee$/.test(spv.url()), 'Alamat lama tab Online → dialihkan ke Laporan, saringan ikut');

  // ---------------------------------------------------------------- ringkasan, kembali vs baru & kanal
  await rina.goto(B + P);
  const kpi = async (p, k) => text(p, `[data-online-an-kpi="${k}"] p:nth-child(2)`);
  ok(await kpi(rina, 'pesanan') === '6' && await kpi(rina, 'pembeli') === '4' && /755/.test(await kpi(rina, 'omzet'))
    && await kpi(rina, 'kembali') === '0%' && /0 kembali · 4 baru/.test(await text(rina, '[data-online-an-kpi="kembali"]')),
    'Ringkasan 12 bulan: 6 pesanan, 4 pembeli (semua baru, kembali 0%), omzet Rp 755 rb');
  ok(/126/.test(await kpi(rina, 'rata')) && /omzet ÷ pesanan/.test(await text(rina, '[data-online-an-kpi="rata"]')), 'Rata-rata per pesanan: Rp 755 rb ÷ 6');
  ok(await rina.locator('[data-online-an-thin]').count() === 1 && /Data online baru mulai \d+ \w+ \d{4}$/.test(await text(rina, '[data-online-an-kpi="kembali"]'))
    && await rina.locator('[data-online-an-trend-start]').count() === 1,
    'Data baru mulai 100 hari lalu (< 90 hari sebelum periode): lencana cek di Pembeli kembali + catatan di Tren');
  const JUMP = ['ringkasan', 'advice-title', 'heat-title', 'gone-title', 'loyal-title', 'area-title', 'items-title'];
  const hrefs = () => rina.$$eval('[data-online-an-jump] a', a => a.map(x => x.getAttribute('href').replace('#online-an-', '')));
  ok(JSON.stringify(await hrefs()) === JSON.stringify(JUMP) && await rina.locator('[data-online-an-gap]').count() === 0
    && (await Promise.all(JUMP.map(id => rina.locator('#online-an-' + id).count()))).every(n => n === 1),
    'Lompat ke: 7 bagian (tanpa Dampak penanda bila belum ada penanda), semua tujuan ada; tanpa banner hari sepi');
  const loyal = async () => JSON.stringify([await text(rina, '[data-online-loyal-headline]'), await text(rina, '[data-online-loyal-change]'),
    await rina.locator('[data-online-loyal-row="ini"] svg.fill-current').count()]);
  ok(await loyal() === JSON.stringify(['5 dari 10 pembeli periode ini adalah pelanggan lama', 'Periode lalu belum ada pembeli.', 5])
    && /^Pelanggan lama 2 · 50% 2 pesanan atau lebih · lalu 0$/.test(await text(rina, '[data-online-loyal-stat="lama"]'))
    && /^Pembeli baru 2 · 50% baru 1 pesanan/.test(await text(rina, '[data-online-loyal-stat="baru"]'))
    && /belum ada pembeli/.test(await text(rina, '[data-online-loyal-row="lalu"]'))
    && /^Beda dengan kartu Pembeli kembali 0% di atas: .+ di dalam periode ini .+ pelanggan lama sebelum itu terhitung baru\.$/
      .test(await text(rina, '[data-online-loyal-note]')),
    'Pelanggan lama 12 bulan: Ani & Cica (2 pesanan di periode) = 5 dari 10; periode lalu kosong; catatan beda dengan Pembeli kembali + awal data');
  await rina.goto(B + `/pdc/online/laporan?periode=pilih&dari=${env.today(-31)}&sampai=${env.today()}`);
  ok(await kpi(rina, 'pembeli') === '3' && await kpi(rina, 'kembali') === '33,3%' && /1 kembali · 2 baru/.test(await text(rina, '[data-online-an-kpi="kembali"]')),
    '31 hari: 3 pembeli, 1 kembali (Ani — pesanan pertamanya 40 hari lalu) · 2 baru → 33,3%');
  ok(await rina.getAttribute('[data-online-an-kpi="pesanan"] [data-trend]', 'data-trend') === '200'
    && /bg-brand-mint-50/.test(await rina.getAttribute('[data-online-an-kpi="pesanan"] [data-trend]', 'class'))
    && /200% lalu 1$/.test(await text(rina, '[data-online-an-kpi="pesanan"]')) && await text(rina, '[data-online-an-kpi="kembali"] p:nth-child(3)') === 'lalu 0%',
    'Chip KPI: pesanan ▲200% berlatar hijau + "lalu 1"; Pembeli kembali "lalu 0%"');
  ok(await loyal() === JSON.stringify(['3 dari 10 pembeli periode ini adalah pelanggan lama', 'Naik dari 0% di periode lalu.', 3])
    && await rina.locator('[data-online-loyal-row="lalu"] svg.fill-current').count() === 0
    && /^Periode lalu 0%$/.test(await text(rina, '[data-online-loyal-row="lalu"]')),
    '31 hari: Ani (belanja pertama 40 hari lalu) pelanggan lama, 1 dari 3 → 3 dari 10; periode lalu Ani baru 1 pesanan → 0%');
  const D70 = env.today(-70), BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober',
    'November', 'Desember'][Number(D70.slice(5, 7)) - 1];
  await rina.goto(B + `/pdc/online/laporan?periode=pilih&dari=${D70.slice(0, 8)}01&sampai=${D70}`);
  ok(await text(rina, '[data-online-loyal-headline]') === `10 dari 10 pembeli ${BULAN} adalah pelanggan lama`
    && await text(rina, '[data-online-loyal-row="ini"] dt') === BULAN && new RegExp(`di dalam ${BULAN} ikut`).test(await text(rina, '[data-online-loyal-note]')),
    'Periode satu bulan kalender: kartu belanja lagi menyebut nama bulannya (Cica, pesanan ke-2 70 hari lalu)');
  await rina.goto(B + `/pdc/online/laporan?periode=pilih&dari=${env.today(-300)}&sampai=${env.today(-200)}`);
  ok(/Belum ada pembeli/.test(await text(rina, '[data-online-loyal]')) && await rina.locator('[data-online-loyal-headline]').count() === 0,
    'Periode tanpa pesanan: kartu pelanggan lama menampilkan Belum ada pembeli');
  await rina.goto(B + P);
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
  const busy = new Set([2, 5, 10, 40, 70, 100].map(d => wib(d).toISOString().slice(0, 7))).size;
  ok(await rina.locator('[data-online-an-trend-row]').count() === busy && await col(2) === 6 && await col(3) === 4
    && await rina.locator('[data-online-an-trend-bar]').count() === busy,
    'Tren per bulan: batang & tabel hanya bulan berpesanan, jumlah pesanan 6, pembeli baru 4');
  const CUR = wib(0).toISOString().slice(0, 7), D100 = wib(100).toISOString().slice(0, 10), late = CUR === wib(2).toISOString().slice(0, 7);
  const monthNote = async ym => text(rina, `[data-online-an-trend-row="${ym}"] [data-online-an-trend-note]`);
  ok((D100.slice(8) === '01' ? await monthNote(D100.slice(0, 7)) === 'bulan penuh' : /^mulai \d+ \w+$/.test(await monthNote(D100.slice(0, 7))))
    && (!late || await monthNote(CUR) === 'belum lengkap')
    && await rina.locator('[data-online-an-trend-warn]').count() === (late || D100.slice(8) !== '01' ? 1 : 0)
    && (!late || / belum lengkap\. Jangan bandingkan total bulanannya apa adanya\.$/.test(await text(rina, '[data-online-an-trend-warn]'))),
    'Tren: catatan bulan (mulai … / belum lengkap / bulan penuh) + peringatan jangan bandingkan total bulanan');
  const items = await rina.$$eval('[data-online-an-item]', r => r.map(x => x.getAttribute('data-online-an-item')));
  ok(JSON.stringify(items) === JSON.stringify(['K-3', 'K-1', 'K-2', 'K-4']), 'Produk terlaris urut nilai');
  ok(await text(rina, '[data-online-an-item="K-1"] [data-online-an-item-qty]') === '2 online'
    && await rina.getAttribute('[data-online-an-item="K-1"] [data-online-an-item-qty]', 'title') === 'Shopee 1 · Tokopedia 1'
    && await text(rina, '[data-online-an-item="K-1"] [data-online-an-item-pos]') === '1 toko'
    && await text(rina, '[data-online-an-item="K-1"] [data-online-an-item-share]') === '67% online',
    'Produk K-1: 2 online (Shopee 1 · Tokopedia 1) · 1 toko fisik · porsi online 67%');

  ok(await rina.locator('[data-online-an-glossary] dt').count() >= 8 && await rina.locator('[data-online-an-glossary] dd').first().isVisible(),
    'Arti istilah: kartu selalu terbuka');

  // ---------------------------------------------------------------- rekomendasi & unduh PDF (cetak browser)
  const tips = async p => p.$$eval('[data-online-an-tip]', r => r.map(x => x.getAttribute('data-online-an-tip')));
  ok(JSON.stringify(await tips(rina)) === JSON.stringify(['jam', 'baru'])
    && (await text(rina, '[data-online-an-tip="jam"]')).startsWith(`Paling ramai ${DAYS[dow(2)]} 20.00–20.59`)
    && /\/pdc\/online\/pola$/.test(await rina.getAttribute('[data-online-an-tip="baru"] a', 'href')),
    'Yang perlu dilakukan: jam teramai & pembeli baru > kembali (tautan Pola produk); tanpa saran menghilang / omzet');
  ok(/#online-an-heat-title$/.test(await rina.getAttribute('[data-online-an-tip="jam"] a', 'href'))
    && /^4 Pembeli baru lebih banyak/.test(await text(rina, '[data-online-an-tip="baru"]')), 'Tiap saran: angka di lencana + tombol (Lihat peta jam)');
  ok(await rina.locator('[data-online-an-pdf][data-print]').isVisible() && await rina.locator('[data-online-an-print-period]').isHidden(),
    'Tombol Unduh PDF tampil; baris periode cetak tersembunyi di layar');
  await rina.emulateMedia({ media: 'print' });
  ok(await rina.locator('[data-online-an-print-period]').isVisible() && await rina.locator('[data-online-an-pdf]').isHidden()
    && await rina.locator('[data-online-an-kanal]').isHidden() && await rina.locator('[data-online-an-area-sort]').first().isHidden() && /^Periode .+ dibanding .+ dicetak/.test(await text(rina, '[data-online-an-print-period]')),
    'Mode cetak: periode & pembanding tertulis, tombol dan saringan disembunyikan');
  await rina.emulateMedia({ media: 'screen' });

  // ---------------------------------------------------------------- penanda & grafik sebelum / sesudah
  const RINA = sql("SELECT id FROM users WHERE email = 'rina.admin@primaderma.id'");
  ok(await rina.locator('[data-online-marks-empty]').count() === 1, 'Penanda: kosong');
  await rina.click('[data-online-mark-add] summary');
  await rina.selectOption('#mark-jenis', 'harga');
  await rina.fill('#mark-judul', 'ab');
  await rina.fill('#mark-mulai', env.today(-5));
  await rina.selectOption('#mark-barang', 'K-1');
  await rina.click('[data-online-mark-save]');
  await rina.waitForSelector('[data-field-error]');
  ok(await rina.locator('#mark-judul').getAttribute('aria-invalid') === 'true' && sql('SELECT COUNT(*) FROM online_markers') === '0',
    'Judul terlalu pendek: galat di kolom Judul, tidak tersimpan');
  await rina.fill('#mark-judul', 'Harga K-1 naik');
  await Promise.all([rina.waitForNavigation(), rina.click('[data-online-mark-save]')]);
  const MARK = sql('SELECT id FROM online_markers');
  ok(sql('SELECT CONCAT_WS("|", jenis, judul, mulai, IFNULL(sampai, "-"), kode_barang, dibuat_oleh) FROM online_markers')
    === `harga|Harga K-1 naik|${env.today(-5)}|-|K-1|${RINA}`
    && (await text(rina, `[data-online-mark="${MARK}"]`)).endsWith(`Produk Uji K-1 · Online · ${sql(`SELECT nama_lengkap FROM users WHERE id = ${RINA}`)}`),
    'Penanda kenaikan harga tersimpan (pembuat dicatat, berlaku Online) & tampil di daftar dengan nama barang & kanal');
  let r = await env.api(rina, 'analitik/laporan/penanda', { berlaku: 'online', jenis: 'diskon', judul: 'Promo uji', mulai: env.today(-3), sampai: env.today(-4), kode_barang: 'TIDAK-ADA' });
  ok(!r.ok && JSON.stringify(Object.keys(r.errors)) === JSON.stringify(['jenis', 'sampai', 'kode_barang']) && sql('SELECT COUNT(*) FROM online_markers') === '1',
    'API: jenis asing, selesai sebelum mulai & barang asing ditolak');

  // pesanan fiktif online Selesai: 10, 5 & 2 hari lalu + 1 masih berjalan 3 hari lalu (migrasi 116). Penanda 5 hari lalu: sebelum
  // memuat pesanan 10 hari lalu; sesudah 5–1 hari lalu (hari ini belum dihitung)
  ok(sql('SELECT GROUP_CONCAT(salesorder_id) FROM online_orders_berjalan') === '9701', 'Sinkron menyimpan pesanan berjalan (yang batal tidak)');
  ok(await rina.locator(`[data-online-compare="${MARK}"]`).isVisible(), 'Penanda terbaru yang sudah mulai langsung tampil di grafik tanpa dipilih');
  await go(rina, `[data-online-mark="${MARK}"] a`);
  const note = async () => text(rina, '[data-online-compare-note]');
  const skips = async v => rina.locator(`[data-online-compare-day][data-skip="${v}"]`).count();
  ok(new RegExp(`penanda=${MARK}`).test(rina.url()) && await rina.locator('[data-online-compare-day]').count() === 20 && await skips('belum') === 1
    && /^Dihitung 10 hari sebelum & 5 hari sesudah · hari ini belum dihitung · 4 hari belum lewat\./.test(await note())
    && await rina.locator('#online-compare-days').inputValue() === '10' && /Hari ini \(belum selesai\)/.test(await text(rina, '[data-online-compare-legend]')),
    'Pilih penanda: bawaan 10 hari → 20 batang harian; hari ini & hari yang belum lewat tidak dihitung');
  const checks = () => rina.$$eval('[data-online-compare-check]', l => l.map(x => x.getAttribute('data-online-compare-check') + ':' + x.innerText.replace(/\s+/g, ' ').trim()));
  ok(await rina.getAttribute('[data-online-compare-verdict]', 'data-online-compare-verdict') === 'belum'
    && await text(rina, '[data-online-compare-headline]') === 'Tunggu data lengkap' && /^Hari sesudah penanda belum cukup/.test(await text(rina, '[data-online-compare-story]'))
    && JSON.stringify(await checks()) === JSON.stringify(['tidak:Belum: Hari sesudah yang lengkap: 5 dari minimal 7',
      'ya:Terpenuhi: Hari sebelum yang lengkap: 10 dari minimal 7', 'ya:Terpenuhi: Data harian lengkap',
      'ya:Terpenuhi: Tidak ada promo atau kampanye lain di hari yang dibandingkan'])
    && await rina.locator('[data-online-compare-side="ubah"]').count() === 0,
    'Panel kesimpulan: baru 5 hari sesudah → Belum bisa disimpulkan, "Tunggu data lengkap" + daftar syarat; tanpa kartu Perubahan');
  ok(/^Sebelum · .+ 0,1 pesanan\/hari · Rp 3 rb\/hari · 0 pcs · 10 hari lengkap$/.test(await text(rina, '[data-online-compare-side="sebelum"]'))
    && /^Sesudah · .+ 0,6 pesanan\/hari · Rp 45 rb\/hari · 0,6 pcs · 5 hari lengkap$/.test(await text(rina, '[data-online-compare-side="sesudah"]'))
    && await text(rina, `[data-online-compare-day="${env.today(-5)}"] [data-online-compare-value]`) === '1'
    && await rina.locator('[data-online-compare-day][data-skip="nanti"] [data-online-compare-value]').count() === 0,
    'Kartu Sebelum / Sesudah (pesanan berjalan ikut, pcs K-1); angka di atas batang, hari belum lewat tanpa angka');
  const tip = async d => { await rina.focus(`[data-online-compare-day="${d}"]`); return rina.locator(`[data-online-compare-day="${d}"] > div[aria-hidden]`).innerText(); };
  ok(/· 1 pesanan · Rp 75 rb$/.test(await tip(env.today(-5))) && /· 1 pesanan · Rp 50 rb$/.test(await tip(env.today(-3)))
    && /· hari ini, belum selesai$/.test(await tip(env.today()))
    && await rina.locator('[data-online-compare-flag]').count() === 1 && await rina.locator('[data-online-compare-form] input[name=abaikan]').count() === 0,
    'Fokus / sentuh batang: pesanan & omzet hari itu (pesanan berjalan ikut), hari ini diberi alasan; 1 label penanda; tanpa promo → tanpa Abaikan');
  await Promise.all([rina.waitForNavigation(), rina.selectOption('#online-compare-days', '14')]);
  ok(/hari=14/.test(rina.url()) && await rina.locator('[data-online-compare-day]').count() === 28
    && /^Dihitung 14 hari sebelum & 5 hari sesudah · hari ini belum dihitung · 8 hari belum lewat\./.test(await note()), 'Bandingkan 14 hari: 28 batang');

  r = await env.api(rina, 'analitik/laporan/penanda', { berlaku: 'online', jenis: 'promo', judul: 'Promo 2 hari', mulai: env.today(-10), sampai: env.today(-9), kode_barang: '' });
  ok(r.ok && sql('SELECT COUNT(*) FROM online_markers WHERE sampai IS NOT NULL AND kode_barang IS NULL') === '1', 'Penanda promo 2 hari (semua barang) tersimpan');
  await rina.reload();
  ok(await skips('promo') === 0 && await rina.locator('[data-online-mark]').count() === 2 && /hari=14/.test(rina.url())
    && await rina.locator('[data-online-compare-mark]').count() === 2
    && /^tidak:Belum: Tumpang tindih dengan Promo 2 hari \(.+\)$/.test((await checks())[3]),
    'Tanpa centang: hari promo lain tetap dihitung → syarat tumpang tindih gagal; 2 penanda di daftar & di pemilih penanda');
  ok(new RegExp(`^Abaikan ${env.today(-10).slice(8).replace(/^0/, '')} \\S+ \\(Promo 2 hari\\)$`).test(await text(rina, '[data-online-compare-form] label:has(input[name=abaikan])')),
    'Pilihan Abaikan menyebut tanggal & nama promonya');
  await go(rina, '[data-online-compare] input[name=abaikan]');
  ok(/abaikan=1/.test(rina.url()) && /hari=14/.test(rina.url()) && new RegExp(`penanda=${MARK}`).test(rina.url()) && await skips('promo') === 2
    && /^Dihitung 12 hari sebelum & 5 hari sesudah · 2 hari promo diabaikan · hari ini belum dihitung · 8 hari belum lewat\./.test(await note())
    && (await checks())[3] === 'ya:Terpenuhi: Tidak ada promo atau kampanye lain di hari yang dibandingkan',
    'Abaikan hari promo: 2 hari promo tidak dihitung → tidak lagi tumpang tindih');
  r = await env.api(rina, 'analitik/laporan/penanda', { berlaku: 'online', jenis: 'harga', judul: 'Diskon uji', mulai: env.today(-2), kode_barang: '' });
  const CUT = sql("SELECT id FROM online_markers WHERE judul = 'Diskon uji'");
  await rina.goto(B + P + `&penanda=${MARK}`);
  ok(r.ok && await skips('harga') === 2 && await rina.locator('[data-online-compare-flag]').count() === 3
    && /^Dihitung 10 hari sebelum & 3 hari sesudah · 2 hari tidak dibandingkan karena ada perubahan harga lain · hari ini belum dihitung · 4 hari belum lewat\./.test(await note()),
    'Perubahan harga berikutnya (2 hari lalu): hari sesudahnya tidak dibandingkan, 3 garis penanda (promo, penanda, harga berikutnya)');
  sql(`UPDATE online_markers SET sampai = CURDATE() - INTERVAL 3 DAY WHERE id = ${MARK}`);
  await go(rina, `a[data-online-compare-mark="${CUT}"]`);
  ok(new RegExp(`penanda=${CUT}`).test(rina.url()) && await skips('harga') === 7 && await rina.locator(`a[data-online-compare-mark="${CUT}"][aria-current]`).count() === 1
    && await rina.locator('[data-online-compare-band]').count() === 1 && /Perubahan harga berlaku/.test(await text(rina, '[data-online-compare-legend]')),
    'Pindah penanda dari pemilih: 7 hari sebelum perubahan harga sebelumnya tidak dibandingkan; masa berlaku harga (punya tanggal selesai) diarsir');
  r = await env.api(rina, 'analitik/laporan/hapus_penanda', { id: CUT });
  await rina.goto(B + `/pdc/online/laporan?periode=pilih&dari=${env.today(-400)}&sampai=${env.today(-380)}`);
  ok(await rina.locator('[data-online-marks-empty]').count() === 1, 'Periode lain: penanda di luar periode tidak tampil');

  await rina.goto(B + P);
  const PROMO = sql("SELECT id FROM online_markers WHERE jenis = 'promo'");
  ok(await text(rina, '[data-online-marks-count]') === '2 di periode ini' && await rina.locator('[data-online-mark-drop]').first().isHidden()
    && JSON.stringify(await hrefs()) === JSON.stringify(JUMP.slice(0, 2).concat('compare', JUMP.slice(2))),
    'Penanda: 2 di periode ini, Hapus tersimpan di menu ⋮; Lompat ke memuat Dampak penanda');
  await rina.click(`[data-online-mark="${PROMO}"] [data-online-mark-menu] summary`);
  await rina.click(`[data-online-mark="${PROMO}"] [data-online-mark-drop]`);
  await Promise.all([rina.waitForNavigation(), rina.click('[data-confirm-accept]')]);
  ok(sql('SELECT COUNT(*) FROM online_markers') === '1' && await rina.locator('[data-online-mark]').count() === 1, 'Hapus penanda lewat konfirmasi');
  r = await env.api(ba, 'analitik/laporan/penanda', { jenis: 'lain', judul: 'Coba BA', mulai: env.today() });
  ok(!r.ok && sql('SELECT COUNT(*) FROM online_markers') === '1', 'BA PDC: tidak bisa menambah penanda');
  await spv.goto(B + P);
  r = await env.api(spv, 'analitik/laporan/penanda', { berlaku: 'online', jenis: 'lain', judul: 'Coba SPV', mulai: env.today(), kode_barang: '' });
  ok(!r.ok && await spv.locator('[data-online-mark]').count() === 1 && await spv.locator('[data-online-mark-add]').count() === 0
    && await spv.locator('[data-online-compare]').count() === 1 && sql('SELECT COUNT(*) FROM online_markers') === '1',
    'Supervisor PDC: melihat penanda & dampaknya, tidak bisa menambah (analitik.penanda, migrasi 118)');

  // ---------------------------------------------------------------- mulai menghilang (pembeli fiktif lewat SQL, pesanan > 12 bulan lalu)
  ok(await text(rina, '[data-online-an-gone-count]') === '0' && await rina.locator('[data-online-an-gone-all]').count() === 0,
    'Belum ada pembeli dengan ≥ 3 hari belanja → 0 mulai menghilang');
  const gone = (bid, user, days, total) => {
    const at = d => `CURDATE() - INTERVAL ${d} DAY + INTERVAL 10 HOUR`;
    sql(`INSERT INTO online_buyers (platform, buyer_id, username, pesanan_pertama, pesanan_terakhir, jumlah_pesanan, total_belanja, dibuat_pada)
      VALUES ('shopee', '${bid}', '${user}', ${at(days[0])}, ${at(days[2])}, 3, ${total}, NOW())`);
    const id = sql(`SELECT id FROM online_buyers WHERE buyer_id = '${bid}'`);
    days.forEach((d, i) => sql(`INSERT INTO online_orders (salesorder_id, salesorder_no, platform, online_buyer_id, tanggal, nilai_barang, disinkron_pada)
      VALUES (${bid * 10 + i}, 'SO-${bid}-${i}', 'shopee', ${id}, ${at(d)}, ${total / 3}, NOW())`));
    return id;
  };
  const GINA = gone(9101, 'gina.uji', [500, 480, 460], 90000);    // biasanya tiap 20 hari, 460 hari lalu
  const HANA = gone(9102, 'hana.uji', [600, 550, 500], 300000);   // biasanya tiap 50 hari, belanja lebih besar
  await rina.goto(B + P);
  const goneRows = await rina.$$eval('[data-online-an-gone-row]', r => r.map(x => x.getAttribute('data-online-an-gone-row')));
  ok(await text(rina, '[data-online-an-gone-count]') === '2' && JSON.stringify(goneRows) === JSON.stringify([HANA, GINA])
    && /3× belanja tiap 20 hr · sudah 460 hr/.test(await text(rina, `[data-online-an-gone-row="${GINA}"]`)) && await rina.locator('[data-online-an-gone-thin]').count() === 2
    && await kpi(rina, 'pesanan') === '6',
    'Mulai menghilang: 2 pembeli, belanja terbesar dulu (Hana), jarak biasanya, sudah 460 hr, data tipis (3 hari belanja); ringkasan tetap');
  await go(rina, '[data-online-an-gone-all]');
  ok(/pembeli=menghilang/.test(rina.url()) && /urut=belanja/.test(rina.url()) && await rina.locator('[data-online-row]').count() === 2,
    'Lihat semua → daftar segmen Mulai menghilang, urut belanja terbesar');
  await rina.goto(B + P);
  ok((await tips(rina))[0] === 'menghilang' && /^2 Pembeli mulai menghilang .+ Lihat 2$/.test(await text(rina, '[data-online-an-tip="menghilang"]'))
    && /pembeli=menghilang&urut=belanja/.test(await rina.getAttribute('[data-online-an-tip="menghilang"] a', 'href')),
    'Yang perlu dilakukan: mulai menghilang di urutan pertama, tombol Lihat 2 ke segmen urut belanja');
  ok(await rina.locator('[data-online-an-thin]').count() === 0 && await rina.locator('[data-online-an-trend-start]').count() === 0,
    'Data sejak 600 hari lalu: lencana cek & catatan awal data hilang');
  await rina.goto(B + P + '&kanal=tokopedia');
  ok(await text(rina, '[data-online-an-gone-count]') === '0', 'Kanal Tokopedia: pembeli Shopee yang menghilang tidak dihitung');

  // ---------------------------------------------------------------- wilayah lama dicocokkan ulang saat sinkron (revisi UI PR D)
  sql("UPDATE online_buyers SET provinsi = 'DKI JAKARTA', kota = 'JAKARTA', kecamatan = 'CILANDAK-JKT' WHERE username = 'gina.uji'");
  sql(`UPDATE online_orders SET provinsi = 'DKI JAKARTA', kota = 'JAKARTA', kecamatan = 'CILANDAK-JKT' WHERE online_buyer_id = ${GINA}`);
  env.cron('jubelio');
  const JS = sql("SELECT kode FROM wil_kabupaten WHERE nama LIKE '%Jakarta Selatan'");
  const CIL = sql(`SELECT kode FROM wil_kecamatan WHERE kabupaten_kode = '${JS}' AND nama = 'Cilandak'`);
  ok(JS !== '' && CIL !== '' && sql(`SELECT CONCAT(kabupaten_kode, '|', kecamatan_kode) FROM online_buyers WHERE id = ${GINA}`) === `${JS}|${CIL}`
    && sql(`SELECT COUNT(*) FROM online_orders WHERE online_buyer_id = ${GINA} AND kecamatan_kode = '${CIL}'`) === '3'
    && /wilayah 1 pembeli kini dikenali/.test(sql("SELECT ringkasan FROM jubelio_sync_runs WHERE jenis = 'online' ORDER BY id DESC LIMIT 1")),
    'Sinkron berikutnya: "JAKARTA / CILANDAK-JKT" (tanpa kode) dikenali lewat kecamatan → Jakarta Selatan, Cilandak; pembeli & 3 pesanan');

  // ---------------------------------------------------------------- banner hari sepi (revisi UI PR G): 5 pesanan/hari 4–17 hari lalu,
  // 3 hari terakhir hanya pesanan uji di atas (≤ 1 per hari) → < 25% pembanding
  const quiet = [];
  for (let d = 4; d <= 17; d++) for (let k = 0; k < 5; k++) quiet.push(`(${95000 + d * 10 + k}, 'shopee', CURDATE() - INTERVAL ${d} DAY + INTERVAL 9 HOUR, 10000, NOW())`);
  sql('INSERT INTO online_orders (salesorder_id, platform, tanggal, nilai_barang, disinkron_pada) VALUES ' + quiet.join(','));
  await rina.goto(B + P);
  ok(/^Pesanan .+ hampir kosong \(0–1 per hari, padahal .+ rata-rata [5-9] per hari\)\. Kemungkinan besar data Jubelio belum masuk/
    .test(await text(rina, '[data-online-an-gap]')) && await rina.locator('[data-online-an-gap-cek]').count() === 2
    && /pdc\/pengaturan\/sinkronisasi$/.test(await rina.getAttribute('[data-online-an-gap-check]', 'href')),
    'Banner hari sepi: rentang 3 hari terakhir, 0–1 per hari vs rata-rata pembanding, lencana cek di Pesanan & Omzet, tombol Cek sinkron');
  await rina.goto(B + `/pdc/online/laporan?periode=pilih&dari=${env.today(-400)}&sampai=${env.today(-380)}`);
  ok(await rina.locator('[data-online-an-gap]').count() === 0, 'Banner hari sepi tidak tampil di periode yang tidak sampai ke hari sepi');
  await rina.goto(B + P + `&penanda=${MARK}&hari=7`);
  ok(await skips('sepi') === 3 && /^tidak:Belum: Data harian .+ belum lengkap$/.test((await checks())[2])
    && /Data belum lengkap/.test(await text(rina, '[data-online-compare-legend]'))
    && /· 3 hari data belum lengkap ·/.test(await note()),
    'Dampak penanda: hari sepi di sisi sesudah ditandai data belum lengkap, tidak dihitung, syarat data gagal');
  r = await env.api(rina, 'analitik/laporan/penanda', { berlaku: 'online', jenis: 'lain', judul: 'Uji kesimpulan', mulai: env.today(-12), kode_barang: '' });
  await rina.goto(B + P + `&penanda=${sql("SELECT id FROM online_markers WHERE judul = 'Uji kesimpulan'")}&hari=7`);
  ok(r.ok && await rina.getAttribute('[data-online-compare-verdict]', 'data-online-compare-verdict') === 'ya'
    && /^Setelah \d+ \S+ \d{4}, pesanan per hari naik \d+%\.$/.test(await text(rina, '[data-online-compare-headline]'))
    && (await checks()).every(c => c.startsWith('ya:')) && /^▲ \d+% pesanan$/.test(await text(rina, '[data-online-compare-stat="pesanan"]')),
    'Panel kesimpulan: 7 hari lengkap tiap sisi tanpa kejadian lain → Sudah bisa disimpulkan, kalimat judul + kartu Perubahan');

  // ---------------------------------------------------------------- tanpa izin pdc.online
  sql(`DELETE rp FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id JOIN roles r ON r.id = rp.role_id
    WHERE p.kode_fitur = 'pdc.online' AND r.kode = 'supervisor_pdc'`);
  ok(await status(spv, P) === 403 && await status(spv, '/pdc/analitik/online') === 403, 'Izin pdc.online dicabut: Laporan & alamat lama 403');

  // ---------------------------------------------------------------- aksesibilitas & HP
  const phone = await login('rina.admin@primaderma.id', { width: 390, height: 844 });
  for (const url of [P + '&banding=toko', P + '&provinsi=32', P + `&penanda=${MARK}&abaikan=1`]) {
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

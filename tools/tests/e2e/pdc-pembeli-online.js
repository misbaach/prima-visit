// Menu Pembeli Online PDC (/pdc/online, migrasi 110 — docs/keputusan/2026-12-25-pembeli-online-pdc.md §6). Data fiktif masuk lewat
// sinkron Jubelio tiruan (PF_JUBELIO_BASE di run.sh). Izin pdc.online: Admin, Admin & Supervisor PDC; ekspor pdc.export (Admin & Admin
// PDC, tercatat di Log Ekspor). Daftar semua pembeli, saringan (pohon daerah), segmen, lencana &
// jarak biasanya, urutan, profil pembeli (perkiraan, grafik bulanan, saring produk, reseller — migrasi 113), tautkan / lepas ke customer,
// bagian "Belanja online" di tab Riwayat belanja profil Data Customer (hanya pdc.online).
const fs = require('fs');
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

const DIR = env.STORAGE + 'jubelio/';
const put = (name, data) => fs.writeFileSync(DIR + name + '.json', JSON.stringify(data));
// tanggal WIB (UTC+7): geser 7 jam dulu agar uji sebelum pukul 07.00 tidak jatuh ke hari sebelumnya
const ago = (days, hour = 10) => { const d = new Date(Date.now() + 7 * 3600000 - days * 86400000); d.setUTCHours(hour - 7, 0, 0, 0); return d.toISOString(); };
const SHOPEE = 'SHOPEE - Primaderma Official Store', TOPED = 'Shop | Tokopedia - Primaderma', TTS = 'TOKOPEDIA - Primaderma (TTS)';

(async () => {
  fs.mkdirSync(DIR, { recursive: true });
  for (const f of fs.readdirSync(DIR)) fs.unlinkSync(DIR + f);

  // ---------------------------------------------------------------- data Jubelio tiruan (fiktif)
  const orders = [];
  function order(id, days, store, detail) {
    const row = { salesorder_id: id, salesorder_no: 'SO-' + id, store_name: store, channel_name: store.split(' ')[0], transaction_date: ago(days),
      last_modified: ago(days, 11) };
    orders.push(row);
    put('sales_orders_' + id, Object.assign({ salesorder_id: id, salesorder_no: 'SO-' + id, transaction_date: row.transaction_date,
      last_modified: row.last_modified }, detail));
  }
  const item = (code, amount) => ({ item_code: code, item_name: 'Produk Uji ' + code, qty: 1, qty_in_base: 1, price: amount, amount });
  const area = (prov, city, kec) => ({ shipping_province: prov, shipping_city: city, shipping_area: kec });
  order(9301, 1, 'JUBELIO-POS', { contact_id: 901, customer_name: 'Pos', customer_phone: '081270009301', grand_total: 50000, items: [] });
  order(9601, 2, SHOPEE, Object.assign({ buyer_id: 5001, username: 'ani.uji', customer_name: 'Ani Uji', shipping_cost: 12000,
    items: [item('K-1', 100000)] }, area('Jawa Barat', 'Kota Bandung', 'Coblong')));
  order(9602, 40, SHOPEE, Object.assign({ buyer_id: 5001, username: 'ani.uji', customer_name: 'Ani Uji', items: [item('K-2', 50000)] },
    area('Jawa Barat', 'Kota Bandung', 'Coblong')));
  order(9603, 5, TOPED, Object.assign({ buyer_id: 6001, customer_name: 'B***i', items: [item('K-1', 75000)] },
    area('DKI Jakarta', 'Jakarta Selatan', 'Kebayoran Baru')));
  order(9604, 70, TTS, Object.assign({ buyer_id: 7001, customer_name: 'C***a', items: [item('K-3', 200000)] },
    area('Jawa Barat', 'Kab. Bandung', 'Cicalengka')));
  order(9605, 100, TTS, Object.assign({ buyer_id: 7001, customer_name: 'C***a', items: [item('K-3', 300000)] },
    area('Jawa Barat', 'Kab. Bandung', 'Cicalengka')));
  order(9606, 10, SHOPEE, Object.assign({ buyer_id: 8001, username: 'dedi.uji', items: [item('K-4', 30000)] }, area('Antah', 'Kota Antah', 'Entah')));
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
  const rina = await login('rina.admin@primaderma.id');
  const KOTA = sql('SELECT id FROM cities ORDER BY id LIMIT 1');
  await env.api(rina, 'pdc/simpan_toko', { nama_toko: 'Primaderma Center', kode: 'PDC', kota_id: KOTA, retailer_id: sql('SELECT id FROM retailers ORDER BY id LIMIT 1') });
  for (const [u, role] of [['ba.pdc', 'ba_pdc'], ['spv.pdc', 'supervisor_pdc']]) {
    sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
      SELECT 'UJI ${u}', '${u}@primaderma.id', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), ${KOTA}, 1, 0, NOW() FROM users WHERE email = 'rina.admin@primaderma.id'`);
  }
  for (let i = 0; i < 4; i++) env.cron('jubelio');   // 31 hari terakhir + 3 potong riwayat (40, 70, 100 hari lalu)
  ok(sql('SELECT COUNT(*) FROM online_orders') === '6' && sql('SELECT COUNT(*) FROM online_buyers') === '4', 'Sinkron tiruan: 6 pesanan online, 4 pembeli');
  const BID = u => sql(`SELECT id FROM online_buyers WHERE buyer_id = '${u}'`);
  const [ANI, BUDI, CICA, DEDI] = ['5001', '6001', '7001', '8001'].map(BID);

  // ---------------------------------------------------------------- akses
  const ba = await login('ba.pdc@primaderma.id');
  const spv = await login('spv.pdc@primaderma.id');
  ok(await status(ba, '/pdc/online') === 403 && await status(ba, '/pdc/online/' + ANI) === 403 && await ba.locator('a[href$="/pdc/online"]').count() === 0,
    'BA PDC: tanpa menu & 403 di daftar maupun profil');
  await spv.goto(B + '/pdc/online?periode=12-bulan');
  ok(await spv.locator('nav a[href$="/pdc/online"]').count() > 0 && await spv.locator('[data-online-rows]').count() === 1
    && await spv.locator('[data-online-export]').count() === 0 && await status(spv, '/pdc/online/ekspor') === 403,
    'Supervisor PDC: menu Pembeli Online & daftar; tanpa ekspor (403)');

  // ---------------------------------------------------------------- daftar tidak terbatas periode (ringkasan di tab Laporan)
  const P12 = '/pdc/online?periode=12-bulan';
  const ids = async p => (await p.locator('[data-online-row]').evaluateAll(r => r.map(x => x.dataset.onlineRow))).join(',');
  const P31 = `/pdc/online?periode=pilih&dari=${env.today(-31)}&sampai=${env.today()}`;
  await rina.goto(B + P31);
  ok((await ids(rina)).split(',').sort().join(',') === [ANI, BUDI, CICA, DEDI].sort().join(',')
    && (await rina.locator('[data-online-count]').innerText()).trim() === '4 pembeli' && await rina.locator('[data-stat-tile]').count() === 0,
    '31 hari: daftar tetap 4 pembeli (tidak terbatas periode); kartu ringkasan tidak lagi di Daftar');

  // ---------------------------------------------------------------- saringan & urutan
  const only = async (q, want, label) => {
    await rina.goto(B + P12 + '&' + q);
    const got = (await ids(rina)).split(',').filter(Boolean).sort().join(',');
    ok(got === want.slice().sort().join(','), label + ' — ' + q + ' → ' + (got || 'kosong'));
  };
  await rina.goto(B + P12);
  const logos = await rina.$$eval('[data-online-logo] img', i => [...new Set(i.filter(x => x.complete && x.naturalWidth > 0)
    .map(x => x.closest('[data-online-logo]').getAttribute('data-online-logo') + ':' + x.src.split('/').pop()))].sort().join(','));
  ok(logos === 'shopee:shopee.svg,tokopedia:shoptokopedia.svg', 'Logo Shopee & Tokopedia (dua toko satu logo) tampil di tiap baris — ' + logos);
  await only('kanal=tokopedia', [BUDI, CICA], 'Platform Tokopedia (dua toko)');
  await only('toko=' + encodeURIComponent(TTS), [CICA], 'Toko TTS saja');
  await only('barang=K-3', [CICA], 'Pernah membeli barang K-3');
  await only('wil=32', [ANI, CICA], 'Daerah Jawa Barat (wilayah tak dikenal tidak ikut)');
  await only('wil=32.73', [ANI], 'Kota Bandung');
  await only('wil=32.04.25', [CICA], 'Kecamatan Cicalengka');
  await only('wil=31,32.04.25', [BUDI, CICA], 'Beberapa daerah sekaligus: DKI Jakarta + Kecamatan Cicalengka');
  await only('pesanan=1', [BUDI, DEDI], 'Belanja 1×');
  await only('pesanan=2-4', [ANI, CICA], 'Belanja 2–4×');
  await only('min=100.000&max=200.000', [ANI], 'Total belanja Rp100–200 rb');
  await only('diam=60', [CICA], 'Tidak belanja lagi ≥ 60 hari');
  await only('pembeli=ulang', [ANI, CICA], 'Pembeli ulang');
  await only('q=ANI.U', [ANI], 'Cari username (sebagian)');
  await only('q=SO-9604', [CICA], 'Cari nomor pesanan');
  await only('q=6001', [BUDI], 'Cari ID pembeli');
  await only('tautan=ya', [], 'Belum ada yang tertaut');
  await rina.goto(B + P12 + '&wil=32.73&pesanan=2-4');
  const chips = await rina.locator('[data-online-chip]').allInnerTexts();
  const box = c => rina.locator(`[data-online-wil] input[value="${c}"]`);
  ok(chips.map(c => c.trim()).join(' | ') === 'Daerah: Kota Bandung | Belanja 2–4×' && await box('32.73').isChecked()
    && await rina.locator('[data-online-wil] details:has(input[value="32.73"])').first().getAttribute('open') !== null && !(await box('31').isChecked()),
    'Label saringan aktif; pohon daerah terbuka di Jawa Barat dengan Kota Bandung tercentang — ' + chips.join(' | '));
  await rina.click('[data-online-chip]:has-text("Daerah") a');
  ok(!/wil=/.test(rina.url()) && /pesanan=2-4/.test(rina.url()), 'Hapus label daerah: saringan lain tetap');
  await rina.goto(B + P12);
  await rina.click('[data-pop="daerah"] > summary');
  ok(/^Jawa Barat\s*2$/.test((await rina.locator('[data-online-wil] li:has(> div input[value="32"]) > div').innerText()).trim())
    && !(await box('32.73').isVisible()), 'Pohon daerah: nama + jumlah pembeli; kota tersembunyi sampai panah diketuk');
  await rina.locator('[data-online-wil] li:has(> div input[value="32"]) > details > summary').click();
  await box('32.73').check();
  await box('31').check();
  await Promise.all([rina.waitForNavigation(), rina.click('[data-pop="daerah"] button[type=submit]')]);
  ok((await ids(rina)).split(',').sort().join(',') === [ANI, BUDI].sort().join(','), 'Centang Kota Bandung + DKI Jakarta lalu Terapkan → Ani & Budi');
  await rina.goto(B + P12 + '&urut=belanja');
  ok((await ids(rina)).split(',')[0] === CICA && await rina.getAttribute('[data-online-sort="belanja"]', 'aria-current') === 'true',
    'Urut total belanja: Cica (Rp500.000) teratas');
  await rina.goto(B + P12);
  ok(/Entah\s+Kota Antah · belum dikenali/.test(await rina.locator(`[data-online-row="${DEDI}"]`).innerText()), 'Wilayah tak dikenal tampil dengan teks aslinya + belum dikenali');

  // ---------------------------------------------------------------- segmen, lencana & jarak belanja (2 pembeli fiktif, 3 hari belanja)
  const fake = (bid, user, days) => {
    const at = d => `CURDATE() - INTERVAL ${d} DAY + INTERVAL 10 HOUR`;
    sql(`INSERT INTO online_buyers (platform, buyer_id, username, pesanan_pertama, pesanan_terakhir, jumlah_pesanan, total_belanja, dibuat_pada)
      VALUES ('shopee', '${bid}', '${user}', ${at(days[0])}, ${at(days[2])}, 3, 30000, NOW())`);
    const id = BID(bid);
    days.forEach((d, i) => sql(`INSERT INTO online_orders (salesorder_id, salesorder_no, platform, online_buyer_id, tanggal, nilai_barang, disinkron_pada)
      VALUES (${bid * 10 + i}, 'SO-${bid}-${i}', 'shopee', ${id}, ${at(d)}, 10000, NOW())`));
    return id;
  };
  const EKA = fake(9001, 'eka.uji', [150, 110, 70]);     // jarak 40 hari, terakhir 70 hari lalu → waktunya (40–80)
  const FANI = fake(9002, 'fani.uji', [200, 180, 160]);  // jarak 20 hari, terakhir 160 hari lalu → menghilang (> 40)
  await only('pembeli=waktunya', [EKA], 'Segmen Waktunya belanja lagi: lewat jarak biasanya, belum 2×');
  await only('pembeli=menghilang', [FANI], 'Segmen Mulai menghilang: > 2× jarak & ≥ 3 hari belanja (Cica baru 2 hari belanja → tidak ikut)');
  await only('pembeli=ulang', [ANI, CICA, EKA, FANI], 'Segmen Pelanggan lama (≥ 2×)');
  await only('pembeli=baru', [BUDI, DEDI], 'Segmen Baru (1×)');
  await rina.goto(B + P31 + '&pembeli=pertama');
  ok((await ids(rina)).split(',').sort().join(',') === [BUDI, DEDI].sort().join(','), 'Segmen Pertama kali di periode ini (31 hari): Budi & Dedi');
  await rina.goto(B + P12);
  const row = async id => (await rina.locator(`[data-online-row="${id}"]`).innerText()).replace(/\s+/g, ' ');
  ok(/Mulai kembali/.test(await row(ANI)) && /tiap 38 hari/.test(await row(ANI)) && /Baru/.test(await row(BUDI))
    && !/tiap/.test(await row(BUDI)) && /Waktunya belanja lagi/.test(await row(EKA)) && /Menghilang/.test(await row(FANI))
    && /tiap 20 hari/.test(await row(FANI)), 'Lencana & jarak biasanya di daftar (Ani 2× tiap 38 hari, Budi Baru tanpa jarak)');
  await Promise.all([rina.waitForNavigation(), rina.click('[data-online-segment="menghilang"]')]);
  ok(await rina.getAttribute('[data-online-segment="menghilang"]', 'aria-current') === 'true' && (await ids(rina)) === FANI
    && /lebih dari 2× jarak biasanya/.test(await rina.locator('[data-online-segment-help]').innerText()), 'Ketuk segmen: aktif, penjelasan tampil');
  await rina.goto(B + P12 + '&pembeli=ulang');
  await rina.click('[data-pop="kanal"] > summary');
  await Promise.all([rina.waitForNavigation(), rina.check('[data-pop="kanal"] input[value="tokopedia"]')]);
  ok(/pembeli=ulang/.test(rina.url()) && (await ids(rina)) === CICA, 'Terapkan saringan: segmen tetap (Pelanggan lama + Tokopedia → Cica)');

  // ---------------------------------------------------------------- kepala, segmen berjumlah, tabel & tombol saringan (revisi UI 26 Des)
  await rina.goto(B + P12);
  const segN = async k => (await rina.locator(`[data-online-segment="${k}"] [data-online-segment-n]`).innerText()).trim();
  ok(await rina.locator('[data-online-head] h1').innerText() === 'Pembeli Online' && await rina.locator('[data-online-tab]').count() === 0
    && await rina.locator('[data-online-head] [data-online-sync-bar]').count() === 1 && await rina.locator('[data-online-head] [data-online-export]').count() === 1
    && await rina.locator('[data-pdc-sales-period]').count() === 0,
    'Kepala: judul tanpa tab (Laporan & Pola pindah ke Analitik, PR 7B), status sinkron & Ekspor Excel di kanan; pilihan periode hanya untuk segmen Pertama kali');
  ok(await segN('') === '6' && await segN('waktunya') === '1' && await segN('menghilang') === '1'
    && await rina.locator('[data-online-segment="baru"] [data-online-segment-n]').count() === 0 && await rina.locator('[data-online-segment-help]').count() === 0,
    'Segmen berjumlah: Semua 6 · Waktunya belanja lagi 1 · Mulai menghilang 1; segmen lain tanpa angka');
  ok(/ani\.uji[\s\S]*Ani Uji/.test(await row(ANI)) && /2 hari lalu/.test(await row(ANI)) && /tiap 38 hari baru 1 jarak/.test(await row(ANI))
    && /tiap 20 hari/.test(await row(FANI)) && !/baru 1 jarak/.test(await row(FANI)) && /160 hari lalu/.test(await row(FANI))
    && /Nama disamarkan Tokopedia/.test(await row(BUDI)) && /—/.test(await rina.locator(`[data-online-row="${BUDI}"] [data-online-gap]`).innerText())
    && await rina.getAttribute(`[data-online-row="${ANI}"] [data-online-logo]`, 'data-online-logo') === 'shopee'
    && await rina.getAttribute(`[data-online-row="${BUDI}"] [data-online-logo]`, 'data-online-logo') === 'tokopedia',
    'Tabel: logo kanal, nama di bawah username (Tokopedia: disamarkan), "N hari lalu", jarak biasanya (2 hari belanja = baru 1 jarak)');
  await rina.click('[data-pop="kanal"] > summary');
  await rina.click('[data-pop="toko"] > summary');
  const open = async k => (await rina.locator(`[data-pop="${k}"]`).getAttribute('open')) !== null;
  ok(!(await open('kanal')) && await open('toko'), 'Tombol saringan: membuka satu menutup yang lain');
  await rina.click('[data-online-count]');
  ok(await rina.locator('details[data-pop][open]').count() === 0, 'Klik di luar panel menutupnya');
  for (const k of ['total', 'lain']) {
    await rina.click(`[data-pop="${k}"] > summary`);
    ok(await rina.locator(`[data-pop="${k}"] > div`).evaluate(d => d.getBoundingClientRect().right <= document.documentElement.clientWidth),
      `Panel ${k} tidak melewati tepi kanan layar`);
  }
  await rina.goto(B + P12 + '&kanal=tokopedia');
  ok(await segN('') === '2' && await segN('waktunya') === '0' && (await rina.locator('[data-pop="kanal"] > summary').innerText()).trim() === 'Platform: Tokopedia'
    && /bg-accent-soft/.test(await rina.getAttribute('[data-pop="kanal"] > summary', 'class')),
    'Saringan aktif: jumlah segmen ikut (Tokopedia 2 pembeli), tombol menampilkan "Platform: Tokopedia" & disorot');
  await rina.goto(B + P12 + '&pembeli=pertama');
  ok(await rina.locator('[data-pdc-sales-period]').count() === 1 && await rina.locator('[data-online-segment-help]').count() === 1,
    'Segmen Pertama kali di periode ini: pilihan periode & penjelasan tampil');

  // ---------------------------------------------------------------- ekspor
  await rina.goto(B + P12 + '&kanal=tokopedia');
  const href = await rina.getAttribute('[data-online-export]', 'href');
  const res = await rina.request.get(href);
  ok(/kanal=tokopedia/.test(href) && res.status() === 200 && /spreadsheetml/.test(res.headers()['content-type'] || '')
    && /pembeli_online_/.test(res.headers()['content-disposition'] || '') && sql("SELECT COUNT(*) FROM export_logs WHERE judul = 'Pembeli online PDC'") === '1',
    'Admin: ekspor Excel hasil saringan, tercatat di Log Ekspor');

  // ---------------------------------------------------------------- per halaman & nomor halaman (120 pembeli fiktif tanpa pesanan, dihapus lagi)
  const D = '(SELECT 0 n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9 UNION ALL SELECT 10 UNION ALL SELECT 11)';
  sql(`INSERT INTO online_buyers (platform, buyer_id, username, pesanan_pertama, pesanan_terakhir, jumlah_pesanan, total_belanja, dibuat_pada)
    SELECT 'shopee', CONCAT('77', a.n * 10 + b.n), CONCAT('massal', a.n * 10 + b.n), NOW() - INTERVAL 400 DAY, NOW() - INTERVAL 400 DAY, 1, 1000, NOW()
    FROM ${D} a JOIN ${D} b ON b.n < 10`);
  const pages = async () => (await rina.locator('nav[aria-label="Halaman"]').innerText()).replace(/\s+/g, ' ').trim();
  await rina.goto(B + P12);
  ok(await rina.locator('[data-online-row]').count() === 50 && await rina.inputValue('#per-page') === '50' && await pages() === '1 2 3'
    && /Menampilkan 1–50 dari 126/.test(await rina.locator('[data-per-page]').locator('..').innerText()), 'Bawaan 50 per halaman: 126 pembeli → 3 halaman');
  await rina.goto(B + P12 + '&urut=belanja&per=20');
  ok(await rina.locator('[data-online-row]').count() === 20 && await pages() === '1 2 3 … 7', '20 per halaman: 1 2 3 … 7 (halaman terakhir)');
  await Promise.all([rina.waitForNavigation(), rina.selectOption('#per-page', '100')]);
  ok(/per=100/.test(rina.url()) && /urut=belanja/.test(rina.url()) && !/page=/.test(rina.url()) && await rina.locator('[data-online-row]').count() === 100
    && await pages() === '1 2', 'Ganti ke 100 per halaman: urutan tetap, kembali ke halaman 1');
  await Promise.all([rina.waitForNavigation(), rina.click('[data-online-sort="pesanan"]')]);
  ok(/per=100/.test(rina.url()) && /urut=pesanan/.test(rina.url()), 'Ganti urutan: pilihan per halaman tetap');
  await rina.goto(B + P12 + '&per=33');
  ok(await rina.locator('[data-online-row]').count() === 50, 'Nilai per halaman tidak sah → 50');
  sql("DELETE FROM online_buyers WHERE buyer_id LIKE '77%'");

  // ---------------------------------------------------------------- profil pembeli
  await rina.goto(B + '/pdc/online/' + ANI);
  const stats = (await rina.locator('[data-online-profile-stats]').innerText()).replace(/\s+/g, ' ');
  ok(/Rp\s?150\.000/.test(stats) && /2 kali/.test(stats) && /Tiap ±38 hari/.test(stats) && await rina.locator('[data-online-profile-order]').count() === 2
    && /Coblong[\s\S]*Kota Bandung[\s\S]*Jawa Barat/.test(await rina.locator('[data-online-profile-domicile]').innerText())
    && await rina.locator('[data-online-profile-top] li').count() === 2,
    'Profil: total Rp150.000, 2 pesanan, jarak ±38 hari, riwayat 2 pesanan, domisili, 2 produk — ' + stats);
  await rina.locator('[data-online-profile-order="SO-9601"] summary').click();
  ok(/ongkir Rp\s?12\.000/.test(await rina.locator('[data-online-profile-order="SO-9601"]').innerText()), 'Rincian pesanan: barang, ongkir, alamat kirim (kota)');
  ok(await status(rina, '/pdc/online/999999') === 404, 'Profil pembeli yang tidak ada → 404');

  // ---------------------------------------------------------------- profil v2: perkiraan, grafik bulanan, saring produk (migrasi 113)
  const forecast = async id => { await rina.goto(B + '/pdc/online/' + id); return rina.getAttribute('[data-online-forecast]', 'data-online-forecast'); };
  const ftext = async () => (await rina.locator('[data-online-forecast]').innerText()).replace(/\s+/g, ' ');
  ok(await forecast(ANI) === 'nanti' && /36 hari lagi/.test(await ftext()) && await rina.locator('[data-online-reminder]').count() === 0
    && await rina.locator('[data-online-profile-month]').count() === 12
    && /Rp\s?150\.000 dari 2 pesanan/.test(await rina.locator('[data-online-profile-months-sum]').innerText()),
    'Ani: perkiraan 36 hari lagi (38 − 2), tanpa teks pengingat; grafik 12 bulan Rp150.000 dari 2 pesanan');
  ok(await forecast(BUDI) === 'kosong', 'Budi (1 hari belanja): perkiraan belum bisa dihitung');
  ok(await forecast(CICA) === 'lewat' && /sudah lewat 40 hari/.test(await ftext()) && await rina.locator('[data-online-reminder]').count() === 1,
    'Cica (2 hari belanja, lewat 2× jarak): "sudah lewat 40 hari", bukan menghilang, teks pengingat tampil');
  ok(await forecast(EKA) === 'waktunya' && /Waktunya belanja lagi/.test(await ftext())
    && /^Halo Kak eka\.uji, terima kasih/.test(await rina.locator('[data-online-reminder]').innerText()), 'Eka: waktunya belanja lagi + teks pengingat');
  try { await rina.context().grantPermissions(['clipboard-read', 'clipboard-write']); } catch (e) { /* Firefox: tanpa izin clipboard */ }
  await rina.click('[data-copy="#online-reminder"]');
  // toast muncul setelah janji clipboard selesai — tunggu, jangan dibaca seketika
  ok(await rina.waitForFunction(() => /Teks tersalin/.test(document.querySelector('#toast').innerText), null, { timeout: 3000 }).then(() => true, () => false),
    'Salin teks pengingat → pemberitahuan "Teks tersalin."');
  ok(await forecast(FANI) === 'menghilang' && /Belum belanja lagi 160 hari, padahal biasanya tiap 20 hari/.test(await ftext()),
    'Fani: mulai menghilang (160 hari, biasanya 20)');
  await rina.goto(B + '/pdc/online/' + ANI);
  await Promise.all([rina.waitForNavigation(), rina.selectOption('[data-online-profile-filter] select', 'K-2')]);
  ok(/barang=K-2/.test(rina.url()) && await rina.locator('[data-online-profile-order]').count() === 1
    && await rina.locator('[data-online-profile-order="SO-9602"]').count() === 1, 'Saring riwayat per produk: K-2 → 1 pesanan');
  await rina.goto(B + '/pdc/online/' + ANI + '?barang=K-3');
  ok(await rina.locator('[data-online-profile-order]').count() === 2, 'Barang yang tidak pernah dibeli pembeli ini → saringan diabaikan');

  // ---------------------------------------------------------------- reseller: tanda otomatis + putusan tim PDC
  const items = (orderId, qty) => sql(`INSERT INTO online_order_items (salesorder_id, kode_barang, nama_barang, qty, harga, jumlah)
    VALUES (${orderId}, 'R-1', 'Produk Uji R-1', ${qty}, 3000, ${qty * 3000})`);
  items(90020, 3); items(90021, 6); items(90010, 5);   // Fani borongan di 2 pesanan, Eka hanya 1
  await only('pembeli=reseller', [FANI], 'Segmen Reseller: kemungkinan reseller (≥ 3 pcs di ≥ 2 pesanan), Eka (1 pesanan) tidak');
  ok(/Reseller\?/.test(await row(FANI)), 'Lencana "Reseller?" untuk kemungkinan reseller');
  await rina.goto(B + '/pdc/online/' + EKA);
  ok(await rina.getAttribute('[data-online-reseller]', 'data-online-reseller') === 'tidak'
    && /baru di 1 pesanan/.test(await rina.locator('[data-online-reseller-text]').innerText()), 'Eka: tidak ada tanda reseller (borongan baru 1 pesanan)');
  await rina.goto(B + '/pdc/online/' + FANI);
  ok(await rina.getAttribute('[data-online-reseller]', 'data-online-reseller') === 'mungkin'
    && /di 2 pesanan/.test(await rina.locator('[data-online-reseller-text]').innerText())
    && /Produk Uji R-1 yang biasa Kakak beli/.test(await rina.locator('[data-online-reminder]').innerText()),
    'Fani: kemungkinan reseller di 2 pesanan; teks pengingat menyebut produk favorit');
  await Promise.all([rina.waitForNavigation(), rina.click('[data-online-reseller-pick="ya"]')]);
  ok(sql(`SELECT CONCAT_WS('|', reseller, reseller_oleh) FROM online_buyers WHERE id = ${FANI}`) === 'ya|' + sql("SELECT id FROM users WHERE email = 'rina.admin@primaderma.id'")
    && await rina.getAttribute('[data-online-reseller]', 'data-online-reseller') === 'ya'
    && await rina.locator('[data-online-reseller-pick="ya"]').count() === 0, 'Ya, reseller: putusan & penilai tersimpan; tombol tinggal "Bukan reseller"');
  await only('pembeli=reseller', [FANI], 'Segmen Reseller memuat yang sudah diputuskan Ya');
  ok(/Reseller(?!\?)/.test(await row(FANI)), 'Lencana "Reseller" setelah diputuskan');
  let rv = await env.api(spv, 'pdc/online/reseller', { id: FANI, putusan: 'bukan' });
  ok(rv.ok && sql(`SELECT reseller FROM online_buyers WHERE id = ${FANI}`) === 'bukan', 'Supervisor PDC mengubah putusan → Bukan reseller');
  await only('pembeli=reseller', [], 'Diputuskan Bukan → keluar dari segmen walau tanda otomatis ada');
  rv = await env.api(rina, 'pdc/online/reseller', { id: FANI, putusan: 'mungkin' });
  ok(rv.ok === false && sql(`SELECT reseller FROM online_buyers WHERE id = ${FANI}`) === 'bukan', 'Putusan tidak sah → ditolak');
  ok(await ba.evaluate(id => api('pdc/online/reseller', { id, putusan: 'ya' }).then(j => j.ok), FANI) === false, 'BA PDC tidak bisa memutuskan reseller (403)');

  // ---------------------------------------------------------------- tautkan ke customer
  sql("INSERT INTO customers (nama_customer, no_hp, gender, dibuat_pada) VALUES ('ANI CUSTOMER UJI', '081277776001', 'Perempuan', NOW())");
  const CUST = sql("SELECT id FROM customers WHERE no_hp = '081277776001'");
  await rina.goto(B + '/pdc/online/' + ANI + '?q=CUSTOMER UJI');
  ok(await rina.getAttribute('[data-online-link]', 'data-online-link') === 'belum'
    && await rina.locator(`[data-online-link-candidate="${CUST}"] [data-online-link-pick]`).count() === 1, 'Cari customer: calon muncul dengan tombol Tautkan');
  await rina.click(`[data-online-link-candidate="${CUST}"] [data-online-link-pick]`);
  await Promise.all([rina.waitForNavigation(), rina.click('[data-confirm-accept]')]);
  const RINA = sql("SELECT id FROM users WHERE email = 'rina.admin@primaderma.id'");
  ok(sql(`SELECT CONCAT_WS('|', customer_id, ditautkan_oleh) FROM online_buyers WHERE id = ${ANI}`) === CUST + '|' + RINA
    && await rina.getAttribute('[data-online-link]', 'data-online-link') === 'tertaut'
    && /ANI CUSTOMER UJI/.test(await rina.locator('[data-online-link-customer]').innerText()),
    'Tautkan: customer & siapa yang menautkan tersimpan; kartu menampilkan customer');
  let r = await env.api(rina, 'pdc/online/tautkan', { id: BUDI, customer_id: 99999999 });
  ok(r.ok === false && sql(`SELECT IFNULL(customer_id, 0) FROM online_buyers WHERE id = ${BUDI}`) === '0', 'Customer tidak ada → ditolak');
  await only('tautan=ya', [ANI], 'Saringan tertaut customer');

  await rina.goto(B + '/customer/lihat/' + CUST + '?tab=riwayat');
  ok(await rina.locator(`[data-customer-online-buyer="${ANI}"]`).count() === 1 && await rina.locator('[data-customer-online-order]').count() === 2,
    'Profil Data Customer → Riwayat belanja: bagian Belanja online (akun & 2 pesanan)');
  await ba.goto(B + '/customer/lihat/' + CUST + '?tab=riwayat');
  ok(await ba.locator('[data-customer-online]').count() === 0, 'BA PDC (tanpa pdc.online): bagian Belanja online tidak tampil');

  r = await env.api(spv, 'pdc/online/lepas', { id: ANI });
  await rina.goto(B + '/pdc/online/' + ANI);
  ok(r.ok && sql(`SELECT IFNULL(customer_id, 0) FROM online_buyers WHERE id = ${ANI}`) === '0'
    && /dilepas oleh UJI spv\.pdc/.test(await rina.locator('[data-online-link]').innerText()),
    'Supervisor PDC melepas tautan; dicatat siapa yang melepas');
  ok(await ba.evaluate(() => api('pdc/online/lepas', { id: 1 }).then(j => j.ok)) === false, 'BA PDC tidak bisa melepas/menautkan (403)');

  // ---------------------------------------------------------------- aksesibilitas & HP
  const phone = await login('spv.pdc@primaderma.id', { width: 390, height: 844 });
  for (const url of [P12 + '&wil=32.73', '/pdc/online/' + CICA]) {
    await phone.goto(B + url);
    await phone.evaluate(AXE);
    const v = await phone.evaluate(async () => (await axe.run('main', { runOnly: ['wcag2a', 'wcag2aa'] })).violations.map(x => x.id));
    ok(v.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
      `axe + tanpa geser horizontal (HP) ${url}: ` + (v.join(', ') || '0 pelanggaran'));
  }
  await phone.goto(B + P12);
  await phone.click('[data-pop="daerah"] > summary');
  const sheet = await phone.locator('[data-pop="daerah"] > div').evaluate(d => { const r = d.getBoundingClientRect(); return r.left >= 0 && r.right <= innerWidth && r.bottom <= innerHeight; });
  await phone.evaluate(AXE);
  const vs = await phone.evaluate(async () => (await axe.run('main', { runOnly: ['wcag2a', 'wcag2aa'] })).violations.map(x => x.id));
  ok(sheet && vs.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
    'HP: panel Daerah = lembar bawah di dalam layar; axe ' + (vs.join(', ') || '0 pelanggaran'));
  ok(errors.length === 0, 'Tanpa galat JavaScript' + (errors.length ? ': ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

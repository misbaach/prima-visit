// Laporan Penjualan Retail — revisi UI 25 Des 2026 (docs/keputusan/2026-12-25-revisi-ui-laporan-penjualan.md): saringan Periode · Kota ·
// Toko · BA, ringkasan 4 angka + periode sebelumnya, tab Harian · Per produk · Transaksi, Ekspor Excel mengikuti tab aktif, Cetak, HP;
// Pilih tanggal (revisi 26 Des 2026).
const fs = require('fs');
const { execSync } = require('child_process');
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const AXE = env.axe();
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, vp, mobile) {
    const p = await (await browser.newContext(Object.assign({ viewport: vp || { width: 1440, height: 900 } }, mobile ? { hasTouch: true, isMobile: true } : {}))).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await env.afterLogin(p);
    return p;
  }
  const xl = async (p, url) => {
    const r = await p.request.get(B + '/' + url);
    const f = env.out('lp_' + Date.now() + '.xlsx');
    fs.writeFileSync(f, await r.body());
    let j;
    try { j = JSON.parse(execSync(JSON.stringify(env.PHP) + ' ' + JSON.stringify(env.XLSX_DUMP) + ' ' + JSON.stringify(f)).toString()); }
    catch (e) { j = { error: String(e).slice(0, 200), rows: [], header: [] }; }
    fs.unlinkSync(f);
    return Object.assign(j, { status: r.status(), name: r.headers()['content-disposition'] || '' });
  };
  const axe = async p => { await p.evaluate(AXE); return p.evaluate(async () => (await axe.run('main', { runOnly: ['wcag2a', 'wcag2aa'] })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' '))); };
  const text = async (p, s) => (await p.textContent(s)).replace(/\s+/g, ' ').trim();
  const rp = s => +String(s).replace(/\D/g, '');
  const n = s => +sql(s);
  const FROM = "v.tanggal BETWEEN CURDATE() - INTERVAL 6 DAY AND CURDATE()";
  const BASE_SQL = `FROM logbooks l JOIN visits v ON v.id = l.visit_id WHERE ${FROM}`;
  sql("INSERT INTO products (kode_barang, nama_produk, jenis, satuan, harga, status_aktif) VALUES ('UJI-LP-001', 'UJI PRODUK TIDAK TERJUAL', 'Jual', 'pcs', 10000, 1)");
  sql("INSERT INTO stores (nama_toko, kode, kota_id, retailer_id, status_aktif, unit) SELECT 'TOKO UJI NONAKTIF LP', 'UJI-LP-NA', kota_id, retailer_id, 0, 'lapangan' FROM stores WHERE unit = 'lapangan' LIMIT 1");
  const INACTIVE = sql("SELECT id FROM stores WHERE kode = 'UJI-LP-NA'");
  const want = { omzet: Math.round(n(`SELECT COALESCE(SUM(l.nilai),0) ${BASE_SQL}`)), trx: n(`SELECT COALESCE(SUM(l.membeli),0) ${BASE_SQL}`), unit: n(`SELECT COALESCE(SUM(l.terjual),0) ${BASE_SQL}`) };
  const prevTrx = n("SELECT COALESCE(SUM(l.membeli),0) FROM logbooks l JOIN visits v ON v.id = l.visit_id WHERE v.tanggal BETWEEN CURDATE() - INTERVAL 13 DAY AND CURDATE() - INTERVAL 7 DAY");

  // ---------------------------------------------------------------- desktop Admin: ringkasan & Harian
  const d = await login('rina.admin@primaderma.id');
  await d.goto(B + '/laporan/penjualan');
  ok(await d.locator('main [data-stat-tile]').count() === 4 && rp(await d.getAttribute('[data-sales-kpi="omzet"] [data-value]', 'title')) === want.omzet
    && rp(await text(d, '[data-sales-kpi="trx"] [data-value]')) === want.trx && rp(await text(d, '[data-sales-kpi="unit"] [data-value]')) === want.unit,
    `Ringkasan 4 angka = LogBook 7 hari (omzet Rp ${want.omzet}, ${want.trx} transaksi, ${want.unit} unit)`);
  ok(new RegExp(': ' + prevTrx.toLocaleString('id-ID') + '$').test(await text(d, '[data-sales-kpi="trx"] [data-prev]')) && /^\d+.+: /.test(await text(d, '[data-sales-kpi="omzet"] [data-prev]')),
    'Tiap angka disertai periode sebelumnya (7 hari tepat sebelumnya): ' + await text(d, '[data-sales-kpi="trx"] [data-prev]'));
  const tokoOpts = await d.$$eval('#lp-toko option[value]:not([value=""])', os => os.map(o => o.value));
  ok(await d.locator('[data-sales-filter] select').count() === 3 && await d.isVisible('[data-range-label]') && await d.isVisible('#lp-ba')
    && await d.isHidden('[data-filter-toggle]') && await d.getAttribute('#lp-dates [data-range]:has-text("7 hari")', 'aria-pressed') === 'true',
    'Saringan: tombol rentang tanggal (bawaan 7 hari aktif) · Kota · Toko · BA (tombol "Toko & BA" hanya di HP)');
  ok(tokoOpts.length === n("SELECT COUNT(*) FROM stores WHERE unit = 'lapangan' AND status_aktif = 1") && !tokoOpts.includes(INACTIVE),
    `Saringan Toko: hanya ${tokoOpts.length} toko aktif (toko nonaktif uji tidak muncul)`);
  ok(await d.isVisible('[data-print]') && await d.isVisible('[data-sales-export]') && /tab=/.test(await d.getAttribute('[data-sales-export]', 'href')) === false,
    'Aksi: Cetak + Ekspor Excel (tab Harian tanpa ?tab)');
  const days = await d.$$eval('[data-sales-day]', rs => rs.map(r => ({ d: r.dataset.salesDay, today: r.hasAttribute('data-today'), muted: r.classList.contains('text-ink-600'), trx: +r.cells[1].innerText.replace(/\D/g, '') })));
  ok(days.length === 7 && days[6].today && days.filter(x => x.today).length === 1 && /hari ini, berjalan/.test(await text(d, '[data-today]')) && days.every((x, i) => !i || x.d > days[i - 1].d),
    'Harian: 7 baris lama → baru, baris hari ini ditandai "hari ini, berjalan"');
  ok(days.every(x => x.muted === (x.trx === 0)) && days.reduce((s, x) => s + x.trx, 0) === want.trx, 'Hari tanpa penjualan diredupkan; jumlah transaksi harian = ringkasan');
  const sold = days.filter(x => x.trx > 0).length;
  ok(new RegExp(`^${sold} dari 7 hari ada penjualan$`).test(await text(d, '[data-sales-days-sold]')) && /^Total 7 hari/.test(await text(d, '[data-sales-total] th')),
    `Kaki tabel: Total 7 hari · ${sold} dari 7 hari ada penjualan`);
  const cum = await d.$$eval('[data-sales-day]', rs => rs.map(r => r.cells[5].innerText.trim()));
  ok(cum[6] === await text(d, '[data-sales-kpi="omzet"] [data-value]'), 'Kumulatif hari terakhir = omzet periode');
  const tabs = await d.$$eval('[data-sales-tab]', as => as.map(a => a.dataset.salesTab + ':' + a.innerText.replace(/\s+/g, ' ').trim()));
  ok(tabs.length === 3 && tabs[0] === 'harian:Harian 7 hari' && new RegExp('^transaksi:Transaksi ' + want.trx.toLocaleString('id-ID') + '$').test(tabs[2])
    && await d.getAttribute('[data-sales-tab="harian"]', 'aria-current') === 'page' && /Ekspor Excel mengikuti lembar ini/.test(await text(d, '[data-sales-hint]')),
    'Tab berangka: ' + tabs.join(' · '));
  let v = await axe(d);
  ok(v.length === 0, 'axe desktop Harian: 0 pelanggaran' + (v.length ? ' — ' + v.join(', ') : ''));

  // ---------------------------------------------------------------- Per produk
  await d.click('[data-sales-tab="produk"]'); await d.waitForURL(/tab=produk/);
  const prods = await d.$$eval('[data-sales-product]', rs => rs.map(r => ({ id: +r.dataset.salesProduct, omzet: +r.cells[4].title.replace(/\D/g, ''), share: +r.querySelector('[data-share]').innerText.replace(/\D/g, '') })));
  const wantProds = n(`SELECT COUNT(DISTINCT li.produk_id) ${BASE_SQL.replace('WHERE', "JOIN logbook_items li ON li.logbook_id = l.id WHERE li.jenis_item = 'Purchase' AND")}`);
  ok(prods.length === wantProds && prods.every((p, i) => !i || prods[i - 1].omzet >= p.omzet) && Math.abs(prods.reduce((s, p) => s + p.share, 0) - 100) <= prods.length,
    `Per produk: ${prods.length} produk terjual, urut omzet terbesar, porsi ± 100%`);
  const activeJual = n("SELECT COUNT(*) FROM products WHERE jenis = 'Jual' AND status_aktif = 1");
  const unsold = activeJual - n(`SELECT COUNT(*) FROM products WHERE jenis = 'Jual' AND status_aktif = 1 AND id IN (${prods.map(p => p.id).join(',') || 0})`);
  if (unsold > 0) {
    ok(new RegExp(`^${unsold} dari ${activeJual} produk jual tidak terjual pada periode ini · Lihat daftar`).test(await text(d, '[data-sales-unsold] summary'))
      && await d.isHidden('[data-sales-unsold-list]'), `Baris produk tidak terjual: ${unsold} dari ${activeJual}, daftar terlipat`);
    await d.click('[data-sales-unsold] summary');
    ok(await d.locator('[data-sales-unsold-list] li').count() === unsold && /UJI PRODUK TIDAK TERJUAL/.test(await text(d, '[data-sales-unsold-list]')),
      'Lihat daftar: nama produk yang tidak terjual tampil');
  } else ok(false, 'Produk uji tidak terjual seharusnya tampil');
  ok(await d.locator('[data-sales-analytics]').count() === prods.length && /periode=pilih/.test(await d.getAttribute('[data-sales-analytics]', 'href')),
    'Nama produk menautkan ke Analitik produk (rentang sama)');
  ok(/Urut menurut omzet/.test(await text(d, '[data-sales-hint]')) && /tab=produk/.test(await d.getAttribute('[data-sales-export]', 'href')), 'Petunjuk "Urut menurut omzet"; tautan ekspor ikut tab');

  // ---------------------------------------------------------------- Transaksi
  await d.click('[data-sales-tab="transaksi"]'); await d.waitForURL(/tab=transaksi/);
  const nTrx = await d.locator('tr[data-trx]').count();
  ok(nTrx === Math.min(want.trx, 200) && (want.trx > 200) === (await d.locator('[data-trx-more]').count() === 1), `Transaksi: ${nTrx} baris (maks. 200, sisanya lewat ekspor)`);
  const first = d.locator('tr[data-trx]').first();
  const id = await first.getAttribute('data-trx');
  const items = n(`SELECT COUNT(*) FROM logbook_items WHERE logbook_id = ${id} AND jenis_item = 'Purchase'`);
  ok(await d.isHidden(`#trx-${id}-items`), 'Rincian produk terlipat sejak awal');
  await first.locator('td').nth(1).click();
  ok(await d.isVisible(`#trx-${id}-items`) && await first.locator('[data-trx-toggle]').getAttribute('aria-expanded') === 'true'
    && await d.locator(`#trx-${id}-items tbody tr`).count() === items, `Klik baris: ${items} produk tampil (aria-expanded=true)`);
  await first.locator('[data-trx-toggle]').click();
  ok(await d.isHidden(`#trx-${id}-items`), 'Klik tombol panah: rincian tertutup lagi');
  const lb = await first.locator('[data-trx-logbook]').getAttribute('href');
  const row = sql(`SELECT CONCAT(v.tanggal, '|', v.store_id, '|', v.ba_id) FROM logbooks l JOIN visits v ON v.id = l.visit_id WHERE l.id = ${id}`).split('|');
  ok(await first.locator('[data-trx-logbook]').innerText() === '#' + id && lb.includes('dari=' + row[0]) && lb.includes('toko=' + row[1]) && lb.includes('ba=' + row[2]),
    'Tautan LogBook #id → Riwayat LogBook hari, toko & BA yang sama');
  v = await axe(d);
  ok(v.length === 0, 'axe desktop Transaksi: 0 pelanggaran' + (v.length ? ' — ' + v.join(', ') : ''));

  // ---------------------------------------------------------------- saringan BA
  const ba = sql(`SELECT v.ba_id FROM logbooks l JOIN visits v ON v.id = l.visit_id WHERE ${FROM} AND l.membeli = 1 GROUP BY v.ba_id ORDER BY COUNT(*) DESC LIMIT 1`);
  const baName = sql(`SELECT nama_lengkap FROM users WHERE id = ${ba}`);
  await d.selectOption('#lp-ba', ba); await d.waitForURL(new RegExp('ba=' + ba));
  const bas = await d.$$eval('tr[data-trx] td:nth-child(4)', ts => [...new Set(ts.map(t => t.innerText.trim()))]);
  ok(/tab=transaksi/.test(d.url()) && bas.length === 1 && bas[0] === baName
    && rp(await text(d, '[data-sales-kpi="trx"] [data-value]')) === n(`SELECT SUM(l.membeli) ${BASE_SQL} AND v.ba_id = ${ba}`), 'Saringan BA: tab tetap, transaksi & ringkasan hanya BA itu');

  // ---------------------------------------------------------------- Ekspor ikut tab
  let x = await xl(d, 'laporan/export');
  ok(x.status === 200 && x.header.join('|') === 'Tanggal|Transaksi|Unit|Omzet (Rp)|Kumulatif (Rp)' && x.rows.length === 8 && /laporan_penjualan_harian_/.test(x.name)
    && +x.rows[7][3] === want.omzet, 'Ekspor Harian: 7 tanggal + baris total (omzet = ringkasan)');
  x = await xl(d, 'laporan/export?tab=produk');
  ok(x.header[0] === 'No.' && x.header.includes('Porsi Omzet (%)') && x.rows.length === prods.length + 1, 'Ekspor Per produk: satu baris per produk + total, kolom porsi');
  x = await xl(d, 'laporan/export?tab=transaksi');
  const lines = n(`SELECT COUNT(*) ${BASE_SQL.replace('WHERE', "JOIN logbook_items li ON li.logbook_id = l.id WHERE li.jenis_item = 'Purchase' AND")}`);
  ok(x.header.join('|') === 'Tanggal|Waktu|No. Order|Kode Barang|Nama Barang|Qty|Harga Jual (Rp)|Nilai (Rp)|Toko|BA|Customer'
    && x.rows.length === lines && x.rows.every(r => +r[5] * +r[6] === +r[7] && /^(\d\d:\d\d)?$/.test(r[1])),
    `Ekspor Transaksi: urutan kolom 28 Des 2026, satu baris per produk per transaksi (${lines} baris), Qty × Harga Jual = Nilai, Waktu teks JJ:MM (bukan desimal 19,3)`);
  x = await xl(d, 'laporan/export?tab=transaksi&ba=' + ba);
  ok(x.rows.length > 0 && x.rows.every(r => r[9] === baName), 'Ekspor mengikuti saringan (BA)');

  // ---------------------------------------------------------------- Manager Retail (migrasi 121): lihat + ekspor, nasional
  const mr = await login('sinta.mr@primaderma.id');
  await mr.goto(B + '/laporan/penjualan');
  const mrX = await xl(mr, 'laporan/export?tab=transaksi');
  ok(await mr.locator('[data-sales-export]').count() === 1 && await mr.locator('#sidebar a[href$="/laporan/penjualan"]').count() === 1
    && mrX.status === 200 && mrX.rows.length === lines && rp(await mr.getAttribute('[data-sales-kpi="omzet"] [data-value]', 'title')) === want.omzet,
    `Manager Retail: menu & halaman Laporan Penjualan, ringkasan nasional sama dengan Admin, ekspor Transaksi ${mrX.rows.length} baris`);
  await mr.context().close();

  // ---------------------------------------------------------------- Cetak
  await d.goto(B + '/laporan/penjualan');
  await d.emulateMedia({ media: 'print' });
  ok(await d.isHidden('#sidebar') && await d.isHidden('[data-sales-filter]') && await d.isHidden('[data-print]') && await d.isVisible('[data-sales-sheet]')
    && await d.locator('main p.print\\:block').isVisible(), 'Cetak: menu, saringan & tombol disembunyikan; keterangan saringan + tabel tercetak');
  await d.emulateMedia({ media: 'screen' });

  // ---------------------------------------------------------------- Rentang tanggal (seperti Riwayat LogBook, 28 Des 2026)
  const DARI = '#lp-dates input[name=dari]', SAMPAI = '#lp-dates input[name=sampai]';
  await d.goto(B + '/laporan/penjualan');
  await d.click('[data-range-label]');
  ok(await d.isVisible(DARI) && await d.inputValue(DARI) === env.today(-6) && await d.inputValue(SAMPAI) === env.today(0)
    && await d.$$eval('#lp-dates [data-range]', b => b.map(x => x.textContent.trim()).join()) === 'Hari ini,7 hari,14 hari,30 hari,Bulan ini',
    'Tombol rentang membuka panel: Hari ini · 7 · 14 · 30 hari · Bulan ini, Dari–Sampai = rentang yang tampil (7 hari)');
  await Promise.all([d.waitForURL(/dari=/), d.click('#lp-dates [data-range]:has-text("14 hari")')]);
  ok(/periode=pilih/.test(d.url()) && await d.locator('[data-sales-day]').count() === 14
    && await d.getAttribute('#lp-dates [data-range]:has-text("14 hari")', 'aria-pressed') === 'true', 'Pilihan cepat "14 hari": 14 baris harian, tombolnya aktif');
  await d.click('[data-range-label]');
  await d.fill(DARI, env.today(-13));
  await d.fill(SAMPAI, env.today(-7));
  await Promise.all([d.waitForURL(/sampai=/), d.click('#lp-dates button[type=submit]')]);
  ok(rp(await text(d, '[data-sales-kpi="trx"] [data-value]')) === prevTrx && await d.locator('[data-sales-day]').count() === 7
    && await d.locator('[data-sales-day][data-today]').count() === 0, `Terapkan 13–7 hari lalu: ${prevTrx} transaksi, 7 baris harian tanpa "hari ini"`);
  ok(/\d/.test(await text(d, '[data-range-label]')) && await d.locator('#lp-dates [data-range][aria-pressed="true"]').count() === 0
    && new RegExp('periode=pilih.*dari=' + env.today(-13)).test(await d.getAttribute('[data-sales-tab="produk"]', 'href'))
    && new RegExp('dari=' + env.today(-13) + '.*sampai=' + env.today(-7)).test(await d.getAttribute('[data-sales-export]', 'href')),
    'Tombol menampilkan rentang pilihan (tanpa pilihan cepat aktif); tab & Ekspor Excel membawa tanggal pilihan');
  await Promise.all([d.waitForURL(/ba=/), d.selectOption('#lp-ba', { index: 1 })]);
  ok(/periode=pilih/.test(d.url()) && await d.inputValue(DARI) === env.today(-13), 'Ganti saringan BA: tanggal pilihan tetap');
  await d.goto(B + `/laporan/penjualan?periode=pilih&dari=${env.today(-3)}&sampai=${env.today(-40)}`);
  ok(await d.inputValue(DARI) === env.today(-40) && await d.inputValue(SAMPAI) === env.today(-3)
    && await d.locator('[data-sales-day]').count() === 38, 'Tanggal terbalik ditukar: 38 hari');
  await d.click('[data-range-label]');
  v = await axe(d);
  ok(v.length === 0, 'axe panel rentang tanggal: 0 pelanggaran' + (v.length ? ' — ' + v.join(', ') : ''));

  // ---------------------------------------------------------------- HP 390
  const m = await login('rina.admin@primaderma.id', { width: 390, height: 844 }, true);
  for (const t of ['harian', 'produk', 'transaksi']) {
    await m.goto(B + '/laporan/penjualan?periode=30&tab=' + t);
    const wide = await m.evaluate(() => { const w = document.querySelector('[data-sales-sheet] [role=region]'); return w.scrollWidth - w.clientWidth; });
    ok(wide <= 1 && await m.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `HP ${t}: tabel muat tanpa geser horizontal`);
  }
  ok(await m.isHidden('[data-print]') && await m.isVisible('[data-sales-export]') && await m.isHidden('#lp-toko') && await m.isVisible('[data-filter-toggle]'),
    'HP: Ekspor tampil, Cetak disembunyikan; Toko & BA terlipat di balik tombol');
  await m.click('[data-filter-toggle]');
  ok(await m.isVisible('#lp-toko') && await m.isVisible('#lp-ba'), 'HP: tombol "Toko & BA" membuka saringan');
  const tiles = await m.$$eval('[data-stat-tile]', ts => ts.map(t => Math.round(t.getBoundingClientRect().top)));
  ok(tiles[0] === tiles[1] && tiles[2] === tiles[3] && tiles[2] > tiles[0], 'HP: ringkasan 2 × 2');
  await m.locator('tr[data-trx]').first().locator('td').nth(1).click();
  ok(await m.locator('tr[data-trx-items]:not(.hidden) a', { hasText: 'Buka LogBook #' }).isVisible(), 'HP: rincian transaksi memuat "Buka LogBook #id"');
  v = await axe(m);
  ok(v.length === 0, 'axe HP Transaksi: 0 pelanggaran' + (v.length ? ' — ' + v.join(', ') : ''));
  await m.goto(B + `/laporan/penjualan?periode=pilih&dari=${env.today(-10)}&sampai=${env.today(-1)}`);
  await m.click('[data-range-label]');
  const panel = await m.$eval('#lp-dates', e => { const r = e.getBoundingClientRect(); return r.left >= 0 && r.right <= innerWidth; });
  ok(await m.isVisible('#lp-dates input[name=dari]') && panel && await m.isHidden('#lp-toko')
    && await m.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'HP: panel rentang tanggal muat di layar (Toko & BA terlipat), tanpa geser horizontal');

  // ---------------------------------------------------------------- TL: wilayah & tab tak dikenal
  const tl = await login('bayu.tl@primaderma.id');
  await tl.goto(B + '/laporan/penjualan?tab=salah&ba=99999');
  const tlBas = await tl.$$eval('#lp-ba option[value]:not([value=""])', os => os.map(o => o.value));
  const inRegion = tlBas.length ? n(`SELECT COUNT(DISTINCT u.id) FROM users u JOIN user_cities uc ON uc.user_id = u.id WHERE u.id IN (${tlBas.join(',')})
    AND uc.kota_id IN (SELECT kota_id FROM user_cities WHERE user_id = (SELECT id FROM users WHERE email = 'bayu.tl@primaderma.id'))`) : 0;
  ok(await tl.getAttribute('[data-sales-tab="harian"]', 'aria-current') === 'page' && tlBas.length > 0 && inRegion === tlBas.length
    && rp(await text(tl, '[data-sales-kpi="trx"] [data-value]')) === 0, 'TL: tab tak dikenal → Harian; pilihan BA hanya di wilayahnya; BA luar wilayah → kosong');

  sql(`DELETE FROM stores WHERE id = ${INACTIVE}`);
  console.log('\nJS errors: ' + (errors.length ? errors.join('\n') : 'none'));
  if (errors.length) failures++;
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

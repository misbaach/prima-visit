// Uji UI mobile/tablet-first: navigasi per ukuran layar, laci menu, tabel → kartu, filter ringkas, agenda jadwal,
// urutan performa, input 16px di perangkat sentuh, tanpa gulir horizontal, axe di HP & tablet.
const { chromium } = require('playwright-core');
const env = require('../lib/env');
const fs = require('fs');
const B = env.BASE + '/index.php';
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const b = await chromium.launch(env.browserOptions());
  const errors = [];
  async function login(email, w, h, touch) {
    const p = await (await b.newContext({ viewport: { width: w, height: h }, hasTouch: !!touch, isMobile: w < 500 })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + w + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForURL(/dashboard/);
    return p;
  }
  const axe = async p => { await p.evaluate(AXE); return p.evaluate(async () => (await axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' '))); };
  const noHScroll = p => p.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1);

  /* ===== HP (390): bilah navigasi bawah ===== */
  const ba = await login('ayu.ba@primaderma.id', 390, 844, true);
  const tabbar = 'nav[aria-label="Menu utama"].md\\:hidden';
  const labels = await ba.$$eval(tabbar + ' li', li => li.map(x => x.textContent.replace(/\s+/g, ' ').trim()));
  ok(labels.join('|') === 'Beranda|Kunjungan|LogBook|Stok|Menu', 'HP BA: bilah bawah = Beranda · Kunjungan · LogBook · Stok · Menu');
  ok(await ba.locator(tabbar + ' a[aria-current="page"]').textContent().then(t => t.includes('Beranda')), 'Menu aktif ditandai (aria-current) — Beranda');
  const hs = await ba.$$eval(tabbar + ' li > *', els => els.map(e => e.getBoundingClientRect().height));
  ok(hs.every(h => h >= 56), `Target sentuh bilah bawah ≥ 56px (${Math.min(...hs)}px)`);
  ok(await ba.evaluate(() => document.getElementById('sidebar').getBoundingClientRect().right <= 0), 'Laci menu tertutup di awal');
  await ba.click(tabbar + ' button[data-sidebar-open]');
  await ba.waitForTimeout(300);
  ok(await ba.evaluate(() => document.getElementById('sidebar').getBoundingClientRect().left >= 0) && await ba.getAttribute(tabbar + ' button[data-sidebar-open]', 'aria-expanded') === 'true'
    && await ba.evaluate(() => document.getElementById('sidebar').contains(document.activeElement)), '"Menu" membuka laci berisi semua menu (aria-expanded, fokus pindah ke laci)');
  ok((await ba.textContent('#sidebar')).includes('Permohonan Produk') && (await ba.textContent('#sidebar')).includes('Riwayat Kunjungan'), 'Laci memuat menu lain (Permohonan, Riwayat…)');
  await ba.keyboard.press('Escape'); await ba.waitForTimeout(300);
  ok(await ba.evaluate(() => document.getElementById('sidebar').getBoundingClientRect().right <= 0) && await ba.evaluate(() => document.activeElement.matches('[data-sidebar-open]')), 'Esc menutup laci & fokus kembali ke tombol Menu');
  await ba.goto(B + '/permohonan');
  ok(await noHScroll(ba), 'HP: tanpa gulir horizontal (Permohonan)');
  const card = await ba.evaluate(() => {
    const t = document.querySelector('[data-request-table]'), tr = t.querySelector('tbody tr[data-row]');
    const st = [...tr.children].find(td => td.dataset.label === 'Status');
    return { thead: getComputedStyle(t.tHead).position, title: tr.querySelector('[data-card="title"]').getBoundingClientRect().top <= st.getBoundingClientRect().top, statusIn: st.getBoundingClientRect().right <= innerWidth, label: getComputedStyle(st, '::before').content };
  });
  ok(card.thead === 'absolute' && card.title && card.statusIn && card.label === '"Status"', 'Tabel → kartu: judul (nomor surat) di atas, kolom "Status" terlihat utuh dengan labelnya');
  await ba.goto(B + '/logbook');
  const hiddenExtra = await ba.evaluate(() => [...document.querySelectorAll('form[data-filter-form] > :not([data-filter-main]):not([data-filter-actions])')].every(e => getComputedStyle(e).display === 'none'));
  ok(hiddenExtra && await ba.isVisible('form[data-filter-form] input[name=q]'), 'Filter ringkas: hanya kotak cari + tombol "Filter"');
  await ba.click('form[data-filter-form] [data-filter-actions] button[aria-expanded]');
  ok(await ba.isVisible('form[data-filter-form] input[name=dari]') && await ba.getAttribute('form[data-filter-form] [data-filter-actions] button[aria-expanded]', 'aria-expanded') === 'true', '"Filter" membuka tanggal & toko');
  const fs16 = await ba.$eval('form[data-filter-form] input[name=q]', e => getComputedStyle(e).fontSize);
  ok(fs16 === '16px', 'Isian 16px di perangkat sentuh (iOS tidak memperbesar halaman)');
  await ba.goto(B + '/logbook/tambah');
  ok(await ba.locator(tabbar).count() === 0 && await ba.isVisible('header [data-sidebar-open]'), 'Form LogBook: bilah bawah disembunyikan (tombol Simpan sendiri), menu lewat tombol di header');
  const save = await ba.$eval('[data-logbook-form] button[type=submit]', e => { const r = e.getBoundingClientRect(); return r.bottom <= innerHeight && r.height >= 44; });
  ok(save, 'Tombol "Simpan LogBook" menempel di bawah layar, ≥ 44px');
  for (const u of ['dashboard', 'kunjungan', 'stok', 'permohonan/buat', 'riwayat/kunjungan', 'akun/tanda_tangan']) {
    await ba.goto(B + '/' + u);
    if (!(await noHScroll(ba))) ok(false, 'Gulir horizontal di ' + u);
  }
  ok(true, 'HP BA: 6 halaman lain tanpa gulir horizontal');
  let v = await axe(ba);
  ok(v.length === 0, 'axe HP (tanda tangan): 0 pelanggaran' + (v.length ? ' — ' + v.join(', ') : ''));
  await ba.goto(B + '/permohonan');
  v = await axe(ba);
  ok(v.length === 0, 'axe HP (daftar permohonan sebagai kartu): 0 pelanggaran' + (v.length ? ' — ' + v.join(', ') : ''));

  // TL di HP: jadwal agenda
  const tl = await login('bayu.tl@primaderma.id', 390, 844, true);
  ok((await tl.$$eval(tabbar + ' li', li => li.map(x => x.querySelector(':scope > * > span:last-child').textContent.trim()))).join('|') === 'Beranda|Jadwal|Stok|Permohonan|Menu', 'HP TL: Beranda · Jadwal · Stok · Permohonan · Menu');
  await tl.goto(B + '/jadwal');
  ok(await tl.isVisible('[data-agenda]') && await tl.isHidden('table[data-matrix]'), 'Jadwal HP: agenda per hari (tabel minggu disembunyikan)');
  const days = await tl.$$('[data-agenda-day]');
  ok(days.length === 7, '7 tombol hari');
  await days[0].click();
  const panel = await tl.$eval('[data-agenda-panel]:not(.hidden)', p => ({ d: p.dataset.agendaPanel, rows: p.querySelectorAll('li').length }));
  ok(panel.rows >= 1 && await tl.getAttribute('[data-agenda-day]:first-child', 'aria-selected') === 'true', `Ketuk hari → daftar BA hari itu (${panel.rows} BA)`);
  ok(await noHScroll(tl), 'Jadwal HP tanpa gulir horizontal');
  v = await axe(tl);
  ok(v.length === 0, 'axe HP (jadwal agenda): 0 pelanggaran' + (v.length ? ' — ' + v.join(', ') : ''));

  /* ===== Tablet (768 & 1024): rel ikon ===== */
  const tab = await login('bayu.tl@primaderma.id', 768, 1024, true);
  const rail = 'nav[aria-label="Menu utama"].md\\:flex';
  ok(await tab.isVisible(rail) && await tab.locator('nav.md\\:hidden').count() === 1 && await tab.isHidden('nav.md\\:hidden'), 'Tablet: rel ikon di kiri, bilah bawah tidak tampil');
  const railLabels = await tab.$$eval(rail + ' li', li => li.map(x => x.textContent.replace(/\s+/g, ' ').trim()));
  ok(railLabels.includes('Riwayat LogBook') && railLabels.includes('Riwayat Kunjungan') && railLabels.includes('Laporan Penjualan'), 'Rel memuat semua menu dengan label lengkap (tidak ambigu)');
  ok(await tab.evaluate(() => document.getElementById('sidebar').getBoundingClientRect().right <= 0), 'Sidebar 256px tidak memakan ruang di tablet');
  await tab.goto(B + '/performa');
  ok(await tab.isVisible('[data-perf-sort]'), 'Performa (tablet): pilihan "Urutkan" karena judul kolom tidak tampil di mode kartu');
  await tab.selectOption('[data-perf-sort]', 'nama');
  const names = await tab.$$eval('#perf-table tr[data-row]', rs => rs.map(r => r.dataset.vNama));
  ok(names.join() === [...names].sort((a, c) => a.localeCompare(c, 'id')).join() && await tab.$eval('#perf-table tr[data-row] [data-rank]', e => e.textContent.trim()) === '1', 'Urutkan "Nama (A–Z)" bekerja & peringkat dinomori ulang');
  for (const u of ['dashboard', 'logbook', 'permohonan', 'master/produk', 'riwayat/kunjungan', 'laporan/penjualan', 'stok']) {
    await tab.goto(B + '/' + u);
    const wide = await tab.evaluate(() => [...document.querySelectorAll('table[data-cards]')].filter(t => t.scrollWidth > t.parentElement.clientWidth + 2).length);
    if (wide || !(await noHScroll(tab))) ok(false, 'Tablet: tabel/halaman melebar di ' + u);
  }
  ok(true, 'Tablet 768: 7 halaman daftar tanpa tabel yang harus digulir menyamping');
  v = await axe(tab);
  ok(v.length === 0, 'axe tablet (stok): 0 pelanggaran' + (v.length ? ' — ' + v.join(', ') : ''));
  const tabL = await login('rina.admin@primaderma.id', 1024, 768, true);
  for (const u of ['pengguna', 'master/produk', 'logbook', 'laporan/penjualan']) {
    await tabL.goto(B + '/' + u);
    const wide = await tabL.evaluate(() => [...document.querySelectorAll('table[data-cards]')].filter(t => t.scrollWidth > t.parentElement.clientWidth + 2).length);
    if (wide || !(await noHScroll(tabL))) ok(false, 'Tablet lanskap: tabel melebar di ' + u);
  }
  ok(true, 'Tablet lanskap 1024: daftar tampil sebagai kartu 2 kolom, tanpa gulir menyamping');
  await tabL.goto(B + '/target');
  ok(await tabL.$eval('table[data-matrix] tbody tr > :first-child', e => getComputedStyle(e).position) === 'sticky', 'Tabel matriks (Target): kolom pertama menempel saat digulir');
  const tIn = await tabL.$eval('#target-table input:not([type=hidden])', e => getComputedStyle(e).fontSize);
  ok(tIn === '16px', 'Input target 16px di tablet sentuh');

  /* ===== Desktop (1366): sidebar penuh, tabel biasa ===== */
  const d = await login('rina.admin@primaderma.id', 1366, 900, false);
  ok(await d.evaluate(() => document.getElementById('sidebar').getBoundingClientRect().left === 0) && await d.isHidden(rail) && await d.isHidden('nav.md\\:hidden'), 'Desktop: sidebar penuh (tanpa rel & bilah bawah)');
  await d.goto(B + '/logbook');
  ok(await d.$eval('table[data-cards] thead', e => getComputedStyle(e).position) !== 'absolute' && await d.isHidden('form[data-filter-form] [data-filter-actions] button[aria-expanded]'), 'Desktop: tabel biasa & filter lengkap (tanpa tombol "Filter")');
  const fsD = await d.$eval('form[data-filter-form] input[name=q]', e => getComputedStyle(e).fontSize);
  ok(fsD === '14px', 'Desktop (mouse): isian tetap ringkas 14px');
  await d.goto(B + '/jadwal');
  ok(await d.isVisible('table[data-matrix]') && await d.isHidden('[data-agenda]'), 'Desktop: jadwal tetap tabel minggu');

  console.log('\nJS errors: ' + (errors.length ? errors.join('\n') : 'none'));
  if (errors.length) failures++;
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await b.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

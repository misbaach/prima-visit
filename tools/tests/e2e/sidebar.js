// Redesign sidebar (24 Des 2026; config/menu.php, layouts/_sidebar.php, assets/js/sidebar.js): bagian per unit kerja dengan judul,
// bagian terlipat di kaki sidebar (Data Master, Akun & Akses) + Pengaturan, submenu Analitik PDC, sidebar ciut 72px di desktop
// (tooltip, flyout, pemilih unit pindah ke topbar, status diingat lewat cookie), kotak cari dengan saran menu, laci HP.
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, w = 1366, h = 900, touch = false) {
    const ctx = await browser.newContext({ viewport: { width: w, height: h }, hasTouch: touch, isMobile: w < 500 });
    const p = await ctx.newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await env.afterLogin(p);
    return p;
  }
  const axe = async p => { await p.evaluate(AXE); return p.evaluate(async () => (await axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' '))); };
  const headings = p => p.$$eval('#sidebar [data-sb-heading]', hs => hs.map(h => h.textContent.trim()));
  const folds = p => p.$$eval('#sidebar [data-sb-fold] > summary [data-sb-text]', s => s.map(x => x.textContent.trim()));
  const path = p => new URL(p.url()).pathname.replace(/^.*index\.php/, '');
  const width = p => p.evaluate(() => Math.round(document.getElementById('sidebar').getBoundingClientRect().width));
  const ADMIN = 'rina.admin@primaderma.id';
  let v;
  env.sql(`UPDATE users SET unit_terakhir = 'retail' WHERE email = '${ADMIN}'`);

  // ---------------------------------------------------------------- Admin Retail: bagian, kaki sidebar, pemilih unit
  const ad = await login(ADMIN);
  ok((await headings(ad)).join('|') === 'Tim Lapangan|Pelanggan|Produk & Stok|Kinerja', 'Retail: judul bagian Tim Lapangan, Pelanggan, Produk & Stok, Kinerja');
  ok((await folds(ad)).join('|') === 'Analitik|Data Master|Akun & Akses'
    && await ad.locator('#sidebar [data-sb-bottom] [data-sb-list] a[href$="/pengaturan"]').count() === 1,
    'Analitik bersubmenu (satu daftar dengan PDC, PR 8A); kaki sidebar: Data Master & Akun & Akses (terlipat) + Pengaturan');
  ok(await ad.locator('#sidebar [data-sb-fold]:not([open])').count() === 3 && await ad.isHidden('#sidebar a[href$="master/toko"]'),
    'Bagian terlipat tertutup bila halaman aktif bukan di dalamnya');
  ok(await ad.isVisible('#sidebar [data-unit-switch] [data-unit="pdc"]') && await ad.isHidden('header [data-unit-switch]'),
    'Sidebar lebar: pemilih unit di bawah logo, topbar tanpa pemilih');
  await ad.click('#sidebar [data-sb-fold] > summary >> text=Data Master');
  ok(await ad.isVisible('#sidebar a[href$="master/toko"]'), 'Klik "Data Master" membuka isinya di tempat');
  await ad.goto(B + '/master/toko');
  const toko = ad.locator('#sidebar a[href$="master/toko"]');
  ok(await ad.locator('#sidebar [data-sb-fold][open] > summary >> text=Data Master').count() === 1 && await toko.getAttribute('aria-current') === 'page'
    && await toko.locator('span.bg-accent').count() === 1, 'Halaman Toko: bagian Data Master terbuka, item aktif (aria-current + bilah aksen)');

  // ---------------------------------------------------------------- kotak cari: saran menu + cari LogBook
  await ad.fill('#cari-global', 'stok');
  const opts = await ad.$$eval('#cari-saran [role=option]', os => os.map(o => o.textContent.trim()));
  ok(await ad.getAttribute('#cari-global', 'aria-expanded') === 'true' && opts.some(o => o.startsWith('Stok Toko')) && opts.some(o => o.startsWith('Selisih Stok'))
    && /Cari “stok”di Riwayat LogBook/.test(opts[opts.length - 1]), 'Cari "stok": saran menu Stok Toko & Selisih Stok + cari di Riwayat LogBook');
  await ad.fill('#cari-global', 'sto');
  ok(!(await ad.textContent('#cari-saran')).includes('Data Customer'), 'Saran mencocokkan awal kata: "sto" tidak memunculkan Data Customer');
  await ad.fill('#cari-global', 'toko');
  ok((await ad.$$eval('#cari-saran a[role=option]', os => os.map(o => o.textContent.trim()))).includes('TokoData Master'), 'Saran item terlipat menyebut bagiannya (Toko · Data Master)');
  await ad.fill('#cari-global', 'stok toko');
  await ad.press('#cari-global', 'ArrowDown');
  await Promise.all([ad.waitForURL(/\/stok$/), ad.press('#cari-global', 'Enter')]);
  ok(path(ad) === '/stok', 'Panah bawah + Enter membuka menu yang disarankan (/stok)');
  await ad.keyboard.press('/');
  ok(await ad.evaluate(() => document.activeElement.id) === 'cari-global', 'Tombol "/" memfokuskan kotak cari');
  await ad.fill('#cari-global', 'zzqx');
  ok(await ad.locator('#cari-saran a[role=option]').count() === 0 && await ad.locator('#cari-saran button[role=option]').count() === 1, 'Tanpa menu cocok: hanya "Cari … di Riwayat LogBook"');
  await Promise.all([ad.waitForURL(/logbook\?q=zzqx/), ad.press('#cari-global', 'Enter')]);
  ok(/\/logbook$/.test(path(ad)), 'Enter = cari LogBook (?q=)');

  // ---------------------------------------------------------------- sidebar ciut: rel ikon, tooltip, flyout, cookie
  await ad.goto(B + '/dashboard');
  ok(await width(ad) === 256 && await ad.getAttribute('[data-sidebar-collapse]', 'aria-expanded') === 'true', 'Desktop: sidebar lebar 256px (bawaan)');
  const stokTop = () => ad.$eval('#sidebar a[href$="/stok"]', e => Math.round(e.getBoundingClientRect().top));
  const topWide = await stokTop(), unitsH = await ad.$eval('#sidebar [data-sb-units]', e => Math.round(e.getBoundingClientRect().height));
  await ad.click('[data-sidebar-collapse]');
  const fading = await ad.evaluate(() => [document.documentElement.classList.contains('sb-anim'), document.querySelector('#sidebar').getBoundingClientRect().width]);
  ok(fading[0] && fading[1] > 200, 'Transisi ciut: teks memudar dulu (html.sb-anim), lebar belum berubah');
  await ad.waitForTimeout(700);
  ok(await width(ad) === 72 && await ad.getAttribute('[data-sidebar-collapse]', 'aria-label') === 'Lebarkan menu'
    && await ad.evaluate(() => document.querySelector('[data-shell]').getBoundingClientRect().left === 0 && parseInt(getComputedStyle(document.querySelector('[data-shell]')).paddingLeft) === 72),
    'Tombol ciut: sidebar 72px, konten bergeser');
  ok(!await ad.evaluate(() => document.documentElement.classList.contains('sb-anim')), 'Transisi selesai: html.sb-anim dilepas');
  ok(await ad.$eval('#sidebar [data-sb-heading] >> nth=0', h => getComputedStyle(h).color === 'rgba(0, 0, 0, 0)' && h.getBoundingClientRect().height > 20)
    && await ad.isVisible('header [data-unit-switch]') && await ad.isHidden('#sidebar [data-unit-switch]'),
    'Sidebar ciut: judul bagian → garis di tempat yang sama, pemilih unit pindah ke topbar');
  const topCiut = await stokTop();
  ok(Math.abs(topWide - unitsH - topCiut) <= 1 && await ad.$eval('#sidebar [data-sb-units]', e => e.getBoundingClientRect().height === 0),
    `Ikon menu hanya naik setinggi pemilih unit yang menyusut — judul bagian tidak menggeser (${topWide} − ${unitsH} → ${topCiut} px)`);
  await ad.hover('#sidebar a[href$="/stok"]');
  const tip = await ad.evaluate(() => { const t = [...document.body.children].find(e => e.matches('div.fixed.bg-ink-900')); return t && !t.classList.contains('hidden') ? t.textContent : ''; });
  ok(tip === 'Stok Toko', 'Sorot ikon: tooltip label "' + tip + '"');
  ok(await ad.$eval('#sidebar a[href$="/stok"] [data-sb-text]', e => e.getBoundingClientRect().width <= 1), 'Label disembunyikan secara visual (tetap terbaca pembaca layar)');
  const masterFold = ad.locator('#sidebar [data-sb-fold]:has(a[href$="master/toko"]) > summary');
  await masterFold.scrollIntoViewIfNeeded(); await ad.waitForTimeout(150);   // nav bisa bergulir; gulir menutup flyout (sidebar.js reset)
  await masterFold.click();
  const fly = ad.locator('[data-sb-flyout]');
  ok(await fly.isVisible() && /Data Master/.test(await fly.locator('p').textContent()) && await fly.locator('a[href$="master/toko"]').count() === 1
    && await ad.isHidden('#sidebar [data-sb-fold]:has(a[href$="master/toko"]) [data-sb-sub]'), 'Klik "Data Master" saat ciut: flyout berisi Kota, Retailer, Toko, …');
  await ad.keyboard.press('Escape');
  ok(await fly.isHidden(), 'Escape menutup flyout');
  v = await axe(ad);
  ok(v.length === 0, 'axe (sidebar ciut): 0 pelanggaran' + (v.length ? ' — ' + v.join(', ') : ''));
  await ad.reload();
  ok(await ad.evaluate(() => document.documentElement.classList.contains('sb-ciut')) && await width(ad) === 72, 'Muat ulang: tetap ciut (cookie pf_sidebar dibaca server)');
  await ad.click('[data-sidebar-collapse]');
  await ad.waitForTimeout(700);
  ok(await width(ad) === 256 && (await ad.context().cookies()).some(c => c.name === 'pf_sidebar' && c.value === 'lebar'), 'Tombol lagi: kembali lebar, diingat');

  // ---------------------------------------------------------------- Primaderma Center: bagian & submenu Analitik
  await Promise.all([ad.waitForURL(/\/pdc$/), ad.click('#sidebar [data-unit-switch] [data-unit="pdc"]')]);
  ok((await headings(ad)).join('|') === 'Pelanggan|Rapikan Data|Penjualan' && (await folds(ad)).join('|') === 'Analitik|Akun & Akses',
    'PDC: judul Pelanggan, Rapikan Data, Penjualan; Analitik & Akun & Akses terlipat');
  ok(await ad.locator('#sidebar [data-sb-bottom] a[href$="pdc/pengaturan"]').count() === 1 && await ad.locator('#sidebar a[href$="/pengaturan"]').count() === 1,
    'PDC: kaki sidebar Pengaturan PDC (Pengaturan umum lewat kartu Umum di halaman itu)');
  await ad.goto(B + '/pdc/analitik/transaksi');
  const child = ad.locator('#sidebar [data-sb-fold][open] a[aria-current="page"]');
  ok(await child.count() === 1 && (await child.textContent()).trim() === 'Transaksi' && await ad.locator('#sidebar [data-sb-fold][open] [data-sb-sub] a').count() === 9,
    'Analitik transaksi: submenu terbuka, "Transaksi" aktif (9 submenu, termasuk Toko & tim & Siklus & paket)');
  await ad.goto(B + '/pdc/analitik');
  ok((await ad.textContent('#sidebar [data-sb-fold][open] a[aria-current="page"]')).trim() === 'Produk' && /Produk/.test(await ad.textContent('[data-an-tab="produk"]'))
    && /Profil kulit/.test(await ad.textContent('[data-an-tab="kulit"]')), 'Analitik barang: submenu "Produk" aktif; label tab sama (Produk, Profil kulit)');
  await ad.goto(B + '/pdc/analitik/follow-up');
  ok((await ad.textContent('#sidebar [data-sb-fold][open] a[aria-current="page"]')).trim() === 'Transaksi',
    'Buat follow up dari filter PDC: submenu "Transaksi" tetap aktif (PR 8B)');
  ok(/\/customer$/.test(await ad.getAttribute('[data-menu-search]', 'action')) && /menu/.test(await ad.getAttribute('#cari-global', 'placeholder')),
    'PDC: kotak cari mencari Data Customer + menu');
  await Promise.all([ad.waitForURL(/\/dashboard$/), ad.click('#sidebar [data-unit-switch] [data-unit="retail"]')]);

  // ---------------------------------------------------------------- HP: laci berisi bagian & bagian terlipat
  const hp = await login('bayu.tl@primaderma.id', 390, 844, true);
  await hp.click('nav.md\\:hidden button[data-sidebar-open]');
  await hp.waitForTimeout(400);
  ok(await hp.evaluate(() => document.getElementById('sidebar').getBoundingClientRect().left >= 0) && (await headings(hp)).includes('Pelanggan')
    && await hp.isVisible('#sidebar [data-sb-heading] >> text=Pelanggan'), 'HP: laci menu memuat bagian berjudul');
  const box = await hp.locator('#sidebar a[data-sb-link] >> nth=1').boundingBox();
  ok(box && box.height >= 44, 'HP: target sentuh menu ≥ 44px (' + (box && Math.round(box.height)) + 'px)');
  v = await axe(hp);
  ok(v.length === 0, 'axe HP (laci terbuka): 0 pelanggaran' + (v.length ? ' — ' + v.join(', ') : ''));
  ok(await hp.$eval('#sidebar-overlay', o => getComputedStyle(o).opacity === '1'), 'HP: lapisan gelap tampil (memudar masuk)');
  await hp.keyboard.press('Escape');
  const mid = await hp.$eval('#sidebar-overlay', o => !o.classList.contains('hidden') && o.classList.contains('opacity-0'));
  await hp.waitForTimeout(450);
  ok(mid && await hp.isHidden('#sidebar-overlay') && await hp.evaluate(() => document.getElementById('sidebar').getBoundingClientRect().right <= 0),
    'HP: tutup laci — lapisan gelap memudar keluar lalu disembunyikan, laci bergeser keluar');

  ok(errors.length === 0, 'Tanpa error JavaScript' + (errors.length ? ' — ' + errors.slice(0, 3).join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

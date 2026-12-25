// Proporsi tata letak: desktop = dua tumpukan kolom (kartu tidak meregang mengikuti tetangganya → tanpa ruang kosong di dasar
// kartu), HP = urutan seksi tetap (order-1..4); bilah filter muat satu baris di 1440; teks bantuan dibatasi lebarnya (max-w-*);
// kontrol ringkas sebaris sama tinggi.
const env = require('../lib/env');
const B = env.BASE + '/index.php';
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, vp, opt) {
    const p = await (await browser.newContext({ viewport: vp, ...(opt || {}) })).newPage();
    p.on('pageerror', e => errors.push(p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await env.afterLogin(p);
    return p;
  }
  // Kartu berbingkai di grid tata letak: jarak dasar kartu ke konten terakhirnya (unsur sticky/fixed diabaikan)
  const emptyCards = p => p.evaluate(() => {
    const out = [];
    for (const card of document.querySelectorAll('main .grid > :is(section, div), main .grid > div > section')) {
      const s = getComputedStyle(card);
      if (s.borderTopWidth === '0px' || !card.offsetParent || card.closest('table')) continue;
      let last = card.getBoundingClientRect().top;
      for (const k of card.querySelectorAll('*')) {
        const r = k.getBoundingClientRect(), ks = getComputedStyle(k);
        if (r.height && r.width && k.offsetParent && !/sticky|fixed/.test(ks.position)) last = Math.max(last, r.bottom);
      }
      const gap = Math.round(card.getBoundingClientRect().bottom - last);
      if (gap > 64) out.push(gap + 'px "' + card.innerText.trim().replace(/\s+/g, ' ').slice(0, 30) + '"');
    }
    return out;
  });
  const order = (p, titles) => p.evaluate(ts => ts.map(t => {
    const h = [...document.querySelectorAll('main h2')].find(x => x.offsetParent && x.innerText.trim().startsWith(t));
    return h ? h.getBoundingClientRect().top : -1;
  }), titles);
  const ascending = ys => ys.every((y, i) => y >= 0 && (i === 0 || y > ys[i - 1]));

  const DASH = ['Entri LogBook per Hari', 'Stok Menipis per Toko', 'LogBook Terbaru', 'Produk Terlaris'];
  const SALES = ['Unit Terjual per Hari', 'Produk Terlaris', 'Performa per Beauty Advisor', 'Sample Terpakai'];

  // ---------------------------------------------------------------- Desktop 1440
  for (const [email, url] of [['rina.admin@primaderma.id', '/dashboard'], ['bayu.tl@primaderma.id', '/dashboard'],
    ['sinta.mr@primaderma.id', '/dashboard'], ['rina.admin@primaderma.id', '/laporan/penjualan']]) {
    const p = await login(email, { width: 1440, height: 900 });
    await p.goto(B + url);
    const e = await emptyCards(p);
    ok(e.length === 0, `Desktop ${email.split('.')[0]} ${url}: tidak ada kartu meregang dengan ruang kosong > 64 px` + (e.length ? ' — ' + e.join(' | ') : ''));
    await p.context().close();
  }
  const desk = await login('rina.admin@primaderma.id', { width: 1440, height: 900 });
  await desk.goto(B + '/laporan/penjualan');
  const cols = await desk.evaluate(() => {
    const [a, b] = ['Unit Terjual per Hari', 'Produk Terlaris'].map(t => [...document.querySelectorAll('main h2')].find(h => h.innerText.trim().startsWith(t)));
    return a && b && Math.abs(a.getBoundingClientRect().top - b.getBoundingClientRect().top) < 40 && b.getBoundingClientRect().left > a.getBoundingClientRect().left;
  });
  ok(cols, 'Desktop Laporan Penjualan: grafik (kiri) & Produk Terlaris (kanan) sejajar di dua kolom');

  for (const url of ['/kunjungan-tl/pantau', '/absensi-pabrik']) {
    await desk.goto(B + url);
    const f = await desk.evaluate(() => {
      const form = document.querySelector('main form[data-filter-form]'), a = form.querySelector('[data-filter-main]'), b = form.querySelector('button[type=submit]');
      return { same: Math.abs(a.getBoundingClientRect().top - b.getBoundingClientRect().top) < 2, wrapH: Math.round(form.getBoundingClientRect().height) };
    });
    ok(f.same, `Desktop 1440 ${url}: tombol Terapkan sebaris dengan isian filter (tinggi bilah ${f.wrapH} px)`);
  }

  // Teks bantuan panjang dibatasi lebarnya (± 65–75 karakter per baris)
  for (const [url, sel, max] of [['/performa', 'main h1 + p', 672], ['/customer', 'main p.border-t > span', 576],
    ['/performa', '[data-perf-note]', 576], ['/pengaturan/pabrik', 'main p.border-t > span', 576]]) {
    await desk.goto(B + url);
    const w = await desk.evaluate(s => { const el = document.querySelector(s); return el ? Math.round(el.getBoundingClientRect().width) : -1; }, sel);
    ok(w > 0 && w <= max, `Desktop ${url}: teks bantuan selebar ${w} px (≤ ${max})`);
  }

  await desk.goto(B + '/target');
  const t = await desk.evaluate(() => {
    const btn = document.querySelector('main [data-apply-all]'), inp = btn && btn.parentElement.querySelector('input');
    return btn && inp ? [Math.round(inp.getBoundingClientRect().height), Math.round(btn.getBoundingClientRect().height)] : [];
  });
  ok(t.length === 2 && t[0] === t[1], `Desktop Target "Isi semua": isian & tombol Terapkan sama tinggi (${t.join(' / ')} px)`);

  await desk.goto(B + '/performa?urut=konsumen');
  ok(await desk.evaluate(() => [...document.querySelectorAll('[data-perf-list] [data-row] [data-value]')].every(v => v.getBoundingClientRect().height < 32)),
    'Desktop Performa: angka di daftar peringkat satu baris (tidak terlipat)');

  // Ubin KPI (stat_tile): angka selalu tabular, subteks berjarak sama di semua halaman
  const tiles = [];
  for (const url of ['/laporan/penjualan', '/laporan/kiriman', '/penugasan-ba', '/stok/rekap-selisih', '/target', '/customer']) {
    await desk.goto(B + url);
    tiles.push(await desk.evaluate(u => [...document.querySelectorAll('main [data-stat-tile]')].map(t => {
      const [, val, ...sub] = t.children;
      const bad = !getComputedStyle(val).fontVariantNumeric.includes('tabular-nums')
        || sub.some(s => s.tagName === 'P' && getComputedStyle(s).marginTop !== '4px');
      return bad ? u + ' "' + t.innerText.trim().replace(/\s+/g, ' ').slice(0, 30) + '"' : '';
    }).concat(document.querySelectorAll('main [data-stat-tile]').length ? [] : [u + ': tanpa ubin']), url));
  }
  const badTiles = tiles.flat().filter(Boolean);
  ok(badTiles.length === 0, 'Ubin KPI di 6 halaman: angka tabular & jarak subteks seragam' + (badTiles.length ? ' — ' + badTiles.join(' | ') : ''));

  // ---------------------------------------------------------------- HP 390: urutan seksi tetap
  const phone = await login('rina.admin@primaderma.id', { width: 390, height: 844 }, { hasTouch: true, isMobile: true });
  await phone.goto(B + '/dashboard');
  let ys = await order(phone, DASH);
  ok(ascending(ys), 'HP Dashboard: grafik → Stok Menipis → LogBook Terbaru → Produk Terlaris — ' + ys.map(Math.round).join(' / '));
  await phone.goto(B + '/laporan/penjualan');
  ys = await order(phone, SALES);
  ok(ascending(ys), 'HP Laporan Penjualan: grafik → Produk Terlaris → Performa BA → Sample Terpakai — ' + ys.map(Math.round).join(' / '));
  ok(await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'HP Laporan Penjualan: tanpa geser horizontal');

  await phone.goto(B + '/master/produk');
  const m = await phone.evaluate(() => {
    const tr = document.querySelector('main table[data-cards] tbody tr');
    const more = [...tr.querySelectorAll(':scope > td[data-card="more"]')];
    return { more: more.length, shown: more.filter(td => getComputedStyle(td).display !== 'none').length, h: Math.round(tr.getBoundingClientRect().height) };
  });
  ok(m.more === 3 && m.shown === 0, `HP Master Produk: kode, harga & stok minimum terlipat di "Info lainnya" (kartu ${m.h} px)`);

  ok(errors.length === 0, 'Tanpa error JavaScript' + (errors.length ? ' — ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

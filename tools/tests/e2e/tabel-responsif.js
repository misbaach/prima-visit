// Tabel responsif (table[data-cards], app.css + app.js): HP & tablet = kartu dengan kolom sekunder (<th data-card="more">)
// terlipat di balik "Info lainnya" — sebaris dengan tombol aksi, target sentuh ≥ 44 px; desktop = tabel penuh, bila lebih lebar
// dari wadah: kolom pertama menempel & tepi kanan memudar (data-overflow / data-more-left / data-more-right pada wadah).
const env = require('../lib/env');
const B = env.BASE + '/index.php';
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(vp, opt) {
    const p = await (await browser.newContext({ viewport: vp, ...(opt || {}) })).newPage();
    p.on('pageerror', e => errors.push(p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', 'rina.admin@primaderma.id'); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await env.afterLogin(p);
    return p;
  }
  // Keadaan kartu pertama: sel sekunder tampil?, label, tombol, posisi tombol aksi
  const card = p => p.evaluate(() => {
    const tr = document.querySelector('main table[data-cards] tbody tr');
    const more = [...tr.querySelectorAll(':scope > td[data-card="more"]')];
    const btn = tr.querySelector('[data-card-toggle]'), act = tr.querySelector('td[data-card="actions"] > :is(a, button):not([data-card-toggle])');
    const r = el => el && el.getBoundingClientRect();
    return {
      more: more.length, shown: more.filter(td => getComputedStyle(td).display !== 'none').length,
      labels: more.map(td => td.dataset.label).join('|'), text: btn && btn.textContent, expanded: btn && btn.getAttribute('aria-expanded'),
      btnH: btn ? Math.round(r(btn).height) : 0, btnShown: !!btn && getComputedStyle(btn).display !== 'none',
      sameRow: !!(btn && act) && Math.abs(r(btn).top - r(act).top) < 2, height: Math.round(r(tr).height),
    };
  });
  const noHScroll = p => p.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1);

  // ---------------------------------------------------------------- HP: kartu terlipat
  const phone = await login({ width: 390, height: 844 }, { hasTouch: true, isMobile: true });
  await phone.goto(B + '/customer');
  let c = await card(phone);
  ok(c.more === 2 && c.shown === 0 && c.text === 'Info lainnya (2)' && c.expanded === 'false',
    'HP Data Customer: 2 kolom sekunder terlipat, tombol "Info lainnya (2)" — ' + JSON.stringify(c));
  ok(c.btnH >= 44 && c.sameRow, `HP: tombol Info lainnya ≥ 44 px & sebaris dengan tombol Detail (${c.btnH} px)`);
  const closedH = c.height;
  await phone.click('main table[data-cards] tbody tr:first-child [data-card-toggle]');
  c = await card(phone);
  ok(c.shown === 2 && c.labels === 'Bergabung|Kunjungan' && c.expanded === 'true' && c.text === 'Sembunyikan' && c.height > closedH,
    'Buka: kolom sekunder tampil dengan labelnya, aria-expanded=true, tombol "Sembunyikan"');
  await phone.click('main table[data-cards] tbody tr:first-child [data-card-toggle]');
  c = await card(phone);
  ok(c.shown === 0 && c.expanded === 'false' && c.height === closedH, 'Tutup lagi: kartu kembali ke tinggi semula');
  ok(await phone.evaluate(() => document.querySelectorAll('main table[data-cards] tbody tr[data-card-open]').length) === 0, 'Kartu lain tidak ikut terbuka');

  await phone.request.get(B + '/laporan/export');   // satu baris Log Ekspor (tabel kartu tanpa kolom aksi)
  for (const url of ['/permohonan', '/pengguna/log_ekspor']) {   // /pengguna: kartu per role (revisi UI 26 Des 2026, uji pengguna-ui)
    await phone.goto(B + url);
    c = await card(phone);
    ok(c.more > 0 && c.shown === 0 && c.btnShown && c.btnH >= 44 && await noHScroll(phone), `HP ${url}: kolom sekunder terlipat, tanpa geser horizontal`);
  }
  // Tanpa kolom aksi (Log Ekspor) → tombol di sel sendiri selebar kartu
  await phone.goto(B + '/pengguna/log_ekspor');
  ok(await phone.evaluate(() => {
    const td = document.querySelector('main table[data-cards] tbody tr td[data-card="toggle"]');
    return !!td && Math.abs(td.querySelector('[data-card-toggle]').offsetWidth - td.offsetWidth) < 2;
  }), 'Tabel tanpa kolom aksi: tombol Info lainnya di sel sendiri, selebar kartu');

  // ---------------------------------------------------------------- tablet: kartu dua kolom tetap terlipat
  const tab = await login({ width: 820, height: 1180 }, { hasTouch: true, isMobile: true });
  await tab.goto(B + '/customer');
  c = await card(tab);
  ok(c.more === 2 && c.shown === 0 && c.sameRow, 'Tablet Data Customer: kolom sekunder terlipat, tombol sebaris dengan Detail');

  // ---------------------------------------------------------------- desktop: tabel penuh, kolom pertama menempel saat digulir
  const desk = await login({ width: 1280, height: 900 });
  await desk.goto(B + '/customer');
  c = await card(desk);
  ok(c.shown === c.more && !c.btnShown, 'Desktop: semua kolom tampil, tombol Info lainnya tersembunyi');
  await desk.goto(B + '/permohonan');
  const edge = () => desk.evaluate(() => {
    const w = document.querySelector('main table[data-cards]').parentElement, first = w.querySelector('tbody tr > td:first-child');
    return { overflow: w.hasAttribute('data-overflow'), left: w.hasAttribute('data-more-left'), right: w.hasAttribute('data-more-right'),
      sticky: getComputedStyle(first).position, bg: getComputedStyle(first).backgroundColor, max: w.scrollWidth - w.clientWidth };
  });
  let e = await edge();
  if (e.overflow) {
    ok(e.right && !e.left && e.sticky === 'sticky' && !/rgba\(0, 0, 0, 0\)|transparent/.test(e.bg),
      'Desktop 1280 Permohonan lebih lebar: kolom pertama menempel berlatar padat, tepi kanan memudar — ' + JSON.stringify(e));
    await desk.evaluate(() => { const w = document.querySelector('main table[data-cards]').parentElement; w.scrollLeft = w.scrollWidth; });
    await desk.waitForFunction(() => document.querySelector('main table[data-cards]').parentElement.hasAttribute('data-more-left'));
    e = await edge();
    ok(e.left && !e.right, 'Digulir ke ujung: bayangan kolom menempel muncul, tepi kanan tidak lagi memudar');
  } else {
    ok(!e.left && !e.right && e.sticky !== 'sticky', 'Desktop 1280 Permohonan muat: tanpa kolom menempel & tanpa pudar — ' + JSON.stringify(e));
  }
  await desk.setViewportSize({ width: 1920, height: 1000 });
  await desk.waitForFunction(() => !document.querySelector('main table[data-cards]').parentElement.hasAttribute('data-overflow'), null, { timeout: 5000 }).catch(() => {});
  e = await edge();
  ok(!e.overflow && e.sticky !== 'sticky', 'Layar lebar 1920: tabel muat — kolom pertama tidak menempel');

  ok(errors.length === 0, 'Tanpa error JavaScript' + (errors.length ? ' — ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

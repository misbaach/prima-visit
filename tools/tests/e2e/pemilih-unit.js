// Pemilih unit kerja (keputusan 14 Des 2026, docs/keputusan/2026-12-14-pemilih-unit.md, core/Work_unit.php): Admin memilih
// Retail | Primaderma Center di sidebar (desktop) / topbar (HP, tablet) — menu, beranda & menu bawah mengikuti unit; halaman umum (Data Customer, Pengguna)
// di kedua unit; unit dibaca dari halaman yang dibuka (tautan notifikasi selalu benar) dan diingat untuk login berikutnya
// (users.unit_terakhir, migrasi 072). Peran satu unit (BA, TL, tim PDC) tanpa pemilih.
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, viewport = { width: 1280, height: 900 }) {
    const p = await (await browser.newContext({ viewport })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await env.afterLogin(p);
    return p;
  }
  const path = p => new URL(p.url()).pathname.replace(/^.*index\.php/, '');
  const menu = p => p.$$eval('#sidebar nav a[href]', as => as.map(a => new URL(a.href).pathname.replace(/^.*index\.php/, '')));
  const current = p => p.getAttribute('#sidebar [data-unit-switch] [aria-current]', 'data-unit');
  const remembered = email => sql(`SELECT IFNULL(unit_terakhir, '-') FROM users WHERE email = '${email}'`);
  const has = (links, ...want) => want.every(w => links.includes(w));
  const none = (links, ...bad) => bad.every(b => !links.includes(b));
  const ADMIN = 'rina.admin@primaderma.id';
  sql(`UPDATE users SET unit_terakhir = NULL WHERE email = '${ADMIN}'`);

  // ---------------------------------------------------------------- Admin: Retail (bawaan)
  let rina = await login(ADMIN);
  let links = await menu(rina);
  ok(path(rina) === '/dashboard' && await rina.locator('#sidebar [data-unit-switch] [data-unit]').count() === 2 && await current(rina) === 'retail',
    'Admin: pemilih unit Retail | Primaderma Center, bawaan Retail');
  ok(has(links, '/stok', '/master/toko', '/customer', '/pengguna') && none(links, '/pdc'), 'Unit Retail: menu lapangan + Data Customer & Akun, tanpa beranda PDC');

  // ---------------------------------------------------------------- pindah ke Primaderma Center
  await Promise.all([rina.waitForURL(/\/pdc$/), rina.click('#sidebar [data-unit-switch] [data-unit="pdc"]')]);
  links = await menu(rina);
  ok(await current(rina) === 'pdc' && remembered(ADMIN) === 'pdc', 'Pilih Primaderma Center → beranda /pdc, unit diingat');
  ok(has(links, '/pdc', '/customer', '/pengguna', '/pdc/pengaturan') && none(links, '/pengaturan') && none(links, '/stok', '/master/toko', '/logbook', '/dashboard', '/permohonan'),
    'Unit Primaderma Center: Beranda PDC + Data Customer + Akun & Akses + Pengaturan PDC, tanpa menu lapangan');
  ok(/\/customer$/.test(await rina.getAttribute('[data-menu-search]', 'action')) && await rina.locator('[data-pdc-home]').count() === 1,
    'Unit PDC: kotak cari mencari Data Customer (bukan LogBook); Beranda PDC = ringkasan');
  await rina.goto(B + '/customer');
  ok(await current(rina) === 'pdc' && none(await menu(rina), '/stok'), 'Halaman umum (Data Customer) tetap di unit terakhir (PDC)');
  await rina.goto(B + '/dashboard');
  ok(path(rina) === '/pdc', 'Logo / Beranda (/dashboard) di unit PDC → beranda PDC');

  // ---------------------------------------------------------------- login berikutnya: unit terakhir
  await rina.goto(B + '/logout');
  await rina.goto(B + '/login'); await rina.fill('#email', ADMIN); await rina.fill('#password', 'Primaderma123');
  await Promise.all([rina.waitForURL(/\/pdc$/), rina.click('button[type=submit]')]);
  ok(await current(rina) === 'pdc', 'Login lagi → langsung beranda Primaderma Center (unit terakhir)');

  // ---------------------------------------------------------------- tautan langsung & notifikasi membawa unitnya sendiri
  await rina.goto(B + '/stok');
  ok(await current(rina) === 'retail' && has(await menu(rina), '/stok') && remembered(ADMIN) === 'retail',
    'Membuka halaman Retail (tautan langsung) → unit Retail, diingat');
  for (let i = 0; i < 3; i++) sql("INSERT INTO jubelio_sync_runs (jenis, mulai, selesai, status, ringkasan) VALUES ('penjualan', NOW(), NOW(), 'gagal', 'uji')");
  await rina.goto(B + '/dashboard');
  const item = rina.locator('#notif-menu [data-notif-key^="jubelio:"]');
  ok(await item.count() === 1 && await item.locator('[data-notif-unit]').innerText() === 'Primaderma Center', 'Notifikasi PDC di unit Retail berlabel "Primaderma Center"');
  await rina.goto(await item.getAttribute('href'));
  ok(path(rina) === '/pdc' && await current(rina) === 'pdc', 'Membuka notifikasi PDC dari unit Retail → pindah ke Primaderma Center');
  await Promise.all([rina.waitForURL(/\/dashboard$/), rina.click('#sidebar [data-unit-switch] [data-unit="retail"]')]);
  ok(await current(rina) === 'retail' && remembered(ADMIN) === 'retail', 'Kembali ke Retail lewat pemilih → Dashboard Retail');

  // ---------------------------------------------------------------- HP: pemilih ringkas & menu bawah per unit
  const hp = await login(ADMIN, { width: 390, height: 844 });
  const tab = await hp.$$eval('nav.fixed.bottom-0 a[href]', as => as.map(a => new URL(a.href).pathname.replace(/^.*index\.php/, '')));
  ok(await hp.locator('header [data-unit-switch]').isVisible() && /PDC/.test(await hp.locator('header [data-unit="pdc"]').innerText()) && tab.includes('/dashboard'),
    'HP: pemilih unit terlihat (label "PDC"), menu bawah unit Retail');
  await Promise.all([hp.waitForURL(/\/pdc$/), hp.click('header [data-unit="pdc"]')]);
  const tabPdc = await hp.$$eval('nav.fixed.bottom-0 a[href]', as => as.map(a => new URL(a.href).pathname.replace(/^.*index\.php/, '')));
  ok(tabPdc.includes('/pdc') && tabPdc.includes('/customer') && !tabPdc.includes('/dashboard'), 'HP: menu bawah unit PDC = Beranda PDC + Data Customer');
  const box = await hp.locator('header [data-unit="pdc"]').boundingBox();
  ok(box && box.height >= 44, 'HP: tombol unit setinggi ≥ 44px (' + (box && Math.round(box.height)) + 'px)');

  // ---------------------------------------------------------------- peran satu unit: tanpa pemilih
  for (const email of ['ayu.ba@primaderma.id', 'bayu.tl@primaderma.id', 'sinta.mr@primaderma.id']) {
    const p = await login(email);
    const l = await menu(p);
    ok(await p.locator('[data-unit-switch]').count() === 0 && none(l, '/pdc') && l.includes('/customer'), email.split('@')[0] + ': tanpa pemilih unit, tanpa beranda PDC');
    const res = await p.goto(B + '/dashboard/unit/pdc');
    ok(res.status() === 404, email.split('@')[0] + ': tidak bisa memilih unit PDC (404)');
  }
  const KOTA = sql('SELECT id FROM cities ORDER BY id LIMIT 1');
  sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
    SELECT 'UJI BA PDC', 'unit.bapdc@primaderma.id', kata_sandi, (SELECT id FROM roles WHERE kode = 'ba_pdc'), ${KOTA}, 1, 0, NOW()
    FROM users WHERE email = '${ADMIN}'`);
  const bpdc = await login('unit.bapdc@primaderma.id');
  const lp = await menu(bpdc);
  ok(path(bpdc) === '/pdc' && await bpdc.locator('[data-unit-switch]').count() === 0 && has(lp, '/pdc', '/customer') && none(lp, '/dashboard', '/stok')
    && await bpdc.locator('[data-pdc-store-form]').count() === 0, 'BA PDC: langsung beranda PDC, tanpa pemilih, tanpa menu lapangan, tanpa form toko');

  ok(errors.length === 0, 'Tanpa error JavaScript' + (errors.length ? ' — ' + errors.slice(0, 3).join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

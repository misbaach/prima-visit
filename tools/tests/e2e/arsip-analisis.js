// Arsip Analisis Kulit LineVu lapangan (fitur 8, migrasi 052): impor ditutup (tombol hilang, halaman impor 404, simpan 410),
// data lama hanya dibaca Admin (izin analisis_kulit.view_all). Sejak migrasi 102 menu Analisis Kulit = Mark-Vu (tools/tests/e2e/markvu.js)
// dan arsip pindah ke analisis-kulit/arsip. Uji impor lama disimpan di tools/tests/arsip/.
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, vp) {
    const p = await (await browser.newContext({ viewport: vp || { width: 1280, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForURL(/dashboard/);
    return p;
  }
  const api = env.api;
  const menu = p => p.$$eval('#sidebar nav a, nav[aria-label="Menu utama"] a', as => as.map(a => a.getAttribute('href') || ''));

  // data lama: satu hasil analisis yang tersimpan sebelum diarsipkan
  const cust = sql('SELECT MIN(id) FROM customers');
  sql(`INSERT INTO skin_analyses (customer_id, store_id, dibuat_oleh, tanggal_pemeriksaan, usia_kulit, tipe_kulit, persetujuan_pada, dibuat_pada)
    VALUES (${cust}, ${env.lastStore(10)}, 10, CURDATE() - INTERVAL 30 DAY, 31, 'Normal', NOW() - INTERVAL 30 DAY, NOW() - INTERVAL 30 DAY)`);
  const aid = sql('SELECT MAX(id) FROM skin_analyses');
  ok(sql("SELECT COUNT(*) FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE p.kode_fitur = 'analisis_kulit.import'") === '0', 'Izin impor analisis kulit tidak dimiliki role mana pun');

  // ---------------------------------------------------------------- BA, TL, MR: tanpa akses arsip
  const ayu = await login('ayu.ba@primaderma.id', { width: 390, height: 844 });
  ok(!(await menu(ayu)).some(h => /analisis-kulit\/arsip/.test(h)), 'BA: menu tanpa arsip LineVu');
  ok((await ayu.goto(B + '/analisis-kulit/arsip')).status() === 403 && (await ayu.goto(B + '/analisis-kulit/arsip/tambah')).status() === 404
    && (await ayu.goto(B + '/analisis-kulit/arsip/lihat/' + aid)).status() === 403, 'BA: daftar arsip 403, halaman impor 404, detail 403');
  await ayu.goto(B + '/dashboard');
  let x = await api(ayu, 'analisis-kulit/arsip/simpan', { no_hp: '081299990000' });
  ok(!x.ok && /diarsipkan/.test(x.message) && sql('SELECT MAX(id) FROM skin_analyses') === aid, 'Simpan impor ditolak ("diarsipkan"), tidak ada data baru');
  x = await ayu.evaluate(u => fetch(u, { headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(r => r.status), B + '/analisis-kulit/arsip/cari_customer?hp=081299990000');
  ok(x === 410, 'Cari customer untuk impor → 410');
  for (const email of ['bayu.tl@primaderma.id', 'sinta.mr@primaderma.id']) {
    const p = await login(email);
    ok((await p.goto(B + '/analisis-kulit/arsip')).status() === 403, email.split('@')[0] + ': tanpa akses arsip LineVu');
  }

  // ---------------------------------------------------------------- Admin: baca data lama
  const rina = await login('rina.admin@primaderma.id');
  ok((await menu(rina)).some(h => /analisis-kulit$/.test(h)), 'Admin: menu Analisis Kulit tetap ada');
  await rina.goto(B + '/analisis-kulit/arsip');
  ok(await rina.isVisible('[data-arsip]') && await rina.locator('a[href$="analisis-kulit/arsip/tambah"]').count() === 0 && /diarsipkan/i.test(await rina.textContent('[data-arsip]')),
    'Admin: daftar arsip berlabel diarsipkan, tanpa tombol impor');
  ok((await rina.goto(B + '/analisis-kulit/arsip/lihat/' + aid)).status() === 200 && (await rina.goto(B + '/analisis-kulit/arsip/tambah')).status() === 404,
    'Admin: detail hasil lama terbuka; halaman impor 404');
  await rina.goto(B + '/customer/lihat/' + cust);
  ok(await rina.locator('[data-pdc-profile-tab="analisis"]').count() === 1, 'Data Customer (Admin): tab Analisis Kulit untuk hasil lama');
  await rina.goto(B + '/customer/lihat/' + cust + '?tab=analisis');
  ok(await rina.locator('[data-skin-recap] a[href$="analisis-kulit/arsip/lihat/' + aid + '"]').count() === 1, 'Tab Analisis Kulit (Admin): rekap bertautan ke hasil lama');
  await rina.goto(B + '/permission');
  ok(/Impor laporan analisis kulit \(LineVu\) — diarsipkan/.test(await rina.textContent('main')), 'Halaman Permission: izin impor berlabel "diarsipkan"');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

// Target hanya per BA (migrasi 057): halaman Target & KPI tanpa tab "Per Toko", tabel kpi_targets tanpa kolom toko,
// simpan & salin target BA tetap jalan; tautan lama ?tab=toko menampilkan daftar BA. TL bawaan ditolak (migrasi 108) — diuji lewat izin per akun.
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email) {
    const p = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForURL(/dashboard/);
    return p;
  }
  ok(sql(`SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'kpi_targets' AND COLUMN_NAME IN ('store_id', 'scope_key')`) === '0'
    && sql(`SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'kpi_targets' AND COLUMN_NAME = 'ba_id'`) === 'NO', 'Skema: kpi_targets tanpa kolom toko, ba_id wajib');

  // TL tanpa Target & KPI sejak migrasi 108 (keputusan 25 Des 2026); dibuka lagi per akun (Permission) untuk menguji halamannya
  const bayu = await login('bayu.tl@primaderma.id');
  ok((await bayu.goto(B + '/target')).status() === 403 && await bayu.locator('a[href$="/target"]').count() === 0, 'TL bawaan: Target & KPI tersembunyi & ditolak (403)');
  env.grant('bayu.tl@primaderma.id', ['target.manage']);
  await bayu.goto(B + '/target');
  const text = (await bayu.textContent('main')).replace(/\s+/g, ' ');
  ok(!/Per Toko/.test(text) && /Target bulanan per Beauty Advisor/.test(text) && (await bayu.textContent('#target-table thead th')).trim() === 'Beauty Advisor', 'Target & KPI: tanpa tab "Per Toko", kolom pertama Beauty Advisor');
  const ids = await bayu.$$eval('#target-table tr[data-entity]', rs => rs.map(r => r.dataset.entity));
  const bas = sql("SELECT GROUP_CONCAT(u.id ORDER BY u.id) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.kode = 'ba' AND u.status_aktif = 1 AND u.kota_id IN (SELECT kota_id FROM user_cities WHERE user_id = 2)").split(',');
  ok(ids.length > 0 && ids.every(id => bas.includes(id)), `Baris tabel = BA aktif di wilayah TL (${ids.length} BA)`);
  await bayu.goto(B + '/target?tab=toko');
  ok((await bayu.$$eval('#target-table tr[data-entity]', rs => rs.length)) === ids.length && !/Per Toko/.test(await bayu.textContent('main')), 'Tautan lama ?tab=toko tetap menampilkan target BA');

  const ym = sql("SELECT DATE_FORMAT(CURDATE() + INTERVAL 1 MONTH, '%Y-%m')");
  const ba = ids[0];
  let x = await env.api(bayu, 'target/simpan', { periode: ym, [`rows[${ba}][konsumen]`]: 77, [`rows[${ba}][penjualan]`]: '12.500.000' });
  ok(x.ok && sql(`SELECT CONCAT(konsumen, '|', penjualan) FROM kpi_targets WHERE ba_id = ${ba} AND periode = '${ym}-01'`) === '77|12500000', 'Simpan target BA bulan depan');
  x = await env.api(bayu, 'target/simpan', { periode: ym, [`rows[${sql("SELECT id FROM stores ORDER BY id LIMIT 1")}999][konsumen]`]: 5 });
  ok(!x.ok && /Data BA tidak valid/.test(x.message), 'ID bukan BA di wilayah ditolak');
  const next = sql("SELECT DATE_FORMAT(CURDATE() + INTERVAL 2 MONTH, '%Y-%m')");
  x = await env.api(bayu, 'target/salin', { periode: next });
  ok(x.ok && sql(`SELECT konsumen FROM kpi_targets WHERE ba_id = ${ba} AND periode = '${next}-01'`) === '77', 'Salin dari bulan lalu menyalin target BA');

  env.ungrant('bayu.tl@primaderma.id', ['target.manage']);
  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

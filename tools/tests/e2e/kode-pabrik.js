// Pengaturan → Kode pabrik (migrasi 123, 29 Des 2026): absensi & jadwal pabrik memakai kode toko STR-… dan kode karyawan yang
// tidak ada di data toko / akun, jadi Admin menautkannya sendiri. Saran (angka kode toko sama; absen di sedikit toko → BA yang
// memegang tokonya; berkeliling → TL yang memegang kotanya) hanya bantuan — tidak ada yang tertaut sebelum disimpan. Data API tiruan dibuat di sini (tools/tests/.out/ufi-jadwal-kode).
const fs = require('fs');
const path = require('path');
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

const d = n => new Date(Date.parse(env.today() + 'T00:00:00Z') + n * 86400000).toISOString().slice(0, 10);
const FIX = path.join(__dirname, '..', 'fixtures', 'ufi');
const dir = env.out('ufi-jadwal-kode');
fs.mkdirSync(dir, { recursive: true });
for (const f of ['store.json', 'employee.json']) fs.copyFileSync(path.join(FIX, f), path.join(dir, f));
const visit = (code, emp, store, day, inAt, outAt) => ({ Code_visit: code, 'Code (employee)': emp, 'Code_internal (store)': store,
  Date: day, 'check in': day + 'T' + inAt + ':00+07:00', 'check out': outAt ? day + 'T' + outAt + ':00+07:00' : null, validasi: 'valid' });
// seperti data pabrik sekarang: jadwal hanya tanggal (tanpa jam)
fs.writeFileSync(path.join(dir, 'planning_store.json'), JSON.stringify([
  { Code_Plan: 'PLN-K-1', 'Code (employee)': '404001', 'Code_internal (store)': 'STR-90001', 'planned_date (from)': d(-1) },
]));
fs.writeFileSync(path.join(dir, 'visit_store.json'), JSON.stringify([
  visit('VST-K-1', '404001', 'STR-90001', d(-1), '08:00', '16:00'),
  visit('VST-K-2', '404001', 'STR-90001', d(-2), '08:00', '16:00'),
  visit('VST-K-3', '404001', 'STR-90003', d(-3), '08:00', null),
  visit('VST-K-4', '404002', 'STR-ZZ', d(-1), '09:00', null),
  visit('VST-K-5', '404001', 'STR-90001', d(-4), '08:00', '16:00'),
  // 404003 berkeliling ke 7 toko: Kediri 3 (TL Bayu), Surabaya 1, sisanya kode tanpa pasangan
  ...[['STR-90002', 5], ['STR-90005', 6], ['STR-90005', 7], ['STR-90004', 8], ['STR-AA', 9], ['STR-BB', 10], ['STR-CC', 11], ['STR-DD', 12]]
    .map(([t, n]) => visit('VST-R-' + n, '404003', t, d(-n), '10:00', '12:00')),
]));
const API = { PF_UFI_API_BASE: 'file://' + dir.split(path.sep).join('/') + '/' };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, vp = { width: 1280, height: 900 }) {
    const p = await (await browser.newContext({ viewport: vp })).newPage();
    p.on('pageerror', e => errors.push(email + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForLoadState('load');
    return p;
  }
  const linked = (col, kode) => sql(`SELECT CONCAT(COUNT(*), '/', SUM(${col === 'toko' ? 'store_id' : 'user_id'} IS NOT NULL)) FROM ufi_absensi
    WHERE ${col === 'toko' ? 'kode_toko' : 'kode_karyawan'} = '${kode}'`);
  const row = (p, id) => p.locator(`[data-kode-row="${id}"]`);
  const save = async (p, id) => Promise.all([p.waitForNavigation(), row(p, id).locator('button[type=submit]').click()]);
  const PAGE = B + '/pengaturan/kode';
  const JADWAL = B + '/jadwal-pabrik?dari=' + d(-3) + '&sampai=' + d(0);

  env.cron('ufi', API);
  const ayu = sql("SELECT id FROM users WHERE email = 'ayu.ba@primaderma.id'");
  const rinaId = sql("SELECT id FROM users WHERE email = 'rina.admin@primaderma.id'");
  const otl1 = sql("SELECT id FROM stores WHERE kode_pabrik = 'OTL90001'");
  const otl3 = sql("SELECT id FROM stores WHERE kode_pabrik = 'OTL90003'");
  sql(`INSERT INTO store_ba (store_id, user_id, ditetapkan_pada) VALUES (${otl1}, ${ayu}, NOW())`);
  ok(linked('toko', 'STR-90001') === '3/0' && linked('karyawan', '404001') === '4/0', 'Sinkron: kode STR-… & kode karyawan belum tertaut');

  // ---------------------------------------------------------------- kartu & halaman
  const rina = await login('rina.admin@primaderma.id');
  await rina.goto(B + '/pengaturan');
  ok(/Belum ditautkan: 10 kode toko, 3 kode karyawan/.test(await rina.textContent('[data-settings-card="kode"]'))
    && await rina.isVisible('[data-settings-card="kode"] [data-settings-flag]'), 'Kartu Pengaturan "Kode pabrik": 10 toko & 3 karyawan, Perlu dicek');
  ok((await rina.goto(PAGE)).status() === 200, 'Admin: halaman Kode pabrik terbuka');
  ok(await rina.inputValue('[data-kode-row="toko-STR-90001"] select') === otl1
    && await row(rina, 'toko-STR-90001').locator('[data-kode-saran]').isVisible()
    && await rina.inputValue('[data-kode-row="toko-STR-90003"] select') === otl3, 'Saran toko: angka kode sama (STR-90001 → OTL90001)');
  ok(await rina.inputValue('[data-kode-row="toko-STR-ZZ"] select') === '' && await row(rina, 'toko-STR-ZZ').locator('[data-kode-saran]').count() === 0,
    'Kode tanpa angka: tanpa saran');
  ok(await rina.inputValue('[data-kode-row="karyawan-404001"] select') === ayu
    && /3 dari 3 absensi di toko yang ditugaskan kepadanya/.test(await row(rina, 'karyawan-404001').textContent())
    && /Absen di TOKO UJI SATU \(Kediri\) 3×, TOKO UJI BLITAR \(Blitar\) 1×/.test(await rina.textContent('[data-kode-row="karyawan-404001"] [data-kode-ringkas]')),
    'Absen di sedikit toko: saran BA yang memegang tokonya + ringkasan toko');
  const bayu = sql("SELECT id FROM users WHERE email = 'bayu.tl@primaderma.id'");
  ok(await rina.inputValue('[data-kode-row="karyawan-404003"] select') === bayu
    && /3 dari 4 absensi di kota yang ia pegang/.test(await row(rina, 'karyawan-404003').textContent())
    && /Berkeliling: 7 toko di 2 kota — terbanyak Kediri 3, Surabaya 1 · kemungkinan TL/.test(await row(rina, 'karyawan-404003').textContent()),
    'Berkeliling (> 5 toko): saran TL yang memegang kotanya, bukan BA');
  ok(await rina.inputValue('[data-kode-row="karyawan-404002"] select') === '' && await row(rina, 'karyawan-404002').locator('[data-kode-saran]').count() === 0,
    'Bukti kurang (toko tak dikenal): tanpa saran karyawan');
  ok(linked('toko', 'STR-90001') === '3/0' && +sql('SELECT COUNT(*) FROM ufi_kode_tautan') === 0, 'Saran belum menautkan apa pun sebelum disimpan');

  // ---------------------------------------------------------------- simpan & lepas
  await save(rina, 'toko-STR-90001');
  ok(linked('toko', 'STR-90001') === '3/3' && sql("SELECT CONCAT(store_id, '|', oleh) FROM ufi_kode_tautan WHERE kode = 'STR-90001'") === otl1 + '|' + rinaId
    && sql("SELECT store_id FROM ufi_jadwal WHERE kode_toko = 'STR-90001'") === otl1, 'Simpan toko: absensi & jadwal lama ikut tertaut, tercatat siapa');
  ok(await row(rina, 'toko-STR-90001').locator('[data-kode-by]').isVisible(), 'Baris tersimpan: "Diatur <nama> · waktu"');
  await save(rina, 'karyawan-404001');
  ok(linked('karyawan', '404001') === '4/4' && sql("SELECT user_id FROM ufi_jadwal WHERE kode_karyawan = '404001'") === ayu, 'Simpan karyawan: tertaut ke Ayu');
  await rina.selectOption('[data-kode-row="toko-STR-90003"] select', otl1);
  await save(rina, 'toko-STR-90003');
  await rina.selectOption('[data-kode-row="toko-STR-90003"] select', '');
  await save(rina, 'toko-STR-90003');
  ok(linked('toko', 'STR-90003') === '1/0' && +sql("SELECT COUNT(*) FROM ufi_kode_tautan WHERE kode = 'STR-90003'") === 0, 'Pilih kosong = lepas tautan');
  env.cron('ufi', API);
  ok(linked('toko', 'STR-90001') === '3/3' && linked('karyawan', '404001') === '4/4' && linked('toko', 'STR-90003') === '1/0',
    'Sinkron berikutnya: tautan tetap');

  let r = await env.api(rina, 'pengaturan/simpan_kode', { jenis: 'toko', kode: 'STR-TIDAK-ADA', target: otl1 });
  ok(!r.ok && /tidak dikenal/.test(r.message), 'Kode yang tidak pernah dikirim pabrik ditolak');
  r = await env.api(rina, 'pengaturan/simpan_kode', { jenis: 'karyawan', kode: '404002', target: rinaId });
  ok(!r.ok && /tidak tersedia/.test(r.message), 'Admin bukan pilihan (hanya BA / TL / Manager Retail aktif)');
  r = await env.api(rina, 'pengaturan/simpan_kode', { jenis: 'karyawan', kode: '404002', target: sql("SELECT id FROM users WHERE email = 'sinta.mr@primaderma.id'") });
  ok(r.ok && linked('karyawan', '404002') === '1/1', 'Manager Retail (Sales Manager) bisa dipilih');

  // ---------------------------------------------------------------- Jadwal & Kehadiran
  await rina.goto(JADWAL);
  const head = await rina.textContent('thead');
  ok(head.includes('Nama BA') && !head.includes('Jadwal'), 'Jadwal: kolom "Nama BA"; kolom Jadwal disembunyikan (pabrik tanpa jam)');
  const text = (await rina.textContent('tbody')).replace(/\s+/g, ' ');
  ok(text.includes('Ayu Pratiwi') && text.includes('TOKO UJI SATU') && text.includes('Belum dikenal · STR-90003'), 'Nama tampil; kode belum tertaut = "Belum dikenal"');
  ok((await rina.getAttribute('[data-pabrik-link]', 'href')).endsWith('/pengaturan/kode#toko-STR-90003'), 'Admin: tombol Tautkan ke baris kodenya');
  const ayuPage = await login('ayu.ba@primaderma.id');
  await ayuPage.goto(JADWAL);
  ok(await ayuPage.locator('[data-jadwal-row]').count() === 3 && await ayuPage.locator('[data-pabrik-link]').count() === 0,
    'BA: jadwalnya sendiri tampil setelah kode ditautkan, tanpa tombol Tautkan');

  // ---------------------------------------------------------------- hak akses & tampilan
  const sinta = await login('sinta.mr@primaderma.id');
  ok((await sinta.goto(PAGE)).status() === 403, 'Manager Retail: halaman Kode pabrik 403');
  await sinta.goto(B + '/absensi-pabrik?dari=' + d(-3) + '&sampai=' + d(0));
  ok(await sinta.locator('[data-pabrik-unknown]').count() > 0 && await sinta.locator('[data-pabrik-link]').count() === 0,
    'Manager Retail: Log absensi "Belum dikenal" tanpa tombol Tautkan');
  r = await env.api(sinta, 'pengaturan/simpan_kode', { jenis: 'toko', kode: 'STR-90003', target: otl3 });
  ok(!r.ok && linked('toko', 'STR-90003') === '1/0', 'Manager Retail: tidak bisa menyimpan tautan');
  for (const vp of [{ width: 390, height: 844 }, { width: 1280, height: 900 }]) {
    await rina.setViewportSize(vp);
    await rina.goto(PAGE);
    const wide = await rina.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1);
    await rina.evaluate(AXE);
    const v = await rina.evaluate(async () => (await axe.run('main', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } }))
      .violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
    ok(!wide && v.length === 0, `Kode pabrik ${vp.width}px: tanpa gulir samping & tanpa pelanggaran axe` + (v.length ? ' — ' + v.join('; ') : ''));
  }

  ok(errors.length === 0, 'Tanpa galat JavaScript' + (errors.length ? ' — ' + errors.join(' | ') : ''));
  await browser.close();
  console.log(failures ? `\n${failures} GAGAL` : '\nSEMUA LULUS');
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

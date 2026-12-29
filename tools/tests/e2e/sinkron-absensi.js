// Sinkron data pabrik — Absensi (endpoint visit_store; keputusan 2 Des 2026: disimpan dulu apa adanya, ditautkan ke akun & toko
// begitu kode pabriknya cocok). Data API dari berkas tiruan tools/tests/fixtures/ufi*/visit_store.json.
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
    p.on('pageerror', e => errors.push(email + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForLoadState('load');
    return p;
  }
  const row = kunci => sql(`SELECT CONCAT_WS('|', kode_karyawan, kode_toko, tanggal, IFNULL(jam_masuk, '-'), IFNULL(jam_pulang, '-'),
    IFNULL(validasi, '-'), IFNULL(user_id, '-'), IFNULL(store_id, '-')) FROM ufi_absensi WHERE kunci = '${kunci}'`);
  const menu = p => p.$$eval('#sidebar nav a, nav[aria-label="Menu utama"] a', as => as.map(a => a.getAttribute('href') || ''));
  const PAGE = B + '/absensi-pabrik?dari=2026-11-01&sampai=2026-11-30';
  const count = async (p, key) => +(await p.textContent(`[data-absensi-counts] [data-count="${key}"] dd`)).replace(/\./g, '');
  const ayuId = sql("SELECT id FROM users WHERE email = 'ayu.ba@primaderma.id'");

  // ---------------------------------------------------------------- sinkron pertama (Cron per jam: toko → karyawan → absensi)
  let out = env.cron('ufi');
  ok(/Sinkron Absensi: baru 3, diubah 0, baru tertaut 2, dilewati 2 \(kode karyawan\/toko\/tanggal kosong\)/.test(out),
    'Cron ufi: 3 absensi baru, 2 tertaut ke toko, 2 baris tanpa kode/tanggal dilewati');
  ok(+sql('SELECT COUNT(*) FROM ufi_absensi') === 3, 'Tersimpan tepat 3 catatan');
  const otl1 = sql("SELECT id FROM stores WHERE kode_pabrik = 'OTL90001'");
  ok(row('V:VST-UJI-001') === `EMP-UJI-01|OTL90001|2026-11-10|2026-11-10 09:58:00|2026-11-10 17:05:00|valid|-|${otl1}`,
    'Kode kunjungan jadi kunci; toko tertaut lewat kode pabrik; karyawan belum (kode belum ada di akun)');
  ok(sql("SELECT COUNT(*) FROM ufi_absensi WHERE kunci LIKE 'N:%'") === '1', 'Baris tanpa kode kunjungan tetap tersimpan (kunci sidik)');
  ok(sql("SELECT CONCAT(jam_masuk, '|', jam_pulang) FROM ufi_absensi WHERE kunci LIKE 'N:%'") === '2026-11-12 08:00:00|2026-11-12 16:30:00',
    'Jam UTC dari API diubah ke WIB');

  // ---------------------------------------------------------------- berulang, berubah, tertaut belakangan, kosong
  out = env.cron('ufi');
  ok(/Sinkron Absensi: baru 0, diubah 0, baru tertaut 0, dilewati 2/.test(out), 'Sinkron ulang tanpa perubahan (tanpa duplikat)');
  sql("UPDATE ufi_absensi SET validasi = 'invalid' WHERE kunci = 'V:VST-UJI-001'");
  out = env.cron('ufi');
  ok(/Sinkron Absensi: baru 0, diubah 1/.test(out) && row('V:VST-UJI-001').includes('|valid|'), 'Data lokal berbeda: pabrik menang');
  sql("UPDATE users SET kode_pabrik = 'EMP-UJI-01' WHERE id = " + ayuId);
  out = env.cron('ufi');
  ok(/Sinkron Absensi: baru 0, diubah 0, baru tertaut 2/.test(out) && row('V:VST-UJI-002').includes(`|invalid|${ayuId}|`),
    'Kode karyawan baru diisi di akun: absensi lama ikut tertaut otomatis');
  out = env.cron('ufi', env.ufiFixture('ufi-kosong'));
  ok(/Sinkron Absensi: baru 0, diubah 0, baru tertaut 0\./.test(out) && !/GAGAL sinkron Absensi/.test(out)
    && +sql('SELECT COUNT(*) FROM ufi_absensi') === 3, 'Jawaban kosong bukan galat & tidak menghapus catatan lama');

  // ---------------------------------------------------------------- halaman Absensi Pabrik (Admin)
  const rina = await login('rina.admin@primaderma.id');
  ok((await menu(rina)).some(h => /jadwal-pabrik/.test(h)), 'Admin: menu Jadwal & Kehadiran ada (Log absensi = tabnya)');
  ok((await rina.goto(PAGE)).status() === 200, 'Admin: halaman terbuka');
  ok(await count(rina, 'total') === 3 && await count(rina, 'valid') === 2 && await count(rina, 'invalid') === 1 && await count(rina, 'belum') === 1,
    'Ringkasan: total 3, valid 2, invalid 1, belum tertaut 1');
  ok(await rina.locator('[data-absensi-row]').count() === 3 && await rina.isVisible('[data-absensi-unlinked]'), 'Tabel 3 baris + catatan belum tertaut');
  const text = await rina.textContent('main');
  ok(text.includes('Ayu Pratiwi') && text.includes('TOKO UJI SATU') && text.includes('Belum dikenal · EMP-UJI-02') && text.includes('Belum dikenal · STR-UJI-999'),
    'Nama akun & toko tampil bila tertaut; "Belum dikenal · kode" bila belum');
  ok(text.includes('7 j 7 m') && text.includes('8 j 30 m'), 'Durasi kunjungan dihitung dari jam masuk & pulang');
  ok(/berhasil/.test(await rina.textContent('[data-absensi-sync]')), 'Info sinkron terakhir tampil');
  await rina.goto(PAGE + '&validasi=invalid');
  ok(await rina.locator('[data-absensi-row]').count() === 1 && await count(rina, 'total') === 3, 'Filter validasi: 1 baris, ringkasan tetap per tanggal');
  await rina.goto(PAGE + '&tautan=belum');
  ok(await rina.locator('[data-absensi-row]').count() === 1 && (await rina.textContent('[data-absensi-row]')).includes('EMP-UJI-02'), 'Filter belum tertaut');
  await rina.goto(B + '/absensi-pabrik?dari=2026-12-01&sampai=2026-12-01');
  ok(await rina.locator('[data-absensi-row]').count() === 0 && (await rina.textContent('main')).includes('Belum ada absensi'), 'Rentang tanpa data: keadaan kosong');
  await rina.goto(B + '/pengaturan/pabrik');
  ok(await rina.getAttribute('[data-factory-run="absensi"] [data-factory-status]', 'data-factory-status') === 'berhasil', 'Pengaturan: sinkron Absensi "Berhasil"');

  // ---------------------------------------------------------------- hak akses
  const sinta = await login('sinta.mr@primaderma.id');
  ok((await menu(sinta)).some(h => /jadwal-pabrik/.test(h)) && (await sinta.goto(PAGE)).status() === 200
    && await sinta.locator('[data-absensi-row]').count() === 3, 'Manager Retail: menu & halaman Absensi Pabrik');
  for (const email of ['bayu.tl@primaderma.id', 'ayu.ba@primaderma.id']) {
    const p = await login(email);
    ok(!(await menu(p)).some(h => /absensi-pabrik/.test(h)) && (await p.goto(PAGE)).status() === 403, email.split('@')[0] + ': tanpa menu & akses (403)');
  }

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

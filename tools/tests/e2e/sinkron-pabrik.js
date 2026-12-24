// Sinkron data pabrik — Toko (keputusan 2 Des 2026: pabrik selalu menang, retailer tetap di Prima Field). Data API dibaca dari
// berkas tiruan tools/tests/fixtures/ufi*/store.json (PF_UFI_API_BASE), tidak pernah memanggil API sungguhan.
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
  // status = status PABRIK (aktif_pabrik); status aktif di Prima Field ikut penugasan BA (migrasi 066, uji penugasan-ba.js)
  const store = code => sql(`SELECT CONCAT_WS('|', s.nama_toko, s.kode, c.nama_kota, r.nama_retailer, s.aktif_pabrik) FROM stores s
    JOIN cities c ON c.id = s.kota_id JOIN retailers r ON r.id = s.retailer_id WHERE s.kode_pabrik = '${code}'`);
  const lastRun = () => sql("SELECT CONCAT(status, '|', ringkasan) FROM ufi_sync_runs WHERE jenis = 'toko' ORDER BY id DESC LIMIT 1");
  const storesBefore = +sql('SELECT COUNT(*) FROM stores');
  const surabayaBefore = +sql("SELECT COUNT(*) FROM cities WHERE nama_kota = 'Surabaya'");
  sql("UPDATE stores SET kode = 'OTL90002' WHERE id = 2");   // Admin sudah mengisi kode pabrik di Data Master

  // ---------------------------------------------------------------- sinkron pertama (Cron per jam)
  let out = env.cron('ufi');
  ok(/Sinkron Toko: baru 4, diubah 1, dinonaktifkan 0, dilewati 1/.test(out), 'Cron ufi: baru 4, diubah 1 (toko bertaut kode), 1 baris tanpa kode dilewati');
  ok(+sql('SELECT COUNT(*) FROM stores') === storesBefore + 4, 'Jumlah toko bertambah tepat 4 (tidak ada duplikat)');
  ok(store('OTL90002') === 'GALUH KOSMETIK PUSAT|OTL90002|Kediri|Independent|1', 'Toko yang diinput manual dengan kode pabrik tertaut: nama mengikuti pabrik (HURUF BESAR), retailer tetap');
  ok(sql("SELECT status_aktif FROM stores WHERE kode_pabrik = 'OTL90003'") === '0' && sql("SELECT status_aktif FROM stores WHERE id = 2") === '1',
    'Status aktif di Prima Field: toko pabrik baru tanpa BA nonaktif, toko yang ada BA-nya tetap aktif (migrasi 066)');
  ok(store('OTL90001') === 'TOKO UJI SATU|OTL90001|Kediri|BELUM DITENTUKAN|1', 'Toko baru: retailer "BELUM DITENTUKAN", kode = kode pabrik');
  ok(/^Blitar\|BLI$/.test(sql("SELECT CONCAT(nama_kota, '|', kode_kota) FROM cities WHERE nama_kota = 'Blitar'")) && store('OTL90003').includes('|Blitar|'),
    'Kota yang belum ada dibuat (Blitar, kode BLI) & disebut di ringkasan');
  ok(/Kota baru: Blitar/.test(out), 'Ringkasan menyebut kota baru');
  ok(store('OTL90004').includes('|Surabaya|') && +sql("SELECT COUNT(*) FROM cities WHERE nama_kota = 'Surabaya'") === surabayaBefore, 'Nama kota "surabaya " cocok dengan Surabaya (tanpa kota ganda)');
  ok(store('OTL90005').endsWith('|0'), 'Toko berstatus Draft di pabrik → nonaktif');
  ok(sql("SELECT CONCAT(latitude, ',', longitude) FROM stores WHERE kode_pabrik = 'OTL90001'") === '-7.8166000,112.0119000', 'Koordinat toko tersimpan');

  // ---------------------------------------------------------------- berulang, hilang, sebagian, kosong
  out = env.cron('ufi');
  ok(/baru 0, diubah 0, dinonaktifkan 0/.test(out), 'Sinkron ulang tanpa perubahan: 0 baru, 0 diubah');
  out = env.cron('ufi', env.ufiFixture('ufi-hilang-satu'));
  ok(/dinonaktifkan 1/.test(out) && store('OTL90001').endsWith('|0'), 'Toko yang hilang dari jawaban API dinonaktifkan');
  out = env.cron('ufi', env.ufiFixture('ufi-sebagian'));
  ok(/3 toko tidak ada di jawaban API tetapi TIDAK dinonaktifkan/.test(out) && store('OTL90002').endsWith('|1') && store('OTL90003').endsWith('|1'),
    'Jawaban API terlalu sedikit (lebih dari separuh toko hilang): penonaktifan ditahan');
  out = env.cron('ufi', env.ufiFixture('ufi-kosong'));
  ok(/GAGAL sinkron Toko: API toko mengembalikan 0 toko/.test(out) && lastRun().startsWith('gagal|'), 'Jawaban kosong: sinkron gagal & tercatat, tidak ada yang diubah');
  ok(store('OTL90002').endsWith('|1'), 'Setelah jawaban kosong, toko tetap aktif');

  // ---------------------------------------------------------------- Pengaturan (Admin)
  const rina = await login('rina.admin@primaderma.id');
  await rina.goto(B + '/pengaturan/pabrik');
  ok(await rina.getAttribute('[data-factory-run="toko"] [data-factory-status]', 'data-factory-status') === 'gagal', 'Pengaturan: status sinkron Toko "Gagal" (jawaban kosong tadi)');
  ok(await rina.getAttribute('[data-factory-run="produk"] [data-factory-status]', 'data-factory-status') === 'menyusul', 'Pengaturan: Produk berlabel "Menyusul"');
  let x = await env.api(rina, 'pengaturan/sinkron_pabrik', {});
  ok(x.ok && /^Sinkron selesai\. Toko: baru 0, diubah 1/.test(x.message), 'Tombol Sinkron sekarang: berhasil (OTL90001 aktif lagi mengikuti pabrik) — ' + x.message);
  ok(store('OTL90001').endsWith('|1'), 'Pabrik menang: toko yang tadi nonaktif aktif lagi');
  await rina.goto(B + '/pengaturan/pabrik');
  ok(await rina.getAttribute('[data-factory-run="toko"] [data-factory-status]', 'data-factory-status') === 'berhasil'
    && /baru 0, diubah 1/.test(await rina.textContent('[data-factory-run="toko"] [data-factory-summary]')), 'Pengaturan: status "Berhasil" + ringkasan terbaru');
  await rina.goto(B + '/master/toko');
  ok((await rina.textContent('main')).includes('TOKO UJI BLITAR'), 'Data Master Toko memuat toko hasil sinkron');

  // ---------------------------------------------------------------- hak akses
  const bayu = await login('bayu.tl@primaderma.id');
  x = await env.api(bayu, 'pengaturan/sinkron_pabrik', {});
  ok(!x.ok && /izin/.test(x.message), 'Team Leader tidak bisa menjalankan sinkron (403)');
  ok((await rina.request.get(B + '/cron/ufi')).status() === 404, 'cron/ufi tidak bisa dipanggil dari web (404)');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

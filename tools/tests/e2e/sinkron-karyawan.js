// Sinkron data pabrik — Karyawan → akun (keputusan 2 Des 2026: akun dibuat & dinonaktifkan otomatis, cocok lewat email kantor,
// peran dari jabatan, akun Admin tidak pernah diubah). Data API dari berkas tiruan tools/tests/fixtures/ufi*/employee.json.
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, password = 'Primaderma123') {
    const p = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', password);
    await p.click('button[type=submit]'); await p.waitForLoadState('load');
    return p;
  }
  const user = email => sql(`SELECT CONCAT_WS('|', u.nama_lengkap, r.kode, u.status_aktif, u.dari_pabrik, IFNULL(u.kota_id, '-'), u.wajib_ganti_sandi)
    FROM users u JOIN roles r ON r.id = u.role_id WHERE u.email = '${email}'`);
  const usersBefore = +sql('SELECT COUNT(*) FROM users');
  const dewiTtdBefore = sql("SELECT IFNULL(tanda_tangan_url, '-') FROM users WHERE email = 'dewi.tl@primaderma.id'");

  // ---------------------------------------------------------------- sinkron pertama
  let out = env.cron('ufi');
  ok(/Sinkron Karyawan: akun baru 2, diubah 2, dinonaktifkan 0/.test(out), 'Cron ufi: akun baru 2, diubah 2');
  ok(/dilewati 1 \(tanpa email\)/.test(out) && /dilewati 1 \(jabatan tidak dikenal\)/.test(out) && /dilewati 1 \(tidak aktif di pabrik\)/.test(out)
    && /dilewati 1 \(akun Admin tidak diubah\)/.test(out), 'Ringkasan merinci yang dilewati: tanpa email, jabatan tidak dikenal, tidak aktif, akun Admin');
  ok(+sql('SELECT COUNT(*) FROM users') === usersBefore + 2, 'Jumlah akun bertambah tepat 2');
  ok(user('nadia.uji@unitedfarmatic.com') === 'NADIA UJI|ba|1|1|-|1', 'Akun baru BA: nama HURUF BESAR, aktif, tertaut pabrik, tanpa kota, wajib ganti sandi');
  ok(user('oscar.uji@unitedfarmatic.com').startsWith('OSCAR UJI|manager_retail|1|1|'), 'SALES MANAGER BA → Manager Retail');
  ok(user('dewi.tl@primaderma.id') === 'DEWI LESTARI PABRIK|tl|1|1|2|0', 'Akun lama tertaut lewat email (huruf besar tidak masalah): nama ikut pabrik, kota tetap');
  ok(sql("SELECT IFNULL(tanda_tangan_url, '-') FROM users WHERE email = 'dewi.tl@primaderma.id'") === dewiTtdBefore, 'Tanda tangan akun lama tidak disentuh');
  ok(user('maya.ba@primaderma.id').startsWith('MAYA ANGGRAINI|tl|1|1|'), 'BA naik jabatan di pabrik → peran TL');
  ok(user('rina.admin@primaderma.id').startsWith('Rina Kartika|admin|1|0|'), 'Akun Admin tidak diubah walau emailnya ada di data pabrik');
  ok(sql("SELECT COUNT(*) FROM users WHERE email IN ('hana.uji@unitedfarmatic.com', 'gita.uji@unitedfarmatic.com')") === '0', 'Karyawan Draft / jabatan tidak dikenal tidak dibuatkan akun');
  ok(sql("SELECT kata_sandi LIKE '$2y$%' FROM users WHERE email = 'nadia.uji@unitedfarmatic.com'") === '1', 'Akun baru punya kata sandi acak ber-hash (bukan kosong)');

  // ---------------------------------------------------------------- berulang, hilang, sebagian, kosong
  out = env.cron('ufi');
  ok(/Sinkron Karyawan: akun baru 0, diubah 0, dinonaktifkan 0/.test(out), 'Sinkron ulang tanpa perubahan');
  out = env.cron('ufi', env.ufiFixture('ufi-hilang-satu'));
  ok(/Karyawan: akun baru 0, diubah 0, dinonaktifkan 1/.test(out) && user('nadia.uji@unitedfarmatic.com').startsWith('NADIA UJI|ba|0|'), 'Karyawan yang hilang dari pabrik → akun dinonaktifkan');
  out = env.cron('ufi', env.ufiFixture('ufi-sebagian'));
  ok(/2 akun tidak ada di jawaban API tetapi TIDAK dinonaktifkan/.test(out) && user('maya.ba@primaderma.id').startsWith('MAYA ANGGRAINI|tl|1|'),
    'Jawaban terlalu sedikit (separuh atau lebih akun hilang): penonaktifan ditahan');
  out = env.cron('ufi', env.ufiFixture('ufi-kosong'));
  ok(/GAGAL sinkron Karyawan: API karyawan mengembalikan 0 karyawan/.test(out) && user('dewi.tl@primaderma.id').startsWith('DEWI LESTARI PABRIK|tl|1|'), 'Jawaban kosong: gagal & tidak ada yang diubah');
  ok(user('rina.admin@primaderma.id').startsWith('Rina Kartika|admin|1|'), 'Admin tetap aktif di semua skenario');

  // ---------------------------------------------------------------- Admin: tombol + akun baru bisa dipakai
  const rina = await login('rina.admin@primaderma.id');
  let x = await env.api(rina, 'pengaturan/sinkron_pabrik', {});
  ok(x.ok && /Karyawan: akun baru 0, diubah 1/.test(x.message), 'Sinkron sekarang: Nadia aktif lagi mengikuti pabrik — ' + x.message);
  await rina.goto(B + '/pengaturan/pabrik');
  ok(await rina.getAttribute('[data-factory-run="karyawan"] [data-factory-status]', 'data-factory-status') === 'berhasil', 'Pengaturan: sinkron Karyawan "Berhasil"');
  const nadiaId = sql("SELECT id FROM users WHERE email = 'nadia.uji@unitedfarmatic.com'");
  x = await env.api(rina, 'pengguna/reset_password/' + nadiaId, {});
  const pw = (((x.notice && x.notice.html) || '').match(/font-mono[^>]*>([^<]+)</) || [])[1];
  ok(x.ok && !!pw, 'Admin mereset kata sandi akun baru (Pengguna → Reset sandi)');
  const nadia = await login('nadia.uji@unitedfarmatic.com', pw || 'x');
  ok(/akun\/password/.test(nadia.url()), 'Akun baru bisa login & langsung diminta mengganti kata sandi');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

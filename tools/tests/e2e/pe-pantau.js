// PE pantau saja (Analitik gabungan PR 5, migrasi 120, docs/keputusan/2026-12-27-analitik-gabungan.md §3): halaman TL & Supervisor
// PDC terbuka nasional, dua unit kerja; izin akses.pantau membuat server menolak semua simpan (kecuali Akun saya, lonceng & penanda)
// dan tombol simpan / hapus disembunyikan.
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
  sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
    SELECT 'UJI pe', 'pe@primaderma.id', kata_sandi, (SELECT id FROM roles WHERE kode = 'pe'), NULL, 1, 0, NOW() FROM users
    WHERE email = 'rina.admin@primaderma.id'`);
  const pe = await login('pe@primaderma.id');
  const status = async url => (await pe.request.get(B + '/' + url)).status();

  ok(/\/dashboard$/.test(pe.url()) && await pe.locator('body[data-pantau] [data-pantau-info]').isVisible()
    && await pe.locator('[data-unit-switch]').count() > 0,
    'PE: setelah login ke Dashboard, banner Mode pantau, pemilih unit Retail | Primaderma Center');

  const open = ['dashboard', 'logbook', 'stok', 'performa', 'laporan/penjualan', 'follow-up/pantau', 'kunjungan-tl/pantau', 'jadwal-pabrik',
    'customer', 'analitik/laporan', 'pdc', 'pdc/tugas', 'pdc/follow-up', 'pdc/analisis-kulit', 'pdc/online', 'pdc/penjualan', 'pdc/live',
    'pdc/tester', 'pdc/analitik/laporan', 'stok-tl'];
  const shut = ['permohonan', 'stok-tl/koreksi', 'target', 'logbook/tambah', 'stok/selisih', 'pdc/gabung', 'pengguna', 'master/toko', 'pdc/pengaturan'];
  const got = {};
  for (const u of open.concat(shut)) got[u] = await status(u);
  ok(open.every(u => got[u] === 200), 'PE: halaman TL & Supervisor PDC terbuka — ' + open.filter(u => got[u] !== 200).map(u => u + '=' + got[u]).join(', '));
  ok(shut.every(u => got[u] === 403), 'PE: halaman kerja lain ditolak (Permohonan, Target, Input LogBook, Selisih, Gabung, Pengguna, Master) — '
    + shut.filter(u => got[u] !== 403).map(u => u + '=' + got[u]).join(', '));

  const cust = sql('SELECT id FROM customers ORDER BY id LIMIT 1');
  const notes = () => sql('SELECT COUNT(*) FROM pdc_customer_notes');
  const before = notes();
  let r = await env.api(pe, 'pdc/pelanggan/catatan/' + cust, { isi: 'Coba PE' });
  ok(r.ok === false && /Akun pantau hanya bisa melihat/.test(r.message) && notes() === before,
    'PE: simpan catatan pelanggan ditolak server (403, catatan tidak bertambah)');
  r = await env.api(pe, 'notifikasi/baca', {});
  const mark = await env.api(pe, 'analitik/laporan/penanda', { jenis: 'lain', judul: 'Coba PE', mulai: '2024-03-12', sampai: '', kode_barang: '', berlaku: 'semua' });
  ok(r.ok === true && mark.ok === true, 'PE: tandai notifikasi dibaca & tambah penanda tetap boleh');

  const hidden = async (p, url, sel) => {
    await p.goto(B + '/' + url);
    return p.$$eval(sel, els => els.length ? els.every(e => getComputedStyle(e).display === 'none') : null);
  };
  const noteForm = '[data-pdc-note-form]';
  const admin = await login('rina.admin@primaderma.id');
  const seen = [await hidden(pe, 'customer/lihat/' + cust, noteForm), await hidden(admin, 'customer/lihat/' + cust, noteForm),
    await hidden(pe, 'akun/username', '[data-ajax-form]')];
  ok(seen.join() === 'true,false,false',
    'Form catatan pelanggan disembunyikan bagi PE (Admin tetap melihat); form di Akun saya tetap tampil — ' + seen.join());
  await pe.goto(B + '/analitik/laporan');
  ok(await pe.locator('[data-an-tab]').count() > 0 && await pe.locator('[data-al-conclusion]').count() === 0,
    'PE: Laporan Analitik lengkap dengan tab rinci, tanpa Kesimpulan eksekutif');

  ok(errors.length === 0, 'Tanpa galat JavaScript' + (errors.length ? ': ' + errors.slice(0, 3).join(' | ') : ''));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

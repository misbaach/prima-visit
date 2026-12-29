// Sinkron data pabrik — Jadwal (endpoint planning_store) & halaman Jadwal & Kehadiran (keputusan 2 Des 2026). Vendor belum
// mengirim jadwal, jadi data tiruan dibuat di sini dengan tanggal relatif hari ini (tools/tests/.out/ufi-jadwal*) memakai
// nama field yang ditebak dari visit_store. Cakupan: BA jadwalnya sendiri; TL jadwalnya + BA di kotanya; Admin & MR semua.
const fs = require('fs');
const path = require('path');
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

const TODAY = env.today();
const d = n => new Date(Date.parse(TODAY + 'T00:00:00Z') + n * 86400000).toISOString().slice(0, 10);
const FIX = path.join(__dirname, '..', 'fixtures', 'ufi');
/** Folder API tiruan: store & employee dari fixtures/ufi, planning_store & visit_store dari argumen → env PF_UFI_API_BASE */
function api(name, planning, visits) {
  const dir = env.out('ufi-jadwal-' + name);
  fs.mkdirSync(dir, { recursive: true });
  for (const f of ['store.json', 'employee.json']) fs.copyFileSync(path.join(FIX, f), path.join(dir, f));
  fs.writeFileSync(path.join(dir, 'planning_store.json'), JSON.stringify(planning));
  fs.writeFileSync(path.join(dir, 'visit_store.json'), JSON.stringify(visits));
  return { PF_UFI_API_BASE: 'file://' + dir.split(path.sep).join('/') + '/' };
}
const plan = (code, emp, store, day, start, end) => ({ Code_planning: code, 'Code (employee)': emp, 'Code_internal (store)': store,
  Date: day, start, end, status: null });
const visit = (code, emp, store, day, inAt, outAt, validasi) => ({ Code_visit: code, 'Code (employee)': emp, 'Code_internal (store)': store,
  Date: day, 'check in': day + 'T' + inAt + ':00+07:00', 'check out': outAt ? day + 'T' + outAt + ':00+07:00' : null, validasi, status: null });

const PLANNING = [
  plan('PLN-UJI-001', 'EMP-UJI-01', 'OTL90001', d(-3), '10:00', '17:00'),   // Ayu: hadir 09:58
  plan('PLN-UJI-002', 'EMP-UJI-01', 'OTL90002', d(-2), '09:00', '17:00'),   // Ayu: terlambat 10:15 (absen invalid)
  plan('PLN-UJI-003', 'EMP-UJI-01', 'OTL90001', d(-1), '09:00', '17:00'),   // Ayu: tidak hadir
  plan('PLN-UJI-004', 'EMP-UJI-01', 'OTL90001', d(2), '09:00', '17:00'),    // Ayu: terjadwal
  { 'Code (employee)': 'EMP-UJI-09', 'Code_internal (store)': 'OTL90001', Date: d(1),   // Bayu (TL) — tanpa kode jadwal, jam ISO
    start: d(1) + 'T08:00:00+07:00', end: d(1) + 'T16:00:00+07:00' },
  plan('PLN-UJI-006', 'EMP-UJI-08', 'OTL90001', d(1), '09:00', '17:00'),    // Dewi (TL lain) di toko Kediri
  { code_planning: 'PLN-UJI-007', Code_employee: 'EMP-UJI-07', Code_internal_store: 'OTL90003', planned_date: d(1),   // Silvy, Blitar;
    start_time: '9:00', end_time: '17:00' },                                                                          // nama field lain
  plan('PLN-UJI-008', 'EMP-UJI-01', '', d(1), '09:00', '17:00'),            // tanpa kode toko → dilewati
];
const VISITS = [
  visit('VST-J-001', 'EMP-UJI-01', 'OTL90001', d(-3), '09:58', '17:05', 'valid'),
  visit('VST-J-002', 'EMP-UJI-01', 'OTL90002', d(-2), '10:15', '17:00', 'invalid'),
  visit('VST-J-003', 'EMP-UJI-01', 'OTL90003', d(-1), '13:00', null, 'valid'),   // Ayu di luar jadwal
  visit('VST-J-004', 'EMP-UJI-02', 'STR-UJI-999', d(-1), '09:00', null, 'valid'),   // karyawan tanpa jadwal: bukan "di luar jadwal"
];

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
  const PAGE = B + '/jadwal-pabrik';
  const menu = p => p.$$eval('#sidebar nav a, nav[aria-label="Menu utama"] a', as => as.map(a => a.getAttribute('href') || ''));
  const count = async (p, key) => +(await p.textContent(`[data-jadwal-counts] [data-count="${key}"] span:last-child`)).replace(/\./g, '');
  const rows = p => p.$$eval('[data-jadwal-row]', trs => trs.map(t => t.dataset.status + ':' + t.textContent.replace(/\s+/g, ' ').trim()));
  const jadwal = kunci => sql(`SELECT CONCAT_WS('|', kode_karyawan, kode_toko, tanggal, IFNULL(jam_mulai, '-'), IFNULL(jam_selesai, '-'),
    IFNULL(user_id, '-'), IFNULL(store_id, '-')) FROM ufi_jadwal WHERE kunci = '${kunci}'`);

  // ---------------------------------------------------------------- sebelum ada jadwal
  let ayu = await login('ayu.ba@primaderma.id');
  ok((await menu(ayu)).some(h => /jadwal-pabrik/.test(h)) && (await ayu.goto(PAGE)).status() === 200
    && await ayu.isVisible('[data-jadwal-kosong]'), 'BA: menu Jadwal & Kehadiran ada; sebelum vendor mengisi jadwal tampil "belum tersedia"');
  let out = env.cron('ufi');
  ok(/Sinkron Jadwal: baru 0, diubah 0, dihapus 0, baru tertaut 0 — jadwal dari pabrik masih kosong\./.test(out),
    'Cron ufi dengan planning_store kosong (keadaan vendor sekarang): berhasil, ringkasan "masih kosong"');

  // ---------------------------------------------------------------- sinkron pertama
  const FULL = api('penuh', PLANNING, VISITS);
  out = env.cron('ufi', FULL);
  ok(/Sinkron Jadwal: baru 7, diubah 0, dihapus 0, baru tertaut 7, dilewati 1 \(kode karyawan\/toko\/tanggal kosong\)/.test(out),
    'Cron ufi: 7 jadwal baru (2 variasi nama field terbaca), 7 tertaut ke toko, 1 tanpa kode toko dilewati');
  const otl1 = sql("SELECT id FROM stores WHERE kode_pabrik = 'OTL90001'");
  ok(jadwal('P:PLN-UJI-001') === `EMP-UJI-01|OTL90001|${d(-3)}|10:00:00|17:00:00|-|${otl1}`, 'Kode jadwal jadi kunci; jam "10:00" → 10:00:00');
  ok(sql("SELECT CONCAT(jam_mulai, '|', jam_selesai) FROM ufi_jadwal WHERE kunci LIKE 'N:%'") === '08:00:00|16:00:00', 'Jam ISO → jam WIB');
  ok(jadwal('P:PLN-UJI-007').startsWith(`EMP-UJI-07|OTL90003|${d(1)}|09:00:00|`), 'Nama field lain (Code_employee, planned_date, start_time "9:00") tetap terbaca');
  ok(sql("SELECT data_mentah LIKE '%\"Code_planning\":\"PLN-UJI-001\"%' FROM ufi_jadwal WHERE kunci = 'P:PLN-UJI-001'") === '1', 'Baris asli API disimpan utuh');
  out = env.cron('ufi', FULL);
  ok(/Sinkron Jadwal: baru 0, diubah 0, dihapus 0, baru tertaut 0, dilewati 1/.test(out), 'Sinkron ulang tanpa perubahan');

  // ---------------------------------------------------------------- akun diberi kode pabrik → tertaut
  for (const [email, kode] of [['ayu.ba', 'EMP-UJI-01'], ['bayu.tl', 'EMP-UJI-09'], ['dewi.tl', 'EMP-UJI-08'], ['silvy.ba', 'EMP-UJI-07']]) {
    sql(`UPDATE users SET kode_pabrik = '${kode}' WHERE email = '${email}@primaderma.id'`);
  }
  out = env.cron('ufi', FULL);
  ok(/Sinkron Jadwal: baru 0, diubah 0, dihapus 0, baru tertaut 7/.test(out), 'Kode karyawan diisi di akun: jadwal lama ikut tertaut');

  // ---------------------------------------------------------------- Admin: semua + status kehadiran
  const rina = await login('rina.admin@primaderma.id');
  await rina.goto(PAGE);
  const all = await rows(rina);
  ok(all.length === 8, 'Admin: 7 jadwal + 1 absensi di luar jadwal (karyawan tanpa jadwal tidak ikut) — ' + all.length);
  ok(await count(rina, 'total') === 8 && await count(rina, 'terjadwal') === 4 && await count(rina, 'hadir') === 1
    && await count(rina, 'terlambat') === 1 && await count(rina, 'tidak_hadir') === 1 && await count(rina, 'di_luar_jadwal') === 1,
    'Ringkasan: terjadwal 4, hadir 1, terlambat 1, tidak hadir 1, di luar jadwal 1');
  ok(all.some(r => /^hadir:.*Ayu Pratiwi.*TOKO UJI SATU.*10:00–17:00.*09:58.*17:05/.test(r)), 'Hadir: jadwal 10:00–17:00, masuk 09:58');
  ok(all.some(r => /^terlambat:.*10:15.*Absen tidak valid/.test(r)), 'Terlambat (> 15 menit) + tanda absen tidak valid');
  ok(all.some(r => /^di_luar_jadwal:.*TOKO UJI BLITAR.*13:00/.test(r)), 'Absensi tanpa jadwal yang cocok: Di luar jadwal');
  const days = await rina.$$eval('[data-jadwal-day]', trs => trs.map(t => t.dataset.jadwalDay));
  ok(days.join() === [d(2), d(1), d(-1), d(-2), d(-3)].join() && !(await rina.textContent('thead')).includes('Tanggal'),
    'Dikelompokkan per hari, tanggal terbaru di atas; kolom Tanggal diganti judul hari — ' + days.join());
  ok(await rina.isVisible('[data-pabrik-tabs] a[href$="absensi-pabrik"]') && /berhasil/.test(await rina.textContent('[data-jadwal-sync]')),
    'Admin: tab Log absensi & info sinkron jadwal');
  await rina.click('[data-jadwal-counts] [data-count="tidak_hadir"]'); await rina.waitForLoadState('load');
  ok((await rows(rina)).length === 1 && (await rows(rina))[0].startsWith('tidak_hadir:'), 'Klik ringkasan "Tidak hadir" menyaring daftar');
  await rina.goto(B + '/absensi-pabrik');
  ok(await rina.getAttribute('[data-pabrik-tabs] a[href$="absensi-pabrik"]', 'aria-current') === 'page'
    && (await menu(rina)).some(h => /jadwal-pabrik/.test(h)), 'Log absensi: tab aktif, menu tetap Jadwal & Kehadiran');

  // ---------------------------------------------------------------- cakupan per peran
  await ayu.goto(PAGE);
  const own = await rows(ayu);
  ok(own.length === 5 && !(await ayu.isVisible('[data-pabrik-tabs]')) && !(await ayu.textContent('thead')).includes('Nama BA'),
    'BA: hanya jadwalnya sendiri (4 jadwal + 1 di luar jadwal), tanpa kolom Nama BA & tanpa tab Log absensi');
  ok((await ayu.goto(B + '/absensi-pabrik')).status() === 403, 'BA: Log absensi ditolak (403)');
  const bayu = await login('bayu.tl@primaderma.id');
  await bayu.goto(PAGE);
  const tl = await rows(bayu);
  ok(tl.length === 5 && tl.some(r => /Bayu Santoso.*08:00–16:00/.test(r)) && tl.filter(r => /Ayu Pratiwi/.test(r)).length === 4,
    'TL: jadwalnya sendiri + jadwal BA di toko kotanya (Kediri)');
  ok(!tl.some(r => /DEWI|Silvy|BLITAR/i.test(r)), 'TL: tanpa jadwal TL lain, tanpa BA/toko di luar kotanya');
  const dewi = await login('dewi.tl@primaderma.id');
  await dewi.goto(PAGE);
  ok((await rows(dewi)).length === 1, 'TL lain (Jombang): hanya jadwalnya sendiri walau tokonya di Kediri');
  const putri = await login('putri.ba@primaderma.id');
  await putri.goto(PAGE);
  ok((await rows(putri)).length === 0 && !(await putri.isVisible('[data-jadwal-kosong]')), 'BA tanpa kode pabrik: daftar kosong (bukan "belum tersedia")');
  const sinta = await login('sinta.mr@primaderma.id');
  await sinta.goto(PAGE);
  ok((await rows(sinta)).length === 8 && await sinta.isVisible('[data-pabrik-tabs]'), 'Manager Retail: semua jadwal + tab Log absensi');

  // ---------------------------------------------------------------- jadwal batal, jawaban kosong, format asing
  out = env.cron('ufi', api('batal', PLANNING.filter(p => p.Code_planning !== 'PLN-UJI-004'), VISITS));
  ok(/Sinkron Jadwal: baru 0, diubah 0, dihapus 1/.test(out) && jadwal('P:PLN-UJI-004') === '', 'Jadwal yang hilang dari pabrik dihapus');
  out = env.cron('ufi', env.ufiFixture('ufi-kosong'));
  ok(/Sinkron Jadwal: baru 0, diubah 0, dihapus 0/.test(out) && +sql('SELECT COUNT(*) FROM ufi_jadwal') === 6, 'Jawaban kosong: jadwal lama tidak dihapus');
  out = env.cron('ufi', api('asing', [{ foo: 1, tgl_rencana: d(1) }, { foo: 2 }], []));
  ok(/GAGAL sinkron Jadwal: Format jadwal dari pabrik belum dikenali: 2 baris .*Field yang diterima: foo, tgl_rencana/.test(out)
    && +sql('SELECT COUNT(*) FROM ufi_jadwal') === 6, 'Format asing: sinkron gagal dengan daftar field, data lama tetap');
  await rina.goto(B + '/pengaturan/pabrik');
  ok(await rina.getAttribute('[data-factory-run="jadwal"] [data-factory-status]', 'data-factory-status') === 'gagal'
    && /belum dikenali/.test(await rina.textContent('[data-factory-run="jadwal"] [data-factory-summary]')), 'Pengaturan: Jadwal "Gagal" + alasannya');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

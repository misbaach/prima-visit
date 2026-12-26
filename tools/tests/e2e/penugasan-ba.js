// Penugasan BA ke toko & status aktif otomatis (migrasi 066, keputusan 7 Des 2026): toko aktif = ada BA aktif ditugaskan & tidak
// ditutup pabrik. Pilihan toko BA = toko yang ditugaskan; Kunjungan TL tetap ke semua toko kotanya; impor Excel (Admin/MR).
// Demo: setiap BA ditugaskan ke semua toko aktif di kotanya (Migrate::demo), jadi perilaku lama tetap sama.
const fs = require('fs');
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

/** Berkas .xlsx uji dibuat dengan Xlsx_stream milik aplikasi (format sama dengan templat) */
function xlsx(name, rows) {
  const file = env.out(name), php = env.out(name + '.php');
  const header = ['No', 'Kode Toko (pabrik)', 'Nama Toko', 'Kota', 'Status di Pabrik', 'Email BA 1', 'Email BA 2', 'Email BA 3', 'Catatan'];
  fs.writeFileSync(php, `<?php define('BASEPATH', 'x'); require ${JSON.stringify(require('path').join(__dirname, '..', '..', '..', 'application', 'libraries', 'Xlsx_stream.php'))};
file_put_contents(${JSON.stringify(file)}, (new Xlsx_stream())->build(json_decode(${JSON.stringify(JSON.stringify(header))}, TRUE), json_decode(${JSON.stringify(JSON.stringify(rows))}, TRUE), 'Penugasan BA'));`);
  require('child_process').execSync(JSON.stringify(env.PHP) + ' ' + JSON.stringify(php));
  return file;
}

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email) {
    const p = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForLoadState('load');
    return p;
  }
  const api = env.api;
  const bas = id => sql(`SELECT IFNULL(GROUP_CONCAT(user_id ORDER BY user_id), '') FROM store_ba WHERE store_id = ${id}`);
  const aktif = id => sql(`SELECT status_aktif FROM stores WHERE id = ${id}`);
  const cities = id => sql(`SELECT IFNULL(GROUP_CONCAT(kota_id ORDER BY kota_id), '') FROM user_cities WHERE user_id = ${id}`);
  const choices = async p => { await p.goto(B + '/toko-hari-ini'); return p.$$eval('[name="store_id"]', els => [...new Set(els.flatMap(el => el.tagName === 'SELECT'
    ? [...el.options].map(o => o.value).filter(Boolean) : [el.value]))].map(Number).sort((a, b) => a - b).join(',')); };
  const AYU = 10, PUTRI = 11, SITI = 12, SILVY = 13, MAYA = 14, RAHMA = 15, KEISHA = 16;

  ok(sql('SELECT COUNT(*) FROM stores WHERE status_aktif = 0') === '0' && bas(1) === `${AYU},${PUTRI},${SITI}`,
    'Demo: semua toko aktif, BA bertugas di toko aktif kotanya (Cantik Anggun: Ayu, Putri, Siti)');

  // ---------------------------------------------------------------- Admin: halaman & atur BA satu toko
  const rina = await login('rina.admin@primaderma.id');
  await rina.goto(B + '/penugasan-ba');
  ok(await rina.locator('[data-ba-row]').count() === +sql('SELECT COUNT(*) FROM stores') && await rina.isVisible('[data-modal-open="#impor-modal"]'),
    'Admin: semua toko tampil + tombol Impor Excel');
  await rina.click('[data-ba-row="1"] [data-modal-open="#ba-modal"]');
  ok(await rina.isChecked(`#ba-modal [name="ba_ids[]"][value="${AYU}"]`) && !(await rina.isChecked(`#ba-modal [name="ba_ids[]"][value="${MAYA}"]`)),
    'Modal Atur BA: BA yang bertugas tercentang');
  await rina.fill('[data-ba-search]', 'maya');
  ok(await rina.isVisible(`#ba-modal label:has([value="${MAYA}"])`) && !(await rina.isVisible(`#ba-modal label:has([value="${AYU}"])`)), 'Cari BA di modal');
  await rina.click('#ba-modal [data-modal-close]');

  let r = await api(rina, 'penugasan-ba/simpan', { store_id: 3 });
  ok(r.ok && bas(3) === '' && aktif(3) === '0', 'Semua BA dilepas dari Anita Grosir → toko nonaktif');
  const ayu = await login('ayu.ba@primaderma.id');
  ok(!(await choices(ayu)).split(',').includes('3'), 'Toko tanpa BA hilang dari pilihan toko hari ini BA');
  r = await api(rina, 'penugasan-ba/simpan', { store_id: 3, 'ba_ids[0]': AYU });
  ok(r.ok && bas(3) === String(AYU) && aktif(3) === '1', 'Ayu ditugaskan lagi → toko aktif');
  r = await api(rina, 'penugasan-ba/simpan', { store_id: 3, 'ba_ids[0]': AYU, 'ba_ids[1]': SILVY });
  ok(r.ok && /Kota tugas BA ditambahkan: .*Silvy Kinara → Kediri/i.test(r.message) && cities(SILVY) === '1,2',
    'BA Jombang ditugaskan ke toko Kediri → Kediri otomatis masuk kota tugasnya');
  const silvy = await login('silvy.ba@primaderma.id');
  ok((await choices(silvy)) === `3,4`, 'Pilihan toko BA = toko yang ditugaskan (Putro Joyo + Anita Grosir), bukan semua toko kotanya');
  ok((await silvy.$$eval('[data-today-city]', els => els.map(e => e.textContent.trim()).sort().join(','))) === 'Jombang,Kediri',
    'Kartu toko menampilkan nama kota tiap toko');
  ok(!/Independent|Guardian|Watsons/.test(await silvy.textContent('[data-today-form]')), 'Kartu toko: nama, kota & alamat saja — tanpa retailer');

  // ---------------------------------------------------------------- BA nonaktif / kota dilepas
  r = await api(rina, 'pengguna/status', { id: SILVY, aktif: 0 });
  ok(r.ok && aktif(4) === '0' && aktif(3) === '1', 'BA satu-satunya dinonaktifkan → tokonya (Putro Joyo) ikut nonaktif');
  r = await api(rina, 'pengguna/status', { id: SILVY, aktif: 1 });
  ok(r.ok && aktif(4) === '1', 'BA diaktifkan lagi → toko aktif lagi');
  r = await api(rina, 'pengguna/simpan', { id: SILVY, nama_lengkap: 'Silvy Kinara', email: 'silvy.ba@primaderma.id', role: 'ba', status_aktif: '1', 'kota_ids[0]': 2 });
  ok(r.ok && bas(3) === String(AYU), 'Kota Kediri dilepas dari BA → penugasannya di toko Kediri ikut dilepas');

  // ---------------------------------------------------------------- tampilan Master Toko & Master BA
  await rina.goto(B + '/master/toko');
  ok(await rina.locator('#crud-modal [name="status_aktif"]').count() === 0 && /BA bertugas/.test(await rina.textContent('#crud-table thead')),
    'Master Toko: tanpa sakelar status (otomatis) + kolom BA bertugas');
  r = await api(rina, 'master/simpan/toko', { nama_toko: 'Cantik Kediri', kode: 'CNTK', retailer_id: 1, kota_id: 1, alamat: 'Kediri' });
  const cantik = sql("SELECT id FROM stores WHERE kode = 'CNTK'");
  ok(r.ok && aktif(cantik) === '0', 'Toko baru dari Master Toko: nonaktif sampai ada BA');
  await rina.goto(B + '/master/ba');
  ok(/Toko ditugaskan/.test(await rina.textContent('#crud-table thead')), 'Master BA: kolom jumlah toko ditugaskan');

  // ---------------------------------------------------------------- TL: hanya kotanya; kunjungan tetap ke toko tanpa BA
  const bayu = await login('bayu.tl@primaderma.id');
  ok((await bayu.goto(B + '/penugasan-ba')).status() === 403, 'TL bawaan: Penugasan BA disembunyikan & ditolak (migrasi 108)');
  env.grant('bayu.tl@primaderma.id', ['penugasan.ba']);   // dibuka per akun (Permission) untuk menguji batas wilayah TL
  await bayu.goto(B + '/penugasan-ba');
  ok(await bayu.locator('[data-ba-row]').count() === +sql('SELECT COUNT(*) FROM stores WHERE kota_id = 1') && !(await bayu.isVisible('[data-modal-open="#impor-modal"]')),
    'TL: hanya toko kotanya (Kediri), tanpa impor');
  r = await api(bayu, 'penugasan-ba/simpan', { store_id: 2, 'ba_ids[0]': MAYA });
  ok(!r.ok && bas(2) === `${AYU},${PUTRI},${SITI}`, 'TL tidak bisa menugaskan BA di luar wilayahnya');
  r = await api(bayu, 'penugasan-ba/simpan', { store_id: 5, 'ba_ids[0]': AYU });
  ok(!r.ok, 'TL tidak bisa mengatur toko kota lain');
  r = await api(bayu, 'penugasan-ba/simpan', { store_id: cantik, 'ba_ids[0]': PUTRI });
  ok(r.ok && aktif(cantik) === '1', 'TL menugaskan BA kotanya ke toko baru → toko aktif');
  r = await api(rina, 'penugasan-ba/simpan', { store_id: 2 });   // Galuh Kosmetik tanpa BA
  ok(r.ok && aktif(2) === '0', 'Galuh Kosmetik tanpa BA → nonaktif');
  await bayu.goto(B + '/kunjungan-tl');
  ok(await bayu.$('[name="store_id"] option[value="2"], [name="store_id"][value="2"]') !== null, 'Kunjungan Toko TL: toko tanpa BA tetap bisa dipilih');
  r = await api(bayu, 'kunjungan-tl/check_in', { store_id: 2 });
  ok(r.ok, 'TL check-in di toko yang belum ada BA (pengajuan toko)');
  ok((await bayu.request.get(B + '/penugasan-ba/templat')).status() === 403 && !(await api(bayu, 'penugasan-ba/impor', {})).ok, 'TL: templat & impor ditolak');
  env.ungrant('bayu.tl@primaderma.id', ['penugasan.ba']);

  // ---------------------------------------------------------------- toko ditutup pabrik
  sql("UPDATE stores SET kode_pabrik = 'OTL00001', aktif_pabrik = 0 WHERE id = 1");
  await api(rina, 'penugasan-ba/simpan', { store_id: 2, 'ba_ids[0]': AYU });   // simpan apa pun → status dihitung ulang
  await rina.goto(B + '/penugasan-ba');
  ok(aktif(1) === '0' && await rina.isVisible('[data-ba-closed]') && (await rina.getAttribute('[data-ba-row="1"]', 'data-f-status')) === 'Ditutup pabrik',
    'Toko ditutup pabrik → nonaktif walau ada BA, peringatan tampil');

  // ---------------------------------------------------------------- impor Excel
  const file = xlsx('penugasan-uji.xlsx', [
    [1, '', 'GALUH KOSMETIK', 'Kediri', '', 'ayu.ba@primaderma.id', 'siti.ba@primaderma.id', '', ''],   // nama + kota
    [2, 'TSM', 'apa saja', 'Bandung', '', 'maya.ba@primaderma.id', '', '', ''],                          // kode manual
    [3, 'Ciwalk', '', 'Bandung', '', 'keisha.ba@primaderma.id', '', '', ''],                             // BA Surabaya → +Bandung
    [4, 'Pakuwon', '', 'Surabaya', '', 'belum.ada@primaderma.id', '', '', ''],                           // email tanpa akun
    [5, '', 'Toko Tidak Ada', 'Kediri', '', 'ayu.ba@primaderma.id', '', '', ''],                         // toko tidak ditemukan
    ['', '', '', '', '', '', '', '', ''],
  ]);
  await rina.goto(B + '/penugasan-ba');
  await rina.click('[data-modal-open="#impor-modal"]');
  await rina.setInputFiles('#impor-berkas', file);
  await rina.click('#impor-modal [type="submit"]');
  await rina.waitForSelector('[data-impor-laporan]');
  const rep = await rina.textContent('[data-impor-laporan]');
  ok((await rina.textContent('[data-r="toko"]')).trim() === '4' && /2 baris \/ penugasan dilewati/.test(rep)
    && /belum\.ada@primaderma\.id belum punya akun/.test(rep) && /Toko Tidak Ada/.test(rep), 'Laporan impor: 4 toko diproses, 2 dilewati beserta alasannya');
  ok(/Keisha Bella → Bandung/i.test(rep) && cities(KEISHA) === '3,4', 'Impor: kota toko ditambahkan ke kota tugas BA');
  ok(bas(2) === `${AYU},${SITI}` && bas(7) === String(MAYA) && bas(6) === String(KEISHA) && bas(10) === '' && aktif(10) === '0',
    'Impor: BA tiap toko diganti persis sesuai berkas (Pakuwon tanpa BA → nonaktif)');
  ok(bas(5) === `${MAYA},${RAHMA}`, 'Toko yang tidak ada di berkas tidak diubah');
  const tpl = await rina.request.get(B + '/penugasan-ba/templat');
  ok(tpl.status() === 200 && /spreadsheetml/.test(tpl.headers()['content-type']), 'Unduh templat: berkas Excel');
  r = await api(rina, 'penugasan-ba/impor', {});
  ok(!r.ok && r.errors && r.errors.berkas, 'Impor tanpa berkas ditolak');

  // ---------------------------------------------------------------- hak akses
  await api(ayu, 'toko-hari-ini/pilih', { store_id: 2 });   // toko hari ini tetap aktif (toko lain sudah ditutup skenario di atas)
  ok((await ayu.goto(B + '/penugasan-ba')).status() === 403, 'BA: halaman Penugasan BA ditolak');
  const sinta = await login('sinta.mr@primaderma.id');
  await sinta.goto(B + '/dashboard');
  const menuPenugasan = await sinta.locator('a[href$="/penugasan-ba"]').count();
  ok((await sinta.goto(B + '/penugasan-ba')).status() === 403 && menuPenugasan === 0,
    'Manager Retail (migrasi 111): halaman Penugasan BA ditolak, tanpa menu');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

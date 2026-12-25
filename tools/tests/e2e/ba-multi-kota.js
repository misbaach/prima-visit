// Beauty Advisor memegang beberapa kota (migrasi 065, user_cities seperti TL; keputusan 7 Des 2026: diatur manual per BA).
// Pilihan toko BA = toko aktif di semua kotanya; BA lintas wilayah muncul di daftar BA setiap TL yang memegang salah satu kotanya;
// TL hanya boleh mengubah kota BA di wilayahnya sendiri (kota di luar wilayahnya dipertahankan).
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
    await p.click('button[type=submit]'); await p.waitForLoadState('load');
    return p;
  }
  const api = env.api;
  const cities = id => sql(`SELECT IFNULL(GROUP_CONCAT(kota_id ORDER BY kota_id), '') FROM user_cities WHERE user_id = ${id}`);
  const SILVY = 13, AYU = 10, KEDIRI = 1, JOMBANG = 2, BANDUNG = 3;
  const SIL = /Silvy Kinara/i;   // nama disimpan HURUF BESAR lewat form
  const silvy = { id: SILVY, nama_lengkap: 'Silvy Kinara', email: 'silvy.ba@primaderma.id', no_hp: '0812-2000-3013', status_aktif: '1' };
  const storeChoices = p => p.$$eval('[name="store_id"]', els => [...new Set(els.flatMap(el => el.tagName === 'SELECT'
    ? [...el.options].map(o => o.value).filter(Boolean) : [el.value]))].length);
  const masterBa = async p => { await p.goto(B + '/master/ba'); return p.textContent('#crud-table'); };

  ok(sql(`SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.kode = 'ba' AND u.kota_id IS NOT NULL
    AND NOT EXISTS (SELECT 1 FROM user_cities uc WHERE uc.user_id = u.id AND uc.kota_id = u.kota_id)`) === '0' && cities(SILVY) === String(JOMBANG),
    'Migrasi: kota tugas tiap BA yang sudah ada tersalin ke user_cities');

  // ---------------------------------------------------------------- Admin: Pengguna & Data Master BA
  const admin = await login('rina.admin@primaderma.id');
  await admin.goto(B + '/pengguna');
  await admin.click(`[data-fill*='"email":"silvy.ba@primaderma.id"']`);
  await admin.waitForSelector('#user-modal:not(.hidden)');
  await admin.waitForSelector('[data-kota-multi]:not(.hidden)', { timeout: 3000 }).catch(() => {});   // role diterapkan setelah modal terbuka
  ok(await admin.isVisible('[data-kota-multi]') && !(await admin.isVisible('[data-kota-field]')) && await admin.isVisible('[data-kota-help="ba"]')
    && await admin.isChecked(`[name="kota_ids[]"][value="${JOMBANG}"]`), 'Pengguna: BA memakai kotak centang kota (seperti TL), kota lama tercentang');
  let r = await api(admin, 'pengguna/simpan', Object.assign({ role: 'ba' }, silvy));
  ok(!r.ok && r.errors && r.errors.kota_ids, 'BA tanpa kota ditolak ("Pilih minimal satu kota")');
  r = await api(admin, 'pengguna/simpan', Object.assign({ role: 'ba', 'kota_ids[0]': JOMBANG, 'kota_ids[1]': KEDIRI }, silvy));
  ok(r.ok && cities(SILVY) === `${KEDIRI},${JOMBANG}`, 'Admin: Silvy memegang Jombang & Kediri');
  let text = await masterBa(admin);
  ok(/Silvy Kinara[\s\S]*Jombang, Kediri/i.test(text), 'Data Master BA: kolom kota "Jombang, Kediri"');
  await admin.selectOption('[data-table-filter][data-filter-key="kota"]', 'Kediri');
  ok(await admin.isVisible('#crud-table tr[data-row]:has-text("Silvy Kinara")'), 'Filter kota "Kediri" memuat BA dua kota');
  await admin.click('#crud-table tr[data-row]:has-text("Silvy Kinara") [data-modal-open]');
  ok(await admin.isChecked(`[name="kota_ids[]"][value="${KEDIRI}"]`) && await admin.isChecked(`[name="kota_ids[]"][value="${JOMBANG}"]`),
    'Form Data Master BA: kedua kota tercentang');
  r = await api(admin, 'master/simpan/ba', { nama_lengkap: 'Uji Dua Kota', email: 'dua.kota@primaderma.id', password: 'AwalSandi123', status_aktif: '1',
    'kota_ids[0]': KEDIRI, 'kota_ids[1]': BANDUNG });
  ok(r.ok && cities(sql("SELECT id FROM users WHERE email = 'dua.kota@primaderma.id'")) === `${KEDIRI},${BANDUNG}`, 'Data Master BA: BA baru dengan dua kota');

  // ---------------------------------------------------------------- BA dua kota: pilihan toko & surat
  // Pilihan toko BA = toko yang ditugaskan (Penugasan BA, migrasi 066): Silvy ditugaskan juga ke satu toko Kediri
  const kediriStore = sql(`SELECT id FROM stores WHERE status_aktif = 1 AND kota_id = ${KEDIRI} ORDER BY id LIMIT 1`);
  r = await api(admin, 'penugasan-ba/simpan', { store_id: kediriStore, 'ba_ids[0]': SILVY });
  const sil = await login('silvy.ba@primaderma.id');
  await sil.goto(B + '/toko-hari-ini');
  ok(r.ok && await storeChoices(sil) === +sql(`SELECT COUNT(*) FROM store_ba WHERE user_id = ${SILVY}`) && await storeChoices(sil) === 2,
    'Toko hari ini: BA dua kota memilih dari toko yang ditugaskan di Jombang & Kediri');
  r = await api(sil, 'toko-hari-ini/pilih', { store_id: kediriStore });
  ok(r.ok, 'BA dua kota boleh memilih toko di kota keduanya');
  await sil.goto(B + '/permohonan/buat');
  ok(await sil.$(`[name="store_id"] option[value="${kediriStore}"], [name="store_id"][value="${kediriStore}"]`) !== null,
    'Form surat permohonan: toko Kediri ada di pilihan BA');

  // ---------------------------------------------------------------- TL: BA lintas wilayah terlihat di kedua TL
  // Data Master BA bawaan hanya Admin; di sini TL diberi pengecualian per akun master.ba untuk menguji aturan wilayahnya
  sql(`INSERT INTO user_permissions (user_id, permission_id, boleh_akses) SELECT u.id, p.id, 1 FROM users u JOIN permissions p
    ON p.kode_fitur = 'master.ba' WHERE u.email IN ('bayu.tl@primaderma.id', 'dewi.tl@primaderma.id', 'hendra.tl@primaderma.id')`);
  const bayu = await login('bayu.tl@primaderma.id');   // TL Kediri
  const dewi = await login('dewi.tl@primaderma.id');   // TL Jombang
  const hendra = await login('hendra.tl@primaderma.id');   // TL Bandung
  ok(SIL.test(await masterBa(bayu)) && SIL.test(await masterBa(dewi)), 'Data Master BA: Silvy tampil di TL Kediri & TL Jombang');
  ok(!SIL.test(await masterBa(hendra)), 'TL kota lain (Bandung) tidak melihat Silvy');
  await bayu.goto(B + '/performa');
  ok(SIL.test(await bayu.textContent('main')) && (await bayu.goto(B + '/performa/ba/' + SILVY)).status() === 200,
    'Performa: TL Kediri melihat & membuka BA lintas wilayah');
  ok((await hendra.goto(B + '/performa/ba/' + SILVY)).status() === 404, 'Performa: TL di luar kota BA ditolak (404)');
  env.grant('bayu.tl@primaderma.id', ['target.manage']);   // Target & KPI disembunyikan dari TL (migrasi 108) — dibuka per akun
  await bayu.goto(B + '/target');
  ok(SIL.test(await bayu.textContent('main')), 'Target: BA lintas wilayah ada di daftar TL Kediri (izin per akun)');
  env.ungrant('bayu.tl@primaderma.id', ['target.manage']);

  // ---------------------------------------------------------------- TL mengubah kota BA: hanya kota di wilayahnya
  r = await api(bayu, 'master/simpan/ba', Object.assign({ 'kota_ids[0]': KEDIRI }, silvy));
  ok(r.ok && cities(SILVY) === `${KEDIRI},${JOMBANG}`, 'TL Kediri menyimpan Silvy hanya dengan Kediri: Jombang (milik TL lain) tetap');
  r = await api(bayu, 'master/simpan/ba', Object.assign({ 'kota_ids[0]': BANDUNG }, silvy));
  ok(!r.ok && cities(SILVY) === `${KEDIRI},${JOMBANG}`, 'TL tidak bisa menambah kota di luar wilayahnya');
  r = await api(bayu, 'master/simpan/ba', silvy);
  ok(r.ok && cities(SILVY) === String(JOMBANG) && !SIL.test(await masterBa(bayu)),
    'TL Kediri melepas Kediri: Silvy kembali hanya Jombang & hilang dari daftar TL Kediri');
  r = await api(bayu, 'master/simpan/ba', Object.assign({ 'kota_ids[0]': KEDIRI }, silvy));
  ok(!r.ok && cities(SILVY) === String(JOMBANG), 'BA di luar wilayah TL tidak bisa diubah TL itu');
  r = await api(bayu, 'master/simpan/ba', { id: AYU, nama_lengkap: 'Ayu Pratiwi', email: 'ayu.ba@primaderma.id', status_aktif: '1' });
  ok(!r.ok && r.errors && r.errors.kota_ids && cities(AYU) === String(KEDIRI), 'BA tanpa kota sama sekali ditolak');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

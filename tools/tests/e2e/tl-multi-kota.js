// Team Leader memegang lebih dari satu kota (migrasi 042, tabel user_cities): diatur Admin di Pengguna & Role (kotak centang),
// wilayah TL = semua kotanya (Stok, LogBook, Kunjungan TL, surat), penanggung jawab tahap TL surat & "kota tanpa TL" ikut user_cities.
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, password, vp) {
    const p = await (await browser.newContext({ viewport: vp || { width: 1280, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', password || 'Primaderma123');
    await p.click('button[type=submit]'); await env.afterLogin(p);
    return p;
  }
  const api = env.api;
  const cities = id => sql(`SELECT IFNULL(GROUP_CONCAT(kota_id ORDER BY kota_id), '') FROM user_cities WHERE user_id = ${id}`);
  const req = id => sql(`SELECT CONCAT(status, '|', IFNULL(tahap, '-'), '|', tanpa_tl) FROM stock_requests WHERE id = ${id}`);
  const BAYU = 2, DEWI = 3, KEDIRI = 1, JOMBANG = 2;

  ok(sql("SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.kode IN ('tl', 'ba') AND u.kota_id IS NOT NULL") === sql('SELECT COUNT(*) FROM user_cities')
    && cities(BAYU) === String(KEDIRI), 'Migrasi: kota tunggal tiap TL yang sudah ada tersalin ke user_cities');

  // ---------------------------------------------------------------- data uji: kota Malang (belum ada TL) + toko + BA
  const admin = await login('rina.admin@primaderma.id');
  await api(admin, 'master/simpan/kota', { nama_kota: 'Malang', kode_kota: 'MLG', provinsi_kode: '35' });
  const MALANG = +sql("SELECT id FROM cities WHERE kode_kota = 'MLG'");
  await api(admin, 'master/simpan/toko', { nama_toko: 'Raya Kosmetik', kode: 'Raya', retailer_id: 1, kota_id: MALANG, alamat: 'Jl. Ijen, Malang', status_aktif: '1' });
  const TOKO = sql("SELECT id FROM stores WHERE kode = 'Raya'");
  await api(admin, 'master/simpan/ba', { nama_lengkap: 'Deca Sari', email: 'deca.ba@primaderma.id', no_hp: '081233334444', 'kota_ids[0]': MALANG, password: 'AwalSandi123', status_aktif: '1' });
  sql("UPDATE users SET wajib_ganti_sandi = 0, tanda_tangan_url = (SELECT f FROM (SELECT tanda_tangan_url f FROM users WHERE id = 10) t) WHERE email = 'deca.ba@primaderma.id'");
  await api(admin, 'penugasan-ba/simpan', { store_id: TOKO, 'ba_ids[0]': sql("SELECT id FROM users WHERE email = 'deca.ba@primaderma.id'") });   // toko aktif = ada BA (066)

  // ---------------------------------------------------------------- Admin: form Pengguna
  await admin.goto(B + '/pengguna');
  await admin.click(`[data-fill*='"email":"bayu.tl@primaderma.id"']`);
  await admin.waitForSelector('#user-modal:not(.hidden)');
  await admin.waitForSelector('[data-kota-multi]:not(.hidden)', { timeout: 3000 }).catch(() => {});   // role diterapkan setelah modal terbuka
  ok(await admin.isVisible('[data-kota-multi]') && !await admin.isVisible('[data-kota-field]') && await admin.isChecked(`[name="kota_ids[]"][value="${KEDIRI}"]`),
    'Ubah TL: pilihan kota berupa kotak centang (bukan satu dropdown), Kediri sudah tercentang');
  await admin.fill('[data-kota-search]', 'mal');
  ok(await admin.isVisible(`[data-kota-option="malang"]`) && !await admin.isVisible(`[data-kota-option="kediri"]`), 'Cari kota menyaring daftar');
  await admin.check(`[name="kota_ids[]"][value="${MALANG}"]`);
  await admin.evaluate(AXE);
  const v = await admin.evaluate(async () => (await axe.run('#user-modal', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
  ok(v.length === 0, 'axe form Pengguna (kotak centang kota): ' + (v.join(', ') || '0 pelanggaran'));
  await admin.click('[data-user-form] [data-modal-submit]');
  await admin.waitForSelector('#user-modal.hidden', { state: 'attached' });
  ok(cities(BAYU) === `${KEDIRI},${MALANG}` && sql(`SELECT kota_id FROM users WHERE id = ${BAYU}`) === String(KEDIRI), 'Simpan: Bayu memegang Kediri + Malang (kota pertama tetap di users.kota_id)');
  await admin.waitForLoadState();
  await admin.goto(B + '/pengguna');
  ok((await admin.textContent(`tr:has-text("bayu.tl@primaderma.id")`)).includes('Kediri, Malang'), 'Daftar Pengguna: kolom kota TL berisi semua kotanya');

  let r = await api(admin, 'pengguna/simpan', { nama_lengkap: 'TL Baru', email: 'tl.baru@primaderma.id', role: 'tl', password: 'AwalSandi123', status_aktif: '1' });
  ok(!r.ok && r.errors && r.errors.kota_ids, 'TL tanpa kota ditolak ("Pilih minimal satu kota")');
  r = await api(admin, 'pengguna/simpan', { nama_lengkap: 'TL Baru', email: 'tl.baru@primaderma.id', role: 'tl', password: 'AwalSandi123', status_aktif: '1', 'kota_ids[0]': JOMBANG, 'kota_ids[1]': 99999 });
  ok(!r.ok && r.errors && r.errors.kota_ids, 'Kota yang tidak ada ditolak');
  r = await api(admin, 'pengguna/simpan', { nama_lengkap: 'TL Baru', email: 'tl.baru@primaderma.id', role: 'tl', password: 'AwalSandi123', status_aktif: '1', 'kota_ids[0]': JOMBANG, 'kota_ids[1]': KEDIRI });
  const baru = sql("SELECT id FROM users WHERE email = 'tl.baru@primaderma.id'");
  ok(r.ok && cities(baru) === `${KEDIRI},${JOMBANG}`, 'TL baru dengan dua kota (satu kota boleh dipegang lebih dari satu TL)');
  r = await api(admin, 'pengguna/simpan', { id: baru, nama_lengkap: 'TL Baru', email: 'tl.baru@primaderma.id', role: 'ba', 'kota_ids[0]': JOMBANG, status_aktif: '1' });
  ok(r.ok && cities(baru) === String(JOMBANG), 'Role diganti TL → BA: kota mengikuti kota tugas BA yang dicentang (migrasi 065)');

  // ---------------------------------------------------------------- Bayu (Kediri + Malang)
  const bayu = await login('bayu.tl@primaderma.id');
  ok((await bayu.textContent('[data-wilayah]')).includes('Kediri, Malang'), 'Header TL: wilayah "Kediri, Malang"');
  await bayu.goto(B + '/stok');
  const stokOpts = await bayu.$$eval('#pilih-toko option', os => os.map(o => o.value));
  ok(stokOpts.includes(TOKO) && stokOpts.includes(sql('SELECT id FROM stores WHERE kota_id = 1 AND status_aktif = 1 ORDER BY id LIMIT 1')), 'Stok: toko Kediri & Malang bisa dipilih');
  await bayu.goto(B + '/kunjungan-tl');
  ok((await bayu.textContent(`#store_id option[value="${TOKO}"]`)).includes('· Malang'), 'Kunjungan TL: toko Malang ada, pilihan menyebut kotanya (TL beberapa kota)');
  r = await api(bayu, 'kunjungan-tl/check_in', { store_id: TOKO });
  ok(r.ok, 'Check-in di toko Malang diterima');
  await bayu.goto(B + '/logbook');
  ok((await bayu.$$eval('select[name=ba] option', os => os.map(o => o.textContent))).some(t => t.includes('DECA SARI')), 'Riwayat LogBook: BA Malang ikut di filter BA');

  // ---------------------------------------------------------------- surat dari Malang → tahap pertama TL (Bayu)
  const deca = await login('deca.ba@primaderma.id', 'AwalSandi123');
  await deca.goto(B + '/permohonan/buat');
  ok(!/belum punya Team Leader/.test(await deca.textContent('main')), 'Form surat BA Malang: tidak lagi "kota belum punya Team Leader"');
  r = await api(deca, 'permohonan/simpan', { store_id: TOKO, keperluan: 'Sample untuk customer baru.', 'items[0][produk_id]': 36, 'items[0][jumlah]': 5, lampiran_kondisi: '@foto' });
  const id = sql('SELECT MAX(id) FROM stock_requests');
  ok(r.ok && req(id) === 'Menunggu|TL|0', 'Surat dari Malang: tahap pertama Team Leader');
  await bayu.goto(B + '/permohonan/lihat/' + id);
  ok(/Bayu Santoso/i.test(await bayu.textContent('[data-surat]')), 'Surat ditujukan ke Bayu (TL yang memegang Malang)');
  r = await api(bayu, 'permohonan/setujui/' + id, { lampiran_ok: 1 });
  ok(r.ok && req(id) === 'Menunggu|MR|0', 'Bayu menyetujui surat Malang → lanjut ke Manager Retail');
  const dewi = await login('dewi.tl@primaderma.id');
  ok((await dewi.goto(B + '/permohonan/lihat/' + id)).status() === 404, 'TL kota lain (Dewi, Jombang) tidak bisa membuka surat Malang');

  // ---------------------------------------------------------------- pemantau
  await admin.goto(B + '/dashboard');
  ok((await admin.textContent('#tl-today-title >> xpath=ancestor::section >> li:has-text("Bayu Santoso")')).includes('Kediri, Malang'), 'Dashboard Admin: kartu TL hari ini menyebut semua kota Bayu');
  const sinta = await login('sinta.mr@primaderma.id');
  ok(!/belum punya Team Leader: Malang/.test(await sinta.textContent('main')), 'Manager Retail: Malang tidak lagi dihitung "kota tanpa TL"');
  r = await api(admin, 'pengguna/simpan', { id: BAYU, nama_lengkap: 'Bayu Santoso', email: 'bayu.tl@primaderma.id', role: 'tl', status_aktif: '1', 'kota_ids[0]': KEDIRI });
  await sinta.goto(B + '/kunjungan-tl/pantau');
  ok(r.ok && cities(BAYU) === String(KEDIRI) && (await sinta.$$eval('select[name=tl] option', os => os.map(o => o.textContent))).some(t => /Bayu/i.test(t)), 'Malang dilepas dari Bayu; pantau TL tetap memuat Bayu');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

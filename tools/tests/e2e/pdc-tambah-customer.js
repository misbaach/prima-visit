// Tambah customer manual & Pelanggan ganda manual (migrasi 087, keputusan 20 Des 2026 —
// docs/keputusan/2026-12-20-tambah-customer-gabung-manual.md): Admin & peran PDC menambah orang yang cek kulit tanpa belanja
// (nama, nomor HP, gender wajib; kode SDA-PDC, asal "Input manual"; nomor terdaftar ditolak). Kandidat pelanggan ganda kini juga
// nomor HP yang beda satu digit walau namanya berbeda; tombol "Tambah pasangan" (pilih dua pelanggan sendiri → bandingkan → gabung).
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, vp) {
    const p = await (await browser.newContext({ viewport: vp || { width: 1280, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await env.afterLogin(p);
    return p;
  }
  const status = async (p, url) => (await p.request.get(B + url)).status();
  const axe = async p => { await p.evaluate(AXE); return p.evaluate(async () => (await axe.run('main', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' '))); };
  const cust = (hp, cols) => sql(`SELECT CONCAT_WS('|', ${cols}) FROM customers WHERE no_hp = '${hp}'`);

  // ---------------------------------------------------------------- migrasi 087
  ok(sql("SELECT GROUP_CONCAT(r.kode ORDER BY r.kode) FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id WHERE p.kode_fitur = 'customer.create'")
      === 'admin,admin_pdc,ba_pdc,supervisor_pdc'
    && /'Input manual'/.test(sql("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customers' AND COLUMN_NAME = 'bergabung_via'")),
    'Migrasi 087: izin customer.create = Admin & semua peran PDC; asal bergabung + "Input manual"');

  // ---------------------------------------------------------------- toko & akun PDC
  const rina = await login('rina.admin@primaderma.id');
  const KOTA = sql('SELECT id FROM cities ORDER BY id LIMIT 1');
  await env.api(rina, 'pdc/simpan_toko', { nama_toko: 'Primaderma Center', kode: 'PDC', kota_id: KOTA, retailer_id: sql('SELECT id FROM retailers ORDER BY id LIMIT 1') });
  const PDC = sql("SELECT id FROM stores WHERE unit = 'pdc'");
  for (const [u, role] of [['ba.pdc', 'ba_pdc'], ['spv.pdc', 'supervisor_pdc']]) {
    sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
      SELECT 'UJI ${u}', '${u}@primaderma.id', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), ${KOTA}, 1, 0, NOW() FROM users WHERE email = 'rina.admin@primaderma.id'`);
  }
  const BA_PDC = sql("SELECT id FROM users WHERE email = 'ba.pdc@primaderma.id'");

  // ---------------------------------------------------------------- akses
  const ayu = await login('ayu.ba@primaderma.id');
  await ayu.goto(B + '/customer');
  const denied = await env.api(ayu, 'customer/simpan', { nama_customer: 'Tolak', no_hp: '081299990001', gender: 'Perempuan' });
  ok(await ayu.locator('[data-customer-add]').count() === 0 && await status(ayu, '/customer/tambah') === 403 && !denied.ok
    && sql("SELECT COUNT(*) FROM customers WHERE no_hp = '081299990001'") === '0',
    'BA retail: tanpa tombol Tambah customer, halaman 403, simpan ditolak (customer retail tetap lewat LogBook)');

  // ---------------------------------------------------------------- BA PDC menambah lewat form
  const ba = await login('ba.pdc@primaderma.id', { width: 820, height: 1180 });
  await ba.goto(B + '/customer');
  ok(await ba.locator('[data-customer-add]').count() === 1, 'BA PDC: tombol Tambah customer di Data Customer (daftar Pembeli PDC)');
  await Promise.all([ba.waitForURL(/customer\/tambah$/), ba.click('[data-customer-add]')]);
  await ba.click('[data-customer-create] button[type=submit]');
  await ba.waitForSelector('[data-field-error]');
  const errs = await ba.$$eval('[data-field-error]', els => els.map(e => e.closest('[data-field]').querySelector('[name]').name));
  ok(['nama_customer', 'no_hp', 'gender'].every(n => errs.includes(n)) && errs.length === 3, 'Form kosong: nama, nomor HP & gender wajib (pesan di kolomnya) — ' + errs.join(', '));
  const HP_DINI = '081234567890', HP_VERA = '0812345678900';
  await ba.fill('#ct-nama', 'dini');
  await ba.fill('#ct-hp', '0812-3456-7890');
  await ba.check('input[name=gender][value=Perempuan]');
  await ba.selectOption('#ct-kulit', 'Berminyak');
  await Promise.all([ba.waitForURL(/customer\/lihat\/\d+$/), ba.click('[data-customer-create] button[type=submit]')]);
  const row = cust(HP_DINI, "nama_customer, gender, tipe_kulit, bergabung_via, bergabung_store_id, bergabung_ba_id, kunjungan, total_belanja, bergabung_pada = CURDATE()");
  ok(row === `DINI|Perempuan|Berminyak|Input manual|${PDC}|${BA_PDC}|0|0|1` && /^SDA-PDC-\d{6}$/.test(cust(HP_DINI, 'kode')),
    'Tersimpan: nama huruf besar, kode SDA-PDC, asal "Input manual" di toko Primaderma Center, BA = penambah, tanpa kunjungan/belanja — ' + row);
  ok(/Input manual/.test(await ba.textContent('main')) && sql(`SELECT kunjungan FROM customer_toko WHERE store_id = ${PDC} AND customer_id = (SELECT id FROM customers WHERE no_hp = '${HP_DINI}')`) === '0',
    'Profil terbuka (Lewat: Input manual); tercatat pernah datang ke Primaderma Center tanpa kunjungan belanja');

  // ---------------------------------------------------------------- nomor terdaftar & validasi server
  let r = await env.api(ba, 'customer/simpan', { nama_customer: 'Dini Lain', no_hp: '+62 812 3456 7890', gender: 'Perempuan' });
  ok(!r.ok && /sudah terdaftar atas nama DINI \(SDA-PDC-\d{6}\)/.test((r.errors || {}).no_hp || ''), 'Nomor yang sama (format lain) ditolak + nama & kode pemiliknya: ' + ((r.errors || {}).no_hp || r.message));
  const alias = sql("SELECT no_hp FROM customers WHERE no_hp <> '' ORDER BY id LIMIT 1 OFFSET 3");
  const owner = sql(`SELECT id FROM customers WHERE no_hp = '${alias}'`);
  sql(`INSERT INTO customer_phones (no_hp, customer_id) VALUES ('081277770001', ${owner})`);
  r = await env.api(ba, 'customer/simpan', { nama_customer: 'Pakai Nomor Lain', no_hp: '081277770001', gender: 'Laki-laki' });
  ok(!r.ok && /sudah terdaftar/.test((r.errors || {}).no_hp || ''), 'Nomor lain milik customer hasil gabung juga ditolak');
  r = await env.api(ba, 'customer/simpan', { nama_customer: 'Salah', no_hp: '0812', gender: 'Wanita', tanggal_lahir: '2999-01-01', tipe_kulit: 'Aneh' });
  ok(!r.ok && ['no_hp', 'gender', 'tanggal_lahir', 'tipe_kulit'].every(k => (r.errors || {})[k]), 'Validasi server: nomor HP, gender, tanggal lahir & tipe kulit tidak sah ditolak');

  // ---------------------------------------------------------------- Admin menambah (dengan wilayah)
  const kec = sql('SELECT kode FROM wil_kecamatan ORDER BY kode LIMIT 1');
  r = await env.api(rina, 'customer/simpan', { nama_customer: 'Dini Vera', no_hp: HP_VERA, gender: 'Perempuan', tanggal_lahir: '1995-05-05', kecamatan_kode: kec, alamat: 'Jl. Uji 1' });
  ok(r.ok && cust(HP_VERA, 'nama_customer, kecamatan_kode, alamat, tanggal_lahir, bergabung_via') === `DINI VERA|${kec}|Jl. Uji 1|1995-05-05|Input manual`,
    'Admin menambah customer dengan wilayah & tanggal lahir');
  await rina.goto(B + '/customer?daftar=semua');
  ok(await rina.locator('[data-customer-add]').count() === 1, 'Admin: tombol Tambah customer di daftar Semua customer');

  // ---------------------------------------------------------------- kandidat nomor mirip (Dini vs Dini Vera)
  const DINI = sql(`SELECT id FROM customers WHERE no_hp = '${HP_DINI}'`), VERA = sql(`SELECT id FROM customers WHERE no_hp = '${HP_VERA}'`);
  const spv = await login('spv.pdc@primaderma.id');
  await spv.goto(B + '/pdc/gabung');
  const group = spv.locator('[data-merge-group]', { has: spv.locator(`[data-merge-member="${VERA}"]`) });
  ok(await group.count() === 1 && await group.locator(`[data-merge-member="${DINI}"]`).count() === 1 && await group.locator('[data-merge-kind="hp"]').count() === 1
    && /beda 1 digit/.test(await group.locator('[data-merge-chip]').textContent()),
    'Kandidat: DINI & DINI VERA (nama berbeda, nomor beda 1 digit) muncul sebagai satu kelompok "Nomor mirip, beda 1 digit · Nama berbeda"');
  await spv.goto(B + '/pdc/gabung?q=vera');
  ok(await spv.locator(`[data-merge-member="${VERA}"]`).count() === 1, 'Kandidat nomor mirip ikut tersaring pencarian');

  // ---------------------------------------------------------------- Tambah pasangan: pilih dua pelanggan → bandingkan
  await spv.goto(B + '/pdc/gabung');
  await Promise.all([spv.waitForURL(/pdc\/gabung\/tambah$/), spv.click('[data-merge-add]')]);
  await spv.fill('[data-merge-search] input[name=q]', 'dini vera');
  await Promise.all([spv.waitForNavigation(), spv.click('[data-merge-search] button[type=submit]')]);
  await Promise.all([spv.waitForURL(new RegExp(`pdc/gabung/cari/${VERA}\\?dari=tambah`)), spv.click(`[data-merge-found="${VERA}"] [data-merge-pick]`)]);
  ok(/DINI VERA/.test(await spv.textContent('[data-merge-picked]')) && /Tambah pasangan/.test(await spv.textContent('[data-breadcrumb]')),
    'Langkah 2: data pertama tampil, jejak Pelanggan ganda › Tambah pasangan');
  await spv.fill('[data-merge-search] input[name=q]', HP_DINI);
  await Promise.all([spv.waitForNavigation(), spv.click('[data-merge-search] button[type=submit]')]);
  ok(/dari=tambah/.test(spv.url()) && await spv.locator(`[data-merge-found="${VERA}"]`).count() === 0 && await spv.locator(`[data-merge-found="${DINI}"]`).count() === 1,
    'Cari pelanggan kedua (tetap di langkah 2, data pertama tidak ikut daftar)');
  await Promise.all([spv.waitForURL(/pdc\/gabung\/banding\//), spv.click(`[data-merge-found="${DINI}"] [data-merge-compare]`)]);
  r = await env.api(spv, 'pdc/gabung/simpan', { utama: DINI, ganda: VERA });
  ok(r.ok && sql(`SELECT COUNT(*) FROM customers WHERE id = ${VERA}`) === '0' && sql(`SELECT customer_id FROM customer_phones WHERE no_hp = '${HP_VERA}'`) === DINI,
    'Bandingkan → gabung: DINI VERA masuk ke DINI, nomornya jadi nomor lain');
  await spv.goto(B + '/pdc/gabung');
  ok(await spv.locator(`[data-merge-member="${DINI}"]`).count() === 0, 'Setelah digabung, kandidat nomor mirip hilang');

  // ---------------------------------------------------------------- bukan orang yang sama
  r = await env.api(ba, 'customer/simpan', { nama_customer: 'Rara', no_hp: '085711112222', gender: 'Perempuan' });
  const r2 = await env.api(ba, 'customer/simpan', { nama_customer: 'Bima', no_hp: '085711112223', gender: 'Laki-laki' });
  await spv.goto(B + '/pdc/gabung?q=085711112');
  const pair = spv.locator('[data-merge-group]', { has: spv.locator('[data-merge-kind="hp"]') });
  ok(r.ok && r2.ok && await pair.count() === 1, 'Rara & Bima (nomor beda 1 digit) muncul sebagai kandidat');
  await spv.click('[data-merge-skip]');
  await Promise.all([spv.waitForNavigation(), spv.click('[data-confirm-accept]')]);
  ok(await spv.locator('[data-merge-kind="hp"]').count() === 0, '"Bukan orang yang sama" menyembunyikan kelompok nomor mirip');

  ok(await status(ba, '/pdc/gabung/tambah') === 403, 'BA PDC: Tambah pasangan 403 (izin pdc.merge tetap Admin, Admin & Supervisor PDC)');

  // ---------------------------------------------------------------- aksesibilitas & HP
  const phone = await login('ba.pdc@primaderma.id', { width: 390, height: 844 });
  for (const [p, url] of [[phone, '/customer/tambah'], [spv, '/pdc/gabung/tambah?q=dini'], [spv, `/pdc/gabung/cari/${DINI}?dari=tambah&q=rara`]]) {
    await p.goto(B + url);
    const v = await axe(p);
    ok(v.length === 0 && await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `axe + tanpa geser horizontal ${url}: ` + (v.join(', ') || '0 pelanggaran'));
  }
  await phone.selectOption('#ct-prov', { index: 1 });
  await phone.waitForFunction(() => !document.querySelector('#ct-kab').disabled);
  ok(await phone.locator('#ct-kab option').count() > 1, 'Form: wilayah berantai (provinsi → kota/kabupaten) berjalan tanpa modal');

  ok(errors.length === 0, 'Tanpa galat JavaScript' + (errors.length ? ': ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

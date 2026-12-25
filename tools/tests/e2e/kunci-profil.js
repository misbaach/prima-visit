// Kunci profil customer lama di Input LogBook (fitur 6, migrasi 050): nama, gender, tanggal lahir, alamat & wilayah yang sudah terisi
// tidak bisa diubah BA (form terkunci, server memakai data tersimpan); kebutuhan & tipe kulit tetap diperbarui.
// Admin (izin customer.edit) memperbaiki data di Data Customer → nama & no HP ikut di riwayat LogBook.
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
    await p.click('button[type=submit]'); await p.waitForURL(/dashboard/);
    return p;
  }
  const api = env.api;
  const STORE = env.lastStore(10);
  const S = sql("SELECT id FROM products WHERE jenis = 'Sample' AND status_aktif = 1 ORDER BY id LIMIT 1");
  const lb = (hp, extra) => Object.assign({ store_id: STORE, no_hp: hp, nama_customer: 'Sari Uji', gender: 'Perempuan', tanggal_lahir: '1995-04-12', provinsi_kode: '35', kabupaten_kode: '35.71',
    kecamatan_kode: '35.71.01', alamat: 'Jl. Dhoho No. 45', jam_kunjungan: '10:00', topik_edukasi: 'Uji kunci profil', tipe_kulit: 'Normal',
    'items[0][produk_id]': S, 'items[0][jenis_item]': 'Sample', 'items[0][jumlah]': 1 }, extra || {});
  const cust = hp => sql(`SELECT CONCAT_WS('|', nama_customer, gender, IFNULL(tanggal_lahir, '-'), alamat, kecamatan_kode, IFNULL(tipe_kulit, '-')) FROM customers WHERE no_hp = '${hp}'`);
  const ayu = await login('ayu.ba@primaderma.id', { width: 390, height: 844 });

  // ---------------------------------------------------------------- data uji: customer baru lewat LogBook
  let x = await api(ayu, 'logbook/simpan', lb('0812-7000-1001'));
  ok(x.ok && cust('081270001001') === 'SARI UJI|Perempuan|1995-04-12|Jl. Dhoho No. 45|35.71.01|Normal', 'Data uji: customer baru tersimpan dengan profil lengkap');

  // ---------------------------------------------------------------- server: profil tersimpan dipakai, kebutuhan & tipe kulit tetap diperbarui
  x = await api(ayu, 'logbook/simpan', lb('0812-7000-1001', { nama_customer: 'Nama Lain', gender: 'Laki-laki', tanggal_lahir: '2001-01-01', alamat: 'Alamat palsu',
    provinsi_kode: '32', kabupaten_kode: '32.73', kecamatan_kode: '32.73.01', tipe_kulit: 'Berminyak', 'kebutuhan[0]': 'Jerawat' }));
  const lbRow = x.ok ? sql(`SELECT CONCAT_WS('|', nama_customer, alamat, kecamatan_kode) FROM logbooks WHERE id = ${x.id}`) : '';
  ok(x.ok && cust('081270001001') === 'SARI UJI|Perempuan|1995-04-12|Jl. Dhoho No. 45|35.71.01|Berminyak' && sql("SELECT kebutuhan_kulit FROM customers WHERE no_hp = '081270001001'") === 'Jerawat',
    'Customer lama: nama/gender/tgl lahir/alamat/wilayah dari kiriman diabaikan; tipe & kebutuhan kulit diperbarui');
  ok(lbRow === 'SARI UJI|Jl. Dhoho No. 45|35.71.01' && /LogBook SARI UJI tersimpan/.test(x.message), 'Salinan di LogBook memakai profil tersimpan; pesan memakai nama tersimpan');
  x = await api(ayu, 'logbook/simpan', lb('0812-7000-1002', { tanggal_lahir: '' }));
  x = x.ok && await api(ayu, 'logbook/simpan', lb('0812-7000-1002', { tanggal_lahir: '1990-07-07', gender: 'Laki-laki' }));
  ok(x && x.ok && cust('081270001002').split('|').slice(1, 3).join('|') === 'Perempuan|1990-07-07', 'Kolom yang masih kosong (tanggal lahir) boleh dilengkapi; yang sudah terisi (gender) tetap');

  // ---------------------------------------------------------------- form LogBook (HP)
  await ayu.goto(B + '/logbook/tambah');
  await ayu.fill('#no_hp', '0812-7000-1001');
  await ayu.waitForSelector('[data-found]:not(.hidden)');
  await ayu.waitForFunction(() => document.querySelector('#nama_customer').readOnly && document.querySelector('#kecamatan_kode').disabled, null, { timeout: 8000 }).catch(() => {});
  ok(await ayu.isHidden('[data-profile]') && await ayu.isVisible('[data-found] [data-edit-customer]'), 'Customer lama lengkap: profil dilipat, dibuka lewat "Ubah data customer"');
  await ayu.click('[data-edit-customer]');
  const st = await ayu.evaluate(() => ({ nama: nama_customer.readOnly, lahir: tanggal_lahir.readOnly, alamat: alamat.readOnly, gender: [...document.querySelectorAll('[name=gender]')].every(r => r.disabled),
    prov: provinsi_kode.disabled, kec: kecamatan_kode.disabled, kulit: [...document.querySelectorAll('[name=tipe_kulit]')].some(r => r.disabled) }));
  ok(st.nama && st.lahir && st.alamat && st.gender && st.prov && st.kec && !st.kulit && await ayu.isVisible('[data-profile-locked]'),
    'Form: nama, tgl lahir, alamat, gender & wilayah terkunci + penjelasan; tipe kulit tetap bisa diubah — ' + JSON.stringify(st));
  await ayu.evaluate(AXE);
  const v = await ayu.evaluate(async () => (await axe.run('[data-customer-section]', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
  ok(v.length === 0, 'axe bagian customer (terkunci): ' + (v.join(', ') || '0 pelanggaran'));
  await ayu.fill('#no_hp', '0812-7000-9999');
  await ayu.waitForSelector('[data-new]:not(.hidden)');
  ok(await ayu.evaluate(() => !nama_customer.readOnly && nama_customer.value === '' && ![...document.querySelectorAll('[name=gender]')].some(r => r.disabled || r.checked) && !provinsi_kode.disabled),
    'Ganti ke nomor baru: kunci dibuka & isian customer lama dikosongkan');

  // ---------------------------------------------------------------- Admin memperbaiki di Data Customer
  const id = sql("SELECT id FROM customers WHERE no_hp = '081270001001'");
  for (const email of ['ayu.ba@primaderma.id', 'bayu.tl@primaderma.id']) {
    const p = email.startsWith('ayu') ? ayu : await login(email);
    await p.goto(B + '/customer/lihat/' + id);
    const r = await api(p, 'customer/ubah/' + id, { nama_customer: 'Coba', no_hp: '0812-7000-1001' });
    ok(await p.locator('[data-customer-edit-open]').count() === 0 && !r.ok, email.split('.')[0].toUpperCase() + ': tanpa tombol "Ubah data", simpan ditolak');
  }
  const rina = await login('rina.admin@primaderma.id');
  await rina.goto(B + '/customer/lihat/' + id);
  await rina.click('[data-customer-edit-open]');
  await rina.waitForFunction(() => document.querySelector('[data-ce-kec]').value === '35.71.01', null, { timeout: 8000 }).catch(() => {});
  ok(await rina.inputValue('#ce-nama') === 'SARI UJI' && await rina.inputValue('[data-ce-kab]') === '35.71' && await rina.inputValue('[data-ce-kec]') === '35.71.01', 'Admin: modal "Ubah data" terisi data tersimpan (wilayah berantai)');
  await rina.fill('#ce-nama', 'Sari Utami');
  await rina.fill('#ce-alamat', 'Jl. Dhoho No. 54');
  await Promise.all([rina.waitForResponse(r => /customer\/ubah/.test(r.url())), rina.click('#customer-edit-modal [data-modal-submit]')]);
  await rina.waitForLoadState('networkidle');
  ok(cust('081270001001').startsWith('SARI UTAMI|Perempuan|1995-04-12|Jl. Dhoho No. 54|35.71.01') && sql(`SELECT GROUP_CONCAT(DISTINCT nama_customer) FROM logbooks WHERE customer_id = ${id}`) === 'SARI UTAMI',
    'Admin mengubah nama & alamat; nama ikut diperbarui di riwayat LogBook');
  x = await api(rina, 'customer/ubah/' + id, { nama_customer: 'Sari Utami', no_hp: '0812-7000-1002' });
  ok(!x.ok && x.errors && x.errors.no_hp, 'Nomor HP milik customer lain ditolak');
  x = await api(rina, 'customer/ubah/' + id, { nama_customer: 'Sari Utami', no_hp: '0812-7000-1001', kecamatan_kode: '99.99.99' });
  ok(!x.ok && x.errors && x.errors.kecamatan_kode, 'Kecamatan tidak dikenal ditolak');
  x = await api(rina, 'customer/ubah/' + id, { nama_customer: 'Sari Utami', no_hp: '0812-7000-1003', gender: 'Perempuan', tanggal_lahir: '1995-04-12', alamat: 'Jl. Dhoho No. 54', kecamatan_kode: '35.71.01' });
  ok(x.ok && sql(`SELECT no_hp FROM customers WHERE id = ${id}`) === '081270001003' && sql(`SELECT GROUP_CONCAT(DISTINCT no_hp) FROM logbooks WHERE customer_id = ${id}`) === '081270001003', 'Admin mengganti nomor HP salah ketik → ikut di riwayat LogBook');
  await ayu.goto(B + '/logbook/tambah');
  await ayu.fill('#no_hp', '0812-7000-1003');
  await ayu.waitForSelector('[data-found]:not(.hidden)');
  ok((await ayu.textContent('[data-found-name]')).trim() === 'SARI UTAMI', 'Form LogBook: nomor & nama hasil perbaikan Admin langsung dipakai');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

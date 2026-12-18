// Lengkapi data & pembeli tanpa nomor PDC (migrasi 077, keputusan 16 Des 2026 — docs/keputusan/2026-12-16-lengkapi-data-pdc.md):
// semua peran PDC mengisi tanggal lahir / gender yang MASIH KOSONG (tercatat siapa & kapan; yang terisi tetap Admin); "data belum
// lengkap" di profil, Tugas Hari Ini (belanja ≤ 7 hari) & filter Data Customer. Antrean order POS bernomor tersamar: kaitkan ke
// pelanggan / buat pelanggan baru / tandai umum, per kontak Jubelio (order berikutnya ikut); batalkan hanya Admin & Admin PDC.
const fs = require('fs');
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

const DIR = env.STORAGE + 'jubelio/';
const put = (name, data) => fs.writeFileSync(DIR + name + '.json', JSON.stringify(data));
const ago = (days, hour = 10) => { const d = new Date(Date.now() - days * 86400000); d.setUTCHours(hour - 7, 0, 0, 0); return d.toISOString(); };

(async () => {
  fs.mkdirSync(DIR, { recursive: true });
  for (const f of fs.readdirSync(DIR)) fs.unlinkSync(DIR + f);
  const browser = await env.launch();
  const errors = [];
  async function login(email, vp) {
    const p = await (await browser.newContext({ viewport: vp || { width: 1280, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await env.afterLogin(p);
    return p;
  }
  const confirmNav = async (p, sel) => { await p.click(sel); await Promise.all([p.waitForNavigation(), p.click('[data-confirm-accept]')]); };

  // ---------------------------------------------------------------- migrasi 077
  ok(sql("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME IN ('kaitan', 'kaitan_oleh', 'kaitan_pada')"
    + " AND TABLE_NAME IN ('jubelio_contacts', 'jubelio_orders')") === '6' && sql("SHOW TABLES LIKE 'pdc_customer_fills'") === 'pdc_customer_fills'
    && /'lengkapi'/.test(sql("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pdc_task_skips' AND COLUMN_NAME = 'jenis'")),
    'Migrasi 077: kolom kaitan di kontak & order Jubelio, tabel pdc_customer_fills, jenis tugas "lengkapi"');

  // ---------------------------------------------------------------- toko PDC, akun, pelanggan & order uji
  const rina = await login('rina.admin@primaderma.id');
  const KOTA = sql('SELECT id FROM cities ORDER BY id LIMIT 1');
  await env.api(rina, 'pdc/simpan_toko', { nama_toko: 'Primaderma Center', kode: 'PDC', kota_id: KOTA, retailer_id: sql('SELECT id FROM retailers ORDER BY id LIMIT 1') });
  const PDC = sql("SELECT id FROM stores WHERE unit = 'pdc'");
  for (const [u, role] of [['ba.pdc', 'ba_pdc'], ['admin.pdc', 'admin_pdc']]) {
    sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
      SELECT 'UJI ${u}', '${u}@primaderma.id', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), ${KOTA}, 1, 0, NOW() FROM users WHERE email = 'rina.admin@primaderma.id'`);
  }
  const BA_ID = sql("SELECT id FROM users WHERE email = 'ba.pdc@primaderma.id'");
  const [F, X, G] = sql('SELECT id FROM customers WHERE kode IS NOT NULL ORDER BY id LIMIT 3').split(/\s+/);
  sql(`UPDATE customers SET tanggal_lahir = NULL, gender = NULL WHERE id IN (${F}, ${X})`);
  sql(`UPDATE customers SET nama_customer = 'GITA KAITAN UJI' WHERE id = ${G}`);
  let id = 83000;
  const order = (customer, days, total = 50000) => {
    id++;
    sql(`INSERT INTO jubelio_orders (salesorder_id, salesorder_no, nama_pembeli, customer_id, store_id, tanggal, grand_total, disinkron_pada)
      VALUES (${id}, 'SO-${id}', 'X', ${customer}, ${PDC}, '${env.today(-days)} 10:00:00', ${total}, NOW())`);
    sql(`INSERT INTO jubelio_order_items (salesorder_id, kode_barang, nama_barang, qty, harga, jumlah) VALUES (${id}, 'K-${id}', 'SERUM UJI', 1, ${total}, ${total})`);
  };
  order(F, 2); order(X, 10); order(G, 40);

  // ---------------------------------------------------------------- Tugas Hari Ini: Lengkapi data
  const ba = await login('ba.pdc@primaderma.id');
  await ba.goto(B + '/pdc/tugas');
  const ids = g => ba.$$eval(`[data-task="${g}"]`, ls => ls.map(l => l.dataset.taskCustomer));
  ok((await ids('lengkapi')).includes(F) && !(await ids('lengkapi')).includes(X), 'Tugas "Lengkapi data": F (belanja 2 hari lalu) ada, X (10 hari) tidak');
  const row = `[data-task="lengkapi"][data-task-customer="${F}"]`;
  ok(/Tanggal lahir\s*Gender\s*Izin WA/.test(await ba.textContent(`${row} [data-task-status]`))
    && (await ba.getAttribute(`${row} [data-task-fill]`, 'href')).endsWith(`/customer/lihat/${F}#lengkapi`)
    && await ba.locator(`${row} [data-fu-open]`).count() === 0,
    'Baris tugas menyebut data yang kurang & tombol "Lengkapi" ke profil (bukan modal follow up)');

  // ---------------------------------------------------------------- Data Customer: filter Data belum lengkap
  await ba.goto(B + '/customer');
  await Promise.all([ba.waitForNavigation(), ba.click('[data-pdc-incomplete-filter]')]);
  const listed = () => ba.$$eval('[data-pdc-customer-row]', rs => rs.map(r => r.dataset.pdcCustomerRow));
  ok(/kurang=1/.test(ba.url()) && (await listed()).includes(F) && await ba.getAttribute('[data-pdc-incomplete-filter]', 'aria-pressed') === 'true',
    'Filter "Data belum lengkap" aktif (kurang=1) dan memuat F');

  // ---------------------------------------------------------------- Profil: isi yang kosong saja
  await ba.goto(B + `/customer/lihat/${F}#lengkapi`);
  ok(await ba.locator('[data-pdc-incomplete]').count() === 1 && await ba.locator('[data-pdc-fill-form] [name=tanggal_lahir]').count() === 1
    && await ba.locator('[data-pdc-fill-form] [name=gender]').count() === 2 && await ba.locator('[data-pdc-fill-consent]').count() === 0,
    'Profil: lencana "Data belum lengkap", form tanggal lahir + gender (tanpa teks pengingat, keputusan 17 Des 2026)');
  let r = await env.api(ba, `pdc/pelanggan/lengkapi/${F}`, {});
  ok(!r.ok && /Isi tanggal lahir atau gender/.test(r.message), 'Kirim kosong ditolak: "Isi tanggal lahir atau gender dulu."');
  r = await env.api(ba, `pdc/pelanggan/lengkapi/${F}`, { tanggal_lahir: env.today(-365) });
  ok(!r.ok && r.errors && r.errors.tanggal_lahir, 'Tanggal lahir umur < 10 tahun ditolak di kolomnya');
  await ba.fill('[data-pdc-fill-form] [name=tanggal_lahir]', '1994-05-06');
  await ba.check('[data-pdc-fill-gender="0"]');
  await Promise.all([ba.waitForNavigation(), ba.click('[data-pdc-fill-form] button[type=submit]')]);
  ok(sql(`SELECT CONCAT(tanggal_lahir, '|', gender) FROM customers WHERE id = ${F}`) === '1994-05-06|Perempuan'
    && sql(`SELECT GROUP_CONCAT(CONCAT(kolom, '=', nilai, '@', oleh) ORDER BY id) FROM pdc_customer_fills WHERE customer_id = ${F}`)
      === `tanggal_lahir=1994-05-06@${BA_ID},gender=Perempuan@${BA_ID}`,
    'BA PDC mengisi tanggal lahir & gender; dua baris log berisi nilai & pengisi');
  ok(await ba.locator('[data-pdc-fill-form]').count() === 0 && (await ba.locator('[data-pdc-fill-log] li').count()) === 2
    && /UJI ba\.pdc/.test(await ba.textContent('[data-pdc-fill-log]')), 'Setelah terisi: form hilang, log "diisi UJI ba.pdc" tampil');
  r = await env.api(ba, `pdc/pelanggan/lengkapi/${F}`, { tanggal_lahir: '1990-01-01', gender: 'Laki-laki' });
  ok(!r.ok && /sudah terisi/.test(r.message) && sql(`SELECT CONCAT(tanggal_lahir, '|', gender) FROM customers WHERE id = ${F}`) === '1994-05-06|Perempuan',
    'Mengisi ulang data yang sudah terisi ditolak (409) dan data tidak berubah');

  await ba.goto(B + '/pdc/tugas');
  ok((await ids('lengkapi')).includes(F), 'F masih di "Lengkapi data" karena persetujuan WhatsApp belum dicatat');
  sql(`INSERT INTO pdc_customer_contact (customer_id, wa_setuju_pada, wa_setuju_oleh) VALUES (${F}, NOW(), ${BA_ID})`);
  await ba.reload();
  ok(!(await ids('lengkapi')).includes(F), 'Data lengkap (lahir, gender, persetujuan WA) → F keluar dari tugas');
  await ba.goto(B + '/customer?daftar=pdc&kurang=1');
  ok(!(await listed()).includes(F), 'Data lengkap → F tidak lagi di filter "Data belum lengkap"');

  // ---------------------------------------------------------------- antrean pembeli tanpa nomor (data sinkron tiruan)
  const orders = [];
  const jorder = (sid, days, contact, name, total) => {
    const o = { salesorder_id: sid, salesorder_no: 'SO-' + sid, channel_name: 'JUBELIO-POS', store_name: 'JUBELIO-POS', transaction_date: ago(days),
      last_modified: ago(days, 11), internal_status: 'COMPLETED' };
    orders.push(o);
    put('sales_orders_' + sid, Object.assign({}, o, { contact_id: contact, customer_name: name, grand_total: total,
      items: [{ item_code: 'TN-' + sid, item_name: 'MASKER UJI', qty: 0, qty_in_base: 1, price: total, disc_amount: 0, amount: total }] }));
    put('sales_orders_completed', { data: orders, totalCount: orders.length });
  };
  const masked = (cid, name) => put('contacts_' + cid, { contact_id: cid, contact_name: name, mobile: '62812****' + cid, phone: '' });
  masked(601, 'Samar Satu'); masked(602, 'Samar Dua'); masked(603, 'Samar Umum');
  put('contacts_-1', { contact_id: -1, contact_name: 'PELANGGAN UMUM', phone: '' });
  jorder(9101, 5, 601, 'Samar Satu', 60000); jorder(9102, 3, 601, 'Samar Satu', 40000); jorder(9103, 2, -1, 'Tanpa Kontak', 15000);
  jorder(9104, 4, 602, 'Samar Dua', 30000); jorder(9106, 4, 603, 'Samar Umum', 20000);
  let out = env.cron('jubelio');
  ok(sql('SELECT COUNT(*) FROM jubelio_orders WHERE salesorder_id BETWEEN 9101 AND 9106 AND customer_id IS NULL') === '5', 'Sinkron: 5 order bernomor tersamar tanpa pelanggan — ' + out.trim().split('\n').pop());

  await ba.goto(B + '/pdc/tanpa-nomor');
  const queue = () => ba.$$eval('[data-buyer-row]', rs => rs.map(r => r.dataset.buyerRow));
  ok((await queue()).sort().join() === ['k601', 'k602', 'k603', 'o9103'].sort().join() && (await ba.textContent('[data-buyer-row="k601"] [data-buyer-count]')).trim() === '2',
    'Antrean: per kontak (k601 = 2 transaksi, k602, k603) + order tanpa kontak (o9103)');
  ok(/\b4\b/.test(await ba.textContent('#sidebar a[href$="pdc/tanpa-nomor"]')), 'Lencana menu "Pembeli tanpa nomor" = 4');
  // revisi UI 17 Des 2026: urut total belanja (bawaan), cari nama, Tandai umum di daftar untuk tanpa kontak / bernama "umum"
  ok((await queue()).join() === 'k601,k602,k603,o9103', 'Urutan bawaan: total belanja terbesar — ' + (await queue()).join());
  ok(await ba.locator('[data-buyer-row="o9103"] [data-buyer-row-general]').count() === 1 && await ba.locator('[data-buyer-row="k603"] [data-buyer-row-general]').count() === 1
    && await ba.locator('[data-buyer-row="k601"] [data-buyer-row-general]').count() === 0, '"Tandai umum" di daftar: tanpa kontak & nama "Samar Umum" saja');
  await ba.selectOption('[data-buyer-filter] select[name=urut]', 'terakhir');
  await ba.waitForURL(/urut=terakhir/);
  ok((await queue())[0] === 'o9103' && await ba.inputValue('[data-buyer-filter] select[name=urut]') === 'terakhir', 'Urutkan terakhir belanja: o9103 (2 hari lalu) teratas');
  await ba.goto(B + '/pdc/tanpa-nomor?q=samar%20d');
  ok((await queue()).join() === 'k602' && /\(4\)/.test(await ba.textContent('[data-buyer-tab="antrean"]')), 'Cari nama "samar d": hanya k602; jumlah tab tetap 4');

  // kaitkan k601 ke pelanggan yang sudah ada
  const visits = () => sql(`SELECT CONCAT(kunjungan, '|', total_belanja) FROM customer_toko WHERE customer_id = ${G} AND store_id = ${PDC}`);
  const before = visits();
  await ba.goto(B + '/pdc/tanpa-nomor/kaitkan/k601?q=gita kaitan');
  ok(await ba.locator('[data-buyer-order]').count() === 2 && await ba.locator(`[data-buyer-candidate="${G}"]`).count() === 1,
    'Halaman Kaitkan: 2 transaksi kontak & calon pelanggan hasil pencarian nama');
  await ba.check(`[data-buyer-candidate="${G}"] input[type=radio]`);
  ok(await ba.isVisible(`[data-buyer-candidate="${G}"] [data-buyer-effect]`) && /2 transaksi \(Rp 100\.000\) akan masuk ke pelanggan ini, begitu juga transaksi berikutnya/
    .test(await ba.textContent(`[data-buyer-candidate="${G}"] [data-buyer-effect]`)), 'Kartu terpilih: akibat kaitan tertulis');
  await Promise.all([ba.waitForNavigation(), ba.click(`[data-buyer-candidate="${G}"] [data-buyer-link]`)]);
  ok(sql(`SELECT GROUP_CONCAT(CONCAT(customer_id, kaitan, kaitan_oleh) ORDER BY salesorder_id) FROM jubelio_orders WHERE contact_id = 601`)
      === [G + 'pelanggan' + BA_ID, G + 'pelanggan' + BA_ID].join()
    && sql('SELECT CONCAT(customer_id, kaitan) FROM jubelio_contacts WHERE contact_id = 601') === G + 'pelanggan',
    'Kaitkan: kedua order & kontak 601 tertaut ke pelanggan, tercatat oleh BA');
  ok(visits() !== before && /\|/.test(visits()) && sql(`SELECT SUM(dihitung) FROM jubelio_orders WHERE contact_id = 601`) === '100000',
    'Belanja PDC pelanggan bertambah (customer_toko & dihitung) — ' + before + ' → ' + visits());
  r = await env.api(ba, 'pdc/tanpa-nomor/simpan', { kunci: 'k601', customer_id: X });
  ok(!r.ok && /sudah diproses/.test(r.message), 'Kelompok yang sudah diproses tidak bisa dikaitkan lagi');

  // order berikutnya dari kontak yang sama ikut (kontak dibaca ulang setelah 30 hari: kaitan tetap)
  sql("UPDATE jubelio_contacts SET diambil_pada = NOW() - INTERVAL 40 DAY WHERE contact_id = 601");
  jorder(9105, 1, 601, 'Samar Satu', 25000);
  out = env.cron('jubelio');
  ok(sql('SELECT CONCAT(customer_id, kaitan) FROM jubelio_orders WHERE salesorder_id = 9105') === G + 'pelanggan'
    && sql('SELECT CONCAT(customer_id, kaitan, DATE(diambil_pada) = CURDATE()) FROM jubelio_contacts WHERE contact_id = 601') === G + 'pelanggan1',
    'Order baru dari kontak 601 otomatis ke pelanggan; kontak dibaca ulang tanpa menghapus kaitan');

  // buat pelanggan baru (nomor asli)
  r = await env.api(ba, 'pdc/tanpa-nomor/baru', { kunci: 'k602', nama_customer: 'dua uji', no_hp: '0812' });
  ok(!r.ok && r.errors && r.errors.no_hp, 'Buat baru: nomor HP tidak valid ditolak di kolomnya');
  await ba.goto(B + '/pdc/tanpa-nomor/kaitkan/k602');
  await ba.click('[data-buyer-new] summary');
  await ba.fill('[data-buyer-new-form] [name=nama_customer]', 'dua  uji baru');
  await ba.fill('[data-buyer-new-form] [name=no_hp]', '+62 812-9999-0602');
  await Promise.all([ba.waitForNavigation(), ba.click('[data-buyer-new-form] button[type=submit]')]);
  const NEW = sql("SELECT id FROM customers WHERE no_hp = '081299990602'");
  ok(NEW !== '' && sql(`SELECT nama_customer FROM customers WHERE id = ${NEW}`) === 'DUA UJI BARU'
    && sql('SELECT customer_id FROM jubelio_orders WHERE salesorder_id = 9104') === NEW && /\/pdc\/tanpa-nomor$/.test(ba.url()),
    'Buat baru: pelanggan HURUF BESAR bernomor dinormalkan, order tertaut, kembali ke antrean');
  r = await env.api(ba, 'pdc/tanpa-nomor/baru', { kunci: 'o9103', nama_customer: 'siapa', no_hp: '081299990602' });
  ok(r.ok && /sudah milik DUA UJI BARU/.test(r.message) && sql('SELECT customer_id FROM jubelio_orders WHERE salesorder_id = 9103') === NEW
    && sql(`SELECT nama_customer FROM customers WHERE id = ${NEW}`) === 'DUA UJI BARU',
    'Nomor yang sudah terdaftar → dikaitkan ke pemiliknya, nama tidak ditimpa');

  // pembeli umum
  await ba.goto(B + '/pdc/tanpa-nomor/kaitkan/k603');
  await confirmNav(ba, '[data-buyer-mark-general]');
  jorder(9107, 1, 603, 'Samar Umum', 10000);
  env.cron('jubelio');
  ok(sql("SELECT GROUP_CONCAT(CONCAT(IFNULL(customer_id, '-'), kaitan) ORDER BY salesorder_id) FROM jubelio_orders WHERE contact_id = 603") === '-umum,-umum',
    'Tandai umum: order lama & order berikutnya dari kontak 603 = umum, tanpa pelanggan');
  await ba.goto(B + '/pdc/tanpa-nomor');
  ok((await queue()).length === 0 && await ba.locator('[data-buyer-tabs] [data-buyer-tab="antrean"] [data-buyer-tab-count]').innerText() === '0',
    'Antrean kosong setelah semua diproses');

  // batalkan: hanya Admin & Admin PDC
  await ba.goto(B + '/pdc/tanpa-nomor?tab=diproses');
  ok((await queue()).sort().join() === ['k601', 'k602', 'k603', 'o9103'].sort().join() && await ba.locator('[data-buyer-unlink]').count() === 0
    && /Pembeli umum/.test(await ba.textContent('[data-buyer-row="k603"]')),
    'Tab Sudah diproses: 4 kelompok, hasil kaitan tampil; BA tanpa tombol Batalkan');
  r = await env.api(ba, 'pdc/tanpa-nomor/batal', { kunci: 'k601' });
  ok(!r.ok && /Hanya Admin/.test(r.message) && sql('SELECT kaitan FROM jubelio_contacts WHERE contact_id = 601') === 'pelanggan', 'BA PDC tidak bisa membatalkan kaitan');
  const adm = await login('admin.pdc@primaderma.id');
  await adm.goto(B + '/pdc/tanpa-nomor?tab=diproses');
  await confirmNav(adm, '[data-buyer-row="k601"] [data-buyer-unlink]');
  ok(sql("SELECT GROUP_CONCAT(CONCAT(IFNULL(customer_id, '-'), IFNULL(kaitan, '-'), dihitung) ORDER BY salesorder_id) FROM jubelio_orders WHERE contact_id = 601")
      === '--0,--0,--0' && sql("SELECT CONCAT(IFNULL(customer_id, '-'), IFNULL(kaitan, '-')) FROM jubelio_contacts WHERE contact_id = 601") === '--'
    && visits().replace(/^0\|0$/, '') === before,   // baris customer_toko tetap ada dengan hitungan 0 bila sebelumnya belum ada
    'Admin PDC membatalkan k601: 3 order (termasuk order berikutnya) & kontak kembali tanpa pelanggan, belanja PDC dikurangi lagi');
  await adm.goto(B + '/pdc/tanpa-nomor');
  ok((await adm.$$eval('[data-buyer-row]', rs => rs.map(x => x.dataset.buyerRow))).join() === 'k601', 'k601 kembali ke antrean');

  // ---------------------------------------------------------------- HP: axe & tanpa geser horizontal
  sql(`UPDATE customers SET tanggal_lahir = NULL, gender = NULL WHERE id = ${X}`);
  order(X, 1);
  const phone = await login('ba.pdc@primaderma.id', { width: 390, height: 844 });
  for (const url of ['/pdc/tanpa-nomor', '/pdc/tanpa-nomor?tab=diproses', '/pdc/tanpa-nomor/kaitkan/k601?q=gita', `/customer/lihat/${X}`, '/pdc/tugas', '/customer?daftar=pdc&kurang=1']) {
    await phone.goto(B + url);
    await phone.evaluate(AXE);
    const v = await phone.evaluate(async () => (await axe.run('main', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
    ok(v.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `axe + tanpa geser horizontal (HP) ${url}: ` + (v.join(', ') || '0 pelanggaran'));
  }

  ok(errors.length === 0, 'Tanpa galat JavaScript' + (errors.length ? ': ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

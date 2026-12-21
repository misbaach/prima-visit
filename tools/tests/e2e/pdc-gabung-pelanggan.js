// Gabung pelanggan ganda PDC (migrasi 079, keputusan 16 Des 2026 — docs/keputusan/2026-12-16-gabung-pelanggan-pdc.md):
// kandidat = nama sama (minimal satu pembeli PDC); bandingkan → pertahankan satu; semua baris pindah, ringkasan dijumlahkan,
// nomor ganda jadi nomor lain (dicari sinkron Jubelio, Data Customer). Supervisor/Admin PDC & Admin (pdc.merge); riwayat
// retail → hanya Admin; batal oleh Admin & Admin PDC selama belum ada belanja baru; "bukan orang yang sama" menyembunyikan kelompok.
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
  const status = async (p, url) => (await p.request.get(B + url)).status();
  const confirmNav = async (p, sel) => { await p.click(sel); await Promise.all([p.waitForNavigation(), p.click('[data-confirm-accept]')]); };

  // ---------------------------------------------------------------- migrasi 079
  ok(['customer_merges', 'customer_phones', 'customer_merge_skips'].every(t => sql(`SHOW TABLES LIKE '${t}'`) === t)
    && sql("SELECT GROUP_CONCAT(r.kode ORDER BY r.kode) FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id WHERE p.kode_fitur = 'pdc.merge'")
      === 'admin,admin_pdc,supervisor_pdc',
    'Migrasi 079: tabel customer_merges, customer_phones, customer_merge_skips; izin pdc.merge = Admin, Admin PDC, Supervisor PDC');

  // ---------------------------------------------------------------- toko PDC, akun, pelanggan dari sinkron
  const rina = await login('rina.admin@primaderma.id');
  const KOTA = sql('SELECT id FROM cities ORDER BY id LIMIT 1');
  await env.api(rina, 'pdc/simpan_toko', { nama_toko: 'Primaderma Center', kode: 'PDC', kota_id: KOTA, retailer_id: sql('SELECT id FROM retailers ORDER BY id LIMIT 1') });
  const PDC = sql("SELECT id FROM stores WHERE unit = 'pdc'");
  for (const [u, role] of [['ba.pdc', 'ba_pdc'], ['spv.pdc', 'supervisor_pdc'], ['admin.pdc', 'admin_pdc']]) {
    sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
      SELECT 'UJI ${u}', '${u}@primaderma.id', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), ${KOTA}, 1, 0, NOW() FROM users WHERE email = 'rina.admin@primaderma.id'`);
  }
  const SPV_ID = sql("SELECT id FROM users WHERE email = 'spv.pdc@primaderma.id'");
  const orders = [];
  const jorder = (sid, days, contact, total) => {
    const o = { salesorder_id: sid, salesorder_no: 'SO-' + sid, channel_name: 'JUBELIO-POS', store_name: 'JUBELIO-POS', transaction_date: ago(days),
      last_modified: ago(days, 11), internal_status: 'COMPLETED' };
    orders.push(o);
    put('sales_orders_' + sid, Object.assign({}, o, { contact_id: contact, customer_name: 'Siti Sama', grand_total: total,
      items: [{ item_code: 'GB-' + sid, item_name: 'SERUM UJI', qty: 0, qty_in_base: 1, price: total, disc_amount: 0, amount: total }] }));
    put('sales_orders_completed', { data: orders, totalCount: orders.length });
  };
  const HP_A = '081255550001', HP_B = '081255550002';
  put('contacts_801', { contact_id: 801, contact_name: 'Siti  Sama', mobile: HP_A, phone: '' });
  put('contacts_802', { contact_id: 802, contact_name: 'siti sama', mobile: HP_B, phone: '', b_sex: 'P' });
  jorder(9301, 10, 801, 100000); jorder(9302, 5, 802, 50000);
  env.cron('jubelio');
  const A = sql(`SELECT id FROM customers WHERE no_hp = '${HP_A}'`), Bc = sql(`SELECT id FROM customers WHERE no_hp = '${HP_B}'`);
  const KODE_B = sql(`SELECT kode FROM customers WHERE id = ${Bc}`);
  sql(`INSERT INTO pdc_customer_notes (customer_id, isi, dibuat_oleh, dibuat_pada) VALUES (${Bc}, 'Catatan B', ${SPV_ID}, NOW())`);
  sql(`INSERT INTO pdc_followups (customer_id, pesan, tanggal_rencana, status, dibuat_oleh, dibuat_pada, diubah_pada) VALUES (${Bc}, 'Halo', CURDATE(), 'direncanakan', ${SPV_ID}, NOW(), NOW())`);
  sql(`INSERT INTO pdc_customer_fills (customer_id, kolom, nilai, oleh, pada) VALUES (${Bc}, 'tanggal_lahir', '1990-01-02', ${SPV_ID}, NOW())`);
  sql(`UPDATE customers SET tanggal_lahir = '1990-01-02' WHERE id = ${Bc}`);
  sql(`INSERT INTO pdc_customer_contact (customer_id, wa_setuju_pada, wa_setuju_oleh) VALUES (${Bc}, NOW(), ${SPV_ID})`);
  const state = () => sql(`SELECT GROUP_CONCAT(CONCAT(customer_id, ':', kunjungan, '/', total_belanja) ORDER BY customer_id) FROM customer_toko WHERE store_id = ${PDC} AND customer_id IN (${A}, ${Bc})`);
  const before = state();
  ok(A && Bc && before === `${A}:1/100000,${Bc}:1/50000`, 'Dua pelanggan bernama sama dari sinkron (A belanja 1×100rb, B 1×50rb) — ' + before);

  // ---------------------------------------------------------------- akses
  const ba = await login('ba.pdc@primaderma.id');
  ok(await status(ba, '/pdc/gabung') === 403 && await ba.locator('#sidebar a[href$="pdc/gabung"]').count() === 0, 'BA PDC: tanpa menu & halaman Pelanggan ganda (403)');

  // ---------------------------------------------------------------- kandidat → bandingkan → gabung (Supervisor PDC)
  const spv = await login('spv.pdc@primaderma.id');
  await spv.goto(B + '/pdc/gabung');
  const group = spv.locator('[data-merge-group]', { has: spv.locator(`[data-merge-member="${Bc}"]`) });
  ok(await group.count() === 1 && await group.locator(`[data-merge-member="${A}"]`).count() === 1, 'Kandidat: kelompok "SITI SAMA" memuat A & B');
  ok(/beda 1 digit/.test(await group.locator('[data-merge-chip]').textContent()) && await group.locator(`[data-merge-member="${A}"] [data-merge-ref]`).count() === 1
    && await group.locator('[data-merge-compare]').count() === 1, 'Kandidat: chip "Nomor mirip, beda 1 digit", A = Data acuan, satu tombol Bandingkan');
  await spv.goto(B + '/pdc/gabung?q=' + HP_B.slice(-6));
  ok(await spv.locator('[data-merge-group]').count() === 1 && await group.count() === 1, 'Cari kandidat menurut potongan nomor HP');
  await spv.goto(B + '/pdc/gabung?q=tidak-ada-zzz');
  ok(await spv.locator('[data-merge-group]').count() === 0, 'Cari kandidat tanpa hasil');
  await spv.goto(B + '/pdc/gabung');
  await Promise.all([spv.waitForNavigation(), group.locator('[data-merge-compare]').first().click()]);
  ok(new RegExp(`/pdc/gabung/banding/${A}/${Bc}$`).test(spv.url()) && await spv.locator('[data-merge-side]').first().getAttribute('data-merge-side') === A
    && await spv.locator('[data-merge-keep]').count() === 2 && await spv.isChecked(`[data-merge-keep="${A}"]`),
    'Bandingkan: A (bergabung lebih dulu) di kiri, dua pilihan "Pertahankan", A terpilih');
  // Revisi UI 17 Des 2026: nomor beda satu digit di akhir → peringatan; isi berbeda bertanda kuning; hasil gabung ikut pilihan
  ok(/beda satu digit di akhir/.test(await spv.textContent('[data-merge-hint]'))
    && await spv.locator('tr[data-merge-diff]', { hasText: 'Nomor HP' }).count() === 1
    && /nomor lain/.test(await spv.textContent('[data-merge-blank]')),
    'Bandingkan: peringatan nomor mirip, baris Nomor HP bertanda beda, "Kosong di keduanya" memuat nomor lain');
  await spv.check(`[data-merge-keep="${Bc}"]`);
  const shown = async id => spv.locator(`[data-merge-result="${id}"]`).isVisible();
  ok(await shown(Bc) && !(await shown(A)) && /2 transaksi/.test(await spv.textContent(`[data-merge-result="${Bc}"]`)),
    'Pilih B: panel hasil B tampil (2 transaksi), panel A tersembunyi');
  await spv.check(`[data-merge-keep="${A}"]`);
  ok(await shown(A) && !(await shown(Bc)), 'Pilih A lagi: panel hasil A tampil');
  await confirmNav(spv, `[data-merge-submit="${A}"]`);
  ok(new RegExp(`/customer/lihat/${A}$`).test(spv.url()) && sql(`SELECT COUNT(*) FROM customers WHERE id = ${Bc}`) === '0'
    && state() === `${A}:2/150000` && sql('SELECT customer_id FROM jubelio_orders WHERE salesorder_id = 9302') === A
    && sql('SELECT customer_id FROM jubelio_contacts WHERE contact_id = 802') === A,
    'Gabung: B terhapus, order & kontak B pindah ke A, belanja PDC A = 2×150rb');
  ok(['pdc_customer_notes', 'pdc_followups', 'pdc_customer_fills', 'pdc_customer_contact'].every(t => sql(`SELECT COUNT(*) FROM ${t} WHERE customer_id = ${A}${t === 'pdc_followups' ? ' AND otomatis_kunci IS NULL' : ''}`) === '1')
    && sql(`SELECT CONCAT(IFNULL(gender, '-'), '|', IFNULL(tanggal_lahir, '-')) FROM customers WHERE id = ${A}`) === 'Perempuan|1990-01-02'
    && sql(`SELECT customer_id FROM customer_phones WHERE no_hp = '${HP_B}'`) === A,
    'Catatan, follow up, isian, persetujuan WA pindah; gender & tanggal lahir A yang kosong diisi dari B; nomor B jadi nomor lain A');
  ok(/0812-5555-0002/.test(await spv.textContent('[data-pdc-alias]')), 'Profil A menampilkan nomor lain');
  let r = await env.api(spv, 'pdc/gabung/batal', { id: sql('SELECT MAX(id) FROM customer_merges') });
  ok(!r.ok && /Admin PDC/.test(r.message), 'Supervisor PDC tidak bisa membatalkan');

  // ---------------------------------------------------------------- batal (Admin PDC) → keadaan semula
  const adm = await login('admin.pdc@primaderma.id');
  await adm.goto(B + '/pdc/gabung?tab=riwayat');
  const MERGE = sql('SELECT MAX(id) FROM customer_merges');
  await adm.click(`[data-merge-row="${MERGE}"] [data-merge-undo]`);
  await Promise.all([adm.waitForNavigation(), adm.click('[data-confirm-accept]')]);
  ok(await adm.waitForSelector(`[data-merge-row="${MERGE}"] [data-merge-undone]`, { timeout: 5000 }).then(() => true, () => false),
    'Riwayat menandai penggabungan dibatalkan');
  const undone = [sql(`SELECT kode FROM customers WHERE id = ${Bc}`), state(), sql('SELECT customer_id FROM jubelio_orders WHERE salesorder_id = 9302'),
    sql(`SELECT COUNT(*) FROM customer_phones WHERE no_hp = '${HP_B}'`)].join(' ; ');
  ok(sql(`SELECT kode FROM customers WHERE id = ${Bc}`) === KODE_B && state() === before && sql('SELECT customer_id FROM jubelio_orders WHERE salesorder_id = 9302') === Bc
    && ['pdc_customer_notes', 'pdc_followups', 'pdc_customer_fills', 'pdc_customer_contact'].every(t => sql(`SELECT COUNT(*) FROM ${t} WHERE customer_id = ${Bc}${t === 'pdc_followups' ? ' AND otomatis_kunci IS NULL' : ''}`) === '1'
      && sql(`SELECT COUNT(*) FROM ${t} WHERE customer_id = ${A}${t === 'pdc_followups' ? ' AND otomatis_kunci IS NULL' : ''}`) === '0')
    && sql(`SELECT CONCAT(IFNULL(gender, '-'), '|', IFNULL(tanggal_lahir, '-')) FROM customers WHERE id = ${A}`) === '-|-'
    && sql(`SELECT COUNT(*) FROM customer_phones WHERE no_hp = '${HP_B}'`) === '0',
    'Batal: B kembali (id & kode sama) dengan order, catatan, follow up, isian & persetujuannya; A seperti semula; nomor lain dihapus — ' + undone);

  // ---------------------------------------------------------------- nomor lain dipakai sinkron & pencarian; batal ditolak setelah belanja baru
  r = await env.api(spv, 'pdc/gabung/simpan', { utama: A, ganda: Bc });
  ok(r.ok, 'Gabung lagi lewat API');
  put('contacts_803', { contact_id: 803, contact_name: 'Siti Sama', mobile: '62' + HP_B.slice(1), phone: '' });
  jorder(9303, 1, 803, 25000);
  env.cron('jubelio');
  ok(sql('SELECT customer_id FROM jubelio_orders WHERE salesorder_id = 9303') === A && state() === `${A}:3/175000`
    && sql(`SELECT COUNT(*) FROM customers WHERE no_hp = '${HP_B}'`) === '0',
    'Belanja baru dari nomor lama (kontak baru) masuk ke A, tidak membuat pelanggan baru');
  await rina.goto(B + '/customer?q=' + HP_B);
  ok(await rina.locator(`[data-customer-row="${A}"]`).count() === 1, 'Data Customer: cari nomor lain menemukan A');
  r = await env.api(adm, 'pdc/gabung/batal', { id: sql('SELECT MAX(id) FROM customer_merges') });
  ok(!r.ok && /belanja atau kunjungan baru/.test(r.message) && sql(`SELECT COUNT(*) FROM customers WHERE id = ${Bc}`) === '0', 'Batal ditolak setelah ada belanja baru');
  const OTHER = sql(`SELECT id FROM customers WHERE id NOT IN (${A}) AND kode IS NOT NULL ORDER BY id LIMIT 1`);
  r = await env.api(rina, 'customer/ubah/' + OTHER, { nama_customer: 'X UJI', no_hp: HP_B, gender: '', tanggal_lahir: '', alamat: '', kecamatan_kode: '' });
  ok(!r.ok && r.errors && r.errors.no_hp, 'Admin tidak bisa memakai nomor lain A untuk customer lain');

  // ---------------------------------------------------------------- riwayat retail → hanya Admin
  const R = sql('SELECT customer_id FROM logbooks ORDER BY id LIMIT 1');
  await spv.goto(B + `/pdc/gabung/banding/${A}/${R}`);
  ok(await spv.locator('[data-merge-retail]').count() === 1 && await spv.locator('[data-merge-keep]').count() === 0
    && !(await env.api(spv, 'pdc/gabung/simpan', { utama: A, ganda: R })).ok && sql(`SELECT COUNT(*) FROM customers WHERE id = ${R}`) === '1',
    'Riwayat retail: Supervisor PDC tanpa tombol gabung & API ditolak');
  await rina.goto(B + `/pdc/gabung/banding/${A}/${R}`);
  ok(await rina.locator('[data-merge-keep]').count() === 2, 'Admin boleh menggabungkan pelanggan dengan riwayat retail');

  // ---------------------------------------------------------------- bukan orang yang sama
  const [C1, C2] = sql(`SELECT id FROM customers WHERE id NOT IN (${A}, ${R}) ORDER BY id LIMIT 2`).split(/\s+/);
  sql(`UPDATE customers SET nama_customer = 'NAMA KEMBAR UJI' WHERE id IN (${C1}, ${C2})`);
  sql(`INSERT INTO jubelio_orders (salesorder_id, salesorder_no, nama_pembeli, customer_id, store_id, tanggal, grand_total, disinkron_pada, penjual_dibaca)
    VALUES (84001, 'SO-84001', 'X', ${C1}, ${PDC}, NOW(), 1000, NOW(), 1)`);
  await spv.goto(B + '/pdc/gabung');
  const twin = spv.locator('[data-merge-group]', { has: spv.locator(`[data-merge-member="${C2}"]`) });
  ok(await twin.count() === 1, 'Kandidat baru: NAMA KEMBAR UJI');
  await twin.locator('[data-merge-skip]').click();
  await Promise.all([spv.waitForNavigation(), spv.click('[data-confirm-accept]')]);
  ok(await spv.locator(`[data-merge-member="${C2}"]`).count() === 0 && sql("SELECT nama FROM customer_merge_skips") === 'NAMA KEMBAR UJI',
    '"Bukan orang yang sama" menyembunyikan kelompok');

  // ---------------------------------------------------------------- dari profil: cari
  await spv.goto(B + `/customer/lihat/${C1}`);
  await spv.click('[data-customer-more]');   // Gabungkan ada di menu ⋯ kepala profil (revisi UI 17 Des 2026)
  await Promise.all([spv.waitForNavigation(), spv.click('[data-pdc-merge-link]')]);
  await spv.fill('[data-merge-search] [name=q]', 'nama kembar');
  await Promise.all([spv.waitForNavigation(), spv.click('[data-merge-search] button[type=submit]')]);
  ok(await spv.locator(`[data-merge-found="${C2}"]`).count() === 1 && await spv.locator(`[data-merge-found="${C1}"]`).count() === 0,
    'Profil → Gabungkan → cari: menemukan pelanggan lain, tanpa dirinya sendiri');
  await ba.goto(B + `/customer/lihat/${C1}`);
  ok(await ba.locator('[data-pdc-merge-link]').count() === 0, 'BA PDC: tanpa tombol Gabungkan di profil');

  // ---------------------------------------------------------------- berantai: C2 → C1, lalu C1 → C3; batal dari yang terbaru
  const C3 = sql(`SELECT id FROM customers WHERE id NOT IN (${A}, ${R}, ${C1}, ${C2}) ORDER BY id LIMIT 1`);
  const m1 = (await env.api(rina, 'pdc/gabung/simpan', { utama: C1, ganda: C2 })).ok && sql('SELECT MAX(id) FROM customer_merges');
  const m2 = (await env.api(rina, 'pdc/gabung/simpan', { utama: C3, ganda: C1 })).ok && sql('SELECT MAX(id) FROM customer_merges');
  r = await env.api(rina, 'pdc/gabung/batal', { id: m1 });
  ok(m1 && m2 && !r.ok && /lebih baru dulu/.test(r.message), 'Berantai: batal gabungan lama ditolak selama pelanggan utamanya digabung lagi');
  const undo2 = (await env.api(rina, 'pdc/gabung/batal', { id: m2 })).ok;
  const undo1 = (await env.api(rina, 'pdc/gabung/batal', { id: m1 })).ok;
  ok(undo2 && undo1 && sql(`SELECT COUNT(*) FROM customers WHERE id IN (${C1}, ${C2}, ${C3})`) === '3'
    && sql(`SELECT customer_id FROM jubelio_orders WHERE salesorder_id = 84001`) === C1
    && sql(`SELECT COUNT(*) FROM customer_phones WHERE customer_id IN (${C1}, ${C2}, ${C3})`) === '0',
    'Berantai: batal yang terbaru lalu yang lama mengembalikan ketiga pelanggan');

  // ---------------------------------------------------------------- aksesibilitas
  const phone = await login('admin.pdc@primaderma.id', { width: 390, height: 844 });
  for (const url of ['/pdc/gabung', '/pdc/gabung?tab=riwayat', `/pdc/gabung/banding/${C1}/${C2}`, `/pdc/gabung/cari/${C1}?q=nama kembar`]) {
    await phone.goto(B + url);
    await phone.evaluate(AXE);
    const v = await phone.evaluate(async () => (await axe.run('main', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
    ok(v.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `axe + tanpa geser horizontal (HP) ${url}: ` + (v.join(', ') || '0 pelanggaran'));
  }
  ok(errors.length === 0, 'Tanpa galat JavaScript' + (errors.length ? ': ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

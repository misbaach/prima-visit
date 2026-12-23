// Analitik Primaderma Center — tahap C: follow up WhatsApp dari hasil filter (/pdc/analitik/follow-up, migrasi 099, keputusan
// 23 Des 2026 — docs/keputusan/2026-12-23-analitik-pdc.md): siapa dibuatkan & dilewati (jangan dihubungi, nomor tidak sah,
// follow up terbuka), pratinjau pesan ({produk} transaksi cocok terbaru / barang disaring), pemilik, tanggal, pembuatan sekaligus
// (sumber "Dari analitik"). Izin pdc.sales + pdc.serve. Data order & nomor fiktif (DB uji).
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

const TODAY = env.today();
const TOMORROW = env.today(1);
const F = '/pdc/analitik/follow-up';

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
  const text = async (p, sel) => ((await p.locator(sel).first().textContent()) || '').replace(/\s+/g, ' ').trim();

  // ---------------------------------------------------------------- toko PDC, akun PDC & order fiktif
  const rina = await login('rina.admin@primaderma.id');
  const KOTA = sql('SELECT id FROM cities ORDER BY id LIMIT 1');
  await env.api(rina, 'pdc/simpan_toko', { nama_toko: 'Primaderma Center', kode: 'PDC', kota_id: KOTA,
    retailer_id: sql('SELECT id FROM retailers ORDER BY id LIMIT 1') });
  const PDC = sql("SELECT id FROM stores WHERE unit = 'pdc'");
  for (const [email, role] of [['ba.pdc@primaderma.id', 'ba_pdc'], ['spv.pdc@primaderma.id', 'supervisor_pdc']]) {
    sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
      SELECT 'UJI ${role}', '${email}', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), ${KOTA}, 1, 0, NOW() FROM users WHERE email = 'rina.admin@primaderma.id'`);
  }
  const SPV = sql("SELECT id FROM users WHERE email = 'spv.pdc@primaderma.id'");
  const BAPDC = sql("SELECT id FROM users WHERE email = 'ba.pdc@primaderma.id'");
  const [CA, CB, CC, CD] = sql('SELECT id FROM customers WHERE kode IS NOT NULL ORDER BY id LIMIT 4').split(/\r?\n/);
  [[CA, '081200000101'], [CB, '081200000102'], [CC, '081200000103'], [CD, '12345']].forEach(([c, hp]) =>
    sql(`UPDATE customers SET no_hp = '${hp}' WHERE id = ${c}`));
  sql(`INSERT INTO pdc_customer_contact (customer_id, jangan_hubungi_pada) VALUES (${CB}, NOW())`);
  sql(`INSERT INTO pdc_customer_contact (customer_id, wa_setuju_pada) VALUES (${CC}, NOW())`);
  sql(`INSERT INTO pdc_followups (customer_id, sumber, pesan, tanggal_rencana, status, dibuat_oleh, dibuat_pada, diubah_pada)
    VALUES (${CC}, 'manual', 'Halo lama', '${TODAY}', 'direncanakan', ${SPV}, NOW(), NOW())`);
  let id = 82000;
  const order = (at, customer, total, items) => {
    id++;
    sql(`INSERT INTO jubelio_orders (salesorder_id, salesorder_no, nama_pembeli, customer_id, store_id, tanggal, grand_total, penjual_dibaca,
      disinkron_pada) VALUES (${id}, 'SO-${id}', 'UJI UMUM', ${customer || 'NULL'}, ${PDC}, '${at}', ${total}, 1, NOW())`);
    for (const [kode, nama, qty] of items) {
      sql(`INSERT INTO jubelio_order_items (salesorder_id, kode_barang, nama_barang, qty, harga, diskon, jumlah)
        VALUES (${id}, '${kode}', '${nama}', ${qty}, ${total / qty}, 0, ${total})`);
    }
  };
  const SERUM = q => ['PDC-SERUM', 'SERUM UJI', q];
  const TONER = q => ['PDC-TONER', 'TONER UJI', q];
  order(`${TODAY} 09:00:00`, CA, 80000, [TONER(1)]);
  order(`${TODAY} 10:05:00`, CA, 250000, [SERUM(2), TONER(1)]);   // transaksi cocok terbaru A (≥ Rp100 rb)
  order(`${TODAY} 14:00:00`, CB, 120000, [SERUM(1)]);             // jangan dihubungi
  order(`${TODAY} 19:30:00`, CC, 600000, [TONER(4)]);             // setuju WA, follow up terbuka
  order(`${TODAY} 11:00:00`, CD, 300000, [SERUM(1)]);             // nomor tidak sah
  order(`${TODAY} 10:40:00`, null, 500000, [TONER(1)]);           // pembeli umum: bukan pelanggan
  sql(`UPDATE pdc_item_durations SET cara_pakai = '' WHERE 1 = 1`);

  // ---------------------------------------------------------------- hak akses & tombol masuk
  const spv = await login('spv.pdc@primaderma.id');
  const baPdc = await login('ba.pdc@primaderma.id');
  // follow up otomatis dari penjualan (Beranda PDC saat login) dibatalkan supaya skenario terkendali; kunci unik mencegah dibuat ulang
  sql("UPDATE pdc_followups SET status = 'batal' WHERE otomatis_kunci IS NOT NULL");
  ok(await status(spv, F) === 200 && await status(rina, F) === 200 && await status(baPdc, F) === 403,
    'Follow up dari analitik: Supervisor PDC & Admin; BA PDC (tanpa pdc.sales) tidak');
  await spv.goto(B + '/pdc/analitik/transaksi?min=100000');
  ok(/Follow up 4 pelanggan/.test(await text(spv, '[data-pdc-an-followup]')), 'Tab Transaksi: tombol "Follow up 4 pelanggan" (hasil filter)');
  await Promise.all([spv.waitForNavigation(), spv.click('[data-pdc-an-followup]')]);
  ok(/\/pdc\/analitik\/follow-up\?periode=bulan&min=100000$/.test(spv.url()) && /Belanja ≥ Rp100\.000/.test(await text(spv, '[data-pdc-fu-chips]')),
    'Halaman follow up membawa periode & filter');

  // ---------------------------------------------------------------- rencana & pratinjau
  ok(/^1 follow up dari 4 pelanggan/.test(await text(spv, '[data-pdc-fu-count]')), 'Dibuatkan 1 dari 4 pelanggan');
  const skip = async k => (await text(spv, `[data-pdc-fu-skip="${k}"]`)).replace(/\D/g, '');
  ok(await skip('jangan') === '1' && await skip('nomor') === '1' && await skip('terbuka') === '1',
    'Dilewati: jangan dihubungi 1, nomor tidak sah 1, follow up terbuka 1');
  ok(/1 pelanggan belum tercatat setuju/.test(await text(spv, '[data-pdc-fu-consent]')), 'Peringatan: 1 pelanggan belum setuju WA (tetap dibuat)');
  const msg = await text(spv, `[data-pdc-fu-sample="${CA}"] [data-pdc-fu-message]`);
  ok(/saya Uji dari Primaderma Center/.test(msg) && /pemakaian SERUM UJI dan TONER UJI yang dibeli/.test(msg) && !/\{/.test(msg),
    'Pratinjau: {nama_ba} contoh nama akun ini, {produk} dari transaksi cocok terbaru, semua variabel terisi');
  ok(await spv.locator('[data-pdc-fu-target]').count() === 1, 'Daftar pelanggan yang dibuatkan: A');
  await spv.goto(B + F + '?min=100000&terbuka=buat');
  ok(/^2 follow up dari 4/.test(await text(spv, '[data-pdc-fu-count]')) && await spv.locator('[data-pdc-fu-skip="terbuka"]').count() === 0,
    'Pilihan "Tetap buatkan": pelanggan dengan follow up terbuka ikut (2)');
  await spv.goto(B + F + '?barang=PDC-TONER');
  ok(/pemakaian TONER UJI yang dibeli/.test(await text(spv, `[data-pdc-fu-sample="${CA}"] [data-pdc-fu-message]`)),
    'Filter barang: {produk} = barang yang disaring');

  // ---------------------------------------------------------------- buat (bawaan: hari ini, milik saya)
  await spv.goto(B + F + '?min=100000');
  await Promise.all([spv.waitForURL(/\/pdc\/follow-up/), spv.click('[data-pdc-fu-create] button[type=submit]')]);
  ok(/tab=jatuh_tempo&saya=1/.test(spv.url()), 'Setelah dibuat → Follow up, tab Jatuh tempo, Milik saya');
  const made = sql(`SELECT CONCAT(customer_id, '|', dibuat_oleh, '|', tanggal_rencana, '|', status, '|', (pesan LIKE '%{nama_ba}%'), '|', produk)
    FROM pdc_followups WHERE sumber = 'analitik'`);
  ok(made === `${CA}|${SPV}|${TODAY}|direncanakan|1|SERUM UJI dan TONER UJI`,
    'Tersimpan: pelanggan A, pemilik akun ini, hari ini, direncanakan, {nama_ba} menunggu pengirim, produk');
  ok(sql(`SELECT COUNT(*) FROM pdc_followup_log l JOIN pdc_followups f ON f.id = l.followup_id WHERE f.sumber = 'analitik'
    AND l.status = 'direncanakan' AND l.oleh = ${SPV}`) === '1', 'Jejak "direncanakan" atas nama pembuat');
  ok(/Kampanye: Belanja ≥ Rp100\.000 · /.test(await text(spv, 'main')), 'Kartu follow up bertanda nama kampanye (bawaan: filter + periode, migrasi 100)');
  await spv.goto(B + F + '?min=100000');
  ok(/^0 follow up/.test(await text(spv, '[data-pdc-fu-count]')) && await spv.locator('[data-pdc-fu-create] button[disabled]').count() === 1,
    'Dibuka lagi: A kini punya follow up terbuka → 0, tombol nonaktif');

  // ---------------------------------------------------------------- pemilik lain, besok, tetap buatkan; validasi
  const base = { periode: 'bulan', min: '100000', template_id: sql("SELECT id FROM pdc_wa_templates WHERE aktif = 1 ORDER BY urutan, id LIMIT 1") };
  let r = await env.api(spv, 'pdc/analitik/follow-up/simpan', { ...base, tanggal: env.today(-1), pemilik: SPV, terbuka: 'buat' });
  ok(!r.ok && /hari ini sampai setahun/.test(r.message), 'Tanggal kemarin ditolak');
  r = await env.api(spv, 'pdc/analitik/follow-up/simpan', { ...base, tanggal: TODAY, pemilik: sql("SELECT id FROM users WHERE email = 'ayu.ba@primaderma.id'"), terbuka: 'buat' });
  ok(!r.ok && /akun Primaderma Center/.test(r.message), 'Pemilik di luar tim PDC ditolak');
  r = await env.api(spv, 'pdc/analitik/follow-up/simpan', { ...base, tanggal: TODAY, pemilik: SPV, terbuka: '', template_id: 99999 });
  ok(!r.ok && /template/.test(r.message), 'Template tidak dikenal ditolak');
  r = await env.api(spv, 'pdc/analitik/follow-up/simpan', { ...base, tanggal: TODAY, pemilik: SPV, terbuka: '' });
  ok(!r.ok && /Tidak ada pelanggan/.test(r.message) && sql("SELECT COUNT(*) FROM pdc_followups WHERE sumber = 'analitik'") === '1',
    'Kirim ulang tanpa pelanggan baru: ditolak, tidak ada follow up ganda');
  r = await env.api(spv, 'pdc/analitik/follow-up/simpan', { ...base, tanggal: TOMORROW, pemilik: BAPDC, terbuka: 'buat' });
  ok(r.ok && /2 follow up direncanakan/.test(r.message) && /tab=terjadwal$/.test(r.redirect || '')
    && sql(`SELECT COUNT(*) FROM pdc_followups WHERE sumber = 'analitik' AND dibuat_oleh = ${BAPDC} AND tanggal_rencana = '${TOMORROW}'`) === '2',
    'Pemilik BA PDC, besok, tetap buatkan: 2 follow up (A & C) → tab Terjadwal');
  ok(sql(`SELECT COUNT(*) FROM pdc_followups WHERE customer_id IN (${CB}, ${CD})`) === '0', 'Jangan dihubungi & nomor tidak sah tidak pernah dibuatkan');

  // ---------------------------------------------------------------- aksesibilitas (HP)
  const phone = await login('spv.pdc@primaderma.id', { width: 390, height: 844 });
  await phone.goto(B + F + '?min=100000&terbuka=buat');
  await phone.evaluate(AXE);
  const v = await phone.evaluate(async () => (await axe.run('main', { runOnly: ['wcag2a', 'wcag2aa'] })).violations.map(x => x.id));
  ok(v.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
    'axe + tanpa geser horizontal (HP): ' + (v.join(', ') || '0 pelanggaran'));
  ok(errors.length === 0, 'Tanpa galat JavaScript' + (errors.length ? ': ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

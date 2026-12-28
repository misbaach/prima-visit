// Kinerja per penjual PDC (migrasi 078, keputusan 16 Des 2026 — docs/keputusan/2026-12-16-kinerja-penjual-pdc.md):
// penjual (salesmen) dari detail order Jubelio disimpan saat sinkron; order lama disusul bertahap (terbaru dulu, galat tidak
// menggagalkan sinkron). Bagian "Kinerja per penjual" di Penjualan (pdc.sales); tautan penjual ↔ akun PDC di /pdc/penjual
// (pdc.settings: Admin & Admin PDC) menggabungkan penjual per akun + follow up terkirim/membeli akun itu.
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

  // ---------------------------------------------------------------- migrasi 078
  ok(sql("SHOW TABLES LIKE 'jubelio_salesmen'") === 'jubelio_salesmen'
    && sql("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'jubelio_orders'"
      + " AND COLUMN_NAME IN ('salesmen_id', 'penjual_dibaca')") === '2',
    'Migrasi 078: tabel jubelio_salesmen, kolom salesmen_id & penjual_dibaca di jubelio_orders');

  // ---------------------------------------------------------------- toko PDC & akun
  const rina = await login('rina.admin@primaderma.id');
  const KOTA = sql('SELECT id FROM cities ORDER BY id LIMIT 1');
  await env.api(rina, 'pdc/simpan_toko', { nama_toko: 'Primaderma Center', kode: 'PDC', kota_id: KOTA, retailer_id: sql('SELECT id FROM retailers ORDER BY id LIMIT 1') });
  const PDC = sql("SELECT id FROM stores WHERE unit = 'pdc'");
  for (const [u, role] of [['ba.pdc', 'ba_pdc'], ['spv.pdc', 'supervisor_pdc'], ['admin.pdc', 'admin_pdc']]) {
    sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
      SELECT 'UJI ${u}', '${u}@primaderma.id', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), ${KOTA}, 1, 0, NOW() FROM users WHERE email = 'rina.admin@primaderma.id'`);
  }
  const uid = u => sql(`SELECT id FROM users WHERE email = '${u}@primaderma.id'`);
  const [BA_ID, ADMIN_ID, RINA_ID] = [uid('ba.pdc'), uid('admin.pdc'), uid('rina.admin')];

  // ---------------------------------------------------------------- sinkron menyimpan penjual
  const orders = [];
  const jorder = (sid, days, contact, total, salesman) => {
    const o = { salesorder_id: sid, salesorder_no: 'SO-' + sid, channel_name: 'JUBELIO-POS', store_name: 'JUBELIO-POS', transaction_date: ago(days),
      last_modified: ago(days, 11), internal_status: 'COMPLETED' };
    orders.push(o);
    put('sales_orders_' + sid, Object.assign({}, o, { contact_id: contact, customer_name: 'Pembeli ' + sid, grand_total: total },
      salesman ? { salesmen_id: salesman[0], salesmen_name: salesman[1] } : {},
      { items: [{ item_code: 'KP-' + sid, item_name: 'SERUM UJI', qty: 0, qty_in_base: 1, price: total, disc_amount: 0, amount: total }] }));
    put('sales_orders_completed', { data: orders, totalCount: orders.length });
  };
  put('contacts_701', { contact_id: 701, contact_name: 'Kinerja Satu', mobile: '081277770701', phone: '' });
  put('contacts_702', { contact_id: 702, contact_name: 'Kinerja Dua', mobile: '081277770702', phone: '' });
  put('contacts_-1', { contact_id: -1, contact_name: 'PELANGGAN UMUM', phone: '' });
  const RANI = [11, ' Rani   Kasir '], BUDI = [12, 'Budi Kasir'];
  jorder(9201, 3, 701, 100000, RANI); jorder(9202, 2, 702, 50000, BUDI); jorder(9203, 1, 701, 30000, RANI); jorder(9204, 1, -1, 20000, null);
  let out = env.cron('jubelio');
  ok(sql('SELECT GROUP_CONCAT(CONCAT(salesmen_id, ":", nama) ORDER BY salesmen_id) FROM jubelio_salesmen') === '11:Rani Kasir,12:Budi Kasir'
    && sql('SELECT GROUP_CONCAT(CONCAT(salesorder_id, "=", IFNULL(salesmen_id, "-"), penjual_dibaca) ORDER BY salesorder_id) FROM jubelio_orders')
      === '9201=111,9202=121,9203=111,9204=-1',
    'Sinkron: penjual tersimpan (nama dirapikan), order membawa salesmen_id & penjual_dibaca — ' + out.trim().split('\n').pop());

  // ---------------------------------------------------------------- susul penjual order lama
  const C1 = sql("SELECT id FROM customers WHERE no_hp = '081277770701'");
  const old = (sid, days, total) => sql(`INSERT INTO jubelio_orders (salesorder_id, salesorder_no, nama_pembeli, customer_id, store_id, tanggal, grand_total, disinkron_pada)
    VALUES (${sid}, 'SO-${sid}', 'LAMA', ${C1}, ${PDC}, '${env.today(-days)} 09:00:00', ${total}, NOW())`);
  old(83001, 1, 40000); old(83002, 4, 15000);
  put('sales_orders_83001', { salesorder_id: 83001, salesmen_id: 12, salesmen_name: 'Budi Kasir' });
  out = env.cron('jubelio');
  const read = () => sql('SELECT GROUP_CONCAT(CONCAT(salesorder_id, "=", IFNULL(salesmen_id, "-"), penjual_dibaca) ORDER BY salesorder_id) FROM jubelio_orders WHERE salesorder_id > 80000');
  ok(read() === '83001=121,83002=-0' && /Susul penjual berhenti/.test(out)
    && sql("SELECT status FROM jubelio_sync_runs WHERE jenis = 'penjualan' ORDER BY id DESC LIMIT 1") === 'berhasil',
    'Susulan: order terbaru (83001) dapat penjual; detail 83002 gagal dibaca → susulan berhenti, sinkron tetap berhasil');
  put('sales_orders_83002', { salesorder_id: 83002 });
  out = env.cron('jubelio');
  ok(read() === '83001=121,83002=-1' && /Penjual order lama disusul 1, sisa 0/.test(out), 'Susulan berlanjut: 83002 tanpa penjual ditandai dibaca, sisa 0');

  // ---------------------------------------------------------------- Penjualan: Kinerja per penjual (Supervisor PDC)
  const spv = await login('spv.pdc@primaderma.id');
  // [transaksi, omzet (title), "pelanggan (baru)", follow up — NULL bila kolomnya tidak tampil (belum ada penjual tertaut)]
  const perf = async p => {
    await p.goto(B + '/pdc/penjualan?periode=bulan');
    return p.$$eval('[data-pdc-perf-row]', rs => {
      const cell = (r, k) => { const c = r.querySelector(`[data-pdc-perf-${k}]`); return c ? c.textContent.replace(/\s+/g, ' ').trim() : null; };
      return Object.fromEntries(rs.map(r => [r.dataset.pdcPerfRow,
        [cell(r, 'trx'), r.querySelector('[data-pdc-perf-omzet]').title, cell(r, 'customer'), cell(r, 'fu')]]));
    });
  };
  // periode "bulan ini" — order 1–4 hari lalu bisa jatuh di bulan lalu pada awal bulan; tanggal digeser ke hari ini bila perlu
  sql(`UPDATE jubelio_orders SET tanggal = GREATEST(tanggal, DATE_FORMAT(CURDATE(), '%Y-%m-01 08:00:00'))`);
  let k = await perf(spv);
  // pelanggan baru = belanja PDC pertamanya dilayani penjual itu: C1 pertama kali di order lama 83002 (tanpa penjual), C2 di 9202 (Budi)
  ok(k.s11 && k.s11[0] === '2' && /130\.000/.test(k.s11[1]) && k.s11[2] === '1 · 0 baru' && k.s11[3] === null
    && k.s12 && k.s12[0] === '2' && /90\.000/.test(k.s12[1]) && k.s12[2] === '2 · 1 baru'
    && k['-'] && k['-'][0] === '2' && /35\.000/.test(k['-'][1]) && k['-'][2] === '1 · 1 baru' && Object.keys(k)[Object.keys(k).length - 1] === '-',
    'Kinerja: Rani 2 trx Rp130rb, Budi 2 trx Rp90rb (1 pelanggan baru), "Tanpa penjual" di baris terakhir — ' + JSON.stringify(k));
  ok(/^Rp 255 rb ?omzet · 6 transaksi$/.test((await spv.textContent('[data-pdc-perf-total]')).replace(/\s+/g, ' ').trim()),
    'Kepala kartu: omzet periode Rp 255 rb (130 + 90 + 35) · 6 transaksi');
  ok(await spv.locator('[data-pdc-perf-unlinked="2"]').count() === 1 && /2 penjual belum ditautkan ke akun/.test(await spv.textContent('[data-pdc-perf-unlinked]')),
    'Peringatan: 2 penjual belum ditautkan ke akun, kolom Follow up belum tampil');
  ok(await spv.locator('[data-pdc-perf-link]').count() === 0 && await status(spv, '/pdc/penjual') === 403,
    'Supervisor PDC: tanpa tombol "Tautkan akun", halaman tautan ditolak (403)');
  const ba = await login('ba.pdc@primaderma.id');
  ok(await status(ba, '/pdc/penjual') === 403 && (await env.api(ba, 'pdc/penjual/simpan', { salesmen_id: 11, user_id: BA_ID })).ok !== true,
    'BA PDC: halaman & simpan tautan ditolak');

  // ---------------------------------------------------------------- tautan penjual ↔ akun (Admin PDC)
  const adm = await login('admin.pdc@primaderma.id');
  await adm.goto(B + '/pdc/penjualan');
  await Promise.all([adm.waitForNavigation(), adm.click('[data-pdc-perf-link]')]);
  ok(/\/pdc\/penjual$/.test(adm.url()) && await adm.locator('[data-salesman-row]').count() === 2
    && await adm.locator(`[data-salesman-row="11"] option[value="${RINA_ID}"]`).count() === 0,
    'Admin PDC: "Tautkan akun" membuka daftar 2 penjual; akun non-PDC tidak bisa dipilih');
  await adm.selectOption('[data-salesman-row="11"] select', BA_ID);
  await Promise.all([adm.waitForNavigation(), adm.click('[data-salesman-row="11"] button[type=submit]')]);
  ok(sql('SELECT CONCAT(user_id, "|", ditautkan_oleh) FROM jubelio_salesmen WHERE salesmen_id = 11') === BA_ID + '|' + ADMIN_ID
    && /Diatur UJI admin\.pdc/.test(await adm.textContent('[data-salesman-row="11"] [data-salesman-linked-by]')),
    'Tautkan Rani → BA PDC lewat formulir; tercatat oleh Admin PDC');
  let r = await env.api(adm, 'pdc/penjual/simpan', { salesmen_id: 12, user_id: RINA_ID });
  ok(!r.ok && r.errors && r.errors.user_id && sql('SELECT IFNULL(user_id, "-") FROM jubelio_salesmen WHERE salesmen_id = 12') === '-',
    'Akun bukan peran PDC ditolak di kolomnya');
  r = await env.api(adm, 'pdc/penjual/simpan', { salesmen_id: 12, user_id: BA_ID });
  ok(r.ok, 'Budi juga ditautkan ke BA PDC (satu akun, dua penjual Jubelio)');

  // follow up: BA (tertaut) 2 terkirim, 1 membeli; Admin PDC 1 terkirim (tanpa penjual Jubelio)
  const fu = (by, st) => sql(`INSERT INTO pdc_followups (customer_id, pesan, tanggal_rencana, status, dibuat_oleh, dibuat_pada, diubah_pada, terkirim_oleh, terkirim_pada)
    VALUES (${C1}, 'Halo', CURDATE(), '${st}', ${by}, NOW(), NOW(), ${by}, NOW())`);
  fu(BA_ID, 'terkirim'); fu(BA_ID, 'membeli'); fu(ADMIN_ID, 'dibalas');
  k = await perf(spv);
  const U = 'u' + BA_ID, A = 'u' + ADMIN_ID;
  ok(k[U] && k[U][0] === '4' && /220\.000/.test(k[U][1]) && k[U][2] === '2 · 1 baru' && k[U][3] === '2 terkirim 1 membeli' && !k.s11 && !k.s12
    && /Jubelio: Budi Kasir, Rani Kasir/.test(await spv.textContent(`[data-pdc-perf-row="${U}"]`)),
    'Kinerja: dua penjual tergabung di baris akun BA (4 trx, Rp220rb, 2 pelanggan unik) + follow up 2 terkirim 1 membeli');
  ok(k[A] && k[A][0] === '0' && k[A][3] === '1 terkirim 0 membeli' && /Belum ada penjual Jubelio/.test(await spv.textContent(`[data-pdc-perf-row="${A}"]`)),
    'Akun yang hanya mengirim follow up tetap tampil (0 transaksi, 1 terkirim)');

  // lepas tautan
  r = await env.api(adm, 'pdc/penjual/simpan', { salesmen_id: 12, user_id: '' });
  k = await perf(spv);
  ok(r.ok && /dilepas/.test(r.message) && k.s12 && k.s12[0] === '2' && k[U][0] === '2', 'Lepas tautan Budi: kembali jadi baris penjual sendiri');

  // ---------------------------------------------------------------- aksesibilitas
  const phone = await login('admin.pdc@primaderma.id', { width: 390, height: 844 });
  for (const url of ['/pdc/penjualan', '/pdc/penjual']) {
    await phone.goto(B + url);
    await phone.evaluate(AXE);
    const v = await phone.evaluate(async () => (await axe.run('main', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
    ok(v.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `axe + tanpa geser horizontal (HP) ${url}: ` + (v.join(', ') || '0 pelanggaran'));
  }
  ok(errors.length === 0, 'Tanpa galat JavaScript' + (errors.length ? ': ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

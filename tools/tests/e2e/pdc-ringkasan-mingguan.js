// Ringkasan mingguan Primaderma Center (/pdc/ringkasan, Analitik tahap H, tanpa migrasi — docs/keputusan/2026-12-23-progres-siklus-ringkasan-pdc.md):
// Senin–Minggu vs minggu sebelumnya — omzet, transaksi, pelanggan baru/kembali, cek kulit, barang naik/turun, follow up terkirim,
// pelanggan yang mulai menjauh; pilih minggu; tombol di Beranda PDC & notifikasi lonceng (izin pdc.sales). Data order fiktif (DB uji).
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

const back = (new Date().getDay() + 6) % 7 + 7;   // hari dari Senin minggu lalu sampai hari ini
const L = n => env.today(n - back);                // L(0) = Senin minggu lalu, L(-7) = Senin dua minggu lalu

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
  const text = async (p, sel) => ((await p.locator(sel).first().textContent()) || '').replace(/\s+/g, ' ').trim();
  const status = async (p, url) => (await p.request.get(B + url)).status();

  // ---------------------------------------------------------------- toko PDC, akun & data fiktif dua minggu
  const rina = await login('rina.admin@primaderma.id');
  const KOTA = sql('SELECT id FROM cities ORDER BY id LIMIT 1');
  await env.api(rina, 'pdc/simpan_toko', { nama_toko: 'Primaderma Center', kode: 'PDC', kota_id: KOTA,
    retailer_id: sql('SELECT id FROM retailers ORDER BY id LIMIT 1') });
  const PDC = sql("SELECT id FROM stores WHERE unit = 'pdc'");
  for (const [email, role] of [['ba.pdc@primaderma.id', 'ba_pdc'], ['spv.pdc@primaderma.id', 'supervisor_pdc']]) {
    sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
      SELECT 'UJI ${role}', '${email}', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), ${KOTA}, 1, 0, NOW() FROM users WHERE email = 'rina.admin@primaderma.id'`);
  }
  const BA = sql("SELECT id FROM users WHERE email = 'ba.pdc@primaderma.id'");
  const [CA, CB, CC, CD, CE] = sql('SELECT id FROM customers WHERE kode IS NOT NULL ORDER BY id LIMIT 5').split(/\r?\n/);
  let oid = 89000;
  const buy = (customer, date, kode, nama, total) => {
    oid++;
    sql(`INSERT INTO jubelio_orders (salesorder_id, salesorder_no, nama_pembeli, customer_id, store_id, tanggal, grand_total, penjual_dibaca,
      disinkron_pada) VALUES (${oid}, 'SO-${oid}', 'UJI', ${customer}, ${PDC}, '${date} 10:00:00', ${total}, 1, NOW())`);
    sql(`INSERT INTO jubelio_order_items (salesorder_id, kode_barang, nama_barang, qty, harga, diskon, jumlah)
      VALUES (${oid}, '${kode}', '${nama}', 1, ${total}, 0, ${total})`);
    return oid;
  };
  // dua minggu lalu: A serum 100 rb, C toner 250 rb
  buy(CA, L(-5), 'W-SERUM', 'SERUM MINGGUAN', 100000);
  buy(CC, L(-4), 'W-TONER', 'TONER MINGGUAN', 250000);
  // minggu lalu: A serum 300 rb (kembali), B toner 100 rb (pertama kali = baru), pembeli umum masker 50 rb
  const SOA = buy(CA, L(1), 'W-SERUM', 'SERUM MINGGUAN', 300000);
  buy(CB, L(2), 'W-TONER', 'TONER MINGGUAN', 100000);
  buy('NULL', L(3), 'W-MASKER', 'MASKER MINGGUAN', 50000);
  // D genap 61 hari tanpa belanja pada Rabu minggu lalu → mulai menjauh; E sudah 61 hari di minggu sebelumnya → tidak
  buy(CD, L(2 - 61), 'W-TONER', 'TONER MINGGUAN', 90000);
  buy(CE, L(-3 - 61), 'W-TONER', 'TONER MINGGUAN', 90000);
  // follow up terkirim minggu lalu: A membeli (order tertaut), B terkirim saja
  const fu = (c, st, sent, so) => sql(`INSERT INTO pdc_followups (customer_id, sumber, pesan, tanggal_rencana, status, dibuat_oleh, dibuat_pada,
    diubah_pada, terkirim_pada, terkirim_oleh, salesorder_id) VALUES (${c}, 'manual', 'Halo', '${sent}', '${st}', ${BA}, '${sent} 08:00:00',
    NOW(), '${sent} 08:30:00', ${BA}, ${so})`);
  fu(CA, 'membeli', L(0), SOA);
  fu(CB, 'terkirim', L(2), 'NULL');
  sql(`INSERT INTO skin_analyses (customer_id, store_id, dibuat_oleh, tanggal_pemeriksaan, persetujuan_pada, dibuat_pada)
    VALUES (${CB}, ${PDC}, ${BA}, '${L(4)}', NOW(), NOW())`);

  // ---------------------------------------------------------------- akses & Beranda
  const spv = await login('spv.pdc@primaderma.id');
  const ba = await login('ba.pdc@primaderma.id');
  await spv.goto(B + '/pdc');
  await ba.goto(B + '/pdc');
  ok(await spv.locator('[data-pdc-home-weekly]').count() === 1 && await ba.locator('[data-pdc-home-weekly]').count() === 0
    && await status(ba, '/pdc/ringkasan') === 403 && await status(rina, '/pdc/ringkasan') === 200,
    'Ringkasan mingguan: tombol di Beranda & halaman untuk pdc.sales (Supervisor, Admin); BA PDC tidak');

  // ---------------------------------------------------------------- minggu lalu (bawaan)
  await Promise.all([spv.waitForURL(/\/pdc\/ringkasan$/), spv.click('[data-pdc-home-weekly]')]);
  const kpi = async k => text(spv, `[data-pdc-week-kpi="${k}"]`);
  const range = await text(spv, '[data-pdc-week-range]');
  ok(await spv.locator('[data-pdc-week-next]').count() === 1 && await spv.locator('[data-pdc-week-live]').count() === 0
    && /Beranda.*Ringkasan mingguan/.test(await text(spv, '[data-breadcrumb]')),
    'Bawaan minggu lalu (' + range + '): ada tombol minggu berikutnya, tanpa catatan minggu berjalan; jejak Beranda › Ringkasan mingguan');
  ok(/Rp\s?450\.000/.test(await kpi('omzet')) && /29%/.test(await kpi('omzet')) && /Rp\s?150\.000 \/ transaksi/.test(await kpi('omzet')),
    'Omzet Rp450.000, naik 29% dari Rp350.000, rata-rata Rp150.000 — ' + await kpi('omzet'));
  ok(/^Transaksi 3/.test(await kpi('transaksi')) && /50%/.test(await kpi('transaksi')) && /1 pembeli umum/.test(await kpi('transaksi')),
    'Transaksi 3 (naik 50%), 1 pembeli umum');
  ok(/^Pelanggan berbelanja 2/.test(await kpi('pelanggan')) && await text(spv, '[data-pdc-week-new]') === '1 baru'
    && await text(spv, '[data-pdc-week-back]') === '1 kembali', 'Pelanggan 2: 1 baru (B), 1 kembali (A)');
  ok(/^Cek kulit LineVu 1 1 pelanggan/.test(await kpi('kulit')), 'Cek kulit LineVu 1');
  const keys = async dir => spv.$$eval(`[data-pdc-week-movers="${dir}"] [data-pdc-week-item]`, r => r.map(x => x.dataset.pdcWeekItem));
  ok((await keys('naik')).join() === 'W-SERUM,W-MASKER' && (await keys('turun')).join() === 'W-TONER'
    && /\+Rp 200 rb/.test(await text(spv, '[data-pdc-week-item="W-SERUM"] [data-pdc-week-delta]'))
    && /−Rp 150 rb/.test(await text(spv, '[data-pdc-week-item="W-TONER"] [data-pdc-week-delta]')),
    'Barang naik: serum (+Rp200 rb), masker; turun: toner (−Rp150 rb)');
  const fuv = async k => text(spv, `[data-pdc-week-fu="${k}"] dd`);
  ok(await fuv('terkirim') === '2' && await fuv('membeli') === '1 50%' && await fuv('dibalas') === '0 0%' && /Rp 300 rb/.test(await fuv('omzet')),
    'Follow up minggu lalu: 2 terkirim, membeli 1 (50%), omzet tertaut Rp300 rb');
  ok(await text(spv, '[data-pdc-week-drift-total]') === '(1)' && await spv.locator(`[data-pdc-week-drift-row="${CD}"]`).count() === 1,
    'Mulai menjauh: D (genap 61 hari minggu lalu); E tidak');

  // ---------------------------------------------------------------- pilih minggu
  await Promise.all([spv.waitForURL(new RegExp('minggu=' + L(-7))), spv.click('[data-pdc-week-prev]')]);
  ok(/Rp\s?350\.000/.test(await kpi('omzet')) && (await keys('naik')).join() === 'W-TONER,W-SERUM',
    'Minggu sebelumnya: omzet Rp350.000, semua barang naik dari minggu sebelumnya yang kosong');
  await spv.goto(B + '/pdc/ringkasan?minggu=' + env.today());
  ok(await spv.locator('[data-pdc-week-live]').count() === 1 && await spv.locator('[data-pdc-week-next]').count() === 0,
    'Minggu berjalan: catatan "belum selesai", tanpa minggu berikutnya');
  await spv.goto(B + '/pdc/ringkasan?minggu=2099-01-05');
  ok(await spv.locator('[data-pdc-week-live]').count() === 1, 'Minggu di masa depan → minggu berjalan');

  // ---------------------------------------------------------------- lonceng
  const notif = async p => p.$$eval('[data-notif-key^="pdc-mingguan:"]', r => r.map(x => x.dataset.notifKey + ' ' + x.textContent.replace(/\s+/g, ' ').trim()));
  const items = await notif(spv);
  ok(items.length === 1 && items[0].startsWith('pdc-mingguan:' + L(0)) && /Ringkasan minggu lalu .* sudah siap: omzet Rp 450 rb, naik 29% dari minggu sebelumnya/.test(items[0])
    && (await notif(ba)).length === 0, 'Lonceng: ringkasan minggu lalu (kunci Senin minggu lalu) untuk pdc.sales; BA PDC tidak — ' + items.join());

  // ---------------------------------------------------------------- HP: aksesibilitas & tanpa geser horizontal
  const phone = await login('spv.pdc@primaderma.id', { width: 390, height: 844 });
  await phone.goto(B + '/pdc/ringkasan');
  await phone.evaluate(AXE);
  const v = await phone.evaluate(async () => (await axe.run('main', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
  ok(v.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'axe + tanpa geser horizontal (HP): ' + (v.join(', ') || '0 pelanggaran'));

  ok(errors.length === 0, 'Tanpa error JavaScript' + (errors.length ? ' — ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

// Pengaturan Primaderma Center (migrasi 090, keputusan 21 Des 2026 — docs/keputusan/2026-12-21-pengaturan-pdc.md; kartu sejak
// 24 Des 2026 — docs/keputusan/2026-12-24-sidebar.md): kartu Produk · Sinkronisasi Jubelio · Toko & Tim (bagian Umum hanya di Pengaturan Retail), Template WA
// & Aturan di modul Follow up (izin pdc.settings). Aturan bawaan 7 hari setelah belanja; cara pakai per barang Jubelio masuk ke pesan
// follow up otomatis lewat {cara_pakai}.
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
  const text = async (p, sel) => (await p.locator(sel).first().innerText()).replace(/\s+/g, ' ').trim();
  const clickReload = async (p, sel) => Promise.all([p.waitForNavigation(), p.click(sel)]);

  // ---------------------------------------------------------------- migrasi 090
  const R1 = sql("SELECT id FROM pdc_followup_rules WHERE nama = 'Tanya hasil pemakaian'");
  ok(sql(`SELECT hari FROM pdc_followup_rules WHERE id = ${R1}`) === '7'
    && sql("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pdc_item_durations' AND COLUMN_NAME = 'cara_pakai'") === '1',
    'Migrasi 090: aturan bawaan 7 hari setelah belanja + kolom cara_pakai');

  // ---------------------------------------------------------------- toko PDC, akun, pelanggan & order uji
  const rina = await login('rina.admin@primaderma.id');
  const KOTA = sql('SELECT id FROM cities ORDER BY id LIMIT 1');
  await env.api(rina, 'pdc/simpan_toko', { nama_toko: 'Primaderma Center', kode: 'PDC', kota_id: KOTA, retailer_id: sql('SELECT id FROM retailers ORDER BY id LIMIT 1') });
  const PDC = sql("SELECT id FROM stores WHERE unit = 'pdc'");
  for (const [u, role] of [['ba.pdc', 'ba_pdc'], ['spv.pdc', 'supervisor_pdc'], ['admin.pdc', 'admin_pdc']]) {
    sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
      SELECT 'UJI ${u}', '${u}@primaderma.id', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), ${KOTA}, 1, 0, NOW() FROM users WHERE email = 'rina.admin@primaderma.id'`);
  }
  sql("DELETE FROM app_settings WHERE kunci = 'pdc_followup_mulai'");
  const [A, Bc] = sql('SELECT id FROM customers WHERE kode IS NOT NULL ORDER BY id LIMIT 2').split(/\s+/);
  sql(`UPDATE customers SET no_hp = CONCAT('0812345', LPAD(id, 5, '0')) WHERE id IN (${A}, ${Bc})`);
  let id = 86000;
  const order = (customer, days, items) => {
    id++;
    sql(`INSERT INTO jubelio_orders (salesorder_id, salesorder_no, nama_pembeli, customer_id, store_id, tanggal, grand_total, disinkron_pada, penjual_dibaca)
      VALUES (${id}, 'SO-${id}', 'X', ${customer}, ${PDC}, '${env.today(-days)} 10:00:00', 50000, NOW(), 1)`);
    for (const [kode, nama] of items) {
      sql(`INSERT INTO jubelio_order_items (salesorder_id, kode_barang, nama_barang, qty, harga, jumlah) VALUES (${id}, '${kode}', '${nama}', 1, 25000, 25000)`);
    }
    return id;
  };
  order(A, 30, [['SRM-09', 'SERUM PENGATURAN UJI']]);
  order(Bc, 30, [['TNR-09', 'TONER PENGATURAN UJI']]);

  // ---------------------------------------------------------------- akses & menu
  const ba = await login('ba.pdc@primaderma.id');
  const spv = await login('spv.pdc@primaderma.id');
  const tabs = ['/pdc/pengaturan', '/pdc/follow-up/template', '/pdc/follow-up/aturan', '/pdc/pengaturan/produk', '/pdc/pengaturan/sinkronisasi',
    '/pdc/pengaturan/toko'];
  let denied = true;
  for (const url of tabs) denied = denied && await status(ba, url) === 403 && await status(spv, url) === 403;
  ok(denied && await ba.locator('nav a[href$="/pdc/pengaturan"]').count() === 0, 'BA & Supervisor PDC: menu Pengaturan, Template WA, Aturan & halaman pengaturan ditolak (pdc.settings)');

  const apdc = await login('admin.pdc@primaderma.id');
  ok(await apdc.locator('nav a[href$="/pdc/pengaturan"]').count() > 0 && await apdc.locator('nav a[href$="/pdc/template"]').count() === 0,
    'Admin PDC: menu "Pengaturan" menggantikan "Template WA"');
  await apdc.goto(B + '/pdc/pengaturan');
  const cards = p => p.$$eval('[data-settings-card]', a => a.map(x => x.dataset.settingsCard).join('|'));
  ok(await cards(apdc) === 'produk|sinkronisasi|toko' && await apdc.locator('[data-settings-section="umum"]').count() === 0
    && await apdc.locator('[data-settings-moved]').count() === 0 && !/Template WA/.test(await text(apdc, 'main')),
    'Pengaturan PDC: kartu Produk, Sinkronisasi Jubelio, Toko & Tim tanpa catatan Template WA; Admin PDC tanpa bagian Umum');
  ok(await apdc.locator('[data-settings-card="sinkronisasi"] [data-settings-flag]').count() === 1
    && /Belum pernah berhasil/.test(await text(apdc, '[data-settings-card="sinkronisasi"] [data-settings-status]')),
    'Kartu Sinkronisasi Jubelio: belum pernah sinkron → "Perlu dicek"');
  await apdc.goto(B + '/pdc/follow-up');
  await Promise.all([apdc.waitForURL(/\/pdc\/follow-up\/template$/), apdc.click('[data-fu-templates]')]);
  ok(await apdc.locator('[data-template]').count() > 0 && /\{cara_pakai\}/.test(await text(apdc, 'main'))
    && await apdc.getAttribute('#sidebar a[href$="/pdc/follow-up"]', 'aria-current') === 'page' && /\/pdc\/follow-up$/.test(await apdc.getAttribute('[data-back]', 'href')),
    'Follow up → Template WA: daftar template & {cara_pakai}, menu Follow up tersorot, Kembali ke Follow up');
  await apdc.goto(B + '/pdc/follow-up');
  await clickReload(apdc, '[data-fu-rules]');
  ok(/\/pdc\/follow-up\/aturan$/.test(apdc.url()) && /7 hari setelah belanja/.test(await text(apdc, `[data-rule="${R1}"]`))
    && /Pengingat restock/.test(await text(apdc, '[data-item-summary]')),
    'Follow up → Aturan: aturan 7 hari setelah belanja + kartu Pengingat restock (per barang)');

  // ---------------------------------------------------------------- Produk: cara pakai
  await clickReload(apdc, '[data-item-open]');
  const row = k => `[data-item-row="${k}"]`;
  ok(/\/pdc\/pengaturan\/produk$/.test(apdc.url()) && /0 dari 2 barang/.test(await text(apdc, '[data-usage-count]'))
    && /Belum diisi/.test(await text(apdc, `${row('SRM-09')} [data-item-usage]`)), 'Halaman Produk: 0 dari 2 barang berisi cara pakai');
  await apdc.click(`${row('SRM-09')} [data-item-edit]`);
  await apdc.waitForSelector('#item-modal:not(.hidden)');
  ok(await apdc.inputValue('[data-item-form] [name="hari"]') === '45', 'Modal barang baru: lama pakai terisi 45 hari');
  await apdc.fill('[data-item-form] [name="hari"]', '');
  await apdc.fill('[data-item-form] [name="cara_pakai"]', 'Oles tipis malam hari setelah toner.');
  await clickReload(apdc, '[data-item-form] button[type=submit]');
  ok(sql("SELECT CONCAT(IFNULL(hari, '-'), '|', cara_pakai) FROM pdc_item_durations WHERE kode_barang = 'SRM-09'") === '-|Oles tipis malam hari setelah toner.'
    && /Oles tipis malam hari/.test(await text(apdc, `${row('SRM-09')} [data-item-usage]`)) && /1 dari 2 barang/.test(await text(apdc, '[data-usage-count]')),
    'Simpan cara pakai tanpa lama pakai: tersimpan & tampil di tabel');
  let r = await env.api(apdc, 'pdc/template/simpan_lama_pakai', { kode_barang: 'TNR-09', hari: '', cara_pakai: 'x'.repeat(301) });
  ok(!r.ok && r.errors && r.errors.cara_pakai, 'Cara pakai lebih dari 300 karakter ditolak');
  await apdc.goto(B + '/pdc/pengaturan/produk?status=tanpa_cara');
  ok((await apdc.$$eval('[data-item-row]', rs => rs.map(x => x.dataset.itemRow))).join() === 'TNR-09', 'Filter "Cara pakai belum diisi" = TNR-09');

  // ---------------------------------------------------------------- {cara_pakai} di follow up otomatis
  const TPAKAI = sql("SELECT id FROM pdc_wa_templates WHERE jenis = 'pemakaian'");
  sql(`UPDATE pdc_wa_templates SET isi = 'Halo Kak {nama}, cara pakai: {cara_pakai}' WHERE id = ${TPAKAI}`);
  // Beranda PDC (dibuka saat login) sudah membuat follow up otomatis dengan template lama — hapus supaya dibuat ulang
  sql("DELETE FROM pdc_followups WHERE sumber = 'aturan' AND status = 'direncanakan'");
  await env.api(apdc, 'pdc/template/simpan_lama_pakai', { kode_barang: 'TNR-09', hari: '', cara_pakai: 'Usap dengan kapas pagi & malam.' });
  const oA = order(A, 2, [['SRM-09', 'SERUM PENGATURAN UJI'], ['TNR-09', 'TONER PENGATURAN UJI']]);
  await ba.goto(B + '/pdc/follow-up');
  const pesan = cid => sql(`SELECT pesan FROM pdc_followups WHERE customer_id = ${cid} AND sumber = 'aturan' AND status = 'direncanakan'`);
  ok(/, cara pakai: Usap dengan kapas pagi & malam\.$/.test(pesan(Bc)),
    'Satu barang → {cara_pakai} = cara pakainya — ' + pesan(Bc));
  ok(/cara pakai: SERUM PENGATURAN UJI: Oles tipis malam hari setelah toner\.; TONER PENGATURAN UJI: Usap dengan kapas pagi & malam\.$/.test(pesan(A))
    && sql(`SELECT salesorder_asal FROM pdc_followups WHERE customer_id = ${A} AND sumber = 'aturan' AND status = 'direncanakan'`) === String(oA),
    'Beberapa barang → "Barang: cara; Barang: cara" — ' + pesan(A));
  ok(sql(`SELECT tanggal_rencana FROM pdc_followups WHERE customer_id = ${A} AND sumber = 'aturan' AND status = 'direncanakan'`) === env.today(5),
    'Aturan bawaan: follow up direncanakan 7 hari setelah belanja');

  // ---------------------------------------------------------------- Sinkronisasi
  sql(`INSERT INTO jubelio_salesmen (salesmen_id, nama, user_id, dilihat_pada) VALUES (701, 'SARI UJI', NULL, NOW()),
    (702, 'DEWI UJI', ${sql("SELECT id FROM users WHERE email = 'ba.pdc@primaderma.id'")}, NOW())`);
  await apdc.goto(B + '/pdc/pengaturan');
  ok(/1 penjual belum ditautkan/.test(await text(apdc, '[data-settings-card="sinkronisasi"] [data-settings-status]')),
    'Kartu Sinkronisasi Jubelio: "1 penjual belum ditautkan"');
  await clickReload(apdc, '[data-settings-card="sinkronisasi"]');
  ok(/\/pdc\/pengaturan\/sinkronisasi$/.test(apdc.url()) && await apdc.locator('[data-pdc-jubelio]').count() === 1
    && await apdc.locator('[data-pdc-sync-form]').count() === 1 && /1 dari 2 penjual/.test(await text(apdc, '[data-sellers-count]'))
    && /\/pdc\/penjual$/.test(await apdc.getAttribute('[data-sellers-open]', 'href')) && /\/pdc\/pengaturan$/.test(await apdc.getAttribute('[data-back]', 'href')),
    'Sinkronisasi Jubelio: kartu sinkron + tombol Sinkron sekarang, penjual 1 dari 2 tertaut → Atur penjual, Kembali ke Pengaturan');
  await apdc.goto(B + '/pdc');
  ok(await apdc.locator('[data-pdc-jubelio]').count() === 0, 'Beranda PDC tanpa kartu sinkron Jubelio (hanya di halaman Sinkronisasi)');
  const lands = async url => { await apdc.goto(B + url); return new URL(apdc.url()).pathname.replace(/^.*index\.php/, ''); };
  ok(await lands('/pdc/template') === '/pdc/follow-up/template' && await lands('/pdc/pengaturan/aturan') === '/pdc/follow-up/aturan'
    && await lands('/pdc/template/lama-pakai') === '/pdc/pengaturan/produk', 'URL lama Template WA, Aturan & Barang Jubelio dialihkan');

  // ---------------------------------------------------------------- Admin: bagian Umum hanya di Pengaturan Retail
  await rina.goto(B + '/pdc/pengaturan');
  ok(await cards(rina) === 'produk|sinkronisasi|toko' && await rina.locator('[data-settings-section="umum"]').count() === 0,
    'Admin di PDC: Pengaturan PDC hanya kartu Primaderma Center, tanpa bagian Umum');
  await rina.goto(B + '/pengaturan');
  const curr = async () => rina.getAttribute('#sidebar a[aria-current="page"]', 'href');
  ok(/\/pengaturan$/.test(rina.url()) && !/pdc/.test(rina.url()) && await cards(rina) === 'email|pabrik|kode|kesehatan'
    && /\/pengaturan$/.test(await curr()) && !/pdc/.test(await curr()),
    'Admin di unit PDC membuka /pengaturan: Pengaturan Retail (bagian Umum), unit pindah ke Retail');
  await rina.goto(B + '/stok');
  await rina.goto(B + '/pengaturan');
  ok(/\/pengaturan$/.test(rina.url()) && !/pdc/.test(rina.url()) && await cards(rina) === 'email|pabrik|kode|kesehatan'
    && await rina.locator('[data-settings-moved]').count() === 0,
    'Admin di Retail: Pengaturan = kartu Umum saja (tanpa catatan Template WA)');
  await clickReload(rina, '[data-settings-card="email"]');
  ok(/\/pengaturan\/email$/.test(rina.url()) && await rina.locator('[data-smtp]').count() === 1 && /\/pengaturan$/.test(await rina.getAttribute('[data-back]', 'href'))
    && !/pdc/.test(await rina.getAttribute('[data-back]', 'href')), 'Email & SMTP (dari Retail): Kembali ke Pengaturan Retail');

  // ---------------------------------------------------------------- HP: aksesibilitas & tanpa geser horizontal
  const phone = await login('admin.pdc@primaderma.id', { width: 390, height: 844 });
  for (const url of tabs) {
    await phone.goto(B + url);
    await phone.evaluate(AXE);
    const v = await phone.evaluate(async () => (await axe.run('main', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
    ok(v.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `axe + tanpa geser horizontal (HP) ${url}: ` + (v.join(', ') || '0 pelanggaran'));
  }

  ok(errors.length === 0, 'Tanpa error JavaScript' + (errors.length ? ' — ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

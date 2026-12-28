// Pola produk Pembeli Online (tab Siklus & paket Analitik PDC /pdc/analitik/laporan/siklus sejak PR 7B; seri v2 PR 3 — docs/keputusan/2026-12-26-pembeli-online-v2.md, migrasi 114).
// Data fiktif lewat SQL: siklus beli ulang per pcs (median, jarak dibagi qty), pembeli yang perlu diingatkan, angka sendiri dari
// Pengaturan → Produk, reseller tidak dihitung kecuali diikutkan, produk pembuka, sering dibeli bersama + usulan paket, izin pdc.online.
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

const at = d => `CURDATE() - INTERVAL ${d} DAY + INTERVAL 10 HOUR`;
let so = 7000;
// orders: [[hari lalu, [[kode, qty], ...]], ...]
function buyer(bid, orders, reseller) {
  const days = orders.map(o => o[0]);
  sql(`INSERT INTO online_buyers (platform, buyer_id, username, pesanan_pertama, pesanan_terakhir, jumlah_pesanan, total_belanja, reseller, dibuat_pada)
    VALUES ('shopee', '${bid}', 'pola.${bid}', ${at(Math.max(...days))}, ${at(Math.min(...days))}, ${orders.length}, 10000,
    ${reseller ? "'ya'" : 'NULL'}, NOW())`);
  const id = sql(`SELECT id FROM online_buyers WHERE buyer_id = '${bid}'`);
  for (const [d, items] of orders) {
    so++;
    sql(`INSERT INTO online_orders (salesorder_id, salesorder_no, platform, online_buyer_id, tanggal, nilai_barang, disinkron_pada)
      VALUES (${so}, 'SO-${so}', 'shopee', ${id}, ${at(d)}, 10000, NOW())`);
    for (const [k, q] of items) sql(`INSERT INTO online_order_items (salesorder_id, kode_barang, nama_barang, qty, harga, jumlah)
      VALUES (${so}, '${k}', 'Produk Uji ${k}', ${q}, 5000, ${q * 5000})`);
  }
  return id;
}

(async () => {
  const P = [['P-1', 1]];
  buyer('8101', [[200, [['P-1', 1], ['O-1', 1]]], [170, P], [140, P], [110, P], [80, [['Q-1', 1]]]]);   // jarak 30, 30, 30; 5× belanja
  const BAYU = buyer('8102', [[85, P], [45, P]]);                       // jarak 40; sejak 45 hari ∈ [30, 60] → perlu diingatkan
  const CITA = buyer('8103', [[50, [['P-1', 2]]]]);                     // 2 pcs: rentang 60 hari (siklus 30)
  buyer('8106', [[150, [['O-1', 1], ['P-1', 1]]]]);        // sekali, tidak kembali
  buyer('8105', [100, 92, 84, 76, 68, 60].map(d => [d, P]), true);   // reseller: 5 jarak 8 hari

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
  const KOTA = sql('SELECT id FROM cities ORDER BY id LIMIT 1');
  for (const [u, role] of [['ba.pdc', 'ba_pdc'], ['spv.pdc', 'supervisor_pdc']]) {
    sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
      SELECT 'UJI ${u}', '${u}@primaderma.id', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), ${KOTA}, 1, 0, NOW() FROM users WHERE email = 'rina.admin@primaderma.id'`);
  }
  const rina = await login('rina.admin@primaderma.id');
  const ba = await login('ba.pdc@primaderma.id');
  const spv = await login('spv.pdc@primaderma.id');
  const text = async (p, s) => (await p.locator(s).innerText()).replace(/\s+/g, ' ');

  // ---------------------------------------------------------------- akses & tab
  ok(await status(ba, '/pdc/analitik/laporan/siklus') === 403 && await status(ba, '/pdc/analitik/laporan/siklus/produk?kode=P-1') === 403
    && await ba.evaluate(() => api('pdc/analitik/laporan/siklus/paket', { kode_a: 'O-1', kode_b: 'P-1' }).then(j => j.ok)) === false,
    'BA PDC: 403 di Pola produk, detail & usulan paket');
  await spv.goto(B + '/pdc/analitik/laporan?periode=12-bulan');
  await Promise.all([spv.waitForNavigation(), spv.click('[data-pdc-an-tab="siklus"]')]);
  ok(/\/pdc\/analitik\/laporan\/siklus\?periode=12-bulan$/.test(spv.url()) && await spv.getAttribute('[data-pdc-an-tab="siklus"]', 'aria-current') === 'page'
    && await spv.locator('aside a[href$="/pdc/analitik/laporan/siklus"][aria-current]').count() === 1
    && /Analitik.+Siklus & paket/.test(await text(spv, 'nav[aria-label="Breadcrumb"]')),
    'Supervisor PDC membuka Siklus & paket dari tab Analitik: tab & submenu aktif, jejak Analitik › Siklus & paket');
  await spv.goto(B + '/pdc/online/pola?reseller=1');
  ok(/\/pdc\/analitik\/laporan\/siklus\?reseller=1$/.test(spv.url()), 'Alamat lama Pola produk → tab Siklus & paket, saringan ikut');
  await spv.goto(B + '/pdc/online/pola/produk?kode=P-1');
  ok(/\/pdc\/analitik\/laporan\/siklus\/produk\?kode=P-1$/.test(spv.url()), 'Alamat lama detail produk → detail di Siklus & paket');

  // ---------------------------------------------------------------- siklus beli ulang (tanpa reseller)
  await rina.goto(B + '/pdc/analitik/laporan/siklus');
  const row = k => text(rina, `[data-online-cycle="${k}"]`);
  const cell = (k, c) => text(rina, `[data-online-cycle="${k}"] [data-online-cycle-${c}]`);
  ok(/^Produk Uji P-1 ! perlu dicek 4 /.test(await row('P-1')) && (await cell('P-1', 'days')).trim() === '30 hari' && (await cell('P-1', 'sure')).trim() === 'Rendah · 4 jarak'
    && (await cell('P-1', 'remind')).trim() === 'hari ke-26' && (await cell('P-1', 'due')).trim() === '1',
    'P-1: siklus 30 hari, keyakinan Rendah (4 jarak: 30, 30, 30, 40; reseller tidak dihitung), diingatkan hari ke-26 (85%), 4 pembeli, 1 perlu diingatkan — ' + await row('P-1'));
  const kpi = k => text(rina, `[data-online-pola-kpi="${k}"]`);
  ok(/^Barang punya siklus 1 2 barang lain/.test(await kpi('siklus')) && /^Perlu diingatkan sekarang 1 pembeli/.test(await kpi('ingatkan'))
    && /Produk Uji O-1 \+ Produk Uji P-1 2 pesanan bersama/.test(await kpi('pasangan')) && /Produk Uji P-1 4 pembeli baru/.test(await kpi('pembuka')),
    '4 kartu: barang bersiklus, perlu diingatkan, pasangan terkuat, pembelian pertama terbanyak');
  await Promise.all([rina.waitForNavigation(), rina.click('[data-online-cycle-sort="yakin"]')]);
  ok(/urut=yakin/.test(rina.url()) && await rina.getAttribute('[data-online-cycle-sort="yakin"]', 'aria-current') === 'true'
    && await rina.locator('[data-online-cycle]').count() === 1 && await rina.locator('[data-online-cycle-more]').count() === 0,
    'Urut Paling yakin; ≤ 15 barang → tanpa tautan Tampilkan barang lainnya');
  await rina.goto(B + '/pdc/analitik/laporan/siklus');
  ok(await rina.locator('[data-online-cycle]').count() === 1 && /1 barang punya siklus · 1 pembeli perlu diingatkan/.test(await text(rina, '[data-online-due-total]'))
    && /2 barang lain belum cukup data/.test(await text(rina, '[data-online-cycles]')), 'Hanya barang dengan ≥ 3 jarak tampil; O-1 & Q-1 belum cukup data');
  await Promise.all([rina.waitForNavigation(), rina.click('[data-online-cycle-filter="cek"]')]);
  ok(/cek=1/.test(rina.url()) && await rina.getAttribute('[data-online-cycle-filter="cek"]', 'aria-current') === 'true'
    && await rina.locator('[data-online-cycle="P-1"] [data-online-cycle-check]').count() === 1
    && /cek=1/.test(await rina.getAttribute('[data-online-cycle-sort="siklus"]', 'href')),
    'Saring Perlu dicek: P-1 (Rendah, tanda !) tetap tampil; tombol urut membawa cek=1');

  // ---------------------------------------------------------------- produk pembuka
  const opener = k => text(rina, `[data-online-opener="${k}"]`);
  ok(/2\s+50%\s+50%$/.test(await opener('O-1')),
    'O-1 pembuka 2 pembeli (Ana & Fira, matang): kembali 50%, pelanggan tetap 50% — ' + await opener('O-1'));
  ok(/4\s+50%\s+50%$/.test(await opener('P-1')), 'P-1 pembuka 4 pembeli; dari 2 yang matang (≥ 90 hari): kembali 50%, tetap 50% — ' + await opener('P-1'));
  ok(await rina.locator('[data-online-opener]').first().getAttribute('data-online-opener') === 'P-1', 'Produk pembuka urut pembeli terbanyak');

  // ---------------------------------------------------------------- sering dibeli bersama & usulan paket
  const pair = '[data-online-pair="O-1|P-1"]';
  ok(/^Produk Uji O-1 \+ Produk Uji P-1 2 pesanan bersama · 100 dari 100 pesanan Produk Uji O-1 juga berisi Produk Uji P-1 dari pesanan Produk Uji O-1 100% dari pesanan Produk Uji P-1 25%/
    .test(await text(rina, pair)) && await rina.locator('[data-online-pair]').count() === 1
    && /Usulan paket: 0/.test(await text(rina, '[data-online-bundle-count]')),
    'Pasangan O-1 + P-1: 2 pesanan, 100% pesanan O-1, 25% dari 8 pesanan P-1');
  await Promise.all([rina.waitForNavigation(), rina.click(`${pair} [data-online-pair-add]`)]);
  const RINA = sql("SELECT id FROM users WHERE email = 'rina.admin@primaderma.id'");
  ok(sql("SELECT CONCAT_WS('|', kode_a, kode_b, diusulkan_oleh) FROM online_bundles") === 'O-1|P-1|' + RINA
    && await rina.locator(`${pair} [data-online-pair-done]`).count() === 1 && await rina.locator('[data-online-bundle]').count() === 1
    && /Usulan paket: 1/.test(await text(rina, '[data-online-bundle-count]')),
    'Usulkan paket: tersimpan dengan pengusul; pasangan bertanda "Sudah diusulkan"; muncul di Usulan paket');
  let r = await env.api(spv, 'pdc/analitik/laporan/siklus/paket', { kode_a: 'P-1', kode_b: 'O-1' });
  ok(r.ok && sql('SELECT COUNT(*) FROM online_bundles') === '1', 'Usulan ganda (urutan terbalik) tidak menambah baris');
  r = await env.api(spv, 'pdc/analitik/laporan/siklus/paket', { kode_a: 'P-1', kode_b: 'P-1' });
  const r2 = await env.api(spv, 'pdc/analitik/laporan/siklus/paket', { kode_a: 'P-1', kode_b: 'TIDAK-ADA' });
  ok(r.ok === false && r2.ok === false && sql('SELECT COUNT(*) FROM online_bundles') === '1', 'Barang sama / tidak pernah terjual → ditolak');
  await rina.click('[data-online-bundle-drop]');
  await Promise.all([rina.waitForNavigation(), rina.click('[data-confirm-accept]')]);
  ok(sql('SELECT COUNT(*) FROM online_bundles') === '0' && await rina.locator('[data-online-bundles]').count() === 0
    && await rina.locator(`${pair} [data-online-pair-add]`).count() === 1, 'Hapus usulan paket lewat konfirmasi');

  // ---------------------------------------------------------------- detail barang
  await rina.goto(B + '/pdc/analitik/laporan/siklus/produk?kode=P-1');
  ok(await rina.locator('[data-online-remind-row]').count() === 1 && await rina.locator(`[data-online-remind-row="${BAYU}"]`).count() === 1
    && await rina.locator(`[data-online-remind-row="${BAYU}"] a[href$="/pdc/online/${BAYU}"]`).count() === 1,
    'Detail P-1: Bayu perlu diingatkan (45 hari sejak beli, siklus 30), tautan ke profil');
  ok(/^30–44 hari 4$/.test(await text(rina, '[data-online-hist-bucket="30"]')) && /Siklus dari data: median 30 hari/.test(await text(rina, '[data-online-own]'))
    && await rina.locator('[data-online-own-link]').getAttribute('href').then(h => /pengaturan\/produk\?q=P-1$/.test(h)),
    'Sebaran: 4 jarak di 30–44 hari; siklus dari data + tautan atur lama pakai');
  ok(await status(rina, '/pdc/analitik/laporan/siklus/produk?kode=TIDAK-ADA') === 404, 'Barang yang tidak pernah terjual online → 404');

  // ---------------------------------------------------------------- angka sendiri (Pengaturan → Produk)
  sql(`INSERT INTO pdc_item_durations (kode_barang, nama_barang, hari, diubah_pada) VALUES ('P-1', 'Produk Uji P-1', 20, NOW())`);
  await rina.goto(B + '/pdc/analitik/laporan/siklus/produk?kode=P-1');
  ok(await rina.locator('[data-online-remind-row]').count() === 1 && await rina.locator(`[data-online-remind-row="${CITA}"]`).count() === 1
    && /angka sendiri 20 hari[\s\S]*data menunjukkan 30 hari/.test(await text(rina, '[data-online-own]'))
    && /2 pcs/.test(await text(rina, `[data-online-remind-row="${CITA}"]`)),
    'Angka sendiri 20 hari: Cita (2 pcs, 50 hari ∈ [34, 80]) perlu diingatkan, Bayu (45 > 40) tidak lagi');
  await rina.goto(B + '/pdc/analitik/laporan/siklus');
  ok(await rina.locator('[data-online-cycle="P-1"] [data-online-cycle-own]').count() === 1 && (await cell('P-1', 'days')).trim() === '20 hari'
    && /^Angka sendiri Rendah · 4 jarak$/.test((await cell('P-1', 'sure')).trim()),
    'Tabel siklus: lencana Angka sendiri, siklus 20 hari, keyakinan data tetap Rendah · 4 jarak');
  await spv.goto(B + '/pdc/analitik/laporan/siklus/produk?kode=P-1');
  ok(await spv.locator('[data-online-own-link]').count() === 0, 'Supervisor PDC (tanpa pdc.settings): tanpa tautan Pengaturan → Produk');
  sql("DELETE FROM pdc_item_durations WHERE kode_barang = 'P-1'");

  // ---------------------------------------------------------------- ikutkan reseller
  await rina.goto(B + '/pdc/analitik/laporan/siklus');
  await Promise.all([rina.waitForNavigation(), rina.click('[data-online-pola-reseller] label')]);
  ok(/reseller=1/.test(rina.url()) && /^Produk Uji P-1 5 /.test(await row('P-1')) && (await cell('P-1', 'days')).trim() === '8 hari'
    && (await cell('P-1', 'sure')).trim() === 'Sedang · 9 jarak' && /5\s+67%\s+67%$/.test(await opener('P-1')),
    'Ikutkan reseller: P-1 jadi 5 pembeli, siklus 8 hari dari 9 jarak (keyakinan Sedang); pembuka 5 pembeli, 2 dari 3 matang kembali — ' + await row('P-1'));
  ok(await rina.locator('[data-online-cycle="P-1"] a').evaluateAll(a => a.length === 2 && a.every(x => /reseller=1$/.test(x.href))), 'Tautan detail membawa reseller=1');
  ok(await rina.locator('[data-online-pola-reseller] input[role=switch]').isChecked(), 'Sakelar Ikutkan pesanan reseller menyala');
  await Promise.all([rina.waitForNavigation(), rina.click('[data-online-cycle-filter="cek"]')]);
  ok(/reseller=1/.test(rina.url()) && await rina.locator('[data-online-cycle]').count() === 0 && /Tidak ada yang perlu dicek/.test(await text(rina, '[data-online-cycles]')),
    'Perlu dicek + reseller: P-1 sudah Sedang → kosong, pesan Tidak ada yang perlu dicek');

  // ---------------------------------------------------------------- produk pembuka belum matang (semua belanja pertama < 90 hari)
  const BLN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
  const day = d => `${Number(d.slice(8))} ${BLN[Number(d.slice(5, 7)) - 1]} ${d.slice(0, 4)}`;
  const shift = sql('SELECT DATEDIFF(CURDATE() - INTERVAL 10 DAY, MIN(DATE(pesanan_pertama))) FROM online_buyers');   // geser semua data: awal = 10 hari lalu
  sql(`UPDATE online_buyers SET pesanan_pertama = pesanan_pertama + INTERVAL ${shift} DAY`);
  sql(`UPDATE online_orders SET tanggal = tanggal + INTERVAL ${shift} DAY`);
  await rina.goto(B + '/pdc/analitik/laporan/siklus');
  const wait = await text(rina, '[data-online-openers-wait]').catch(() => '');
  ok(await rina.locator('[data-online-opener-return]').count() === 0 && /Setelah terisi/.test(await text(rina, '[data-online-openers]'))
    && wait === `Kembali ≤ 90 hari Mulai terisi ${day(env.today(80))} Butuh pembeli yang belanja pertamanya ≥ 90 hari lalu. Data mulai ${day(env.today(-10))}.`,
    'Belum ada pembeli matang: kolom Kembali diganti kotak Mulai terisi (belanja pertama paling awal + 90 hari) — ' + wait);

  // ---------------------------------------------------------------- aksesibilitas & HP
  const phone = await login('spv.pdc@primaderma.id', { width: 390, height: 844 });
  for (const url of ['/pdc/analitik/laporan/siklus', '/pdc/analitik/laporan/siklus/produk?kode=P-1']) {
    await phone.goto(B + url);
    await phone.evaluate(AXE);
    const v = await phone.evaluate(async () => (await axe.run('main', { runOnly: ['wcag2a', 'wcag2aa'] })).violations.map(x => x.id));
    ok(v.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
      `axe + tanpa geser horizontal (HP) ${url}: ` + (v.join(', ') || '0 pelanggaran'));
  }
  ok(errors.length === 0, 'Tanpa galat JavaScript' + (errors.length ? ': ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

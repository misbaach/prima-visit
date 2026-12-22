// Beranda Primaderma Center = ringkasan modul lain (revisi 22 Des 2026 — docs/keputusan/2026-12-22-beranda-pdc.md): angka utama,
// "Perlu tindakan hari ini", grafik Omzet toko per bulan, kartu Follow up / Penjualan / Pelanggan / Live selling — menurut izin akun.
// Informasi toko & tim pindah ke Pengaturan → Toko & Tim; sinkron Jubelio hanya di Pengaturan → Sinkronisasi.
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };
const rp = n => 'Rp ' + String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, '.');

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
  const text = async (p, sel) => (await p.locator(sel).first().innerText()).replace(/\s+/g, ' ').trim();
  const status = async (p, url) => (await p.request.get(B + url)).status();
  const stat = (p, key) => text(p, `[data-pdc-home-stat="${key}"]`);
  const todo = async p => p.$$eval('[data-pdc-home-todo-item]', li => li.map(x => x.dataset.pdcHomeTodoItem + '=' + x.querySelector('[data-pdc-home-todo-count]').textContent.trim()));

  // ---------------------------------------------------------------- toko belum dibuat
  const rina = await login('rina.admin@primaderma.id');
  await rina.goto(B + '/pdc');
  ok(await rina.locator('[data-pdc-home-store-missing]').count() === 1
    && /\/pdc\/pengaturan\/toko$/.test(await rina.getAttribute('[data-pdc-home-store-missing] a', 'href'))
    && await rina.locator('[data-pdc-store-form]').count() === 0 && await rina.locator('[data-pdc-member]').count() === 0,
    'Toko PDC belum ada: peringatan + tautan ke Pengaturan → Toko & Tim (form & tim tidak lagi di Beranda)');

  const KOTA = sql('SELECT id FROM cities ORDER BY id LIMIT 1');
  await env.api(rina, 'pdc/simpan_toko', { nama_toko: 'Primaderma Center', kode: 'PDC', kota_id: KOTA, retailer_id: sql('SELECT id FROM retailers ORDER BY id LIMIT 1') });
  const PDC = sql("SELECT id FROM stores WHERE unit = 'pdc'");
  for (const [u, role] of [['ba.pdc', 'ba_pdc'], ['spv.pdc', 'supervisor_pdc'], ['admin.pdc', 'admin_pdc']]) {
    sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
      SELECT 'UJI ${u}', '${u}@primaderma.id', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), ${KOTA}, 1, 0, NOW() FROM users WHERE email = 'rina.admin@primaderma.id'`);
  }
  const baId = sql("SELECT id FROM users WHERE email = 'ba.pdc@primaderma.id'");
  sql('UPDATE pdc_followup_rules SET aktif = 0');   // follow up otomatis dari penjualan diuji di pdc-follow-up-otomatis

  // ---------------------------------------------------------------- belum ada data: semua beres
  const ba = await login('ba.pdc@primaderma.id');
  ok(/\/pdc$/.test(ba.url()) && await ba.locator('[data-pdc-home-store-missing]').count() === 0
    && await text(ba, '[data-pdc-home-store]') === 'Primaderma Center' && await text(ba, 'main h1') === 'Primaderma Center'
    && /^\w+, \d{1,2} \w+ \d{4}$/.test(await text(ba, '[data-pdc-home-date]')), 'BA PDC: beranda /pdc — nama toko · judul · tanggal');
  ok(await ba.locator('[data-pdc-home-todo-done]').count() === 1 && await ba.locator('[data-pdc-home-todo-item]').count() === 0,
    'Tanpa follow up, tugas, atau pembeli tanpa nomor: "Semua beres hari ini"');

  // ---------------------------------------------------------------- data uji
  const [A, Bc, C] = sql('SELECT id FROM customers WHERE kode IS NOT NULL ORDER BY id LIMIT 3').split(/\s+/);
  let id = 91000;
  const order = (customer, day, total, item) => {
    id++;
    sql(`INSERT INTO jubelio_orders (salesorder_id, salesorder_no, nama_pembeli, customer_id, store_id, tanggal, grand_total, disinkron_pada)
      VALUES (${id}, 'SO-${id}', 'X', ${customer}, ${PDC}, '${day} 10:00:00', ${total}, NOW())`);
    sql(`INSERT INTO jubelio_order_items (salesorder_id, kode_barang, nama_barang, qty, harga, jumlah) VALUES (${id}, 'K-${item}', '${item}', 1, ${total}, ${total})`);
    return id;
  };
  const today = env.today(), yesterday = env.today(-1);
  const SO_A = order(A, today, 100000, 'SERUM UJI');
  order(Bc, today, 50000, 'TONER UJI');
  order('NULL', today, 25000, 'TONER UJI');            // pembeli tanpa nomor
  order(C, yesterday, 100000, 'KRIM UJI');
  order(C, env.today(-200), 70000, 'KRIM UJI');
  // pembanding omzet bulan ini: tanggal yang sama bulan lalu (dipotong ke akhir bulan, seperti Sales_period::shift_months)
  const [Y, M, D] = today.split('-').map(Number), PY = M === 1 ? Y - 1 : Y, PM = M === 1 ? 12 : M - 1;
  const prevEnd = `${PY}-${String(PM).padStart(2, '0')}-${String(Math.min(D, new Date(PY, PM, 0).getDate())).padStart(2, '0')}`;
  order(Bc, prevEnd, 50000, 'TONER UJI');
  const bday = env.today(3);
  sql(`UPDATE customers SET tanggal_lahir = '${+bday.slice(0, 4) - 30}${bday.slice(4)}' WHERE id = ${C}`);
  sql(`INSERT INTO pdc_followups (customer_id, sumber, kunci, pesan, tanggal_rencana, status, dibuat_oleh, dibuat_pada, diubah_pada)
    VALUES (${A}, 'manual', '', 'Halo', '${today}', 'direncanakan', ${baId}, NOW(), NOW()), (${Bc}, 'manual', '', 'Halo', '${env.today(-2)}', 'direncanakan', ${baId}, NOW(), NOW()),
    (${A}, 'manual', 'besok', 'Halo', '${env.today(5)}', 'direncanakan', ${baId}, NOW(), NOW())`);
  sql(`INSERT INTO pdc_followups (customer_id, sumber, kunci, pesan, tanggal_rencana, status, salesorder_id, terkirim_oleh, terkirim_pada, dibuat_oleh, dibuat_pada, diubah_pada)
    VALUES (${A}, 'manual', '', 'Halo', '${env.today(-3)}', 'membeli', ${SO_A}, ${baId}, '${env.today(-3)} 09:00:00', ${baId}, NOW(), NOW()),
    (${Bc}, 'manual', '', 'Halo', '${env.today(-3)}', 'terkirim', NULL, ${baId}, '${env.today(-3)} 09:00:00', ${baId}, NOW(), NOW())`);
  for (const cid of [A, A, Bc]) sql(`INSERT INTO skin_analyses (customer_id, store_id, dibuat_oleh, tanggal_pemeriksaan, persetujuan_pada, dibuat_pada)
    VALUES (${cid}, ${PDC}, ${baId}, '${today}', NOW(), NOW())`);
  sql(`INSERT INTO pdc_live_accounts (platform, nama_toko, pemilik, aktif, dibuat_pada) VALUES ('tiktok', 'TIKTOK UJI', 'primaderma', 1, NOW())`);
  sql(`INSERT INTO pdc_live_sessions (akun_id, user_id, mulai, durasi_detik, omzet_sementara, foto, dibuat_pada)
    VALUES ((SELECT MAX(id) FROM pdc_live_accounts), ${baId}, '${today} 08:00:00', 3600, 200000, 'live/00000000-0000-4000-8000-000000000000.webp', NOW())`);

  // ---------------------------------------------------------------- Admin: angka utama
  await rina.goto(B + '/pdc');
  const sum = where => +sql(`SELECT COALESCE(SUM(grand_total), 0) FROM jubelio_orders WHERE ${where}`);
  const hari = sum(`DATE(tanggal) = '${today}'`), lalu = sum(`tanggal >= '${prevEnd.slice(0, 8)}01' AND DATE(tanggal) <= '${prevEnd}'`);
  const bulan = sum(`tanggal >= '${today.slice(0, 8)}01' AND DATE(tanggal) <= '${today}'`);
  const TRX = sql(`SELECT COUNT(*) FROM jubelio_orders WHERE tanggal >= '${today.slice(0, 8)}01'`);
  ok((await rina.$$eval('[data-pdc-home-stat]', a => a.map(x => x.dataset.pdcHomeStat))).join() === 'omzet_hari,omzet_bulan,transaksi_bulan,cek_kulit',
    'Deret angka: omzet hari ini, omzet bulan ini, transaksi bulan ini, cek kulit bulan ini');
  ok(await stat(rina, 'omzet_hari') === `Omzet hari ini ${rp(hari)} 3 transaksi`, 'Omzet hari ini + jumlah transaksi — ' + await stat(rina, 'omzet_hari'));
  const s2 = await stat(rina, 'omzet_bulan');
  ok(s2.includes(rp(bulan)) && /dibanding 1–\d+ \w{3}$/.test(s2)
    && await rina.getAttribute('[data-pdc-home-stat="omzet_bulan"] [data-trend]', 'data-trend') === String(Math.round((bulan - lalu) / lalu * 100)),
    'Omzet bulan ini: naik/turun dibanding 1 s.d. tanggal yang sama bulan lalu — ' + s2);
  ok(new RegExp(`^Transaksi bulan ini ${TRX} \\d+ pelanggan baru$`).test(await stat(rina, 'transaksi_bulan')),
    `Transaksi bulan ini ${TRX} + pelanggan baru`);
  ok(/^Cek kulit bulan ini 3 2 pelanggan$/.test(await stat(rina, 'cek_kulit')), 'Cek kulit bulan ini: 3 pemeriksaan, 2 pelanggan');

  // ---------------------------------------------------------------- Perlu tindakan hari ini
  // follow up otomatis (sapa pelanggan baru dsb.) dibuat saat Beranda dibuka — angka dibandingkan dengan isi tabel sesudahnya
  const DUE = sql(`SELECT COUNT(*) FROM pdc_followups WHERE status = 'direncanakan' AND tanggal_rencana <= '${today}'`);
  const t = await todo(rina);
  ok(+DUE >= 2 && t.includes('follow_up=' + DUE) && t.includes('ulang_tahun=1') && t.includes('tanpa_nomor=1') && !t.some(x => /^tester=/.test(x))
    && await rina.locator('[data-pdc-home-todo-done]').count() === 0,
    'Perlu tindakan: follow up jatuh tempo (yang 5 hari lagi tidak dihitung), ulang tahun 1, tanpa nomor 1; tester 0 disembunyikan — ' + t.join(', '));
  ok(/\/pdc\/tugas\?bagian=ulang_tahun$/.test(await rina.getAttribute('[data-pdc-home-todo-item="ulang_tahun"] a', 'href'))
    && /tab=jatuh_tempo$/.test(await rina.getAttribute('[data-pdc-home-todo-item="follow_up"] a', 'href'))
    && /\/pdc\/tugas$/.test(await rina.getAttribute('[data-pdc-home-start]', 'href')),
    'Baris tindakan menuju halaman/bagian tujuan; tombol "Mulai follow up" → Tugas Hari Ini');

  // ---------------------------------------------------------------- Pelanggan, Produk terlaris, Aktivitas lain
  const segs = await rina.$$eval('[data-pdc-home-segment-count]', a => a.map(x => +x.textContent.replace(/\D/g, '')));
  ok(segs.length === 6 && String(segs.reduce((a, b) => a + b, 0)) === await text(rina, '[data-pdc-home-cust-total]')
    && /daftar=pdc&segmen=setia$/.test(await rina.getAttribute('[data-pdc-home-segment="setia"]', 'href')),
    'Pelanggan: 6 segmen, jumlahnya = total, tautan ke Data Customer per segmen');
  const top = await rina.$$eval('[data-pdc-home-top-item]', li => li.map(x => x.textContent.replace(/\s+/g, ' ').trim()));
  ok(top.length === 3 && /KRIM UJI/.test(top[0]) && /SERUM UJI/.test(top[1]), 'Produk terlaris bulan ini: 3 barang — ' + top.join(' | '));
  ok(await text(rina, '[data-pdc-home-activity="follow_up"]') === '2 terkirim, 1 membeli, Rp 100.000'
    && await text(rina, '[data-pdc-home-live-title]') === 'Live selling tim' && await text(rina, '[data-pdc-home-activity="live"]') === '1 sesi · 1j 00m · Rp 200.000',
    'Aktivitas lain: follow up 30 hari (2 terkirim, 1 membeli) + live selling tim (1 sesi, 1j 00m)');
  ok(await rina.locator('[data-pdc-jubelio]').count() === 0 && await rina.locator('[data-pdc-sync-form]').count() === 0,
    'Sinkron Jubelio tidak tampil di Beranda (ada di Pengaturan → Sinkronisasi)');

  // ---------------------------------------------------------------- grafik Omzet toko per bulan
  const MONTH = today.slice(0, 7);
  const bars = key => rina.$$eval(`[data-pdc-home-chart="${key}"] [data-pdc-home-bar]`, b => b.map(x => x.dataset.pdcHomeBar + '=' + x.textContent.trim()));
  const omzetBars = await bars('omzet'), trxBars = await bars('transaksi');
  ok(omzetBars.length === 6 && omzetBars[5].startsWith(MONTH + '=') && trxBars[5] === `${MONTH}=${TRX}`,
    `Grafik 6 bulan sampai bulan ini; batang transaksi bulan ini = ${TRX} — ` + omzetBars.join(', '));
  ok(/^Rata-rata \w{3}–\w{3} Rp .+\. \w+ baru Rp .+\.$/.test(await text(rina, '[data-pdc-home-chart="omzet"] [data-pdc-home-chart-insight]')),
    'Kalimat ringkas: rata-rata bulan lalu & bulan ini — ' + await text(rina, '[data-pdc-home-chart="omzet"] [data-pdc-home-chart-insight]'));
  ok(await rina.locator('[data-pdc-home-chart="omzet"]').isVisible() && !await rina.locator('[data-pdc-home-chart="transaksi"]').isVisible(),
    'Bawaan: grafik Omzet tampil, Transaksi tersembunyi');
  await rina.click('label[for="pdc-home-chart-transaksi"]');
  ok(!await rina.locator('[data-pdc-home-chart="omzet"]').isVisible() && await rina.locator('[data-pdc-home-chart="transaksi"]').isVisible(),
    'Ketuk "Transaksi": grafik berganti tanpa memuat ulang');
  const cells = await rina.$$eval(`[data-pdc-home-chart-row="${MONTH}"] td`, td => td.map(x => x.textContent.trim()));
  ok(await rina.locator('[data-pdc-home-chart-row]').count() === 6 && cells[1] === TRX && cells[2] === rp(bulan),
    'Tabel pembaca layar: 6 bulan, bulan ini — ' + cells.join(' | '));

  // ---------------------------------------------------------------- isi menurut izin
  await ba.goto(B + '/pdc');
  const baStats = await ba.$$eval('[data-pdc-home-stat]', a => a.map(x => x.dataset.pdcHomeStat));
  ok(baStats.join() === 'follow_up,cek_kulit' && await ba.locator('[data-pdc-home-card="penjualan"]').count() === 0
    && await ba.locator('[data-pdc-home-chart-card]').count() === 0, 'BA PDC (tanpa pdc.sales): follow up jatuh tempo & cek kulit; tanpa omzet, grafik & produk terlaris — ' + baStats.join());
  ok(await ba.locator('[data-pdc-jubelio]').count() === 0 && await text(ba, '[data-pdc-home-live-title]') === 'Live selling saya'
    && /^1 sesi/.test(await text(ba, '[data-pdc-home-activity="live"]')), 'BA PDC: tanpa status sinkron; live selling miliknya sendiri');
  const spv = await login('spv.pdc@primaderma.id');
  ok((await spv.$$eval('[data-pdc-home-stat]', a => a.map(x => x.dataset.pdcHomeStat))).join() === 'omzet_hari,omzet_bulan,transaksi_bulan,cek_kulit'
    && await spv.locator('[data-pdc-home-chart-card]').count() === 1 && await text(spv, '[data-pdc-home-live-title]') === 'Live selling tim',
    'Supervisor PDC: 4 angka utama, grafik omzet per bulan, live selling tim');

  // ---------------------------------------------------------------- Pengaturan → Toko & Tim
  const apdc = await login('admin.pdc@primaderma.id');
  await apdc.goto(B + '/pdc/pengaturan/toko');
  const team = +sql("SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.kode IN ('ba_pdc', 'supervisor_pdc', 'admin_pdc')");
  ok(await apdc.getAttribute('[data-settings-tab="toko"]', 'aria-current') === 'page' && await apdc.locator('[data-pdc-member]').count() === team
    && (await text(apdc, '[data-pdc-store-name]')) === 'PRIMADERMA CENTER' && await apdc.locator('[data-pdc-store-form]').count() === 0,
    `Admin PDC: tab Toko & Tim — toko + ${team} akun, tanpa form toko`);
  await rina.goto(B + '/pdc/pengaturan/toko');
  ok(await rina.locator('[data-pdc-store-form]').count() === 1, 'Admin: form toko di tab Toko & Tim');
  ok(await status(ba, '/pdc/pengaturan/toko') === 403 && await status(spv, '/pdc/pengaturan/toko') === 403, 'BA & Supervisor PDC: tab Toko & Tim ditolak');

  // ---------------------------------------------------------------- HP: aksesibilitas & tanpa geser horizontal
  const phone = await login('rina.admin@primaderma.id', { width: 390, height: 844 });
  for (const url of ['/pdc', '/pdc/pengaturan/toko']) {
    await phone.goto(B + url);
    await phone.evaluate(AXE);
    const v = await phone.evaluate(async () => (await axe.run('main', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
    ok(v.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `axe + tanpa geser horizontal (HP) ${url}: ` + (v.join(', ') || '0 pelanggaran'));
  }

  ok(errors.length === 0, 'Tanpa error JavaScript' + (errors.length ? ' — ' + errors.join(' | ') : ''));
  await browser.close();
  console.log(failures ? `\n${failures} GAGAL` : '\nSEMUA LULUS');
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

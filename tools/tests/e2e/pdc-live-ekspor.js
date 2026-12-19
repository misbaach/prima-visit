// Live selling BA PDC — Tahap 2a ekspor bulanan (migrasi 085, docs/keputusan/2026-12-18-live-selling-pdc.md §4.4–4.6): BA mengunggah
// CSV ekspor Seller Center per akun per bulan mulai tanggal kunci (tgl 15 bulan berikutnya) — diperiksa & dipratinjau dulu, lalu
// disimpan. File harus cocok dengan platform, User Id (Shopee), dan bulan; sesi TikTok dicocokkan dengan laporan harian. Unggah ulang
// menggantikan ekspor aktif (riwayat & file lama tetap). Data rekaan — bukan file toko asli.
const fs = require('fs');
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
  const up = (p, data, csv, name) => p.evaluate(async ([d, c, n]) => {
    d.berkas = new File([c], n, { type: 'text/csv' });
    return api('pdc/live/ekspor/unggah', d);
  }, [data, csv, name || 'ekspor.csv']);
  const exports = (where = '1') => +sql(`SELECT COUNT(*) FROM pdc_live_exports WHERE ${where}`);

  // ---------------------------------------------------------------- migrasi 085 & data awal
  ok(['pdc_live_exports', 'pdc_live_export_sessions'].every(t => sql(`SHOW TABLES LIKE '${t}'`) === t), 'Migrasi 085: tabel ekspor & sesi ekspor');
  const KOTA = sql('SELECT id FROM cities ORDER BY id LIMIT 1');
  for (const [u, role] of [['ba.pdc', 'ba_pdc'], ['ba2.pdc', 'ba_pdc'], ['spv.pdc', 'supervisor_pdc'], ['adm.pdc', 'admin_pdc']]) {
    sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
      SELECT 'UJI ${u.toUpperCase()}', '${u}@primaderma.id', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), ${KOTA}, 1, 0, NOW()
      FROM users WHERE email = 'rina.admin@primaderma.id'`);
  }
  const uid = u => sql(`SELECT id FROM users WHERE email = '${u}@primaderma.id'`);
  const BA = uid('ba.pdc'), BA2 = uid('ba2.pdc');
  const M = env.month(-2), d = n => `${M}-${String(n).padStart(2, '0')}`;   // dua bulan lalu: tanggal kunci pasti sudah lewat
  const last = new Date(Date.UTC(+M.slice(0, 4), +M.slice(5, 7), 0)).getUTCDate();
  const acc = (platform, toko, userId) => {
    sql(`INSERT INTO pdc_live_accounts (platform, nama_toko, pemilik, shopee_user_id, aktif, dibuat_pada)
      VALUES ('${platform}', '${toko}', 'primaderma', ${userId ? `'${userId}'` : 'NULL'}, 1, NOW())`);
    return sql(`SELECT id FROM pdc_live_accounts WHERE platform = '${platform}' AND nama_toko = '${toko}'`);
  };
  const AS = acc('shopee', 'SHOPEE UJI', '9900000001'), AT = acc('tiktok', 'TIKTOK UJI'), AO = acc('tiktok', 'TIKTOK LAIN');
  for (const [a, u] of [[AS, BA], [AT, BA], [AO, BA2]]) {
    sql(`INSERT INTO pdc_live_hosts (akun_id, user_id, berlaku_sejak, dibuat_pada) VALUES (${a}, ${u}, '${d(1)}', NOW())`);
  }
  const report = (a, mulai, secs) => sql(`INSERT INTO pdc_live_sessions (akun_id, user_id, mulai, durasi_detik, foto, dibuat_pada)
    VALUES (${a}, ${BA}, '${mulai}', ${secs}, 'live/00000000-0000-4000-8000-000000000000.webp', NOW())`);
  report(AT, `${d(2)} 10:00:00`, 3630); report(AT, `${d(5)} 20:05:00`, 5400); report(AT, `${d(9)} 08:00:00`, 1800);
  report(AS, `${d(3)} 19:00:00`, 3600); report(AS, `${d(4)} 19:00:00`, 3600);

  const ttHead = 'Room ID,Room Title,Start Time,End Time,Duration,Attributed GMV,Attributed items sold,Attributed orders,Attributed SKU orders,'
    + 'Customers,AOV,Views,Impressions,New followers,Comments,Shares\n';
  const ttRow = (room, mulai, selesai, gmv) => `${room},Live uji,${mulai},${selesai},1h00m,"${gmv}",2,2,2,2,Rp0.00,100,500,1,3,0\n`;
  const tiktok = `${M}-01 ~ ${M}-${last},,,,\n,,,\n` + ttHead
    + ttRow('2000000000000000001', `${d(2)} 10:00:00`, `${d(2)} 11:00:30`, 'Rp75,400.00')
    + ttRow('2000000000000000002', `${d(5)} 20:00:00`, `${d(5)} 21:30:00`, 'Rp1,234,567.50')
    + ttRow('2000000000000000003', `${d(7)} 19:00:00`, `${d(7)} 19:30:00`, 'Rp1,000.00');
  const spHead = 'Periode Data,User Id,Penjualan(Pesanan Dibuat),Penjualan(Pesanan Siap Dikirim),Pesanan(Pesanan Siap Dikirim),'
    + 'Produk Terjual(Pesanan Siap Dikirim),Jumlah Livestream,Jumlah Durasi Livestream,Penonton,Komentar,Tambah ke Keranjang\n';
  const dmy = s => s.split('-').reverse().join('-');
  const shopee = (userId, to) => ',,Transaksi – Tinjauan,,,\n' + spHead
    + `${dmy(d(1))} - ${dmy(to || d(last))},${userId},Rp2.500.000,Rp2.100.000,18,22,2,2j0m0d,1.250,-,300\n`;

  // ---------------------------------------------------------------- halaman BA
  const ba = await login('ba.pdc@primaderma.id');
  await ba.goto(B + '/pdc/live');
  ok(await ba.locator('[data-live-exports]').count() === 0, 'Bulan berjalan: belum ada bagian Ekspor bulanan');
  await ba.goto(B + '/pdc/live?bulan=' + M);
  const rows = await ba.$$eval('[data-live-export]', rs => rs.map(r => r.dataset.liveExport + ':' + r.dataset.liveExportStatus));
  ok(rows.length === 2 && rows.includes(AS + ':belum') && rows.includes(AT + ':belum') && await ba.locator('[data-live-export-upload]').count() === 2,
    'Bulan lalu: akun yang dipegang BA (Shopee & TikTok, bukan akun BA lain) berstatus "Belum diunggah" + tombol Unggah');
  const M1 = env.month(-1), early = +env.today().slice(8, 10) < 15;
  await ba.goto(B + '/pdc/live?bulan=' + M1);
  ok(early ? await ba.locator('[data-live-export-locked]').count() === 1 && await ba.locator('[data-live-export-upload]').count() === 0
    : await ba.locator('[data-live-export-locked]').count() === 0,
    `Tanggal kunci: bulan lalu ${early ? 'belum bisa diunggah sebelum tgl 15 (catatan, tanpa tombol)' : 'sudah terbuka sejak tgl 15'}`);

  // ---------------------------------------------------------------- validasi server
  const base = { akun_id: AS, bulan: M };
  const tries = [
    [{ akun_id: AS, bulan: env.month(0) }, shopee('9900000001'), null, /sudah lewat/, 'bulan berjalan'],
    [base, tiktok, 'berkas', /TikTok/, 'file TikTok ke akun Shopee'],
    [base, shopee('9900000999'), 'berkas', /bukan milik/, 'User Id lain'],
    [base, shopee('9900000001', d(15)), 'berkas', /tepat satu bulan/, 'periode setengah bulan'],
    [base, 'nama,alamat\nA,B\n', 'berkas', /tidak dikenali/, 'bukan file ekspor'],
    [{ akun_id: AO, bulan: M }, tiktok, null, /bukan tanggung jawab/, 'akun BA lain'],
  ];
  const bad = [];
  for (const [data, csv, field, re, label] of tries) {
    const r = await up(ba, data, csv);
    const msg = field ? (r.errors || {})[field] : r.message;
    if (r.ok || !re.test(msg || '')) bad.push(label + ' ' + JSON.stringify(r));
  }
  let r = await up(ba, base, shopee('9900000001'), 'ekspor.txt');
  if (r.ok || !(r.errors || {}).berkas) bad.push('bukan .csv ' + JSON.stringify(r));
  ok(bad.length === 0 && exports() === 0, 'Ditolak: bulan berjalan, platform salah, User Id lain, periode bukan sebulan, bukan ekspor, akun BA lain, bukan .csv'
    + (bad.length ? ' — ' + bad.join(' | ') : ''));
  sql(`UPDATE pdc_live_accounts SET shopee_user_id = NULL WHERE id = ${AS}`);
  r = await up(ba, base, shopee('9900000001'));
  sql(`UPDATE pdc_live_accounts SET shopee_user_id = '9900000001' WHERE id = ${AS}`);
  ok(!r.ok && /belum diisi/.test(r.errors.berkas) && /9900000001/.test(r.errors.berkas), 'Akun Shopee tanpa User Id: minta Admin PDC mengisinya (User Id file disebut)');

  // ---------------------------------------------------------------- unggah TikTok lewat UI: pratinjau → simpan
  await ba.goto(B + '/pdc/live?bulan=' + M);
  await ba.click(`[data-live-export="${AT}"] [data-live-export-upload]`);
  await ba.waitForSelector('#export-modal:not(.hidden)');
  await ba.setInputFiles('#ex-berkas', { name: 'Export_TikTok_uji.csv', mimeType: 'text/csv', buffer: Buffer.from(tiktok) });
  await ba.click('[data-export-form] button[type=submit]');
  await ba.waitForSelector('[data-export-preview]:not(.hidden) [data-export-sum]');
  const cnt = k => ba.$eval(`[data-export-preview] [data-export-count="${k}"] b`, e => e.textContent);
  ok(await text(ba, '[data-export-preview] [data-export-value="omzet"]') === 'Rp 1.310.968' && await cnt('cocok') === '2' && await cnt('tanpa_laporan') === '1'
    && await cnt('tanpa_ekspor') === '1' && await text(ba, '[data-export-submit]') === 'Simpan ekspor' && exports() === 0,
    'Pratinjau: omzet final = jumlah Attributed GMV; 2 sesi cocok, 1 tanpa laporan, 1 laporan tidak ada di ekspor; belum tersimpan');
  await clickReload(ba, '[data-export-form] button[type=submit]');
  const E1 = sql(`SELECT id FROM pdc_live_exports WHERE akun_id = ${AT} AND aktif = 1`);
  const file1 = sql(`SELECT berkas FROM pdc_live_exports WHERE id = ${E1}`);
  ok(sql(`SELECT CONCAT(bulan, '|', omzet, '|', sesi, '|', durasi_detik, '|', periode_awal, '|', nama_berkas, '|', diunggah_oleh) FROM pdc_live_exports WHERE id = ${E1}`)
      === `${M}|1310968|3|10830|${d(1)}|Export_TikTok_uji.csv|${BA}` && +sql(`SELECT COUNT(*) FROM pdc_live_export_sessions WHERE ekspor_id = ${E1}`) === 3
    && /^live-ekspor\/[0-9a-f-]{36}\.csv$/.test(file1) && fs.existsSync(env.TTD + file1),
    'Tersimpan: ringkasan (omzet, 3 sesi, durasi dari jam mulai–selesai), 3 sesi ekspor, file asli di folder privat live-ekspor');
  ok(await ba.$eval(`[data-live-export="${AT}"]`, e => e.dataset.liveExportStatus) === 'tanda' && /2 tanda/.test(await text(ba, `[data-live-export="${AT}"]`)),
    'Halaman BA: akun TikTok "2 tanda"');

  // ---------------------------------------------------------------- Shopee lewat API, simpan langsung
  r = await up(ba, Object.assign({ simpan: 1 }, base), shopee('9900000001'));
  ok(r.ok && sql(`SELECT CONCAT(omzet, '|', omzet_dibuat, '|', sesi, '|', durasi_detik, '|', penonton, '|', komentar, '|', keranjang) FROM pdc_live_exports
    WHERE akun_id = ${AS} AND aktif = 1`) === '2100000|2500000|2|7200|1250|0|300',
    'Shopee: omzet final = Pesanan Siap Dikirim (Pesanan Dibuat ikut dicatat), "-" → 0');
  await ba.goto(B + '/pdc/live?bulan=' + M);
  ok(await ba.$eval(`[data-live-export="${AS}"]`, e => e.dataset.liveExportStatus) === 'cocok' && await text(ba, '[data-live-export-total]') === 'Rp 3.410.968',
    'Shopee: 2 live & 2 jam sama dengan laporan → Cocok; omzet final bulan = jumlah semua akun');

  // ---------------------------------------------------------------- unggah ulang & sesi milik akun lain
  r = await up(ba, { akun_id: AT, bulan: M, simpan: 1 }, tiktok.replace(`${d(7)} 19:30:00`, `${d(7)} 20:00:00`), 'Export_TikTok_revisi.csv');
  const E2 = sql(`SELECT id FROM pdc_live_exports WHERE akun_id = ${AT} AND aktif = 1`);
  ok(r.ok && E2 !== E1 && exports(`akun_id = ${AT}`) === 2 && exports(`akun_id = ${AT} AND aktif = 1`) === 1 && fs.existsSync(env.TTD + file1),
    'Unggah ulang: ekspor baru aktif, ekspor lama dinonaktifkan; file lama tetap disimpan sebagai riwayat');
  const ba2 = await login('ba2.pdc@primaderma.id');
  r = await up(ba2, { akun_id: AO, bulan: M }, tiktok);
  ok(!r.ok && /3 sesi .*TIKTOK UJI/.test(r.errors.berkas), 'Sesi yang sudah diunggah untuk akun lain ditolak (mencegah salah pilih akun)');

  // ---------------------------------------------------------------- rincian, unduh, akses
  await ba.goto(B + '/pdc/live/ekspor/lihat/' + E2);
  const kinds = await ba.$$eval('[data-export-row]', rs => rs.map(r => r.dataset.exportRow).join(','));
  ok(kinds === 'cocok,cocok,tanpa_laporan,tanpa_ekspor' && await ba.locator('[data-export-history] li').count() === 2
    && /Live selling/.test(await text(ba, '[data-breadcrumb]')) && await ba.locator('[data-back]').count() === 1,
    `Rincian: sesi ekspor & laporan urut jam mulai (${kinds}); riwayat 2 unggahan; breadcrumbs & Kembali`);
  await ba.goto(B + '/pdc/live/ekspor/lihat/' + E1);
  ok(await ba.locator('[data-export-replaced]').count() === 1, 'Unggahan lama: tanda "sudah digantikan" + tautan ke yang terbaru');
  const dl = await ba.request.get(B + '/pdc/live/ekspor/berkas/' + E2);
  ok(dl.status() === 200 && /text\/csv/.test(dl.headers()['content-type']) && /Export_TikTok_revisi\.csv/.test(dl.headers()['content-disposition'])
    && (await dl.text()).includes('2000000000000000003'), 'Unduh file CSV asli dengan nama aslinya');
  const spv = await login('spv.pdc@primaderma.id');
  ok(await status(ba2, '/pdc/live/ekspor/lihat/' + E2) === 404 && await status(ba2, '/pdc/live/ekspor/berkas/' + E2) === 404
    && await status(spv, '/pdc/live/ekspor/lihat/' + E2) === 200 && await status(spv, '/pdc/live/ekspor/berkas/' + E2) === 200,
    'BA lain tidak bisa membuka rincian & file; Supervisor bisa');
  await spv.goto(B + `/pdc/live?ba=${BA}&bulan=${M}`);
  ok(await spv.locator('[data-live-export]').count() === 2 && await spv.locator('[data-live-export-upload]').count() === 0
    && await spv.locator('[data-live-export-view]').count() === 2, 'Supervisor di halaman BA: ekspor terlihat (Lihat), tanpa tombol Unggah');
  const adm = await login('adm.pdc@primaderma.id');
  await adm.goto(B + `/pdc/live?ba=${BA}&bulan=${M}`);
  r = await up(adm, { akun_id: AS, bulan: M }, shopee('9900000001'));
  ok(await adm.locator('[data-live-export-upload]').count() === 2 && r.ok && r.preview, 'Admin PDC boleh mengunggah untuk akun BA (membantu BA)');

  // ---------------------------------------------------------------- aksesibilitas
  const pages = [['ba.pdc', '/pdc/live?bulan=' + M], ['ba.pdc', '/pdc/live/ekspor/lihat/' + E2], ['spv.pdc', '/pdc/live/ekspor/lihat/' + sql(`SELECT id FROM pdc_live_exports WHERE akun_id = ${AS}`)]];
  for (const [u, url] of pages) {
    const phone = await login(u + '@primaderma.id', { width: 390, height: 844 });
    await phone.goto(B + url);
    await phone.evaluate(AXE);
    const v = await phone.evaluate(async () => (await axe.run('main', { runOnly: ['wcag2a', 'wcag2aa'] })).violations.map(x => x.id));
    ok(v.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `axe + tanpa geser horizontal (HP) ${u} ${url}: ` + (v.join(', ') || '0 pelanggaran'));
    await phone.context().close();
  }
  ok(errors.length === 0, 'Tanpa galat JavaScript' + (errors.length ? ': ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

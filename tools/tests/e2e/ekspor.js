// Ekspor Excel aman & lengkap: semua ekspor menghasilkan .xlsx valid berisi SELURUH baris (tanpa batas 10.000 diam-diam —
// LogBook, customer, kunjungan TL, surat, riwayat stok dialirkan bertahap), tiap unduhan tercatat di Log Ekspor (migrasi 044),
// ekspor customer TL dibatasi wilayahnya, izin tetap ditegakkan. Data besar & batas maksimum diuji terpisah (uji beban).
const fs = require('fs');
const { execSync } = require('child_process');
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email) {
    const p = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await env.afterLogin(p);
    return p;
  }
  // Unduh lalu baca dengan pembaca terpisah (PHP ZipArchive + SimpleXML): header, rows, types, formulas
  const xl = async (p, url) => {
    const r = await p.request.get(B + '/' + url);
    const f = env.out('ekspor_' + Date.now() + '.xlsx');
    fs.writeFileSync(f, await r.body());
    let j;
    try { j = JSON.parse(execSync(JSON.stringify(env.PHP) + ' ' + JSON.stringify(env.XLSX_DUMP) + ' ' + JSON.stringify(f), { maxBuffer: 256 * 1024 * 1024 }).toString()); }
    catch (e) { j = { error: String(e).slice(0, 200), rows: [] }; }
    fs.unlinkSync(f);
    return Object.assign(j, { status: r.status(), ctype: r.headers()['content-type'] || '' });
  };
  const n = s => +sql(s);
  const MONTH = new Date().toISOString().slice(0, 7);
  const logs = () => n('SELECT COUNT(*) FROM export_logs');

  // customer yang hanya pernah tercatat di Bandung (data demo: semua customer pernah datang ke semua kota) — tidak boleh ikut ekspor TL Kediri
  sql("INSERT INTO customers (nama_customer, no_hp, kode, bergabung_kota_id, bergabung_pada, terakhir_datang, dibuat_pada) VALUES ('Uji Luar Wilayah', '081399990001', 'BDG-UJI-000001', 3, CURDATE(), CURDATE(), NOW())");

  // ---------------------------------------------------------------- Admin: semua ekspor valid & lengkap
  const admin = await login('rina.admin@primaderma.id');
  const log0 = logs();
  const cases = [
    ['logbook/export?dari=2020-01-01', 'ID', n('SELECT COUNT(*) FROM logbooks'), 'LogBook (semua, bertahap)'],
    ['customer/export', 'Kode', n('SELECT COUNT(*) FROM customers'), 'Data Customer (bertahap)'],
    ['kunjungan-tl/export?dari=2020-01-01', 'Tanggal', n('SELECT COUNT(*) FROM tl_visits'), 'Kunjungan TL (bertahap)'],
    ['permohonan/export', 'Nomor', n('SELECT SUM(GREATEST(1, (SELECT COUNT(*) FROM stock_request_items i WHERE i.request_id = r.id))) FROM stock_requests r'), 'Surat permohonan — satu baris per produk (baru)'],
    ['stok/stok_export', 'Toko', n("SELECT COUNT(*) FROM stores s JOIN products p ON p.jenis IN ('Jual', 'Sample') AND p.status_aktif = 1 WHERE s.status_aktif = 1"), 'Stok saat ini per toko × produk jual & sample'],
    ['stok/riwayat_export?bulan=' + MONTH, 'Waktu', n(`SELECT COUNT(*) FROM stock_movements m JOIN stores s ON s.id = m.store_id WHERE s.status_aktif = 1 AND DATE_FORMAT(m.waktu, '%Y-%m') = '${MONTH}'`), 'Riwayat pergerakan stok bulan ini (baru)'],
    ['laporan/export', null, -1, 'Laporan Penjualan'],
    ['performa/export', null, -1, 'Performa BA'],
    ['stok/rekap_export', null, -1, 'Rekap Stok'],
    ['master/export/toko', null, -1, 'Master Toko'],
  ];
  for (const [url, first, want, label] of cases) {
    const x = await xl(admin, url);
    const fine = x.status === 200 && /spreadsheetml/.test(x.ctype) && !x.error && x.formulas === 0 && (want === 0 || x.rows.length > 0);
    ok(fine && (first === null || x.header[0] === first) && (want < 0 || x.rows.length === want),
      `${label}: .xlsx valid, ${x.rows.length} baris` + (want >= 0 ? ` = data asli ${want}` : '') + (x.error ? ' — ' + x.error : ''));
  }
  const perm = await xl(admin, 'permohonan/export');
  ok(perm.header.includes('Alasan tester') && perm.header.includes('Team Leader') && perm.rows.some(r => /^(Disetujui|Ditolak) · /.test(r[8] || '')), 'Ekspor surat: kolom keputusan per tahap (Disetujui · nama · waktu) & alasan tester');
  const mv = await xl(admin, 'stok/riwayat_export?bulan=' + MONTH);
  const iMasuk = mv.header.indexOf('Masuk'), iKeluar = mv.header.indexOf('Keluar');
  ok(mv.rows.every((r, i) => (r[iMasuk] !== undefined) !== (r[iKeluar] !== undefined) && mv.types[i][r[iMasuk] !== undefined ? iMasuk : iKeluar] === 'n') && mv.rows.some(r => /^LogBook #\d+/.test(r[mv.header.indexOf('Rujukan')] || '')),
    'Riwayat stok: tiap baris tepat satu angka Masuk ATAU Keluar (angka), rujukan LogBook #');

  // ---------------------------------------------------------------- Log Ekspor
  const exported = cases.length + 2;
  ok(logs() === log0 + exported, `Setiap unduhan tercatat di log ekspor (${logs() - log0} dari ${exported})`);
  const last = sql("SELECT CONCAT(u.email, '|', e.jenis, '|', e.judul, '|', e.baris, '|', e.ditolak, '|', e.filter) FROM export_logs e JOIN users u ON u.id = e.user_id WHERE e.jenis = 'logbook/export' ORDER BY e.id DESC LIMIT 1").split('|');
  ok(last[0] === 'rina.admin@primaderma.id' && last[2] === 'LogBook' && +last[3] === cases[0][2] && last[4] === '0' && /"dari":"2020-01-01"/.test(last[5]),
    'Isi log: pengguna, jenis, judul, jumlah baris, filter — ' + last.join(' | '));
  const ip = sql("SELECT ip FROM export_logs WHERE jenis = 'logbook/export' ORDER BY id DESC LIMIT 1");
  ok(/^[0-9a-f.:]+$/i.test(ip), 'Log ekspor mencatat IP pengunduh (dikirim Exporter, bukan dibaca model) — ' + ip);
  await admin.goto(B + '/pengguna/log_ekspor');
  ok(await admin.locator('[data-export-log]').count() >= Math.min(50, exported) && (await admin.textContent('main')).includes('Rina Kartika') && (await admin.locator('[data-breadcrumb]').textContent()).includes('Log Ekspor'),
    'Halaman Log Ekspor (Admin): daftar unduhan terbaru + jejak navigasi');

  // ---------------------------------------------------------------- Team Leader: customer hanya wilayahnya
  const tl = await login('bayu.tl@primaderma.id');
  const tlCust = await xl(tl, 'customer/export');
  const wantTl = n('SELECT COUNT(*) FROM customers c WHERE c.bergabung_kota_id IN (1) OR c.id IN (SELECT customer_id FROM customer_toko WHERE kota_id IN (1))');
  ok(tlCust.status === 200 && tlCust.rows.length === wantTl && wantTl < cases[1][2] && !tlCust.rows.some(r => r.includes('Uji Luar Wilayah')),
    `TL: ekspor customer hanya wilayahnya (${tlCust.rows.length} = ${wantTl}, nasional ${cases[1][2]}; customer Bandung tidak ikut)`);
  await tl.goto(B + '/customer');
  ok(/Ekspor \(wilayah Anda\)/.test(await tl.textContent('[data-export]')), 'TL: tombol ekspor customer bertuliskan "Ekspor (wilayah Anda)"');
  const tlLb = await xl(tl, 'logbook/export?dari=2020-01-01');
  ok(tlLb.rows.length === n('SELECT COUNT(*) FROM logbooks l JOIN visits v ON v.id = l.visit_id JOIN stores s ON s.id = v.store_id WHERE s.kota_id IN (1)'), `TL: ekspor LogBook hanya kota tugasnya (${tlLb.rows.length} baris)`);
  ok((await tl.request.get(B + '/pengguna/log_ekspor')).status() !== 200, 'TL tidak bisa membuka Log Ekspor');

  // ---------------------------------------------------------------- izin
  const ba = await login('ayu.ba@primaderma.id');
  for (const url of ['permohonan/export', 'logbook/export', 'customer/export']) {
    const st = (await ba.request.get(B + '/' + url)).status();
    ok(st === 403 || st === 404, `BA (tanpa izin laporan.export) ditolak: ${url} → ${st}`);
  }
  const tlStok = await xl(tl, 'stok/stok_export');
  const tlWant = n("SELECT COUNT(*) FROM stores s JOIN user_cities uc ON uc.kota_id = s.kota_id AND uc.user_id = 2 JOIN products p ON p.jenis IN ('Jual', 'Sample') AND p.status_aktif = 1 WHERE s.status_aktif = 1");
  ok(tlStok.rows.length === tlWant, `Team Leader: stok saat ini hanya toko di kotanya (${tlStok.rows.length} = ${tlWant})`);

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

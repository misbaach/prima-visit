// Laporan Kiriman (laporan/kiriman, MR & Admin): lama proses per tahap, kiriman belum diterima (terlambat ≥ 7 hari),
// kualitas penerimaan per pengirim, rincian per surat, filter jalur, ekspor Excel.
const env = require('../lib/env');
const fs = require('fs');
const { execSync } = require('child_process');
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
    await p.click('button[type=submit]'); await p.waitForURL(/dashboard/);
    return p;
  }
  const api = env.api;
  const STORE = env.lastStore(10);
  const [s1, s2] = sql("SELECT GROUP_CONCAT(id ORDER BY id) FROM products WHERE jenis = 'Sample' AND status_aktif = 1").split(',');
  const ayu = await login('ayu.ba@primaderma.id');
  const bayu = await login('bayu.tl@primaderma.id');
  const sinta = await login('sinta.mr@primaderma.id', { width: 390, height: 844 });
  const rina = await login('rina.admin@primaderma.id');
  const item = (rid, pid) => sql(`SELECT id FROM stock_request_items WHERE request_id = ${rid} AND produk_id = ${pid}`);
  const newLetter = async note => {
    await api(ayu, 'permohonan/simpan', { store_id: STORE, keperluan: note, lampiran_kondisi: '@foto', 'items[0][produk_id]': s1, 'items[0][jumlah]': 10, 'items[1][produk_id]': s2, 'items[1][jumlah]': 4 });
    const id = sql('SELECT MAX(id) FROM stock_requests');
    env.oldFlow(id);
    await api(bayu, 'permohonan/setujui/' + id, { lampiran_ok: 1 });
    await api(sinta, 'permohonan/setujui/' + id, { cara_kirim: 'Ekspedisi', ekspedisi: 'jne' });
    return id;
  };

  // ---------------------------------------------------------------- data uji dengan waktu terkendali (dalam bulan berjalan)
  const a = await newLetter('Uji laporan kiriman — diterima');
  await api(ayu, 'permohonan/terima/' + a, { [`items[${item(a, s1)}][kondisi]`]: 'Kurang', [`items[${item(a, s1)}][jumlah]`]: 8, [`items[${item(a, s2)}][kondisi]`]: 'Sesuai', foto_terima: '@foto' });
  const t0 = "DATE_FORMAT(NOW(), '%Y-%m-01 08:00:00')";
  sql(`UPDATE stock_requests SET dibuat_pada = ${t0}, diputuskan_pada = ${t0} + INTERVAL 29 HOUR, diterima_pada = ${t0} + INTERVAL 77 HOUR WHERE id = ${a}`);
  sql(`UPDATE stock_request_approvals SET waktu = IF(tahap = 'TL', ${t0} + INTERVAL 5 HOUR, ${t0} + INTERVAL 29 HOUR) WHERE request_id = ${a}`);
  const b = await newLetter('Uji laporan kiriman — terlambat');
  sql(`UPDATE stock_requests SET diputuskan_pada = NOW() - INTERVAL 9 DAY WHERE id = ${b}`);
  const nomorA = sql(`SELECT nomor FROM stock_requests WHERE id = ${a}`), nomorB = sql(`SELECT nomor FROM stock_requests WHERE id = ${b}`);

  // ---------------------------------------------------------------- akses
  ok(await sinta.locator('a[href$="laporan/kiriman"]').count() >= 1 && await rina.locator('#sidebar a[href$="laporan/kiriman"]').count() === 1, 'Menu "Laporan Kiriman" untuk Manager Retail & Admin');
  ok(await bayu.locator('#sidebar a[href$="laporan/kiriman"]').count() === 0 && (await bayu.request.get(B + '/laporan/kiriman')).status() === 403 && (await ayu.request.get(B + '/laporan/kiriman')).status() === 403, 'Team Leader & BA tidak bisa membuka laporan (403)');

  // ---------------------------------------------------------------- isi laporan (Admin)
  await rina.goto(B + '/laporan/kiriman');
  const month = sql("SELECT COUNT(*) FROM stock_requests WHERE dibuat_pada >= DATE_FORMAT(NOW(), '%Y-%m-01')");
  ok((await rina.textContent('[data-sum="dibuat"]')).trim() === month, `Ringkasan: ${month} surat dibuat bulan ini`);
  const ra = rina.locator(`[data-letter="${a}"]`);
  const cells = (await ra.locator('td').allTextContents()).map(t => t.replace(/\s+/g, ' ').trim());
  ok(cells[2] === '5 jam' && cells[3] === '1 hari' && cells[4] === '2 hari' && /1 sesuai · 1 kurang/.test(cells[5]) && /Susulan/.test(cells[5]), 'Rincian surat: ke TL 5 jam, di MR 1 hari, kirim 2 hari, penerimaan 1 sesuai · 1 kurang + susulan');
  ok(/\d/.test(await rina.textContent('[data-stage="kirim"] [data-stage-value]')) && /rata-rata dari \d+ surat/.test(await rina.textContent('[data-stage="ke_tl"]')), 'Lama proses rata-rata per tahap tampil dengan jumlah surat');
  const sender = rina.locator('[data-sender="Ekspedisi JNE"]');
  ok(await sender.count() === 1 && +(await sender.locator('td').nth(3).textContent()) >= 1 && /%/.test(await sender.locator('[data-bermasalah]').textContent()), 'Kualitas per pengirim: "Ekspedisi JNE" (nama ekspedisi dirapikan) dengan jumlah kurang & % bermasalah');
  const late = rina.locator(`[data-outstanding-row="${b}"]`);
  ok(await late.count() === 1 && /9 hari/.test(await late.textContent()) && await late.locator('.text-red-700').count() === 1 && +(await rina.textContent('[data-sum="terlambat"]')) >= 1, 'Kiriman belum diterima: surat 9 hari ditandai merah, kartu Terlambat ≥ 7 hari terhitung');
  ok(await rina.locator(`[data-outstanding-row="${a}"]`).count() === 0, 'Surat yang sudah diterima tidak ada di daftar belum diterima');

  // ---------------------------------------------------------------- filter jalur
  await rina.goto(B + '/laporan/kiriman?jalur=jual');
  ok(await rina.locator(`[data-letter="${a}"]`).count() === 0 && await rina.locator(`[data-outstanding-row="${b}"]`).count() === 0, 'Filter Produk Jual: surat Tester & Sample tidak tampil');
  await rina.goto(B + '/laporan/kiriman?jalur=standar&bulan=1999-01');
  ok(await rina.locator(`[data-letter="${a}"]`).count() === 1, 'Bulan tidak sah diabaikan → bulan berjalan');

  // ---------------------------------------------------------------- MR di HP + aksesibilitas
  await sinta.goto(B + '/laporan/kiriman');
  ok(await sinta.locator(`[data-letter="${a}"]`).count() === 1, 'Manager Retail melihat laporan yang sama');
  const w = await sinta.evaluate(() => document.documentElement.scrollWidth);
  ok(w <= 390, 'HP 390 px: tanpa geser horizontal (' + w + ' px)');
  await sinta.evaluate(AXE);
  const v = await sinta.evaluate(async () => (await axe.run('main', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
  ok(v.length === 0, 'axe Laporan Kiriman (HP): ' + (v.join(', ') || '0 pelanggaran'));

  // ---------------------------------------------------------------- ekspor
  const xr = await sinta.request.get(B + '/laporan/kiriman/export');
  const file = env.out('kiriman_' + Date.now() + '.xlsx');
  fs.writeFileSync(file, await xr.body());
  const xl = JSON.parse(execSync(JSON.stringify(env.PHP) + ' ' + JSON.stringify(env.XLSX_DUMP) + ' ' + JSON.stringify(file), { maxBuffer: 64 * 1024 * 1024 }).toString());
  fs.unlinkSync(file);
  const col = h => xl.header.indexOf(h);
  const row = xl.rows.find(r => r[col('Nomor')] === nomorA) || [];
  ok(xr.status() === 200 && +row[col('Diajukan → TL (jam)')] === 5 && +row[col('Sampai MR → disetujui (jam)')] === 24 && +row[col('Disetujui → diterima (jam)')] === 48
    && row[col('Pengirim')] === 'Ekspedisi JNE' && +row[col('Kurang')] === 1, 'Ekspor Excel: lama tiap tahap dalam jam, pengirim, hasil penerimaan');
  ok(sql("SELECT COUNT(*) FROM export_logs WHERE jenis = 'kiriman/export' AND judul = 'Laporan Kiriman'") !== '0', 'Ekspor tercatat di Log Ekspor');
  ok(xl.rows.some(r => r[col('Nomor')] === nomorB), 'Ekspor memuat surat yang belum diterima');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

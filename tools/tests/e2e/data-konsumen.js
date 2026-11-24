// KPI "Data konsumen" (permintaan Manager Retail): customer unik per bulan = BARU (pertama kali tercatat) + LOYAL
// (bulan ini membeli untuk ke-2 kali atau lebih dibanding SELURUH riwayatnya — mis. beli Januari, beli lagi Agustus).
// Diuji: rumus vs SQL independen, skenario hitung tangan, tampilan (Target & KPI, dashboard BA, Performa BA, LogBook),
// flag LogBook (migrasi 029), migrasi 028 & 043 (target "Customer dilayani" pindah ke Data konsumen).
const { execFileSync } = require('child_process');
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };
const MONTH = "v.tanggal BETWEEN DATE_FORMAT(CURDATE(), '%Y-%m-01') AND LAST_DAY(CURDATE())";

// Rumus ditulis ulang dengan cara lain (NOT EXISTS + UNION) — harus sama dengan Target_model::consumers()
function expected() {
  const baru = `SELECT v.ba_id, l.customer_id FROM logbooks l JOIN visits v ON v.id = l.visit_id WHERE ${MONTH}
    AND NOT EXISTS (SELECT 1 FROM logbooks e WHERE e.customer_id = l.customer_id AND e.id < l.id)`;
  const beli = `SELECT DISTINCT v.ba_id, l.customer_id FROM logbooks l JOIN visits v ON v.id = l.visit_id
    JOIN logbook_items li ON li.logbook_id = l.id AND li.jenis_item = 'Purchase' WHERE ${MONTH}
    AND EXISTS (SELECT 1 FROM logbooks e JOIN logbook_items ei ON ei.logbook_id = e.id AND ei.jenis_item = 'Purchase'
      WHERE e.customer_id = l.customer_id AND (e.tanggal < l.tanggal OR (e.tanggal = l.tanggal AND e.id < l.id)))`;
  const rows = sql(`SELECT u.ba_id, COUNT(*), (SELECT COUNT(*) FROM (${baru}) b WHERE b.ba_id = u.ba_id) FROM (${baru} UNION ${beli}) u GROUP BY u.ba_id`);
  const out = {};
  rows.split('\n').filter(Boolean).forEach(line => { const [id, total, nb] = line.split('\t').map(Number); out[id] = { total, baru: nb, loyal: total - nb }; });
  return out;
}

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email) {
    const p = await (await browser.newContext({ viewport: { width: 1366, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForURL(/dashboard/);
    return p;
  }
  // Angka "Real" Data konsumen per BA di Target & KPI (tab BA): id => {total, baru, loyal}
  async function targetReal(p) {
    await p.goto(B + '/target?tab=ba');
    return p.evaluate(() => {
      const out = {};
      document.querySelectorAll('tr[data-entity]').forEach(tr => {
        const cell = tr.querySelector('input[data-m="konsumen"]').closest('td'), ps = cell.querySelectorAll('p');
        const total = +ps[0].querySelector('span').textContent.replace(/\D/g, ''), m = ps[ps.length - 1].textContent.match(/(\d+) baru · (\d+) loyal/);
        out[tr.dataset.entity] = { total, baru: +m[1], loyal: +m[2] };
      });
      return out;
    });
  }

  // ---------------------------------------------------------------- rumus = SQL independen (data demo ±1.400 LogBook bulan ini)
  const admin = await login('rina.admin@primaderma.id');
  let real = await targetReal(admin);
  const want = expected();
  const ids = Object.keys(real);
  const mismatch = ids.filter(id => { const w = want[id] || { total: 0, baru: 0, loyal: 0 }; return w.total !== real[id].total || w.baru !== real[id].baru || w.loyal !== real[id].loyal; });
  ok(ids.length >= 5 && mismatch.length === 0 && Object.values(real).some(r => r.loyal > 0),
    `Target & KPI: Data konsumen ${ids.length} BA = hitungan SQL independen (baru + loyal)` + (mismatch.length ? ' — beda: ' + mismatch.join(',') : ''));
  const logbookOf = id => +sql(`SELECT COUNT(*) FROM logbooks l JOIN visits v ON v.id = l.visit_id WHERE ${MONTH} AND v.ba_id = ${id}`);
  const top = ids.sort((a, b) => logbookOf(b) - logbookOf(a))[0];
  ok(real[top].total < logbookOf(top), `Customer berulang / tidak membeli tidak menggelembungkan angka (BA ${top}: ${real[top].total} data konsumen dari ${logbookOf(top)} LogBook)`);

  // ---------------------------------------------------------------- skenario hitung tangan (selisih sebelum → sesudah)
  const silvy = sql("SELECT id FROM users WHERE email = 'silvy.ba@primaderma.id'");
  const visit = sql(`SELECT id FROM visits v WHERE ba_id = ${silvy} AND ${MONTH} ORDER BY id LIMIT 1`);
  const jual = sql("SELECT id FROM products WHERE jenis = 'Jual' AND status_aktif = 1 ORDER BY id LIMIT 1");
  // dimasukkan langsung ke database, jadi tanggal, flag pertama/membeli & ringkasan diisi seperti Logbook_model (migrasi 029 & 031)
  const addLog = (cid, vid) => { sql(`INSERT INTO logbooks (visit_id, tanggal, customer_id, nama_customer, no_hp, jam_kunjungan, topik_edukasi, status_validasi, pertama, dibuat_pada)
    SELECT ${vid || visit}, (SELECT tanggal FROM visits WHERE id = ${vid || visit}), id, nama_customer, no_hp, '10:00', 'Uji data konsumen', 'Valid', NOT EXISTS (SELECT 1 FROM logbooks e WHERE e.customer_id = ${cid}), NOW() FROM customers WHERE id = ${cid}`); return sql('SELECT MAX(id) FROM logbooks'); };
  // customer "lama": pernah tercatat bulan lalu oleh BA lain (data demo: hampir semua customer sudah dilayani silvy bulan ini)
  const prevVisit = sql(`SELECT id FROM visits WHERE ba_id <> ${silvy} AND tanggal < DATE_FORMAT(CURDATE(), '%Y-%m-01') ORDER BY id LIMIT 1`);
  sql("INSERT INTO customers (nama_customer, no_hp, dibuat_pada) VALUES ('Uji Konsumen Lama', '081300009002', NOW())");
  const lama = sql("SELECT id FROM customers WHERE no_hp = '081300009002'");
  addLog(lama, prevVisit);
  const buy = lb => sql(`INSERT INTO logbook_items (logbook_id, produk_id, jenis_item, jumlah, harga_satuan) VALUES (${lb}, ${jual}, 'Purchase', 1, 100000); UPDATE logbooks SET membeli = 1, terjual = terjual + 1, nilai = nilai + 100000 WHERE id = ${lb}`);
  const s0 = (await targetReal(admin))[silvy];
  sql("INSERT INTO customers (nama_customer, no_hp, dibuat_pada) VALUES ('Uji Konsumen Baru', '081300009001', NOW())");
  const baruId = sql("SELECT id FROM customers WHERE no_hp = '081300009001'");
  addLog(baruId);
  const s1 = (await targetReal(admin))[silvy];
  ok(s1.total === s0.total + 1 && s1.baru === s0.baru + 1, `Customer baru tanpa beli → +1 baru (${s0.total} → ${s1.total})`);
  const lamaLb = addLog(lama);
  const s2 = (await targetReal(admin))[silvy];
  ok(s2.total === s1.total && s2.loyal === s1.loyal, 'Customer lama tanpa beli → tidak dihitung');
  buy(lamaLb);
  const s3 = (await targetReal(admin))[silvy];
  ok(s3.total === s2.total && s3.loyal === s2.loyal, `Customer lama membeli untuk PERTAMA kali → belum loyal (${s2.loyal} → ${s3.loyal})`);
  buy(addLog(lama));
  const s3b = (await targetReal(admin))[silvy];
  ok(s3b.total === s3.total + 1 && s3b.loyal === s3.loyal + 1, `Customer yang sama membeli lagi (pembelian ke-2) → +1 loyal (${s3.loyal} → ${s3b.loyal})`);
  sql("INSERT INTO customers (nama_customer, no_hp, dibuat_pada) VALUES ('Uji Konsumen Setia', '081300009004', NOW())");
  const setia = sql("SELECT id FROM customers WHERE no_hp = '081300009004'");
  buy(addLog(setia, prevVisit));   // beli bulan lalu (mis. Januari) …
  buy(addLog(setia));              // … beli lagi bulan ini (mis. Agustus)
  const s3c = (await targetReal(admin))[silvy];
  ok(s3c.total === s3b.total + 1 && s3c.loyal === s3b.loyal + 1, 'Beli di bulan sebelumnya lalu beli lagi bulan ini → loyal pada pembelian pertamanya bulan ini');
  buy(addLog(baruId)); buy(addLog(lama)); buy(addLog(setia));
  const s4 = (await targetReal(admin))[silvy];
  ok(s4.total === s3c.total && s4.baru === s3c.baru && s4.loyal === s3c.loyal, 'Dicatat & membeli lagi di bulan yang sama → tetap dihitung 1× per customer');
  ok(expected()[silvy].total === s4.total, 'Setelah skenario, angka tetap sama dengan SQL independen');

  // ---------------------------------------------------------------- lewat aplikasi: LogBook baru mencatat flag pertama/membeli sendiri
  const ayu = sql("SELECT id FROM users WHERE email = 'ayu.ba@primaderma.id'");
  const ay = await login('ayu.ba@primaderma.id');
  await ay.goto(B + '/logbook/tambah');
  const store = env.lastStore(ayu);
  const stocked = sql(`SELECT p.id FROM products p JOIN store_stocks s ON s.produk_id = p.id AND s.store_id = ${store} WHERE p.jenis = 'Jual' AND p.status_aktif = 1 AND s.stok > 5 LIMIT 1`);
  const sample = sql("SELECT id FROM products WHERE jenis = 'Sample' AND status_aktif = 1 LIMIT 1");
  const w = sql('SELECT CONCAT(k.provinsi_kode, \'|\', k.kode, \'|\', kc.kode) FROM wil_kecamatan kc JOIN wil_kabupaten k ON k.kode = kc.kabupaten_kode LIMIT 1').split('|');
  const entry = item => Object.assign({ store_id: store, no_hp: '081300009003', nama_customer: 'Uji Konsumen Aplikasi', gender: 'Perempuan', provinsi_kode: w[0], kabupaten_kode: w[1], kecamatan_kode: w[2],
    jam_kunjungan: '11:00', topik_edukasi: 'Uji data konsumen' }, item);
  const save = data => ay.evaluate(d => api('logbook/simpan', d), data);
  const a0 = (await targetReal(admin))[ayu];
  const first = await save(entry({ 'items[0][produk_id]': sample, 'items[0][jenis_item]': 'Sample', 'items[0][jumlah]': 1 }));
  const again = await save(entry({ 'items[0][produk_id]': stocked, 'items[0][jenis_item]': 'Purchase', 'items[0][jumlah]': 1 }));
  const flags = id => sql(`SELECT CONCAT(pertama, membeli) FROM logbooks WHERE id = ${id}`);
  ok(first.ok && again.ok && flags(first.id) === '10' && flags(again.id) === '01', `LogBook dari aplikasi: kunjungan pertama → pertama=1, membeli=0; berikutnya dengan pembelian → pertama=0, membeli=1`);
  const a1 = (await targetReal(admin))[ayu];
  ok(a1.total === a0.total + 1 && a1.baru === a0.baru + 1 && a1.loyal === a0.loyal, `Customer baru dari aplikasi → +1 baru, tidak ikut loyal walau membeli lagi (${a0.total} → ${a1.total})`);
  const stale = () => sql(`SELECT COUNT(*) FROM logbooks l WHERE l.pertama <> (NOT EXISTS (SELECT 1 FROM logbooks e WHERE e.customer_id = l.customer_id AND e.id < l.id))
    OR l.membeli <> (EXISTS (SELECT 1 FROM logbook_items li WHERE li.logbook_id = l.id AND li.jenis_item = 'Purchase'))
    OR l.tanggal <> (SELECT v.tanggal FROM visits v WHERE v.id = l.visit_id)
    OR (l.terjual, l.nilai, l.sample, l.tester) <> (SELECT IFNULL(SUM(CASE WHEN li.jenis_item = 'Purchase' THEN li.jumlah END), 0), IFNULL(SUM(CASE WHEN li.jenis_item = 'Purchase' THEN li.jumlah * COALESCE(li.harga_satuan, p.harga, 0) END), 0),
      IFNULL(SUM(CASE WHEN li.jenis_item = 'Sample' THEN li.jumlah END), 0), COUNT(CASE WHEN li.jenis_item = 'Tester' THEN 1 END) FROM logbook_items li LEFT JOIN products p ON p.id = li.produk_id WHERE li.logbook_id = l.id)`);
  const st = stale();
  ok(st === '0', `Flag pertama/membeli, tanggal & ringkasan item seluruh LogBook (data demo + uji) sesuai data aslinya (${st} beda)`);

  // ---------------------------------------------------------------- tampilan
  const sv = await login('silvy.ba@primaderma.id');
  const dash = await sv.locator('section', { hasText: 'Target ' }).first().innerText();
  ok(/Data konsumen/.test(dash) && /\/ 90/.test(dash) && new RegExp(s4.baru + ' baru · ' + s4.loyal + ' loyal').test(dash) && !/Customer dilayani/.test(dash),
    'Dashboard BA: Data konsumen x / 90 + rincian baru · loyal (target lama "Customer dilayani" sudah dipindah)');
  await admin.goto(B + '/performa');
  const perf = await admin.locator(`tr[data-row]:has(a[href*="/performa/ba/${silvy}"])`).getAttribute('data-v-konsumen');
  ok(+perf === s4.total && await admin.inputValue('[data-perf-sort]') === 'konsumen', 'Performa BA: angka sama dengan Target & KPI, peringkat bawaan = data konsumen terbanyak');
  const sorts = await admin.$$eval('[data-perf-sort] option', os => os.map(o => o.value));
  const orphan = await admin.evaluate(keys => keys.filter(k => !document.querySelector(`th[data-sort="${k}"]`) || !document.querySelector(`tr[data-row][data-v-${k}]`)), sorts);
  // dropdown urutan hanya tampil di HP — dipicu langsung (tiap pilihan yang tak punya kolom akan melempar error JS)
  const pick = k => admin.$eval('[data-perf-sort]', (s, v) => { s.value = v; s.dispatchEvent(new Event('change')); }, k);
  for (const k of sorts) await pick(k);
  await pick('konsumen');
  const order = await admin.$$eval('tr[data-row]', rs => rs.map(r => +r.dataset.vKonsumen));
  ok(orphan.length === 0 && order.length > 1 && order.every((v, i, a) => !i || a[i - 1] >= v),
    `Performa BA: ${sorts.length} pilihan urutan semuanya punya kolom & bisa dipakai, kembali ke data konsumen terurut turun` + (orphan.length ? ' — tanpa kolom: ' + orphan.join(',') : ''));
  // Customer dilayani = orang unik sepanjang waktu (bukan entri LogBook bulan ini) — sama untuk bulan apa pun yang dipilih
  const served = (id, until) => sql(`SELECT CONCAT(COUNT(DISTINCT l.customer_id), '|', COUNT(DISTINCT IF(l.membeli = 1, l.customer_id, NULL))) FROM logbooks l JOIN visits v ON v.id = l.visit_id WHERE v.ba_id = ${id}${until ? ` AND v.tanggal <= ${until}` : ''}`).split('|').map(Number);
  const [sd, sp] = served(silvy);
  const rowSel = `tr[data-row]:has(a[href*="/performa/ba/${silvy}"])`;
  ok(+await admin.getAttribute(rowSel, 'data-v-dilayani') === sd && (await admin.textContent(rowSel)).includes(sp + ' membeli') && sd >= s4.total,
    `Performa BA: Customer dilayani = ${sd} orang sepanjang waktu (${sp} pernah membeli) ≥ data konsumen bulan ini (${s4.total})`);
  // Kumulatif s.d. akhir bulan yang dipilih — dibuktikan di bulan lalu (tidak bergantung tanggal hari ini; dulu "sd > data konsumen
  // bulan ini" gagal menjelang akhir bulan karena hampir semua customer demo sudah dilayani bulan itu)
  const prevEnd = sql('SELECT LAST_DAY(CURDATE() - INTERVAL 1 MONTH)');
  const [pd] = served(silvy, `'${prevEnd}'`);
  await admin.goto(B + '/performa?periode=' + prevEnd.slice(0, 7));
  ok(+await admin.getAttribute(rowSel, 'data-v-dilayani') === pd, `Performa BA bulan lalu: Customer dilayani = ${pd} orang s.d. ${prevEnd} (kumulatif, bukan entri LogBook bulan itu)`);
  await admin.goto(B + '/performa');
  const ids2 = await admin.$$eval('tr[data-row]', rs => rs.map(r => r.querySelector('a[href*="/performa/ba/"]').href.match(/ba\/(\d+)/)[1]));
  const teamServed = +sql(`SELECT COUNT(DISTINCT l.customer_id) FROM logbooks l JOIN visits v ON v.id = l.visit_id WHERE v.ba_id IN (${ids2.join(',')})`);
  ok(+(await admin.textContent('[data-team-dilayani]')).replace(/\D/g, '') === teamServed, `Ringkasan tim: ${teamServed} customer berbeda (dilayani 2 BA dihitung sekali)`);
  // Konversi data konsumen = % data konsumen bulan ini yang membeli (baru yang membeli + loyal), dihitung ulang dengan SQL lain
  const bought = +sql(`SELECT COUNT(DISTINCT l.customer_id) FROM logbooks l JOIN visits v ON v.id = l.visit_id WHERE v.ba_id = ${silvy} AND ${MONTH}
    AND EXISTS (SELECT 1 FROM logbook_items li WHERE li.logbook_id = l.id AND li.jenis_item = 'Purchase')
    AND (NOT EXISTS (SELECT 1 FROM logbooks e WHERE e.customer_id = l.customer_id AND e.id < l.id) OR l.customer_id IN (SELECT x.customer_id FROM logbooks x JOIN visits xv ON xv.id = x.visit_id WHERE xv.ba_id = ${silvy} AND ${MONTH.replace(/v\./g, 'xv.')} AND x.pertama = 1)
      OR EXISTS (SELECT 1 FROM logbooks e JOIN logbook_items ei ON ei.logbook_id = e.id AND ei.jenis_item = 'Purchase' WHERE e.customer_id = l.customer_id AND (e.tanggal < l.tanggal OR (e.tanggal = l.tanggal AND e.id < l.id))))`);
  const konv = +await admin.getAttribute(rowSel, 'data-v-konversi');
  ok(Math.abs(konv - Math.round(bought / s4.total * 1000) / 10) < 0.05, `Konversi data konsumen = ${bought} dari ${s4.total} konsumen membeli = ${konv}%`);
  ok((await admin.textContent(rowSel)).includes(sp + ' membeli · ' + (Math.round(sp / sd * 1000) / 10).toLocaleString('id-ID', { minimumFractionDigits: 1 }) + '%'),
    'Konversi customer dilayani di baris BA = pernah membeli ÷ pernah dilayani');
  ok(/Konversi \d+(,\d)?% · (tetap|.*poin) vs bulan lalu/.test(await admin.textContent('[data-team-konversi]')) && /vs bulan lalu/.test(await admin.textContent('[data-team-konversi-dilayani]')),
    'Ringkasan tim: dua konversi (data konsumen & customer dilayani) + naik/turun dibanding bulan lalu');
  const back2 = new Date(new Date().getFullYear(), new Date().getMonth() - 2, 1), ym2 = back2.getFullYear() + '-' + String(back2.getMonth() + 1).padStart(2, '0');
  await admin.goto(B + '/performa?periode=' + ym2);
  const [od] = served(silvy, `LAST_DAY('${ym2}-01')`);
  ok(+await admin.getAttribute(rowSel, 'data-v-dilayani') === od && od <= sd && /s\.d\. akhir/.test(await admin.textContent('main')),
    `Bulan lalu: Customer dilayani kumulatif s.d. akhir bulan itu (${od} ≤ ${sd} sekarang) — tren konversi bisa dilacak per bulan`);
  await admin.goto(B + '/performa/ba/' + silvy);
  const detail = await admin.locator('main, body').first().innerText();
  const card = detail.slice(detail.indexOf('Customer dilayani'), detail.indexOf('Customer dilayani') + 80).replace(/\s+/g, ' ');
  ok(/Data konsumen[\s\S]*baru · \d+ loyal/.test(detail) && card.includes(sd.toLocaleString('id-ID') + ' ' + sp.toLocaleString('id-ID') + ' pernah membeli · sepanjang waktu'), 'Detail Performa BA: kartu Data konsumen (rincian) & Customer dilayani sepanjang waktu — ' + card);
  const exp = await admin.request.get(B + '/performa/export');
  ok(exp.status() === 200 && /spreadsheetml/.test(exp.headers()['content-type'] || ''), 'Ekspor Performa BA tetap jalan (kolom Data/Baru/Loyal)');
  await sv.goto(B + '/logbook/tambah');
  const lbHtml = await sv.content();
  ok(/Masuk target Data konsumen bila membeli lagi/.test(lbHtml) && /Otomatis masuk target Data konsumen/.test(lbHtml), 'Form LogBook menjelaskan aturan target untuk customer lama & baru');

  // ---------------------------------------------------------------- migrasi 028: target bulan berjalan pindah, bulan lalu tetap
  const cell = (when, col) => sql(`SELECT IFNULL(${col}, 'NULL') FROM kpi_targets WHERE ba_id = ${ayu} AND periode = ${when}`);
  const NOW = "DATE_FORMAT(CURDATE(), '%Y-%m-01')", PREV = "DATE_FORMAT(CURDATE() - INTERVAL 1 MONTH, '%Y-%m-01')";
  const prevKonsumen = cell(PREV, 'konsumen');
  const migrate = v => execFileSync(env.PHP, ['index.php', 'migrate'].concat(v ? ['version', String(v)] : []), { cwd: env.ROOT,
    env: { ...process.env, DB_NAME: env.DB, DB_USER: process.env.PF_TEST_DB_USER || 'root', DB_PASS: process.env.PF_TEST_DB_PASS || '', DB_HOST: '127.0.0.1' }, stdio: ['ignore', 'pipe', 'ignore'] }).toString();
  migrate(27);
  const down = cell(NOW, 'logbook');
  migrate();
  ok(down === '90' && cell(NOW, 'konsumen') === '90' && cell(NOW, 'logbook') === 'NULL' && cell(PREV, 'konsumen') === prevKonsumen && prevKonsumen !== 'NULL',
    `Migrasi 028 + 043 naik-turun: target "Customer dilayani" (bulan berjalan & bulan lalu) pindah ke Data konsumen (${prevKonsumen})`);
  ok(stale() === '0' && sql("SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND index_name = 'idx_lb_visit_ringkas'") === '9',
    'Migrasi 029–031 naik-turun: flag, tanggal & ringkasan diisi ulang dari data asli + indeks covering terpasang');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

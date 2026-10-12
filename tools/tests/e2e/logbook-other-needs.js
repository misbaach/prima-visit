// Uji: "Kebutuhan lain" (teks bebas BA) di LogBook — form, simpan per kunjungan, profil customer, riwayat, detail & ekspor
const { chromium } = require('playwright-core');
const env = require('../lib/env');
const { execSync } = require('child_process');
const fs = require('fs');
const B = env.BASE + '/index.php';
const AXE = env.axe();
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };
(async () => {
  const b = await chromium.launch(env.browserOptions());
  const errors = [];
  const p = await (await b.newContext({ viewport: { width: 390, height: 844 }, acceptDownloads: true })).newPage();
  p.on('pageerror', e => errors.push(e.message));
  const api = (url, data) => p.evaluate(([u, d]) => api(u, d), [url, data]);
  await p.goto(B + '/login'); await p.fill('#email', 'ayu.ba@primaderma.id'); await p.fill('#password', 'Primaderma123');
  await p.click('button[type=submit]'); await p.waitForURL(/dashboard/);

  ok(+sql('SELECT COUNT(*) FROM logbooks WHERE kebutuhan_lain IS NOT NULL') > 0, 'Data demo memuat contoh "kebutuhan lain"');
  await p.goto(B + '/logbook/tambah');
  const ta = await p.$eval('#kebutuhan_lain', t => ({ tag: t.tagName, max: t.maxLength, inFieldset: !!t.closest('fieldset') && /Kebutuhan kulit/.test(t.closest('fieldset').querySelector('legend').textContent), label: document.querySelector('label[for=kebutuhan_lain]').textContent.replace(/\s+/g, ' ').trim() }));
  ok(ta.tag === 'TEXTAREA' && ta.max === 255 && ta.inFieldset && ta.label === 'Kebutuhan lain (opsional)', 'Textarea "Kebutuhan lain (opsional)" di bawah pilihan kebutuhan kulit, maks. 255 karakter');
  await p.fill('#kebutuhan_lain', 'Kulit perih kena air laut');
  ok((await p.textContent('[data-need-count]')).trim() === '25/255', 'Penghitung karakter (25/255)');

  // Customer lama: teks tidak diisi otomatis; kebutuhan terakhir (termasuk teks bebas) jadi referensi
  const c = sql('SELECT c.id, c.no_hp FROM customers c JOIN logbooks l ON l.customer_id=c.id GROUP BY c.id HAVING COUNT(*) > 5 ORDER BY COUNT(*) DESC LIMIT 1').split('\t');
  const lastLb = sql(`SELECT l.id FROM logbooks l JOIN visits v ON v.id=l.visit_id WHERE l.customer_id=${c[0]} ORDER BY v.tanggal DESC, l.id DESC LIMIT 1`);
  sql(`UPDATE logbooks SET kebutuhan_kulit='Jerawat', kebutuhan_lain='Mudah merah kena matahari' WHERE id=${lastLb}`);
  await p.fill('#no_hp', c[1]);
  await p.waitForSelector('[data-cust-history]:not(.hidden)'); await p.waitForTimeout(700);
  ok(await p.inputValue('#kebutuhan_lain') === '' && (await p.textContent('[data-need-count]')).trim() === '0/255', 'Customer lama: "kebutuhan lain" dikosongkan (tidak diisi otomatis)');
  const hint = await p.textContent('[data-need-last]');
  ok(hint.includes('Jerawat, "Mudah merah kena matahari"'), 'Referensi kebutuhan terakhir memuat teks bebas: ' + hint.slice(0, 60));
  ok((await p.textContent('[data-h-profil]')).includes('"Mudah merah kena matahari"') && (await p.textContent('[data-h-visit]')).includes('Butuh: Jerawat, "Mudah merah kena matahari"'), 'Riwayat customer: kebutuhan lain tampil di profil & di kunjungan');

  // Simpan
  const sample = sql("SELECT id FROM products WHERE jenis='Sample' AND status_aktif=1 LIMIT 1");
  const w = sql(`SELECT CONCAT(k.provinsi_kode,'|',k.kode,'|',cu.kecamatan_kode) FROM customers cu JOIN wil_kecamatan kc ON kc.kode=cu.kecamatan_kode JOIN wil_kabupaten k ON k.kode=kc.kabupaten_kode WHERE cu.id=${c[0]}`).split('|');
  const base = { no_hp: c[1], nama_customer: 'Uji Kebutuhan Lain', gender: 'Perempuan', provinsi_kode: w[0], kabupaten_kode: w[1], kecamatan_kode: w[2], jam_kunjungan: '12:00', topik_edukasi: 'Uji kebutuhan lain',
    'items[0][produk_id]': sample, 'items[0][jenis_item]': 'Sample', 'items[0][jumlah]': 1 };
  let x = await api('logbook/simpan', Object.assign({}, base, { kebutuhan_lain: 'x'.repeat(256) }));
  ok(!x.ok && x.errors && x.errors.kebutuhan_lain, 'Lebih dari 255 karakter ditolak server (pesan di field)');
  x = await api('logbook/simpan', Object.assign({}, base, { kebutuhan_lain: '  Ingin produk <b>tanpa</b> pewangi  ' }));
  ok(x.ok && sql(`SELECT CONCAT(IFNULL(kebutuhan_kulit,'NULL'),'|',kebutuhan_lain) FROM logbooks WHERE id=${x.id}`) === 'NULL|Ingin produk <b>tanpa</b> pewangi'
    && sql(`SELECT CONCAT(IFNULL(kebutuhan_kulit,'NULL'),'|',kebutuhan_lain) FROM customers WHERE id=${c[0]}`) === 'NULL|Ingin produk <b>tanpa</b> pewangi',
    'Hanya kebutuhan lain: tersimpan per kunjungan (dirapikan) & menjadi kebutuhan terakhir customer');
  const lbId = x.id;
  x = await api('logbook/simpan', base);
  ok(x.ok && sql(`SELECT IFNULL(kebutuhan_lain,'NULL') FROM logbooks WHERE id=${x.id}`) === 'NULL' && sql(`SELECT kebutuhan_lain FROM customers WHERE id=${c[0]}`) === 'Ingin produk <b>tanpa</b> pewangi',
    'Kunjungan tanpa kebutuhan: profil customer tetap menyimpan kebutuhan terakhir');
  x = await api('logbook/simpan', Object.assign({}, base, { 'kebutuhan[0]': 'Jerawat' }));
  ok(x.ok && sql(`SELECT CONCAT(kebutuhan_kulit,'|',IFNULL(kebutuhan_lain,'NULL')) FROM customers WHERE id=${c[0]}`) === 'Jerawat|NULL', 'Kunjungan berikutnya dengan pilihan saja: kebutuhan terakhir customer diganti seluruhnya');

  // Detail LogBook (drawer) & ekspor
  await p.goto(B + '/logbook?q=' + lbId);
  await p.click(`[data-lb-row="${lbId}"] [data-lb-open]`); await p.waitForTimeout(400);
  const det = await p.textContent('[data-lb="kebutuhan"]');
  ok(det.includes('Lainnya: Ingin produk <b>tanpa</b> pewangi') && await p.locator('[data-lb="kebutuhan"] b').count() === 0, 'Detail LogBook: "Lainnya: …" tampil sebagai teks');
  // Ekspor Excel = permission laporan.export (Admin / TL)
  const ad = await (await b.newContext()).newPage();
  await ad.goto(B + '/login'); await ad.fill('#email', 'rina.admin@primaderma.id'); await ad.fill('#password', 'Primaderma123');
  await ad.click('button[type=submit]'); await ad.waitForURL(/dashboard/);
  const res = await ad.request.get(B + '/logbook/export?q=' + lbId);
  const file = env.out('logbook_export.xlsx');
  fs.writeFileSync(file, await res.body());
  const dump = execSync(`"${env.PHP}" "${env.XLSX_DUMP}" "${file}"`).toString();
  const xj = JSON.parse(dump), col = xj.header.indexOf('Kebutuhan Lain');
  ok(col === xj.header.indexOf('Kebutuhan Kulit') + 1 && xj.rows[0][col] === 'Ingin produk <b>tanpa</b> pewangi', 'Ekspor Excel: kolom "Kebutuhan Lain" tepat setelah "Kebutuhan Kulit"');

  await p.goto(B + '/logbook/tambah');
  await p.evaluate(AXE);
  const v = await p.evaluate(async () => (await axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id));
  ok(v.length === 0, 'axe (form LogBook): 0 pelanggaran' + (v.length ? ' — ' + v.join(', ') : ''));
  console.log('\nJS errors: ' + (errors.length ? errors.join('\n') : 'none'));
  if (errors.length) failures++;
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await b.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

// Buat surat dari stok menipis: Stok Toko (BA) menampilkan "N … menipis / habis" + tombol Ajukan surat per jenis (Produk jual / Sample);
// form Buat Surat terisi otomatis (toko, keperluan, produk menipis / habis dengan jumlah usulan = 2× batas minimum − stok).
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
const D = env.FIXTURES + '/';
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
  const STORE = sql("SELECT store_id FROM daily_stores WHERE user_id = (SELECT id FROM users WHERE email = 'ayu.ba@primaderma.id') AND tanggal = CURDATE()");
  const [S1, S2] = sql("SELECT GROUP_CONCAT(id ORDER BY id) FROM products WHERE jenis = 'Sample' AND status_aktif = 1").split(',');
  const J1 = sql(`SELECT ss.produk_id FROM store_stocks ss JOIN products p ON p.id = ss.produk_id WHERE ss.store_id = ${STORE} AND p.jenis = 'Jual' AND p.status_aktif = 1 ORDER BY ss.produk_id LIMIT 1`);
  const setStock = (pid, n) => sql(`INSERT INTO store_stocks (store_id, produk_id, stok, diperbarui_pada) VALUES (${STORE}, ${pid}, ${n}, NOW()) ON DUPLICATE KEY UPDATE stok = ${n}, diperbarui_pada = NOW()`);
  setStock(S1, 0); setStock(S2, 2); setStock(J1, 1);
  // usulan yang diharapkan: semua produk jenis itu di toko ini dengan stok ≤ batas minimum → 2× batas − max(0, stok)
  const expected = jenis => sql(`SELECT IFNULL(GROUP_CONCAT(CONCAT(p.id, ':', GREATEST(1, 2 * p.batas_stok_minimum - GREATEST(0, ss.stok))) ORDER BY p.id), '') FROM store_stocks ss JOIN products p ON p.id = ss.produk_id
    WHERE ss.store_id = ${STORE} AND p.jenis = '${jenis}' AND p.status_aktif = 1 AND ss.stok <= p.batas_stok_minimum`).split(',').filter(Boolean);
  const expSample = expected('Sample'), expJual = expected('Jual');
  const rows = (p, g) => p.$$eval(`[data-group="${g}"] [data-item]`, rs => rs.map(r => r.querySelector('[data-product]').value + ':' + r.querySelector('[data-qty]').value).sort((a, b) => +a.split(':')[0] - +b.split(':')[0]));

  // ---------------------------------------------------------------- Stok Toko (BA): baris "menipis / habis" + Ajukan surat, mengikuti tab
  const ayu = await login('ayu.ba@primaderma.id', { width: 390, height: 844 });
  await ayu.goto(B + '/stok?jenis=Sample');
  ok(await ayu.isVisible('[data-restock="Sample"]') && (await ayu.textContent('[data-restock="Sample"]')).replace(/\s+/g, ' ').includes(expSample.length + ' sample menipis / habis'), `Stok Toko tab Sample: "${expSample.length} sample menipis / habis di toko ini" + Ajukan surat`);
  ok(await ayu.isHidden('[data-restock="Jual"]'), 'Baris produk jual tersembunyi selama tab Sample');
  await ayu.click('[data-filter-jenis="Jual"]');
  ok(await ayu.isVisible('[data-restock="Jual"]') && await ayu.isHidden('[data-restock="Sample"]'), 'Ganti ke tab Produk jual → baris & tombol produk jual');
  await ayu.click('[data-filter-jenis="Sample"]');
  await Promise.all([ayu.waitForURL(/permohonan\/buat/), ayu.click('[data-restock="Sample"] [data-restock-link]')]);

  // ---------------------------------------------------------------- form terisi otomatis (Sample)
  ok(/toko=\d+&isi=Sample/.test(ayu.url()) && await ayu.inputValue('#rq-store') === String(STORE), 'Buat Surat: toko terisi toko itu');
  ok(/Isi ulang stok sample yang menipis \/ habis di .*\(\d+ produk\)\./.test(await ayu.inputValue('#rq-need')) && await ayu.isVisible('[data-prefill-info]'), 'Keperluan terisi + penjelasan "jumlah usulan … 2× batas minimum"');
  ok(JSON.stringify(await rows(ayu, 'Sample')) === JSON.stringify(expSample) && (await rows(ayu, 'Jual')).length === 0 && (await rows(ayu, 'Tester')).length === 0,
    'Baris Sample = sample menipis / habis dengan jumlah usulan (' + expSample.join(', ') + '); Produk jual & Tester tidak ikut');
  ok(expSample.includes(S1 + ':' + (2 * +sql(`SELECT batas_stok_minimum FROM products WHERE id = ${S1}`))), 'Sample habis → usulan 2× batas minimum');
  ok(await ayu.isVisible('[data-attach="lampiran_kondisi"]') && await ayu.isHidden('[data-attach="lampiran_surat"]'), 'Lampiran menyesuaikan: foto kondisi sample wajib');
  ok(/stok/i.test(await ayu.textContent(`[data-group="Sample"] [data-item]:first-child [data-stock-note]`)), 'Tiap baris menampilkan stok saat ini di toko');
  await ayu.evaluate(AXE);
  const v = await ayu.evaluate(async () => (await axe.run('main', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
  ok(v.length === 0, 'axe form terisi otomatis (HP): ' + (v.join(', ') || '0 pelanggaran'));

  // BA mengubah satu jumlah lalu mengirim
  await ayu.fill(`[data-group="Sample"] [data-item]:first-child [data-qty]`, '7');
  await ayu.setInputFiles('[data-attach="lampiran_kondisi"] [data-photo-input]', D + 'ttd_uji.jpg');
  await ayu.waitForFunction(() => /siap dikirim/.test(document.querySelector('[data-attach="lampiran_kondisi"] [data-photo-status]').textContent));
  await Promise.all([ayu.waitForURL(/permohonan\/lihat\//), ayu.click('button[type=submit]:has-text("Kirim Surat Permohonan")')]);
  const id = ayu.url().split('/').pop();
  const want = expSample.map((x, i) => i === 0 ? x.split(':')[0] + ':7' : x).join(',');
  ok(sql(`SELECT GROUP_CONCAT(CONCAT(produk_id, ':', jumlah) ORDER BY produk_id) FROM stock_request_items WHERE request_id = ${id}`) === want && sql(`SELECT CONCAT(jalur, '|', store_id) FROM stock_requests WHERE id = ${id}`) === 'standar|' + STORE,
    'Surat tersimpan: item & jumlah sesuai form (yang diubah ikut), jalur Tester & Sample');

  // ---------------------------------------------------------------- Produk jual, parameter tidak sah, dashboard
  await ayu.goto(B + `/permohonan/buat?toko=${STORE}&isi=Jual`);
  ok(JSON.stringify(await rows(ayu, 'Jual')) === JSON.stringify(expJual) && (await rows(ayu, 'Sample')).length === 0 && await ayu.isVisible('[data-attach="lampiran_surat"]'), 'Isi otomatis Produk jual: baris produk jual menipis / habis, lampiran surat manual wajib');
  const far = sql(`SELECT id FROM stores WHERE kota_id <> (SELECT kota_id FROM stores WHERE id = ${STORE}) ORDER BY id LIMIT 1`);
  await ayu.goto(B + `/permohonan/buat?toko=${far}&isi=Sample`);
  ok(await ayu.inputValue('#rq-store') === String(STORE), 'Toko di luar kota tugas diabaikan → toko aktif BA');
  await ayu.goto(B + `/permohonan/buat?toko=${STORE}&isi=Tester`);
  ok(await ayu.locator('[data-item]').count() === 0 && await ayu.isHidden('[data-prefill-info]') && await ayu.inputValue('#rq-need') === '', 'isi=Tester (tidak sah) → form kosong seperti biasa');
  await ayu.goto(B + '/dashboard');
  ok((await ayu.getAttribute('[data-stok-group="Sample"] a[href*="permohonan/buat"]', 'href')).endsWith(`permohonan/buat?toko=${STORE}&isi=Sample`), 'Dashboard BA: "Ajukan permohonan sample" membuka form yang sudah terisi');

  const bayu = await login('bayu.tl@primaderma.id');
  await bayu.goto(B + '/stok?toko=' + STORE + '&jenis=Sample');
  ok(await bayu.locator('[data-restock]').count() === 0, 'Team Leader (tidak membuat surat) tidak melihat tombol Ajukan surat');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

// Penyesuaian stok Admin (migrasi 048): satu halaman isi stok sebenarnya Produk Jual & Sample (Stok::penyesuaian / simpan_massal),
// alasan wajib, tercatat "Penyesuaian Admin". Barang masuk manual & Stok opname Admin ditiadakan (alamat lama dialihkan).
// Kiriman dari surat permohonan dicatat lewat penerimaan di halaman surat (uji penerimaan.js).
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
    await p.click('button[type=submit]'); await p.waitForURL(/dashboard/);
    return p;
  }
  const api = env.api;
  const stock = (store, produk) => +sql(`SELECT IFNULL((SELECT stok FROM store_stocks WHERE store_id = ${store} AND produk_id = ${produk}), 0)`);
  const moves = () => +sql('SELECT COUNT(*) FROM stock_movements');
  const axe = async p => { await p.evaluate(AXE); return p.evaluate(async () => (await axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' '))); };
  const jual = sql("SELECT GROUP_CONCAT(id ORDER BY id) FROM products WHERE jenis = 'Jual' AND status_aktif = 1").split(',');
  const tester = sql("SELECT id FROM products WHERE jenis = 'Tester' AND status_aktif = 1 LIMIT 1");
  const STORE = 9;   // Surabaya
  const [p1, p2, p3] = jual;

  // ---------------------------------------------------------------- akses
  const ba = await login('ayu.ba@primaderma.id');
  const tl = await login('bayu.tl@primaderma.id');
  const st = [(await ba.goto(B + '/stok/penyesuaian')).status(), (await tl.goto(B + '/stok/penyesuaian')).status()];
  ok(st[0] === 403 && st[1] === 403, 'BA & TL tidak bisa membuka Penyesuaian stok (403) — ' + st.join('/'));
  const aw = await login('rina.admin@primaderma.id');
  await aw.goto(B + '/stok?toko=' + STORE);
  ok((await aw.locator('[data-batch-link="penyesuaian"]').getAttribute('href')).endsWith('/stok/penyesuaian?toko=' + STORE) && await aw.locator('[data-batch-link="masuk"], [data-batch-link="opname"]').count() === 0,
    'Halaman Stok: satu tombol "Penyesuaian stok" (tanpa Barang masuk / Stok opname)');
  await aw.goto(B + '/stok/masuk?toko=' + STORE);
  ok(/stok\/penyesuaian\?toko=9$/.test(aw.url()), 'Alamat lama Barang masuk dialihkan ke Penyesuaian stok (toko tetap)');
  await aw.goto(B + '/stok/opname');
  ok(/stok\/penyesuaian$/.test(aw.url()), 'Alamat lama Stok opname dialihkan ke Penyesuaian stok');
  await aw.goto(B + '/stok/penyesuaian?toko=' + STORE);
  const nSample = +sql("SELECT COUNT(*) FROM products WHERE jenis = 'Sample' AND status_aktif = 1");
  ok(await aw.locator('[data-batch-row]').count() === jual.length + nSample && (await aw.$$eval('[data-batch-tab]', ts => ts.map(t => t.dataset.batchTab))).join(',') === 'Jual,Sample'
    && await aw.locator('[data-batch-row][data-jenis="Sample"]:visible').count() === 0 && await aw.inputValue('[data-batch-form] [name=store_id]') === String(STORE),
    `Hitung ulang stok: ${jual.length} Produk Jual + ${nSample} Sample, tab Produk jual · Sample (awal: Produk jual)`);
  await aw.goto(B + '/stok/penyesuaian?toko=99999');
  ok(await aw.inputValue('[data-batch-form] [name=store_id]') !== '99999', 'Toko yang tidak ada tidak bisa dipilih (kembali ke toko yang valid)');

  // ---------------------------------------------------------------- simpan: validasi & atomik
  const why = 'Hitung ulang rak 18 Nov';
  let before = [stock(STORE, p1), stock(STORE, p2)], m0 = moves();
  let r = await api(aw, 'stok/simpan_massal', { store_id: STORE, catatan: why, [`jumlah[${p1}]`]: before[0] + 5, [`jumlah[${p2}]`]: '-1' });
  ok(!r.ok && r.errors && r.errors[`jumlah[${p2}]`] && stock(STORE, p1) === before[0] && moves() === m0, 'Stok minus ditolak di barisnya; baris lain yang valid juga tidak tersimpan (satu transaksi)');
  r = await api(aw, 'stok/simpan_massal', { store_id: STORE, catatan: why, [`jumlah[${p1}]`]: '', [`jumlah[${p2}]`]: '' });
  ok(!r.ok && /minimal satu produk/.test(r.message), 'Tanpa isian sama sekali ditolak');
  r = await api(aw, 'stok/simpan_massal', { store_id: STORE, [`jumlah[${p1}]`]: before[0] + 5 });
  const r2 = await api(aw, 'stok/simpan_massal', { store_id: STORE, catatan: 'ok', [`jumlah[${p1}]`]: before[0] + 5 });
  ok(!r.ok && r.errors && r.errors.catatan && !r2.ok && r2.errors && r2.errors.catatan && moves() === m0, 'Alasan penyesuaian wajib (minimal 5 karakter)');
  r = await api(aw, 'stok/simpan_massal', { store_id: STORE, catatan: why, [`jumlah[${tester}]`]: 3 });
  ok(!r.ok && /tidak ditemukan atau nonaktif/.test(r.message), 'Tester tidak punya stok — ditolak');
  r = await api(aw, 'stok/simpan_massal', { store_id: 99999, catatan: why, [`jumlah[${p1}]`]: 3 });
  ok(!r.ok && /Toko tidak ditemukan/.test(r.message), 'Toko yang tidak ada ditolak server');
  r = await api(aw, 'stok/simpan_massal', { store_id: STORE, catatan: why, request_id: 1, jenis: 'Penambahan Manual', [`jumlah[${p1}]`]: before[0] + 5, [`jumlah[${p2}]`]: before[1] - 2, [`jumlah[${p3}]`]: stock(STORE, p3) });
  ok(r.ok && stock(STORE, p1) === before[0] + 5 && stock(STORE, p2) === before[1] - 2 && moves() === m0 + 2 && /3 produk .* 2 produk disesuaikan/.test(r.message),
    'Penyesuaian 3 produk: hanya yang berubah dicatat (+5, −2) — ' + r.message);
  const logs = sql(`SELECT GROUP_CONCAT(CONCAT(sumber, '|', jenis_pergerakan, '|', jumlah, '|', catatan, '|', IFNULL(referensi_id, '-')) ORDER BY id SEPARATOR ' ; ') FROM stock_movements WHERE id > (SELECT MAX(id) - 2 FROM stock_movements)`);
  ok(logs === `Penyesuaian Admin|Masuk|5|Penyesuaian: stok sebenarnya ${before[0] + 5}, sistem ${before[0]}. ${why}|- ; Penyesuaian Admin|Keluar|2|Penyesuaian: stok sebenarnya ${before[1] - 2}, sistem ${before[1]}. ${why}|-`,
    'Riwayat: sumber "Penyesuaian Admin", stok sebelum & sesudah, alasan; jenis/request_id lama diabaikan');
  r = await api(aw, 'stok/simpan', { store_id: STORE, produk_id: p1, jumlah: 0, catatan: why });
  ok(r.ok && stock(STORE, p1) === 0 && /selisih -/.test(r.message), 'Endpoint satu produk (stok/simpan): stok sebenarnya 0 dengan alasan');
  r = await api(aw, 'stok/simpan', { store_id: STORE, produk_id: p1, jumlah: 3 });
  ok(!r.ok && r.errors && r.errors.catatan && stock(STORE, p1) === 0, 'Endpoint satu produk tanpa alasan ditolak');

  // ---------------------------------------------------------------- UI isian
  await aw.goto(B + '/stok/penyesuaian?toko=' + STORE);
  const s1 = stock(STORE, p1);
  await aw.fill(`[name="jumlah[${p1}]"]`, String(s1 + 4));
  await aw.fill(`[name="jumlah[${p2}]"]`, String(stock(STORE, p2)));
  ok(/Selisih \+4 — stok menjadi/.test(await aw.locator(`[data-batch-row]:has([name="jumlah[${p1}]"]) [data-diff]`).innerText())
    && /Sesuai/.test(await aw.locator(`[data-batch-row]:has([name="jumlah[${p2}]"]) [data-diff]`).innerText())
    && /2 produk diisi · 1 berubah/.test(await aw.textContent('[data-batch-summary]')), 'Selisih per baris & ringkasan terlihat sebelum disimpan');
  await aw.click('[data-batch-form] button[type=submit]');
  ok(/alasan/i.test(await aw.locator('[data-batch-form] [data-field-error]').first().textContent().catch(() => '')) && stock(STORE, p1) === s1, 'Tanpa alasan: form menandai kolom alasan, tidak terkirim');
  await aw.fill('[data-batch-search]', 'zzzz');
  ok(await aw.locator('[data-batch-row]:visible').count() === 0 && await aw.isVisible('[data-batch-empty]'), 'Pencarian produk menyaring daftar');
  await aw.fill('[data-batch-search]', '');
  await aw.fill('#massal-catatan', 'Stok awal setelah hitung fisik');
  const v1 = await axe(aw);
  ok(v1.length === 0, 'axe penyesuaian stok: ' + (v1.join(', ') || '0 pelanggaran'));
  await Promise.all([aw.waitForURL(/\/stok\?toko=/), aw.click('[data-batch-form] button[type=submit]')]);
  ok(stock(STORE, p1) === s1 + 4 && aw.url().includes('toko=' + STORE), 'Simpan dari form → kembali ke Stok Toko');
  await aw.click('[data-movements-panel] summary');
  ok(/Penyesuaian Admin/.test(await aw.textContent('[data-mv-list]')) && /Stok awal setelah hitung fisik/.test(await aw.textContent('[data-mv-list]')), 'Riwayat pergerakan: label "Penyesuaian Admin" + alasan');

  // ---------------------------------------------------------------- kondisi tester: penyesuaian Admin (alasan wajib)
  const T = tester;
  await aw.goto(B + '/stok?jenis=Tester&toko=' + STORE);
  await aw.click(`[data-row][data-produk="${T}"] [data-modal-open="#tester-modal"]`);
  ok(await aw.$eval('#tc-catatan', e => e.required) && /Alasan penyesuaian/.test(await aw.textContent('#tester-modal')), 'Modal kondisi tester (Admin): kolom "Alasan penyesuaian" wajib');
  r = await api(aw, 'stok/kondisi_tester', { store_id: STORE, produk_id: T, isi: 'Habis', wadah: 'Baik', kualitas: 'Baik', catatan: '' });
  ok(!r.ok && r.errors && r.errors.catatan, 'Admin mengubah kondisi tester tanpa alasan → ditolak');
  r = await api(aw, 'stok/kondisi_tester', { store_id: STORE, produk_id: T, isi: 'Habis', wadah: 'Baik', kualitas: 'Baik', catatan: 'Laporan TL: tester sudah habis' });
  ok(r.ok && sql(`SELECT CONCAT(sumber, '|', isi, '|', catatan, '|', dicatat_oleh) FROM tester_condition_logs WHERE store_id = ${STORE} AND produk_id = ${T} ORDER BY id DESC LIMIT 1`) === 'Penyesuaian Admin|Habis|Laporan TL: tester sudah habis|1',
    'Kondisi tester oleh Admin tercatat "Penyesuaian Admin" + alasan');
  const ayu = await login('ayu.ba@primaderma.id');
  const bstore = env.lastStore(10);
  r = await api(ayu, 'stok/kondisi_tester', { store_id: bstore, produk_id: T, isi: 'Setengah', wadah: 'Baik', kualitas: 'Baik', catatan: '' });
  ok(r.ok && sql(`SELECT sumber FROM tester_condition_logs WHERE store_id = ${bstore} AND produk_id = ${T} ORDER BY id DESC LIMIT 1`) === 'Cek', 'BA tetap mencatat kondisi tester tanpa alasan (sumber "Cek")');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

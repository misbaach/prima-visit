// Stok — barang masuk & stok opname banyak produk sekaligus (Stok::masuk / opname / simpan_massal).
// Kiriman dari surat permohonan dicatat lewat penerimaan di halaman surat (migrasi 046, uji penerimaan.js), bukan di Barang masuk.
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
  const st = [(await ba.goto(B + '/stok/masuk')).status(), (await tl.goto(B + '/stok/opname')).status()];
  ok(st[0] === 403 && st[1] === 403, 'BA & TL tidak bisa membuka Barang masuk / Stok opname (403) — ' + st.join('/'));
  const aw = await login('rina.admin@primaderma.id');   // Admin mengelola stok (Admin Wilayah ditiadakan, migrasi 045)
  await aw.goto(B + '/stok?toko=' + STORE);
  ok((await aw.locator('[data-batch-link="masuk"]').getAttribute('href')).endsWith('/stok/masuk?toko=' + STORE) && await aw.locator('[data-batch-link="opname"]').count() === 1,
    'Halaman Stok: tombol Barang masuk & Stok opname membuka halaman isian massal toko itu');
  await aw.goto(B + '/stok/masuk?toko=' + STORE);
  const nSample = +sql("SELECT COUNT(*) FROM products WHERE jenis = 'Sample' AND status_aktif = 1");
  ok(await aw.locator('[data-batch-row]').count() === jual.length + nSample && await aw.locator('[data-batch-head]').count() === 2 && await aw.inputValue('[data-batch-form] [name=store_id]') === String(STORE),
    `Barang masuk: ${jual.length} Produk Jual + ${nSample} Sample dalam satu daftar (berjudul per jenis)`);
  await aw.goto(B + '/stok/masuk?toko=99999');
  ok(await aw.inputValue('[data-batch-form] [name=store_id]') !== '99999', 'Toko yang tidak ada tidak bisa dipilih (kembali ke toko yang valid)');

  // ---------------------------------------------------------------- simpan massal: validasi & atomik
  let before = [stock(STORE, p1), stock(STORE, p2)], m0 = moves();
  let r = await api(aw, 'stok/simpan_massal', { store_id: STORE, jenis: 'Penambahan Manual', [`jumlah[${p1}]`]: 5, [`jumlah[${p2}]`]: '0' });
  ok(!r.ok && r.errors && r.errors[`jumlah[${p2}]`] && stock(STORE, p1) === before[0] && moves() === m0, 'Barang masuk 0 ditolak di barisnya; baris lain yang valid juga tidak tersimpan (satu transaksi)');
  r = await api(aw, 'stok/simpan_massal', { store_id: STORE, jenis: 'Penambahan Manual', [`jumlah[${p1}]`]: '', [`jumlah[${p2}]`]: '' });
  ok(!r.ok && /minimal satu produk/.test(r.message), 'Tanpa jumlah sama sekali ditolak');
  r = await api(aw, 'stok/simpan_massal', { store_id: STORE, jenis: 'Penambahan Manual', [`jumlah[${tester}]`]: 3 });
  ok(!r.ok && /tidak ditemukan atau nonaktif/.test(r.message), 'Produk selain Produk Jual (tester) ditolak');
  r = await api(aw, 'stok/simpan_massal', { store_id: 99999, jenis: 'Penambahan Manual', [`jumlah[${p1}]`]: 3 });
  ok(!r.ok && /Toko tidak ditemukan/.test(r.message), 'Toko yang tidak ada ditolak server');
  r = await api(aw, 'stok/simpan_massal', { store_id: STORE, jenis: 'Penambahan Manual', catatan: 'Surat jalan 77', [`jumlah[${p1}]`]: 5, [`jumlah[${p2}]`]: 3, [`jumlah[${p3}]`]: '' });
  ok(r.ok && stock(STORE, p1) === before[0] + 5 && stock(STORE, p2) === before[1] + 3 && moves() === m0 + 2 && /2 produk, 8 unit/.test(r.message)
    && sql(`SELECT COUNT(*) FROM stock_movements WHERE store_id = ${STORE} AND sumber = 'Penambahan Manual' AND catatan = 'Surat jalan 77'`) === '2',
    'Barang masuk 2 produk sekaligus: stok bertambah, 2 riwayat bercatatan sama — ' + r.message);

  // ---------------------------------------------------------------- stok opname massal
  before = [stock(STORE, p1), stock(STORE, p2)];
  r = await api(aw, 'stok/simpan_massal', { store_id: STORE, jenis: 'Stok Opname', [`jumlah[${p1}]`]: before[0] - 2, [`jumlah[${p2}]`]: before[1] });
  ok(r.ok && stock(STORE, p1) === before[0] - 2 && stock(STORE, p2) === before[1] && /2 produk .* 1 produk disesuaikan/.test(r.message)
    && sql(`SELECT sumber FROM stock_movements ORDER BY id DESC LIMIT 1`) === 'Penyesuaian', 'Stok opname 2 produk: hanya yang berselisih disesuaikan — ' + r.message);
  r = await api(aw, 'stok/simpan_massal', { store_id: STORE, jenis: 'Stok Opname', [`jumlah[${p1}]`]: -1 });
  ok(!r.ok && r.errors && r.errors[`jumlah[${p1}]`], 'Jumlah fisik minus ditolak');

  // ---------------------------------------------------------------- UI isian
  await aw.goto(B + '/stok/opname?toko=' + STORE);
  const s1 = stock(STORE, p1);
  await aw.fill(`[name="jumlah[${p1}]"]`, String(s1 + 4));
  await aw.fill(`[name="jumlah[${p2}]"]`, String(stock(STORE, p2)));
  ok(/Selisih \+4 — stok menjadi/.test(await aw.locator(`[data-batch-row]:has([name="jumlah[${p1}]"]) [data-diff]`).innerText())
    && /Sesuai/.test(await aw.locator(`[data-batch-row]:has([name="jumlah[${p2}]"]) [data-diff]`).innerText())
    && /2 produk dihitung · 1 ada selisih/.test(await aw.textContent('[data-batch-summary]')), 'Stok opname: selisih per baris & ringkasan terlihat sebelum disimpan');
  await aw.fill('[data-batch-search]', 'zzzz');
  ok(await aw.locator('[data-batch-row]:visible').count() === 0 && await aw.isVisible('[data-batch-empty]'), 'Pencarian produk menyaring daftar');
  await aw.fill('[data-batch-search]', '');
  const v1 = await axe(aw);
  ok(v1.length === 0, 'axe stok opname: ' + (v1.join(', ') || '0 pelanggaran'));
  await Promise.all([aw.waitForURL(/\/stok\?toko=/), aw.click('[data-batch-form] button[type=submit]')]);
  ok(stock(STORE, p1) === s1 + 4 && aw.url().includes('toko=' + STORE), 'Simpan stok opname dari form → kembali ke Stok Toko');

  // ---------------------------------------------------------------- barang masuk tanpa "terima dari surat" (migrasi 046)
  await aw.goto(B + '/stok/masuk?toko=' + STORE);
  ok(await aw.locator('[data-letter-select], [data-from-letter], [name=request_id]').count() === 0, 'Barang masuk: tanpa pilihan "Terima dari surat permohonan" (diganti penerimaan di halaman surat)');
  const v2 = await axe(aw);
  ok(v2.length === 0, 'axe barang masuk: ' + (v2.join(', ') || '0 pelanggaran'));
  const letter = sql(`SELECT id FROM stock_requests WHERE store_id = ${STORE} AND status = 'Disetujui' AND jalur = 'jual' AND diterima_pada IS NULL LIMIT 1`);
  r = await api(aw, 'stok/simpan_massal', { store_id: STORE, jenis: 'Penambahan Manual', request_id: letter, [`jumlah[${p1}]`]: 1 });
  ok(r.ok && sql(`SELECT IFNULL(diterima_pada, 'NULL') FROM stock_requests WHERE id = ${letter}`) === 'NULL'
    && sql(`SELECT IFNULL(referensi_id, 'NULL') FROM stock_movements ORDER BY id DESC LIMIT 1`) === 'NULL', 'request_id di Barang masuk diabaikan: surat tidak ditandai diterima');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

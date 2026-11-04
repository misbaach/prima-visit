// Stok — barang masuk & stok opname banyak produk sekaligus (Stok::masuk / opname / simpan_massal) dan
// "Terima dari surat permohonan" (migrasi 037: surat Produk Jual disetujui → barang diterima, sekali saja).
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
  const STORE = 9;   // Surabaya — wilayah Admin Wilayah Jawa Timur
  const [p1, p2, p3] = jual;

  // ---------------------------------------------------------------- akses
  const ba = await login('ayu.ba@primaderma.id');
  const tl = await login('bayu.tl@primaderma.id');
  const st = [(await ba.goto(B + '/stok/masuk')).status(), (await tl.goto(B + '/stok/opname')).status()];
  ok(st[0] === 403 && st[1] === 403, 'BA & TL tidak bisa membuka Barang masuk / Stok opname (403) — ' + st.join('/'));
  const aw = await login('fajar.aw@primaderma.id');
  await aw.goto(B + '/stok?toko=' + STORE);
  ok((await aw.locator('[data-batch-link="masuk"]').getAttribute('href')).endsWith('/stok/masuk?toko=' + STORE) && await aw.locator('[data-batch-link="opname"]').count() === 1,
    'Halaman Stok: tombol Barang masuk & Stok opname membuka halaman isian massal toko itu');
  await aw.goto(B + '/stok/masuk?toko=' + STORE);
  ok(await aw.locator('[data-batch-row]').count() === jual.length && await aw.inputValue('[data-batch-form] [name=store_id]') === String(STORE), `Barang masuk: semua ${jual.length} Produk Jual toko tampil dalam satu daftar`);
  await aw.goto(B + '/stok/masuk?toko=7');   // Bandung — di luar wilayah Jawa Timur
  ok(await aw.inputValue('[data-batch-form] [name=store_id]') !== '7', 'Toko di luar wilayah tidak bisa dipilih (kembali ke toko wilayahnya)');

  // ---------------------------------------------------------------- simpan massal: validasi & atomik
  let before = [stock(STORE, p1), stock(STORE, p2)], m0 = moves();
  let r = await api(aw, 'stok/simpan_massal', { store_id: STORE, jenis: 'Penambahan Manual', [`jumlah[${p1}]`]: 5, [`jumlah[${p2}]`]: '0' });
  ok(!r.ok && r.errors && r.errors[`jumlah[${p2}]`] && stock(STORE, p1) === before[0] && moves() === m0, 'Barang masuk 0 ditolak di barisnya; baris lain yang valid juga tidak tersimpan (satu transaksi)');
  r = await api(aw, 'stok/simpan_massal', { store_id: STORE, jenis: 'Penambahan Manual', [`jumlah[${p1}]`]: '', [`jumlah[${p2}]`]: '' });
  ok(!r.ok && /minimal satu produk/.test(r.message), 'Tanpa jumlah sama sekali ditolak');
  r = await api(aw, 'stok/simpan_massal', { store_id: STORE, jenis: 'Penambahan Manual', [`jumlah[${tester}]`]: 3 });
  ok(!r.ok && /tidak ditemukan atau nonaktif/.test(r.message), 'Produk selain Produk Jual (tester) ditolak');
  r = await api(aw, 'stok/simpan_massal', { store_id: 7, jenis: 'Penambahan Manual', [`jumlah[${p1}]`]: 3 });
  ok(!r.ok && /Toko tidak ditemukan/.test(r.message), 'Toko di luar wilayah ditolak server');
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

  // ---------------------------------------------------------------- terima dari surat permohonan
  const letter = sql(`SELECT id FROM stock_requests WHERE store_id = ${STORE} AND status = 'Disetujui' AND jalur = 'jual' AND diterima_pada IS NULL LIMIT 1`);
  const items = sql(`SELECT GROUP_CONCAT(CONCAT(i.produk_id, ':', i.jumlah)) FROM stock_request_items i JOIN products p ON p.id = i.produk_id WHERE i.request_id = ${letter} AND p.jenis = 'Jual'`).split(',').map(x => x.split(':'));
  sql(`DELETE FROM email_log WHERE request_id = ${letter}`);   // kartu "Barang sudah datang?" tidak bergantung pada riwayat email
  await aw.goto(B + '/permohonan/lihat/' + letter);
  ok(await aw.locator('[data-receive] a').count() === 1 && /Menunggu barang dicatat masuk/.test(await aw.textContent('[data-timeline]')), 'Surat Produk Jual selesai: tombol "Catat barang masuk" + linimasa menunggu barang');
  await Promise.all([aw.waitForURL(/stok\/masuk/), aw.click('[data-receive] a')]);
  ok(await aw.inputValue('[data-letter-select]') === letter && await aw.inputValue('[data-request-id]') === letter
    && (await Promise.all(items.map(([id, q]) => aw.inputValue(`[name="jumlah[${id}]"]`).then(v => v === q)))).every(Boolean), `Dari surat: ${items.length} jumlah produk terisi sesuai surat`);
  const v2 = await axe(aw);
  ok(v2.length === 0, 'axe barang masuk: ' + (v2.join(', ') || '0 pelanggaran'));
  const want = items.map(([id, q]) => [id, stock(STORE, id) + +q]);
  m0 = moves();
  await Promise.all([aw.waitForURL(/\/stok\?toko=/), aw.click('[data-batch-form] button[type=submit]')]);
  ok(want.every(([id, s]) => stock(STORE, id) === s) && moves() === m0 + items.length
    && sql(`SELECT COUNT(*) FROM stock_movements WHERE referensi_id = ${letter} AND sumber = 'Penambahan Manual'`) === String(items.length)
    && sql(`SELECT CONCAT(diterima_oleh IS NOT NULL, diterima_pada IS NOT NULL) FROM stock_requests WHERE id = ${letter}`) === '11', 'Simpan: stok bertambah sesuai surat, riwayat merujuk surat, surat ditandai diterima');
  r = await api(aw, 'stok/simpan_massal', { store_id: STORE, jenis: 'Penambahan Manual', request_id: letter, [`jumlah[${p1}]`]: 1 });
  ok(!r.ok && /sudah dicatat diterima/.test(r.message), 'Surat yang sama tidak bisa diterima dua kali');
  const otherStore = sql("SELECT id FROM stock_requests WHERE store_id <> 9 AND status = 'Disetujui' AND jalur = 'jual' AND store_id IN (SELECT id FROM stores WHERE kota_id IN (1,2,4)) LIMIT 1");
  r = await api(aw, 'stok/simpan_massal', { store_id: STORE, jenis: 'Penambahan Manual', request_id: otherStore, [`jumlah[${p1}]`]: 1 });
  ok(!r.ok && /tidak bisa diterima di toko ini/.test(r.message), 'Surat toko lain tidak bisa diterima di toko ini');
  await aw.goto(B + '/stok/masuk?toko=' + STORE);
  ok(await aw.locator(`[data-letter-select] option[value="${letter}"]`).count() === 0, 'Surat yang sudah diterima tidak muncul lagi di pilihan');
  await aw.goto(B + '/permohonan/lihat/' + letter);
  ok(await aw.locator('[data-receive]').count() === 0 && /Barang diterima di toko[\s\S]*Dicatat Fajar Nugroho/.test(await aw.textContent('[data-timeline]')), 'Linimasa surat: "Barang diterima di toko" oleh Admin Wilayah');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

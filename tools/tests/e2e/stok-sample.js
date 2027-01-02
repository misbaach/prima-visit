// Stok sample per toko (fitur 4): bertambah dari penerimaan surat (Sesuai / Kurang) & barang masuk Admin, berkurang saat dibagikan
// di LogBook — pembagian dibatasi stok toko (form & server); tab Sample di Stok Toko; stok sample di form surat permohonan.
const env = require('../lib/env');
const wz = require('../lib/logbook');
const B = env.BASE + '/index.php';
const sql = env.sql;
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
  const [S1, S2] = sql("SELECT GROUP_CONCAT(id ORDER BY id) FROM products WHERE jenis = 'Sample' AND status_aktif = 1").split(',');
  const stock = id => +sql(`SELECT IFNULL((SELECT stok FROM store_stocks WHERE store_id = ${STORE} AND produk_id = ${id}), 0)`);
  const setStock = (id, n) => sql(`INSERT INTO store_stocks (store_id, produk_id, stok) VALUES (${STORE}, ${id}, ${n}) ON DUPLICATE KEY UPDATE stok = ${n}`);
  const lb = (items, hp) => Object.assign({ store_id: STORE, no_hp: hp, nama_customer: 'Uji Sample', gender: 'Perempuan', provinsi_kode: '35', kabupaten_kode: '35.71', kecamatan_kode: '35.71.01',
    jam_kunjungan: '10:00', topik_edukasi: 'Uji stok sample' }, ...items.map((it, i) => ({ [`items[${i}][produk_id]`]: it[0], [`items[${i}][jenis_item]`]: 'Sample', [`items[${i}][jumlah]`]: it[1] })));
  const ayu = await login('ayu.ba@primaderma.id', { width: 390, height: 844 });

  // ---------------------------------------------------------------- LogBook: dibatasi stok (server)
  setStock(S1, 4);
  const n0 = sql('SELECT COUNT(*) FROM logbooks');
  let x = await api(ayu, 'logbook/simpan', lb([[S1, 6]], '0812-5550-0001'));
  ok(!x.ok && /tinggal 4/.test(x.message) && /sample yang dibagikan/.test(x.message) && x.stock && x.stock[0].sisa === 4 && sql('SELECT COUNT(*) FROM logbooks') === n0 && stock(S1) === 4,
    'Bagikan 6 sample saat stok 4: ditolak ("tinggal 4"), LogBook & stok tidak berubah');
  x = await api(ayu, 'logbook/simpan', lb([[S1, 4]], '0812-5550-0001'));
  ok(x.ok && stock(S1) === 0 && sql(`SELECT CONCAT(jenis_pergerakan, ':', jumlah) FROM stock_movements WHERE sumber = 'LogBook' AND referensi_id = ${x.id} AND produk_id = ${S1}`) === 'Keluar:4',
    'Bagikan 4 saat stok 4: tersimpan, stok sample jadi 0, riwayat keluar 4');
  x = await api(ayu, 'logbook/simpan', lb([[S1, 1]], '0812-5550-0002'));
  ok(!x.ok && /habis/.test(x.message) && /surat permohonan sample/.test(x.message), 'Stok 0: sample tidak bisa dibagikan ("habis — ajukan surat permohonan sample")');

  // ---------------------------------------------------------------- LogBook: form
  await ayu.goto(B + '/logbook/tambah');
  await wz.phone(ayu, '081255550303'); await wz.newCustomer(ayu); await wz.next(ayu); await wz.topic(ayu); await wz.next(ayu);
  const ids = await wz.options(ayu, 'Sample');
  await ayu.click('[data-add-item=Sample]');
  const opt2 = await ayu.textContent(`#lb-picker [data-pick="${S2}"]`);
  ok(!ids.includes(+S1) && ids.includes(+S2) && new RegExp('stok ' + stock(S2)).test(opt2) && /stok 0 di toko ini tidak bisa dipilih/.test(await ayu.textContent('[data-picker-note]')),
    'Form LogBook: sample stok 0 tidak ditampilkan di lembar (dengan penjelasan), sample lain menampilkan stoknya');
  for (let i = 0; i <= stock(S2); i++) await ayu.click(i ? `#lb-picker [data-pick="${S2}"] [data-pick-qty="1"]` : `#lb-picker [data-pick="${S2}"] [data-pick-add]`, { force: true }).catch(() => {});
  ok(await ayu.textContent(`#lb-picker [data-pick="${S2}"] [aria-live]`) === String(stock(S2)) && await ayu.isDisabled(`#lb-picker [data-pick="${S2}"] [data-pick-qty="1"]`),
    `Jumlah sample dibatasi stok toko (maks. ${stock(S2)}, tombol + nonaktif)`);
  await ayu.click('#lb-picker [data-picker-done]');
  const before = stock(S2);
  setStock(S2, before - 1);   // stok berkurang sejak halaman dibuka (mis. dibagikan BA lain) → server menolak, baris ditandai
  const rej = await wz.save(ayu);
  ok(!rej.ok && await wz.step(ayu) === 3 && new RegExp('tinggal ' + (before - 1)).test(await ayu.textContent('[data-group=Sample] [data-item-note]')),
    'Stok berubah saat disimpan: server menolak, kembali ke langkah Produk dengan peringatan merah "tinggal N"');
  setStock(S2, before);
  const saved = sql(`SELECT GROUP_CONCAT(CONCAT(ss.produk_id, ':', ss.stok)) FROM store_stocks ss JOIN products p ON p.id = ss.produk_id WHERE ss.store_id = ${STORE} AND p.jenis = 'Sample'`);
  sql(`UPDATE store_stocks ss JOIN products p ON p.id = ss.produk_id SET ss.stok = 0 WHERE ss.store_id = ${STORE} AND p.jenis = 'Sample'`);
  await ayu.goto(B + '/logbook/tambah');
  ok(await ayu.isDisabled('[data-add-item="Sample"]') && await ayu.evaluate(() => !document.querySelector('[data-sample-empty]').classList.contains('hidden')),
    'Semua sample habis: tombol "Tambah sample" (langkah Produk) nonaktif + penjelasan');
  saved.split(',').forEach(s => { const [p, q] = s.split(':'); setStock(p, q); });

  // ---------------------------------------------------------------- penerimaan surat sample → stok bertambah
  const bayu = await login('bayu.tl@primaderma.id');
  const sinta = await login('sinta.mr@primaderma.id');
  x = await api(ayu, 'permohonan/simpan', { store_id: STORE, keperluan: 'Stok sample habis untuk customer baru', 'items[0][produk_id]': S1, 'items[0][jumlah]': 10, 'items[1][produk_id]': S2, 'items[1][jumlah]': 5, lampiran_kondisi: '@foto' });
  const id = sql('SELECT MAX(id) FROM stock_requests');
  env.oldFlow(id);
  await api(bayu, 'permohonan/setujui/' + id, { lampiran_ok: 1 });
  await api(sinta, 'permohonan/setujui/' + id, { cara_kirim: 'Antar', pengantar: 'TL' });
  const [i1, i2] = [S1, S2].map(p => sql(`SELECT id FROM stock_request_items WHERE request_id = ${id} AND produk_id = ${p}`));
  const s2 = stock(S2);
  x = await api(ayu, 'permohonan/terima/' + id, { [`items[${i1}][kondisi]`]: 'Kurang', [`items[${i1}][jumlah]`]: 3, [`items[${i2}][kondisi]`]: 'Sesuai', foto_terima: '@foto' });
  ok(x.ok && stock(S1) === 3 && stock(S2) === s2 + 5 && /Stok bertambah 8 unit/.test(x.message), 'Surat sample diterima: Kurang 3 dari 10 → +3, Sesuai → +5 (stok sample toko)');
  ok(sql(`SELECT COUNT(*) FROM stock_movements WHERE referensi_id = ${id} AND sumber = 'Penambahan Manual'`) === '2', 'Barang masuk sample merujuk surat');

  // ---------------------------------------------------------------- Stok Toko: tab Sample, riwayat "Dibagikan"
  await ayu.goto(B + '/stok?jenis=Sample&toko=' + STORE);
  const rows = await ayu.$$eval('#stock-table [data-row]:not(.hidden)', rs => rs.map(r => r.dataset.fJenis));
  ok(rows.length > 0 && rows.every(j => j === 'Sample') && (await ayu.textContent(`#stock-table [data-row][data-produk="${S1}"]`)).includes('3'), 'BA: tab Sample menampilkan stok sample toko (S1 = 3)');
  await ayu.click('[data-movements-panel] summary');
  ok(/Dibagikan/.test(await ayu.textContent('[data-mv-list]')), 'Riwayat pergerakan: sample dari LogBook berlabel "Dibagikan"');

  // ---------------------------------------------------------------- form surat permohonan: stok sample tampil
  await ayu.goto(B + '/permohonan/buat');
  await ayu.selectOption('#rq-store', String(STORE));
  await ayu.click('[data-add="Sample"]');
  ok(new RegExp('stok saat ini 3').test(await ayu.$eval(`[data-group="Sample"] [data-product] option[value="${S1}"]`, o => o.textContent)), 'Form surat: pilihan sample menampilkan stok saat ini di toko');

  // ---------------------------------------------------------------- Admin: barang masuk & stok opname sample
  const rina = await login('rina.admin@primaderma.id');
  x = await api(rina, 'stok/simpan_massal', { store_id: STORE, catatan: 'Stok awal sample', [`jumlah[${S1}]`]: 23 });
  ok(x.ok && stock(S1) === 23, 'Admin: penyesuaian stok sample naik (3 → 23)');
  x = await api(rina, 'stok/simpan_massal', { store_id: STORE, catatan: 'Hitung ulang sample', [`jumlah[${S1}]`]: 21 });
  ok(x.ok && stock(S1) === 21, 'Admin: penyesuaian stok sample turun (23 → 21)');
  x = await api(ayu, 'stok/simpan_massal', { store_id: STORE, catatan: 'Coba ubah stok', [`jumlah[${S1}]`]: 5 });
  ok(!x.ok && stock(S1) === 21, 'BA tidak bisa mengubah stok sample');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

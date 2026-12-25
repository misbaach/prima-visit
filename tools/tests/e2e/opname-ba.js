// Stok opname Produk Jual oleh BA (sisa fitur 5, migrasi 049): izin stok.opname, toko aktif di kotanya, Produk Jual saja (tanpa sample),
// hasil hitung fisik → selisih tercatat "Stok opname" (sumber Penyesuaian); Admin tetap memakai Penyesuaian stok.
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
  const STORE = env.lastStore(10);
  const stock = id => +sql(`SELECT IFNULL((SELECT stok FROM store_stocks WHERE store_id = ${STORE} AND produk_id = ${id}), 0)`);
  const [p1, p2] = sql("SELECT GROUP_CONCAT(id ORDER BY id) FROM products WHERE jenis = 'Jual' AND status_aktif = 1").split(',');
  const S = sql("SELECT id FROM products WHERE jenis = 'Sample' AND status_aktif = 1 ORDER BY id LIMIT 1");
  const nJual = +sql("SELECT COUNT(*) FROM products WHERE jenis = 'Jual' AND status_aktif = 1");
  const ayu = await login('ayu.ba@primaderma.id', { width: 390, height: 844 });
  const bayu = await login('bayu.tl@primaderma.id');
  const rina = await login('rina.admin@primaderma.id');

  // ---------------------------------------------------------------- akses
  await ayu.goto(B + '/stok?toko=' + STORE);
  ok(await ayu.locator('[data-batch-link="opname"]').count() === 1 && await ayu.locator('[data-batch-link="penyesuaian"]').count() === 0, 'BA: tombol "Stok opname" di Stok Toko (tanpa Penyesuaian stok)');
  await bayu.goto(B + '/stok');
  ok(await bayu.locator('[data-batch-link]').count() === 0 && (await bayu.goto(B + '/stok/opname')).status() === 403, 'TL: tanpa tombol opname; halaman opname 403');
  await rina.goto(B + '/stok?toko=' + STORE);
  ok(await rina.locator('[data-batch-link="opname"]').count() === 0 && await rina.locator('[data-batch-link="penyesuaian"]').count() === 1, 'Admin: tetap Penyesuaian stok (tanpa tombol opname BA)');
  await rina.goto(B + '/stok/opname');
  ok(/stok\/penyesuaian$/.test(rina.url()), 'Admin membuka stok/opname → dialihkan ke Penyesuaian stok');

  // ---------------------------------------------------------------- halaman BA
  await ayu.goto(B + '/stok/opname');
  ok(await ayu.inputValue('[data-batch-form] [name=store_id]') === String(STORE) && await ayu.locator('[data-batch-row]').count() === nJual
    && await ayu.locator(`[name="jumlah[${S}]"]`).count() === 0 && await ayu.locator('[data-batch-tab]').count() === 0, `BA: toko aktifnya, ${nJual} Produk Jual saja (tanpa sample)`);
  const kota = sql('SELECT kota_id FROM users WHERE id = 10');
  ok((await ayu.$$eval('#massal-toko option', os => os.map(o => o.value))).length === +sql(`SELECT COUNT(*) FROM stores WHERE status_aktif = 1 AND kota_id = ${kota}`), 'Pilihan toko = toko aktif di kota BA');
  await ayu.evaluate(AXE);
  const v = await ayu.evaluate(async () => (await axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
  ok(v.length === 0 && await ayu.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'axe stok opname (HP) + tanpa geser horizontal: ' + (v.join(', ') || '0 pelanggaran'));

  // ---------------------------------------------------------------- server
  const m0 = +sql('SELECT COUNT(*) FROM stock_movements');
  let x = await api(ayu, 'stok/simpan_opname', { store_id: STORE, [`jumlah[${S}]`]: 5 });
  ok(!x.ok && /tidak ditemukan atau nonaktif/.test(x.message), 'Sample tidak bisa di-opname BA');
  const other = sql(`SELECT id FROM stores WHERE status_aktif = 1 AND kota_id <> ${kota} LIMIT 1`);
  x = await api(ayu, 'stok/simpan_opname', { store_id: other, [`jumlah[${p1}]`]: 5 });
  ok(!x.ok && /kotamu/.test(x.message), 'Toko di luar kota BA ditolak');
  x = await api(ayu, 'stok/simpan_opname', { store_id: STORE, [`jumlah[${p1}]`]: -1 });
  ok(!x.ok && x.errors && x.errors[`jumlah[${p1}]`] && +sql('SELECT COUNT(*) FROM stock_movements') === m0, 'Jumlah fisik minus ditolak, tidak ada yang tersimpan');
  x = await api(ayu, 'stok/simpan_massal', { store_id: STORE, catatan: 'Coba penyesuaian', [`jumlah[${p1}]`]: 5 });
  ok(!x.ok, 'BA tidak bisa memakai Penyesuaian stok Admin');
  const [a, b] = [stock(p1), stock(p2)];
  x = await api(ayu, 'stok/simpan_opname', { store_id: STORE, catatan: 'Hitung akhir bulan', [`jumlah[${p1}]`]: Math.max(0, a - 2), [`jumlah[${p2}]`]: b,
    [`alasan[${p1}]`]: 'hilang' });   // selisih kurang wajib alasan (migrasi 067, uji lengkap: selisih-opname.js)
  ok(x.ok && stock(p1) === Math.max(0, a - 2) && stock(p2) === b && /2 produk .* 1 produk ada selisih/.test(x.message), 'Opname 2 produk: hanya yang berselisih disesuaikan — ' + x.message);
  ok(sql('SELECT CONCAT(sumber, "|", dicatat_oleh, "|", catatan) FROM stock_movements ORDER BY id DESC LIMIT 1') === `Penyesuaian|10|Stok opname: fisik ${Math.max(0, a - 2)}, sistem ${a}. Alasan: Hilang. Hitung akhir bulan`,
    'Riwayat: sumber Penyesuaian ("Stok opname"), dicatat BA, fisik & sistem + alasan + catatan');

  // ---------------------------------------------------------------- UI (catatan opsional)
  await ayu.goto(B + '/stok/opname');
  await ayu.fill(`[name="jumlah[${p2}]"]`, String(b + 3));
  ok(/Selisih \+3/.test(await ayu.locator(`[data-batch-row]:has([name="jumlah[${p2}]"]) [data-diff]`).innerText()), 'Selisih per baris terlihat sebelum disimpan');
  await ayu.click('[data-batch-review]');   // HP: "Periksa & simpan" → lembar "Yang akan berubah" (revisi UI 25 Des 2026)
  ok(/→/.test(await ayu.textContent('[data-review-list]')) && await ayu.isVisible('#batch-review'), 'HP: Periksa & simpan membuka ringkasan "Yang akan berubah"');
  await Promise.all([ayu.waitForURL(/\/stok\?toko=/), ayu.click('[data-batch-form] button[type=submit]')]);
  ok(stock(p2) === b + 3, 'Simpan tanpa catatan (opsional) → kembali ke Stok Toko, stok = hasil hitung');
  await ayu.click('[data-movements-panel] summary');
  ok(/Stok opname/.test(await ayu.textContent('[data-mv-list]')), 'Riwayat pergerakan: label "Stok opname"');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

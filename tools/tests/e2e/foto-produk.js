// Foto produk (migrasi 056): Admin (izin produk.foto) mengunggah / mengganti / menghapus foto di Data Master → Produk;
// thumbnail tampil di Data Master Produk, Stok Toko (daftar & penyesuaian) dan form Input LogBook. Foto disajikan foto-produk/lihat/<id>.
const env = require('../lib/env');
const wz = require('../lib/logbook');
const fs = require('fs');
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
  const api = env.api;
  const rina = await login('rina.admin@primaderma.id');
  const bayu = await login('bayu.tl@primaderma.id');
  const ayu = await login('ayu.ba@primaderma.id', { width: 390, height: 844 });
  const STORE = sql("SELECT store_id FROM daily_stores WHERE user_id = (SELECT id FROM users WHERE email = 'ayu.ba@primaderma.id') AND tanggal = CURDATE()");
  const P = sql(`SELECT ss.produk_id FROM store_stocks ss JOIN products p ON p.id = ss.produk_id WHERE ss.store_id = ${STORE} AND p.jenis = 'Jual' AND p.status_aktif = 1 AND ss.stok > 0 ORDER BY ss.produk_id LIMIT 1`);
  const Q = sql(`SELECT ss.produk_id FROM store_stocks ss JOIN products p ON p.id = ss.produk_id WHERE ss.store_id = ${STORE} AND p.jenis = 'Jual' AND p.status_aktif = 1 AND ss.stok > 0 AND p.id <> ${P} ORDER BY ss.produk_id LIMIT 1`);
  const foto = id => sql(`SELECT IFNULL(foto, '-') FROM products WHERE id = ${id}`);
  const row = (p, id) => p.locator(`#crud-table tr[data-row]:has([data-product-photo*='"id":${id},'])`);

  // ---------------------------------------------------------------- siapa boleh
  await rina.goto(B + '/master/produk');
  ok(await rina.locator('#crud-table [data-product-photo]').count() > 0 && await rina.locator('#crud-table [data-product-thumb="kosong"]').count() > 0, 'Admin: Data Master Produk punya tombol foto per produk; produk tanpa foto tampil kotak ikon');
  ok((await bayu.goto(B + '/master/produk')).status() === 403, 'Team Leader bawaan: Data Master Produk disembunyikan & ditolak (migrasi 108)');
  env.grant('bayu.tl@primaderma.id', ['master.produk']);   // kelola produk dibuka per akun: tetap tanpa izin foto
  await bayu.goto(B + '/master/produk');
  ok(await bayu.locator('#crud-table tr[data-row]').count() > 0 && await bayu.locator('[data-product-photo], #photo-modal').count() === 0, 'Team Leader (kelola produk) tidak punya tombol foto');
  let x = await api(bayu, 'foto-produk/simpan/' + P, { foto: '@foto' });
  ok(!x.ok && foto(P) === '-', 'Team Leader tidak bisa mengunggah foto lewat endpoint (izin produk.foto)');
  env.ungrant('bayu.tl@primaderma.id', ['master.produk']);
  x = await api(ayu, 'foto-produk/simpan/' + P, { foto: '@foto' });
  ok(!x.ok && foto(P) === '-', 'BA tidak bisa mengunggah foto');

  // ---------------------------------------------------------------- validasi server
  x = await api(rina, 'foto-produk/simpan/' + P, {});
  ok(!x.ok && x.errors && x.errors.foto && foto(P) === '-', 'Tanpa file → "Pilih foto produk"');
  x = await rina.evaluate(async id => {   // file berisi kode PHP bernama .jpg
    const f = document.createElement('form'), i = document.createElement('input'), dt = new DataTransfer();
    i.type = 'file'; i.name = 'foto'; dt.items.add(new File(['<?php echo 1;'], 'x.jpg', { type: 'image/jpeg' })); i.files = dt.files; f.appendChild(i);
    return window.api('foto-produk/simpan/' + id, f); }, P);
  ok(!x.ok && /harus berupa foto/.test(x.message) && foto(P) === '-', 'File bukan foto (walau .jpg) ditolak');
  const files = () => fs.existsSync(env.TTD + 'produk') ? fs.readdirSync(env.TTD + 'produk').filter(f => f.endsWith('.webp')).length : 0;
  const before = files();
  x = await api(rina, 'foto-produk/simpan/999999', { foto: '@foto' });
  ok(!x.ok && /tidak ditemukan/.test(x.message) && files() === before, 'Produk tidak ada → ditolak, tidak ada foto yatim di disk');

  // ---------------------------------------------------------------- unggah lewat modal (Admin)
  await rina.goto(B + '/master/produk');
  await row(rina, P).locator('[data-product-photo]').click();
  await rina.waitForSelector('#photo-modal.flex');
  ok(await rina.isHidden('[data-photo-delete]') && /Belum ada foto/.test(await rina.textContent('[data-photo-state]')), 'Modal foto: produk tanpa foto → "Belum ada foto", tanpa tombol Hapus');
  await rina.setInputFiles('#photo-modal [data-photo-input]', D + 'ttd_uji.jpg');
  await rina.waitForFunction(() => /siap dikirim/.test(document.querySelector('#photo-modal [data-photo-status]').textContent));
  await rina.evaluate(AXE);
  const v = await rina.evaluate(async () => (await axe.run('#photo-modal', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
  ok(v.length === 0, 'axe modal foto produk: ' + (v.join(', ') || '0 pelanggaran'));
  await Promise.all([rina.waitForNavigation(), rina.click('#photo-modal [data-modal-submit]')]);
  const f1 = foto(P);
  ok(/^produk\/[0-9a-f-]{36}\.webp$/.test(f1) && fs.existsSync(env.TTD + f1), 'Foto tersimpan sebagai WebP di folder produk (' + f1 + ')');
  const src1 = await row(rina, P).locator('img[data-product-thumb="foto"]').getAttribute('src');
  ok(src1 && /\/foto-produk\/lihat\/\d+\?v=[0-9a-f]{10}$/.test(src1), 'Data Master: thumbnail foto tampil di baris produk');
  const r1 = await rina.request.get(src1);
  ok(r1.status() === 200 && r1.headers()['content-type'] === 'image/webp' && /immutable/.test(r1.headers()['cache-control']), 'foto-produk/lihat: WebP, di-cache browser');
  const dim = await rina.evaluate(async u => { const i = new Image(); i.src = u; await i.decode(); return Math.max(i.naturalWidth, i.naturalHeight); }, src1);
  ok(dim <= 800, 'Foto diperkecil browser ke ≤ 800 px (' + dim + ' px)');

  // ---------------------------------------------------------------- ganti foto: berkas lama dihapus, URL berganti
  await row(rina, P).locator('[data-product-photo]').click();
  await rina.waitForSelector('#photo-modal.flex');
  ok(await rina.isVisible('[data-photo-current]') && await rina.isVisible('[data-photo-delete]'), 'Modal foto: foto sekarang + tombol Hapus foto tampil');
  await rina.setInputFiles('#photo-modal [data-photo-input]', D + 'ttd_uji.jpg');
  await rina.waitForFunction(() => /siap dikirim/.test(document.querySelector('#photo-modal [data-photo-status]').textContent));
  await Promise.all([rina.waitForNavigation(), rina.click('#photo-modal [data-modal-submit]')]);
  const f2 = foto(P);
  const src2 = await row(rina, P).locator('img[data-product-thumb="foto"]').getAttribute('src');
  ok(f2 !== f1 && fs.existsSync(env.TTD + f2) && !fs.existsSync(env.TTD + f1) && src2 !== src1, 'Ganti foto: berkas lama dihapus, URL thumbnail berganti (cache tidak basi)');

  // ---------------------------------------------------------------- tampil di Stok Toko & penyesuaian & LogBook
  await ayu.goto(B + '/stok?toko=' + STORE);
  ok(await ayu.locator(`li[data-produk="${P}"] img[data-product-thumb="foto"]`).count() === 1 && await ayu.locator(`li[data-produk="${Q}"] [data-product-thumb="kosong"]`).count() === 1, 'Stok Toko (BA, HP): thumbnail foto; produk tanpa foto → kotak ikon');
  ok((await ayu.request.get(src2)).status() === 200, 'BA bisa melihat foto produk');
  await rina.goto(B + '/stok/penyesuaian?toko=' + STORE);
  ok(await rina.locator(`#jml-${P}`).count() === 1 && await rina.locator(`[data-batch-row]:has(#jml-${P}) img[data-product-thumb="foto"]`).count() === 1, 'Penyesuaian stok: thumbnail foto di baris produk');
  await ayu.goto(B + '/logbook/tambah');
  await wz.phone(ayu, '081255550202'); await wz.newCustomer(ayu); await wz.next(ayu); await wz.topic(ayu); await wz.next(ayu);
  await wz.add(ayu, 'Purchase', Q);
  await wz.add(ayu, 'Purchase', P);
  const rowOf = id => ayu.locator(`[data-group="Purchase"] [data-item-row][data-pid="${id}"]`);
  ok(await rowOf(Q).locator('[data-item-thumb] [data-product-thumb="kosong"]').count() === 1, 'LogBook: produk tanpa foto → kotak ikon di barisnya');
  ok((await rowOf(P).locator('[data-item-thumb] img').getAttribute('src')) === src2, 'LogBook: produk berfoto → foto produk itu di barisnya');
  ok(await rowOf(P).locator('[data-item-thumb] img').isHidden(), 'LogBook (HP): foto kecil disembunyikan agar nama produk & jumlah muat');
  const box = await rowOf(P).boundingBox();
  ok(box && box.x >= 0 && box.x + box.width <= 390, 'LogBook (HP 390 px): baris produk muat di layar');
  await ayu.setViewportSize({ width: 820, height: 1180 });
  ok(await rowOf(P).locator('[data-item-thumb] img').isVisible(), 'LogBook (tablet): foto produk tampil di samping nama');
  await ayu.setViewportSize({ width: 390, height: 844 });

  // ---------------------------------------------------------------- hapus foto
  await rina.goto(B + '/master/produk');
  await row(rina, P).locator('[data-product-photo]').click();
  await rina.waitForSelector('#photo-modal.flex');
  await rina.click('[data-photo-delete]');
  await Promise.all([rina.waitForNavigation(), rina.click('[data-confirm-accept]')]);
  ok(foto(P) === '-' && !fs.existsSync(env.TTD + f2) && await row(rina, P).locator('[data-product-thumb="kosong"]').count() === 1, 'Hapus foto: kolom kosong, berkas dihapus, thumbnail kembali kotak ikon');
  ok((await rina.request.get(src2)).status() === 404, 'Foto yang dihapus → 404');

  // ---------------------------------------------------------------- produk dihapus → fotonya ikut dihapus
  x = await api(rina, 'master/simpan/produk', { kode_barang: 'UJI-FOTO-1', nama_produk: 'Produk uji foto', jenis: 'Tester', satuan: 'pcs', batas_stok_minimum: 1, status_aktif: 1 });
  const nid = sql("SELECT id FROM products WHERE kode_barang = 'UJI-FOTO-1'");
  await api(rina, 'foto-produk/simpan/' + nid, { foto: '@foto' });
  const nf = foto(nid);
  x = await api(rina, 'master/hapus/produk/' + nid);
  ok(x.ok && nf !== '-' && !fs.existsSync(env.TTD + nf), 'Produk (belum dipakai) dihapus → fotonya ikut terhapus dari disk');

  // ---------------------------------------------------------------- HNA wajib hanya untuk produk Jual (Product_entity::rules)
  const hna = { kode_barang: 'UJI-HNA-1', nama_produk: 'Produk uji HNA', jenis: 'Jual', satuan: 'pcs', batas_stok_minimum: 1, status_aktif: 1 };
  x = await api(rina, 'master/simpan/produk', hna);
  ok(!x.ok && x.errors && x.errors.harga === 'HNA (harga jual) wajib diisi untuk produk Jual.', 'Produk Jual tanpa HNA ditolak di isian HNA');
  x = await api(rina, 'master/simpan/produk', Object.assign({}, hna, { jenis: 'Sample' }));
  const hid = sql("SELECT id FROM products WHERE kode_barang = 'UJI-HNA-1'");
  ok(x.ok && hid !== '', 'Produk Sample tanpa HNA tetap boleh disimpan');
  if (hid) await api(rina, 'master/hapus/produk/' + hid);

  // ---------------------------------------------------------------- tanpa login
  const anon = await (await browser.newContext()).newPage();
  const ra = await anon.request.get(B + '/foto-produk/lihat/' + P, { maxRedirects: 0 });
  ok(ra.status() !== 200, 'Tanpa login foto produk tidak bisa dibuka (' + ra.status() + ')');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

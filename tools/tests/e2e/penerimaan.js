// Penerimaan kiriman + review per produk (fitur 2, migrasi 046): BA pemohon mencatat tiap produk Sesuai / Kurang / Rusak;
// Produk Jual yang diterima menambah stok (Barang masuk merujuk surat), tester diterima tercatat baru; foto wajib bila ada kurang / rusak.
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
  const api = env.api;
  const STORE = env.lastStore(10);
  const stock = id => +sql(`SELECT IFNULL((SELECT stok FROM store_stocks WHERE store_id = ${STORE} AND produk_id = ${id}), 0)`);
  const [j1, j2, j3] = sql("SELECT GROUP_CONCAT(id ORDER BY id) FROM products WHERE jenis = 'Jual' AND status_aktif = 1").split(',');
  const T = sql("SELECT id FROM products WHERE jenis = 'Tester' AND status_aktif = 1 ORDER BY id DESC LIMIT 1");
  const ayu = await login('ayu.ba@primaderma.id', { width: 390, height: 844 });
  const bayu = await login('bayu.tl@primaderma.id');
  const sinta = await login('sinta.mr@primaderma.id');

  // ---------------------------------------------------------------- data uji: surat Produk Jual (3 produk jual + 1 tester) disetujui
  let x = await api(ayu, 'permohonan/simpan', { store_id: STORE, keperluan: 'Restock produk jual & tester rusak (uji penerimaan)', lampiran_surat: '@foto',
    'items[0][produk_id]': j1, 'items[0][jumlah]': 6, 'items[1][produk_id]': j2, 'items[1][jumlah]': 5, 'items[2][produk_id]': j3, 'items[2][jumlah]': 4 });
  const id = sql('SELECT MAX(id) FROM stock_requests');
  // surat lama campuran (sejak migrasi 126 Sample & Tester baru lewat stok TL, Produk Jual di surat tersendiri)
  sql(`INSERT INTO stock_request_items (request_id, produk_id, jumlah, alasan, foto) SELECT id, ${T}, 1, 'Habis', lampiran_surat FROM stock_requests WHERE id = ${id}`);
  await api(bayu, 'permohonan/setujui/' + id, { lampiran_ok: 1 });
  await api(sinta, 'permohonan/setujui/' + id);
  ok(x.ok && sql(`SELECT CONCAT(status, '|', IFNULL(diterima_pada, '-')) FROM stock_requests WHERE id = ${id}`) === 'Disetujui|-', 'Data uji: surat Produk Jual disetujui, belum diterima');
  const item = pid => sql(`SELECT id FROM stock_request_items WHERE request_id = ${id} AND produk_id = ${pid}`);
  const [i1, i2, i3, iT] = [item(j1), item(j2), item(j3), item(T)];

  // ---------------------------------------------------------------- BA diingatkan
  await ayu.goto(B + '/permohonan');
  ok(await ayu.locator(`tr[data-terima] a[href$="lihat/${id}"]:has-text("Catat penerimaan")`).count() === 1, 'Daftar surat BA: baris ditandai + tombol "Catat penerimaan"');
  ok(/catat penerimaan/.test((await ayu.locator('#notif-menu').textContent()).replace(/\s+/g, ' ')), 'Notifikasi BA: surat disetujui menunggu dicatat penerimaannya');

  // ---------------------------------------------------------------- siapa yang boleh
  const siti = await login('siti.ba@primaderma.id');
  const all = { [`items[${i1}][kondisi]`]: 'Sesuai', [`items[${i2}][kondisi]`]: 'Sesuai', [`items[${i3}][kondisi]`]: 'Sesuai', [`items[${iT}][kondisi]`]: 'Sesuai' };
  const denied = [await api(sinta, 'permohonan/terima/' + id, all), await api(bayu, 'permohonan/terima/' + id, all), await api(siti, 'permohonan/terima/' + id, all)];
  ok(denied.every(r => !r.ok) && sql(`SELECT IFNULL(diterima_pada, '-') FROM stock_requests WHERE id = ${id}`) === '-', 'MR, TL (surat Produk Jual), dan BA lain tidak bisa mencatat penerimaan');

  // ---------------------------------------------------------------- validasi server (tidak ada yang tersimpan)
  const s0 = [stock(j1), stock(j2), stock(j3)], m0 = +sql('SELECT COUNT(*) FROM stock_movements');
  x = await api(ayu, 'permohonan/terima/' + id, { [`items[${i1}][kondisi]`]: 'Sesuai' });
  ok(!x.ok && x.errors[`items[${i2}][kondisi]`] && x.errors[`items[${iT}][kondisi]`] && !x.errors[`items[${i1}][kondisi]`], 'Produk tanpa kondisi ditolak — semua ditandai sekaligus');
  x = await api(ayu, 'permohonan/terima/' + id, { ...all, [`items[${i2}][kondisi]`]: 'Kurang', [`items[${i2}][jumlah]`]: 5, [`items[${i3}][kondisi]`]: 'Rusak', [`items[${i3}][alasan]`]: '' });
  ok(!x.ok && x.errors[`items[${i2}][jumlah]`] && x.errors[`items[${i3}][alasan]`], 'Kurang dengan jumlah = jumlah surat & Rusak tanpa alasan ditolak');
  x = await api(ayu, 'permohonan/terima/' + id, { ...all, [`items[${i2}][kondisi]`]: 'Kurang', [`items[${i2}][jumlah]`]: 2 });
  ok(!x.ok && x.errors.foto_terima, 'Ada produk kurang tanpa foto kiriman → ditolak (foto wajib)');
  ok(sql(`SELECT IFNULL(diterima_pada, '-') FROM stock_requests WHERE id = ${id}`) === '-' && +sql('SELECT COUNT(*) FROM stock_movements') === m0 && stock(j1) === s0[0], 'Penolakan: stok, riwayat, & surat tidak berubah');

  // ---------------------------------------------------------------- UI di HP
  await ayu.goto(B + '/permohonan/lihat/' + id);
  ok(await ayu.isVisible('[data-receive]') && /Menunggu Ayu Pratiwi mencatat penerimaan/.test(await ayu.textContent('[data-timeline]')), 'Halaman surat: kartu "Kiriman sudah sampai?" + linimasa menunggu BA');
  await ayu.click('[data-receive] [data-modal-open]');
  await ayu.waitForSelector('#receive-modal.flex');
  ok(await ayu.locator('#receive-modal [data-receive-item]').count() === 4, 'Modal penerimaan: satu baris per produk (4)');
  await ayu.click('#receive-modal button[type=submit]');
  ok(await ayu.locator('#receive-modal [data-field-error]').count() === 4, 'Kirim tanpa memilih: 4 produk ditandai di form (tanpa ke server)');
  await ayu.click('[data-receive-all]');
  ok(/4 sesuai/.test(await ayu.textContent('[data-receive-summary]')), '"Semua sesuai" memilih semua produk');
  const pick = (iid, k) => ayu.click(`#receive-modal input[name="items[${iid}][kondisi]"][value="${k}"] + span`);
  await pick(i2, 'Kurang');
  ok(await ayu.isVisible(`[name="items[${i2}][jumlah]"]`) && /wajib/.test(await ayu.textContent('#rc-foto-label')), 'Pilih Kurang → isian jumlah diterima muncul, foto menjadi wajib');
  await ayu.fill(`[name="items[${i2}][jumlah]"]`, '2');
  await ayu.fill(`[name="items[${i2}][alasan]"]`, '3 pcs tidak ada di kardus');
  await pick(i3, 'Rusak');
  await ayu.fill(`[name="items[${i3}][alasan]"]`, 'Botol pecah, isi tumpah');
  await ayu.fill('#rc-catatan', 'Diterima dari kurir, kardus basah di satu sisi');
  await ayu.setInputFiles('#receive-modal input[name=foto_terima]', D + 'ttd_uji.jpg');
  await ayu.waitForFunction(() => !document.querySelector('[data-receive-photo][data-photo-busy]') && document.querySelector('[data-receive-photo] [data-photo-preview].flex'));
  await ayu.evaluate(AXE);
  const v = await ayu.evaluate(async () => (await axe.run('#receive-modal', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
  ok(v.length === 0 && await ayu.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'axe modal penerimaan (HP) + tanpa geser horizontal: ' + (v.join(', ') || '0 pelanggaran'));
  await Promise.all([ayu.waitForResponse(r => /permohonan\/terima/.test(r.url())), ayu.click('#receive-modal button[type=submit]')]);
  await ayu.waitForSelector('[data-receipt]', { timeout: 10000 }).catch(() => {});

  // ---------------------------------------------------------------- hasil
  const rows = sql(`SELECT GROUP_CONCAT(CONCAT(produk_id, ':', kondisi_terima, ':', jumlah_diterima) ORDER BY produk_id) FROM stock_request_items WHERE request_id = ${id}`);
  ok(rows === [`${j1}:Sesuai:6`, `${j2}:Kurang:2`, `${j3}:Rusak:0`, `${T}:Sesuai:1`].sort((a, b) => +a.split(':')[0] - +b.split(':')[0]).join(','), 'Review tersimpan per produk: ' + rows);
  ok(stock(j1) === s0[0] + 6 && stock(j2) === s0[1] + 2 && stock(j3) === s0[2], 'Stok: Sesuai +6 (jumlah surat), Kurang +2 (yang diterima), Rusak tidak bertambah');
  ok(sql(`SELECT COUNT(*) FROM stock_movements WHERE referensi_id = ${id} AND sumber = 'Penambahan Manual'`) === '2', 'Barang masuk merujuk surat: 2 pergerakan (Rusak tidak tercatat)');
  ok(sql(`SELECT isi FROM tester_conditions WHERE store_id = ${STORE} AND produk_id = ${T}`) === 'Masih banyak', 'Tester yang diterima tercatat tester baru ("Masih banyak")');
  const head = sql(`SELECT CONCAT(diterima_oleh, '|', catatan_terima, '|', foto_terima) FROM stock_requests WHERE id = ${id}`).split('|');
  ok(head[0] === '10' && head[1] === 'Diterima dari kurir, kardus basah di satu sisi' && /^permohonan\/[0-9a-f-]{36}\.webp$/.test(head[2]), 'Surat: dicatat oleh BA, catatan & foto kiriman tersimpan');
  ok(await ayu.locator('[data-receipt] [data-receipt-item]').count() === 4 && await ayu.locator('[data-receipt-item="Rusak"]').count() === 1 && (await ayu.textContent('[data-receipt]')).includes('Botol pecah'),
    'Kartu "Hasil penerimaan": 4 produk dengan kondisi & alasan');
  ok(/2 sesuai, 1 kurang, 1 rusak/.test(await ayu.textContent('[data-timeline]')) && await ayu.locator('[data-receive]').count() === 0, 'Linimasa: ringkasan "2 sesuai, 1 kurang, 1 rusak"; kartu catat hilang');
  const foto = await ayu.request.get(B + '/permohonan/lampiran/' + id + '/terima');
  ok(foto.status() === 200 && foto.headers()['content-type'] === 'image/webp' && await ayu.locator('[data-lampiran-item="terima"]').count() === 1, 'Foto kiriman bisa dibuka & ada di kartu Lampiran');
  x = await api(ayu, 'permohonan/terima/' + id, all);
  ok(!x.ok, 'Penerimaan tidak bisa dicatat dua kali');
  await ayu.goto(B + '/permohonan');
  ok(await ayu.locator(`tr[data-terima] a[href$="lihat/${id}"]`).count() === 0, 'Setelah dicatat, surat tidak lagi ditandai di daftar BA');

  // ---------------------------------------------------------------- surat Tester & Sample: Team Leader boleh mencatat (sering mengantar sendiri)
  x = await api(ayu, 'permohonan/simpan', { store_id: STORE, keperluan: 'Sample untuk event akhir pekan', 'items[0][produk_id]': 36, 'items[0][jumlah]': 10, lampiran_kondisi: '@foto' });
  const std = sql('SELECT MAX(id) FROM stock_requests');
  env.oldFlow(std);
  await api(bayu, 'permohonan/setujui/' + std, { lampiran_ok: 1 });
  await api(sinta, 'permohonan/setujui/' + std, { cara_kirim: 'Antar', pengantar: 'TL' });
  x = await api(bayu, 'permohonan/terima/' + std, { [`items[${sql(`SELECT id FROM stock_request_items WHERE request_id = ${std}`)}][kondisi]`]: 'Sesuai' });
  ok(x.ok && sql(`SELECT diterima_oleh FROM stock_requests WHERE id = ${std}`) === '2', 'Surat Tester & Sample: Team Leader bisa mencatat penerimaan');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

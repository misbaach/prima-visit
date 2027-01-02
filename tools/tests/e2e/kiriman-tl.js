// Kiriman PE → TL (migrasi 125, keputusan 2 Jan 2027): PE mencatat kiriman (On Delivery), TL mengonfirmasi per produk (Sesuai / Kurang /
// Rusak — foto wajib bila ada yang kurang / rusak) → stok TL bertambah sejumlah yang diterima; selisih menunggu keputusan Admin.
// PE boleh menulis hanya di menu ini (mode pantau), TL hanya kirimannya, MR melihat semua, BA tidak.
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, vp = { width: 1280, height: 900 }) {
    const p = await (await browser.newContext({ viewport: vp })).newPage();
    p.on('pageerror', e => errors.push(email + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForLoadState('load');
    return p;
  }
  sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
    SELECT 'UJI pe', 'pe@primaderma.id', kata_sandi, (SELECT id FROM roles WHERE kode = 'pe'), NULL, 1, 0, NOW() FROM users
    WHERE email = 'rina.admin@primaderma.id'`);
  sql('DELETE FROM tl_stock_moves'); sql('DELETE FROM tl_stocks');   // mulai tanpa stok awal demo (Migrate::_demo_stok_tl)
  const BAYU = sql("SELECT id FROM users WHERE email = 'bayu.tl@primaderma.id'");
  const [S1, S2] = sql("SELECT id FROM products WHERE jenis = 'Sample' AND status_aktif = 1 ORDER BY id LIMIT 2").split('\n');
  const T1 = sql("SELECT id FROM products WHERE jenis = 'Tester' AND status_aktif = 1 ORDER BY id LIMIT 1");
  const JUAL = sql("SELECT id FROM products WHERE jenis = 'Jual' AND status_aktif = 1 ORDER BY id LIMIT 1");
  const onHand = p => sql(`SELECT IFNULL((SELECT on_hand FROM tl_stocks WHERE user_id = ${BAYU} AND produk_id = ${p}), '-')`);
  const status = id => sql(`SELECT status FROM tl_shipments WHERE id = ${id}`);
  const last = () => sql('SELECT MAX(id) FROM tl_shipments');
  const item = (k, p) => sql(`SELECT id FROM tl_shipment_items WHERE kiriman_id = ${k} AND produk_id = ${p}`);
  const LIHAT = id => B + '/stok-tl/kiriman/lihat/' + id;

  const pe = await login('pe@primaderma.id');
  await pe.goto(B + '/stok-tl/kiriman/baru?tl=' + BAYU);
  ok(await pe.locator('[data-batch-form][data-mode="kirim"]').isVisible() && await pe.inputValue('[data-batch-form] [name=user_id]') === BAYU
    && await pe.locator('[data-batch-row][data-jenis="Jual"]').count() === 0, 'PE (mode pantau): form Kirim ke TL tampil, hanya Sample & Tester');
  await pe.fill(`[name="jumlah[${S1}]"]`, '100');
  ok(await pe.locator(`[data-batch-row]:has([name="jumlah[${S1}]"]) [data-diff-num]`).innerText() === '100'
    && await pe.textContent('[data-review-count]') === '1', 'Kolom Menjadi = stok TL + jumlah dikirim');
  await Promise.all([pe.waitForURL(/\/stok-tl\/kiriman\/lihat\/\d+$/), pe.click('#batch-review button[type=submit]')]);
  const K1 = last();
  ok(status(K1) === 'Dikirim' && sql(`SELECT CONCAT(produk_id, ':', jumlah) FROM tl_shipment_items WHERE kiriman_id = ${K1}`) === S1 + ':100'
    && onHand(S1) === '-' && await pe.locator('[data-kiriman-batal]').isVisible(), 'Kiriman tercatat (Dikirim), stok TL belum berubah, PE melihat tombol Batalkan');

  let r = await env.api(pe, 'stok-tl/kiriman/simpan', { user_id: BAYU, catatan: 'JNE', [`jumlah[${S2}]`]: 30, [`jumlah[${T1}]`]: 5 });
  const K2 = last();
  const bad = [await env.api(pe, 'stok-tl/kiriman/simpan', { user_id: BAYU, [`jumlah[${S1}]`]: 0 }),
    await env.api(pe, 'stok-tl/kiriman/simpan', { user_id: BAYU, [`jumlah[${JUAL}]`]: 5 }),
    await env.api(pe, 'stok-tl/kiriman/simpan', { user_id: 99999, [`jumlah[${S1}]`]: 5 })];
  ok(r.ok && /KTL-\d{5} ke .+ tercatat — 2 produk, 35 pcs/.test(r.message) && bad.every(x => !x.ok) && last() === K2,
    'Kiriman ke-2 tercatat; jumlah 0 semua, produk Jual, TL tidak ada ditolak');

  const bayu = await login('bayu.tl@primaderma.id');
  await bayu.goto(B + '/stok-tl?jenis=Sample');
  ok(await bayu.locator(`[data-tl-item="${S1}"] [data-col=delivery]`).innerText() === '100' && /2 kiriman/.test(await bayu.textContent('[data-tl-waiting]'))
    && await bayu.locator(`#notif-menu [data-notif-key="kiriman-tl:${K1}"]`).count() === 1, 'TL: On Delivery 100, pita 2 kiriman, notifikasi Perlu tindakan');
  ok((await env.api(bayu, 'stok-tl/kiriman/simpan', { user_id: BAYU, [`jumlah[${S1}]`]: 5 })).ok === false
    && (await env.api(bayu, 'stok-tl/kiriman/batal/' + K2, {})).ok === false && status(K2) === 'Dikirim', 'TL tidak bisa mencatat / membatalkan kiriman');
  const dewi = await login('dewi.tl@primaderma.id');
  ok((await dewi.goto(LIHAT(K1))).status() === 404 && await dewi.goto(B + '/stok-tl/kiriman').then(() => dewi.locator('[data-kiriman]').count()) === 0,
    'TL lain: rincian 404, daftar kosong');

  r = await env.api(pe, 'stok-tl/kiriman/batal/' + K2, {});
  const again = await env.api(pe, 'stok-tl/kiriman/batal/' + K2, {});
  await bayu.goto(B + '/stok-tl?jenis=Sample');
  ok(r.ok && status(K2) === 'Dibatalkan' && !again.ok && await bayu.locator(`[data-tl-item="${S2}"] [data-col=delivery]`).innerText() === '0',
    'PE membatalkan kiriman ke-2: keluar dari On Delivery, batal dua kali ditolak');

  await bayu.goto(LIHAT(K1));
  await bayu.click('[data-kiriman-terima]');
  await bayu.click('[data-receive-all]');
  await Promise.all([bayu.waitForNavigation(), bayu.click('#receive-modal [data-modal-submit]')]);
  await bayu.waitForSelector('[data-kiriman-status]');
  ok(status(K1) === 'Diterima' && onHand(S1) === '100' && await bayu.locator('[data-kiriman-terima]').count() === 0
    && sql(`SELECT CONCAT(jenis, '|', jumlah, '|', saldo) FROM tl_stock_moves WHERE user_id = ${BAYU} ORDER BY id DESC LIMIT 1`) === 'Kiriman PE|100|100',
    'TL mengonfirmasi lewat modal (Semua sesuai): stok +100, riwayat "Kiriman PE"');

  await env.api(pe, 'stok-tl/kiriman/simpan', { user_id: BAYU, [`jumlah[${S1}]`]: 50, [`jumlah[${S2}]`]: 20, [`jumlah[${T1}]`]: 3 });
  const K3 = last();
  const lines = { [`items[${item(K3, S1)}][kondisi]`]: 'Sesuai', [`items[${item(K3, S2)}][kondisi]`]: 'Kurang', [`items[${item(K3, S2)}][jumlah]`]: 15,
    [`items[${item(K3, S2)}][alasan]`]: '5 pcs tidak ada', [`items[${item(K3, T1)}][kondisi]`]: 'Rusak', [`items[${item(K3, T1)}][alasan]`]: 'Botol pecah' };
  const noPhoto = await env.api(bayu, 'stok-tl/kiriman/terima/' + K3, lines);
  const byPe = await env.api(pe, 'stok-tl/kiriman/terima/' + K3, { ...lines, foto_terima: '@foto' });
  r = await env.api(bayu, 'stok-tl/kiriman/terima/' + K3, { ...lines, foto_terima: '@foto' });
  ok(!noPhoto.ok && noPhoto.errors.foto_terima && !byPe.ok && r.ok && /bertambah 65 pcs\. 2 produk kurang \/ rusak diteruskan ke Admin/.test(r.message)
    && onHand(S1) === '150' && onHand(S2) === '15' && onHand(T1) === '-'
    && sql(`SELECT GROUP_CONCAT(selisih ORDER BY produk_id) FROM tl_shipment_items WHERE kiriman_id = ${K3} AND selisih IS NOT NULL`) === 'Menunggu,Menunggu',
    'Kurang / Rusak: foto wajib, PE tidak bisa menerima; stok +65 (rusak tidak masuk), 2 selisih Menunggu');
  ok((await bayu.request.get(B + '/stok-tl/kiriman/foto/' + K3)).status() === 200 && (await dewi.request.get(B + '/stok-tl/kiriman/foto/' + K3)).status() === 404,
    'Foto kiriman: TL tujuan bisa membuka, TL lain tidak');

  const rina = await login('rina.admin@primaderma.id');
  const gapKey = () => rina.locator(`#notif-menu [data-notif-key^="selisih-tl:${K3}:"]`);
  await rina.goto(B + '/stok/selisih');
  ok(await gapKey().count() === 1 && /1 kiriman ke TL/.test(await rina.textContent('[data-selisih-tl]')),
    'Admin: notifikasi selisih & pita di Selisih Stok');
  await rina.goto(B + '/stok-tl/kiriman?status=selisih');
  ok(await rina.locator('[data-kiriman]').count() === 1 && await rina.locator(`[data-kiriman="${K3}"]`).count() === 1, 'Tab Selisih menampilkan kiriman ke-3');
  const decide = (p, id, hasil, catatan) => env.api(p, 'stok-tl/kiriman/putuskan', { id, hasil, catatan });
  const d = [await decide(rina, item(K3, T1), 'Tidak sesuai', ''), await decide(pe, item(K3, S2), 'Sesuai', ''),
    await decide(rina, item(K3, S2), 'Sesuai', ''), await decide(rina, item(K3, T1), 'Tidak sesuai', 'PE kirim 2 saja'), await decide(rina, item(K3, T1), 'Sesuai', '')];
  await rina.goto(LIHAT(K3));
  ok(d.map(x => x.ok).join() === 'false,false,true,true,false' && onHand(S2) === '15'
    && sql(`SELECT selisih FROM tl_shipment_items WHERE id = ${item(K3, S2)}`) === 'Sesuai' && sql(`SELECT selisih FROM tl_shipment_items WHERE id = ${item(K3, T1)}`) === 'Tidak sesuai'
    && await gapKey().count() === 0 && await rina.locator('[data-kiriman-putuskan]').count() === 0,
    'Admin memutuskan (Tidak sesuai wajib catatan, PE ditolak, dua kali ditolak); stok tidak berubah, notifikasi hilang — ' + d.map(x => x.ok).join());

  const sinta = await login('sinta.mr@primaderma.id');
  await sinta.goto(B + '/stok-tl/kiriman');
  const ayu = await login('ayu.ba@primaderma.id');
  ok(await sinta.locator('[data-kiriman]').count() === 3 && await sinta.locator('[data-kiriman-baru]').count() === 0
    && (await sinta.request.get(B + '/stok-tl/kiriman/baru')).status() === 403 && (await ayu.request.get(B + '/stok-tl/kiriman')).status() === 403,
    'MR melihat semua kiriman tanpa Catat kiriman; BA ditolak');
  await pe.goto(B + '/stok-tl/kiriman');
  ok(await pe.locator('[data-kiriman-baru]').isVisible() && await pe.locator('#sidebar a[href$="/stok-tl/kiriman"]').count() === 1
    && (await pe.request.get(B + '/stok-tl/koreksi')).status() === 403, 'PE: menu Kiriman TL & tombol Catat kiriman; Koreksi stok tetap ditolak');

  await bayu.goto(LIHAT(K3));
  ok(/Menunggu|Sesuai/.test(await bayu.locator(`[data-kiriman-item="${S2}"]`).innerText()) && await bayu.locator('[data-kiriman-putuskan]').count() === 0,
    'TL melihat hasil keputusan tanpa tombol Putuskan');
  for (const vp of [{ width: 390, height: 844 }, { width: 1280, height: 900 }]) {
    await rina.setViewportSize(vp);
    for (const u of ['stok-tl/kiriman', 'stok-tl/kiriman/lihat/' + K3, 'stok-tl/kiriman/baru?tl=' + BAYU, 'stok-tl?tl=' + BAYU]) {
      await rina.goto(B + '/' + u);
      const wide = await rina.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1);
      await rina.evaluate(AXE);
      const v = await rina.evaluate(async () => (await axe.run('main', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } }))
        .violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
      ok(!wide && v.length === 0, `${u} ${vp.width}px: tanpa gulir samping & tanpa pelanggaran axe` + (v.length ? ' — ' + v.join('; ') : ''));
    }
  }

  ok(errors.length === 0, 'Tanpa galat JavaScript' + (errors.length ? ' — ' + errors.join(' | ') : ''));
  await browser.close();
  console.log(failures ? `\n${failures} GAGAL` : '\nSEMUA LULUS');
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

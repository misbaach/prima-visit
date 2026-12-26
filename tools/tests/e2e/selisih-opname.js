// Selisih kurang stok opname BA (migrasi 067, 8 Des 2026 — cegah "hilang ditulis rusak"): alasan wajib (Hilang / Rusak / Kedaluwarsa /
// Salah catat), foto wajib untuk Rusak & Kedaluwarsa; tercatat menunggu verifikasi → notifikasi & badge untuk TL wilayahnya
// (kota tanpa TL: Manager Retail; Admin melihat semua) → Sesuai / Tidak sesuai (wajib catatan). Sejak migrasi 108 TL bawaan tanpa
// Selisih Stok (selisih kota ber-TL dicek Admin); alur TL diuji lewat izin per akun (Permission).
const env = require('../lib/env');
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
    await p.click('button[type=submit]'); await p.waitForLoadState('load');
    return p;
  }
  /** Pasang foto (JPEG dari canvas) ke input file seperti dipilih pengguna */
  const attach = (p, sel) => p.evaluate(async s => {
    const c = Object.assign(document.createElement('canvas'), { width: 320, height: 240 });
    c.getContext('2d').fillRect(0, 0, 320, 240);
    const blob = await new Promise(r => c.toBlob(r, 'image/jpeg', 0.8)), dt = new DataTransfer();
    dt.items.add(new File([blob], 'rusak.jpg', { type: 'image/jpeg' }));
    const input = document.querySelector(s); input.files = dt.files; input.dispatchEvent(new Event('change', { bubbles: true }));
  }, sel);
  const api = env.api;
  const STORE = env.lastStore(10);
  const stock = id => +sql(`SELECT IFNULL((SELECT stok FROM store_stocks WHERE store_id = ${STORE} AND produk_id = ${id}), 0)`);
  const jual = sql(`SELECT GROUP_CONCAT(p.id ORDER BY p.id) FROM products p JOIN store_stocks ss ON ss.produk_id = p.id AND ss.store_id = ${STORE}
    WHERE p.jenis = 'Jual' AND p.status_aktif = 1 AND ss.stok >= 3`).split(',');
  const [P1, P2, P3] = jual;
  const pending = (where = '1=1') => +sql(`SELECT COUNT(*) FROM stock_discrepancies WHERE status = 'Menunggu' AND ${where}`);
  const menuBadge = async p => { const t = await p.locator('#sidebar a[href$="/stok/selisih"]').textContent().catch(() => ''); return +(t.match(/\d+/) || [0])[0]; };

  // ---------------------------------------------------------------- BA: form stok opname
  const ayu = await login('ayu.ba@primaderma.id');
  await ayu.goto(B + '/stok/opname?toko=' + STORE);
  const row = id => ayu.locator(`[data-batch-row]:has([name="jumlah[${id}]"])`);
  const s1 = stock(P1), s2 = stock(P2);
  await ayu.fill(`[name="jumlah[${P1}]"]`, String(s1 - 1));
  ok(await row(P1).locator('[data-shortage]').isVisible() && !(await row(P1).locator('[data-shortage-photo]').isVisible()), 'Fisik < sistem: kotak alasan muncul (foto belum)');
  await ayu.fill(`[name="jumlah[${P2}]"]`, String(s2));
  ok(!(await row(P2).locator('[data-shortage]').isVisible()), 'Fisik = sistem: tanpa kotak alasan');
  await ayu.click('[data-batch-form] button[type=submit]');
  ok(await row(P1).locator('[data-field].has-error, [data-field] [data-error], .text-red-600').count() > 0 || /alasan/i.test(await row(P1).innerText()),
    'Simpan tanpa alasan ditahan di browser (galat di baris)');
  ok(pending() === 0 && stock(P1) === s1, 'Belum ada yang tersimpan');
  await ayu.selectOption(`[name="alasan[${P1}]"]`, 'rusak');
  ok(await row(P1).locator('[data-shortage-photo]').isVisible(), 'Alasan Rusak: kotak foto muncul');
  await ayu.fill(`[name="jumlah[${P2}]"]`, String(s2 - 2));
  await ayu.selectOption(`[name="alasan[${P2}]"]`, 'hilang');
  await attach(ayu, `[name="foto_${P1}"]`);
  await ayu.waitForFunction(() => !document.querySelector('[data-photo-field][data-photo-busy]'));
  await Promise.all([ayu.waitForURL(/\/stok\?toko=/), ayu.click('[data-batch-form] button[type=submit]')]);
  ok(stock(P1) === s1 - 1 && stock(P2) === s2 - 2 && pending(`store_id = ${STORE}`) === 2, 'Tersimpan: stok mengikuti fisik, 2 selisih menunggu verifikasi');
  const d1 = sql(`SELECT CONCAT_WS('|', id, alasan, jumlah, stok_sistem, stok_fisik, foto LIKE 'stok/%.webp', ba_id) FROM stock_discrepancies WHERE produk_id = ${P1}`).split('|');
  ok(d1[1] === 'rusak' && d1[2] === '1' && d1[3] === String(s1) && d1[5] === '1' && d1[6] === '10', 'Selisih Rusak: jumlah, sistem → fisik, foto bukti tersimpan, BA pencatat');
  ok(/Alasan: Rusak\./.test(sql(`SELECT catatan FROM stock_movements WHERE produk_id = ${P1} AND store_id = ${STORE} ORDER BY id DESC LIMIT 1`)), 'Riwayat stok memuat alasan');

  // ---------------------------------------------------------------- server menolak walau browser dilewati
  let x = await api(ayu, 'stok/simpan_opname', { store_id: STORE, [`jumlah[${P3}]`]: stock(P3) - 1 });
  ok(!x.ok && x.errors && x.errors[`alasan[${P3}]`], 'Server: selisih kurang tanpa alasan ditolak');
  x = await api(ayu, 'stok/simpan_opname', { store_id: STORE, [`jumlah[${P3}]`]: stock(P3) - 1, [`alasan[${P3}]`]: 'kedaluwarsa' });
  ok(!x.ok && x.errors && x.errors[`foto_${P3}`], 'Server: Kedaluwarsa tanpa foto ditolak');
  x = await api(ayu, 'stok/simpan_opname', { store_id: STORE, [`jumlah[${P3}]`]: stock(P3) + 1 });
  ok(x.ok && pending(`produk_id = ${P3}`) === 0, 'Selisih lebih (fisik > sistem) tanpa alasan & tanpa verifikasi');
  ok((await ayu.goto(B + '/stok/selisih')).status() === 403 && (await ayu.goto(B + '/stok/foto_selisih/' + d1[0])).status() === 403, 'BA: halaman & foto selisih ditolak');
  await ayu.goto(B + '/dashboard');   // halaman 403 berdiri sendiri (tanpa app.js): api() berikutnya dari halaman aplikasi

  // ---------------------------------------------------------------- TL wilayahnya: notifikasi, badge, verifikasi
  const bayu = await login('bayu.tl@primaderma.id');
  await bayu.goto(B + '/dashboard');
  ok(await menuBadge(bayu) === 0 && await bayu.locator(`#notif-menu [data-notif-key="selisih:${d1[0]}"]`).count() === 0
    && (await bayu.goto(B + '/stok/selisih')).status() === 403, 'TL bawaan (migrasi 108): tanpa menu, notifikasi & halaman Selisih Stok');
  const TLS = ['bayu.tl@primaderma.id', 'dewi.tl@primaderma.id'];
  TLS.forEach(e => env.grant(e, ['stok.verifikasi_selisih']));
  await bayu.goto(B + '/dashboard');
  ok(await menuBadge(bayu) === 2 && await bayu.locator(`#notif-menu [data-notif-key="selisih:${d1[0]}"]`).count() === 1, 'TL: badge menu 2 + notifikasi per selisih');
  await bayu.goto(B + '/stok/selisih');
  ok(await bayu.locator('[data-selisih-row]').count() === 2 && (await bayu.textContent('[data-selisih-pending]')).trim() === '2', 'Halaman Selisih Stok: 2 menunggu');
  const foto = await bayu.request.get(B + '/stok/foto_selisih/' + d1[0]);
  ok(foto.status() === 200 && /image\/webp/.test(foto.headers()['content-type']), 'TL membuka foto bukti');
  x = await api(bayu, 'stok/verifikasi_selisih', { id: d1[0], hasil: 'tidak_sesuai' });
  ok(!x.ok && x.errors && x.errors.catatan, 'Tidak sesuai tanpa catatan ditolak');
  await bayu.click(`[data-selisih-row="${d1[0]}"] [data-modal-open]`);
  await bayu.check('#verifikasi-modal [name="hasil"][value="tidak_sesuai"]');
  await bayu.fill('#verifikasi-catatan', 'Barang ditemukan utuh di gudang');
  await bayu.click('#verifikasi-modal [data-modal-submit]');
  await bayu.waitForFunction(id => document.querySelector(`[data-selisih-row="${id}"]`) === null, d1[0]);
  ok(sql(`SELECT CONCAT_WS('|', status, diverifikasi_oleh, catatan_verifikasi) FROM stock_discrepancies WHERE id = ${d1[0]}`) === 'Tidak sesuai|2|Barang ditemukan utuh di gudang',
    'Verifikasi lewat modal: Tidak sesuai + pemeriksa + temuan tercatat');
  const d2 = sql(`SELECT id FROM stock_discrepancies WHERE produk_id = ${P2} AND status = 'Menunggu'`);
  x = await api(bayu, 'stok/verifikasi_selisih', { id: d2, hasil: 'sesuai' });
  ok(x.ok && pending(`store_id = ${STORE}`) === 0, 'Sesuai tanpa catatan boleh');
  x = await api(bayu, 'stok/verifikasi_selisih', { id: d2, hasil: 'tidak_sesuai', catatan: 'ganti pikiran saja' });
  ok(!x.ok && x.status !== 200 && /sudah diverifikasi/.test(x.message), 'Selisih yang sudah diverifikasi tidak bisa diubah');
  await bayu.goto(B + '/stok/selisih?status=semua');
  ok(await bayu.locator('[data-selisih-row]').count() === 2 && await menuBadge(bayu) === 0, 'Tab Semua: 2 riwayat; badge hilang');

  // ---------------------------------------------------------------- wilayah lain, MR (kota tanpa TL), Admin
  const dewi = await login('dewi.tl@primaderma.id');   // TL Jombang
  x = await api(dewi, 'stok/verifikasi_selisih', { id: d2, hasil: 'sesuai' });
  await dewi.goto(B + '/stok/selisih?status=semua');
  ok(!x.ok && await dewi.locator('[data-selisih-row]').count() === 0, 'TL kota lain tidak melihat & tidak bisa memverifikasi');
  TLS.forEach(e => env.ungrant(e, ['stok.verifikasi_selisih']));
  sql("UPDATE users SET status_aktif = 0 WHERE email = 'kanya.tl@primaderma.id'");   // Surabaya jadi kota tanpa TL aktif
  const keisha = await login('keisha.ba@primaderma.id');
  const sby = env.lastStore(16), pk = sql(`SELECT p.id FROM products p JOIN store_stocks ss ON ss.produk_id = p.id AND ss.store_id = ${sby}
    WHERE p.jenis = 'Jual' AND p.status_aktif = 1 AND ss.stok >= 2 ORDER BY p.id LIMIT 1`);
  x = await api(keisha, 'stok/simpan_opname', { store_id: sby, [`jumlah[${pk}]`]: +sql(`SELECT stok FROM store_stocks WHERE store_id = ${sby} AND produk_id = ${pk}`) - 1,
    [`alasan[${pk}]`]: 'salah_catat' });
  await api(ayu, 'stok/simpan_opname', { store_id: STORE, [`jumlah[${P3}]`]: stock(P3) - 1, [`alasan[${P3}]`]: 'hilang' });   // Kediri (punya TL)
  const sinta = await login('sinta.mr@primaderma.id');
  await sinta.goto(B + '/dashboard');
  const dSby = sql(`SELECT id FROM stock_discrepancies WHERE store_id = ${sby}`), dKdr = sql(`SELECT id FROM stock_discrepancies WHERE produk_id = ${P3} AND status = 'Menunggu'`);
  ok(await menuBadge(sinta) === 0 && (await sinta.goto(B + '/stok/selisih')).status() === 403,
    'MR bawaan (migrasi 111): tanpa notifikasi selisih, halaman Selisih Stok ditolak');
  env.grant('sinta.mr@primaderma.id', ['stok.verifikasi_selisih']);   // dibuka per akun untuk menguji cakupan kota tanpa TL
  await sinta.goto(B + '/dashboard');
  ok(x.ok && await menuBadge(sinta) === 1 && await sinta.locator(`#notif-menu [data-notif-key="selisih:${dSby}"]`).count() === 1
    && await sinta.locator(`#notif-menu [data-notif-key="selisih:${dKdr}"]`).count() === 0, 'MR (izin per akun): hanya selisih di kota tanpa TL (Surabaya), bukan Kediri');
  env.ungrant('sinta.mr@primaderma.id', ['stok.verifikasi_selisih']);
  const rina = await login('rina.admin@primaderma.id');
  await rina.goto(B + '/dashboard');
  ok(await rina.locator(`#notif-menu [data-notif-key="selisih:${dKdr}"]`).count() === 1, 'Admin: notifikasi selisih kota ber-TL (Kediri) — TL tidak lagi memeriksa');
  await rina.goto(B + '/stok/selisih');
  ok(await rina.locator('[data-selisih-row]').count() === 2, 'Admin: semua selisih yang menunggu');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

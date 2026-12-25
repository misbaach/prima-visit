// Rekap selisih stok per bulan (stok/rekap-selisih, 8 Des 2026): barang kurang dari stok opname BA per toko / per BA —
// kejadian, pcs, nilai (jumlah × harga), rincian alasan & hasil cek TL; filter bulan & kota, ekspor Excel, cakupan wilayah.
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email) {
    const p = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForLoadState('load');
    return p;
  }
  const api = env.api;
  const products = store => sql(`SELECT GROUP_CONCAT(p.id ORDER BY p.id) FROM products p JOIN store_stocks ss ON ss.produk_id = p.id
    AND ss.store_id = ${store} WHERE p.jenis = 'Jual' AND p.status_aktif = 1 AND ss.stok >= 5`).split(',');
  const stock = (store, id) => +sql(`SELECT stok FROM store_stocks WHERE store_id = ${store} AND produk_id = ${id}`);
  /** Stok opname dengan barang kurang: lines = [[produk, kurang, alasan]] */
  const opname = (p, store, lines) => api(p, 'stok/simpan_opname', Object.assign({ store_id: store },
    ...lines.map(([id, n, why]) => ({ [`jumlah[${id}]`]: stock(store, id) - n, [`alasan[${id}]`]: why }))));
  const KDR = env.lastStore(10), SBY = env.lastStore(16);
  const [k1, k2] = products(KDR), [s1] = products(SBY);
  const ayu = await login('ayu.ba@primaderma.id'), keisha = await login('keisha.ba@primaderma.id');

  let x = await opname(ayu, KDR, [[k1, 2, 'hilang'], [k2, 1, 'salah_catat']]);
  const y = await opname(keisha, SBY, [[s1, 3, 'hilang']]);
  ok(x.ok && y.ok && +sql('SELECT COUNT(*) FROM stock_discrepancies') === 3, 'Data: 3 selisih (2 di Kediri oleh Ayu, 1 di Surabaya oleh Keisha)');
  const bayu = await login('bayu.tl@primaderma.id');
  ok((await bayu.request.get(B + '/stok/rekap-selisih')).status() === 403, 'TL bawaan: rekap selisih ditolak (Selisih Stok disembunyikan, migrasi 108)');
  env.grant('bayu.tl@primaderma.id', ['stok.verifikasi_selisih']);   // dibuka per akun untuk menguji cakupan wilayah TL
  const idK1 = sql(`SELECT id FROM stock_discrepancies WHERE produk_id = ${k1} AND store_id = ${KDR}`);
  await api(bayu, 'stok/verifikasi_selisih', { id: idK1, hasil: 'tidak_sesuai', catatan: 'Barang ada di gudang belakang' });
  const nilaiKdr = +sql(`SELECT SUM(d.jumlah * COALESCE(p.harga, 0)) FROM stock_discrepancies d JOIN products p ON p.id = d.produk_id WHERE d.store_id = ${KDR}`);
  const nilaiAll = +sql('SELECT SUM(d.jumlah * COALESCE(p.harga, 0)) FROM stock_discrepancies d JOIN products p ON p.id = d.produk_id');
  const rp = n => 'Rp ' + n.toLocaleString('id-ID');

  // ---------------------------------------------------------------- Admin: per toko
  const rina = await login('rina.admin@primaderma.id');
  await rina.goto(B + '/stok/selisih');
  await Promise.all([rina.waitForURL(/rekap-selisih/), rina.click('[data-rekap-selisih-link]')]);
  ok((await rina.textContent('[data-stat="kejadian"]')).trim() === '3' && /6/.test(await rina.textContent('[data-stat="pcs"]'))
    && (await rina.textContent('[data-stat="nilai"]')).trim() === rp(nilaiAll) && (await rina.textContent('[data-stat="tidak_sesuai"]')).trim() === '1',
    'Ringkasan bulan ini: 3 kejadian, 6 pcs, nilai = jumlah × harga, 1 tidak sesuai');
  const rowK = rina.locator(`[data-recap-row="${KDR}"]`);
  const textK = (await rowK.innerText()).replace(/\s+/g, ' ');
  ok(/2×/.test(textK) && /3 pcs/.test(textK) && textK.includes(rp(nilaiKdr)) && /Hilang 2/.test(textK) && /Salah catat 1/.test(textK)
    && /Tidak sesuai 1/.test(textK) && /Menunggu 1/.test(textK), 'Baris toko Kediri: 2×, 3 pcs, nilai, rincian alasan, hasil cek TL');
  ok(/bg-brand-pink-50/.test(await rowK.getAttribute('class')), 'Toko dengan temuan "Tidak sesuai" disorot');

  // ---------------------------------------------------------------- per BA, bulan lalu, kota
  await rina.click('[data-recap-group="ba"]'); await rina.waitForLoadState('load');
  ok(await rina.locator('[data-recap-row]').count() === 2 && /Ayu Pratiwi[\s\S]*Kediri/i.test(await rina.textContent('[data-recap-row="10"]')), 'Per BA: Ayu & Keisha, dengan kota tugas');
  sql(`UPDATE stock_discrepancies SET dibuat_pada = DATE_SUB(dibuat_pada, INTERVAL 1 MONTH) WHERE store_id = ${SBY}`);
  const bulanLalu = env.month(-1);
  await rina.goto(B + '/stok/rekap-selisih?per=toko&bulan=' + bulanLalu);
  ok(await rina.locator('[data-recap-row]').count() === 1 && await rina.locator(`[data-recap-row="${SBY}"]`).count() === 1, 'Filter bulan: selisih bulan lalu hanya muncul di bulan lalu');
  await rina.goto(B + '/stok/rekap-selisih?per=toko&kota=1');
  ok(await rina.locator('[data-recap-row]').count() === 1, 'Filter kota: hanya toko Kediri');
  const xl = await rina.request.get(B + '/stok/rekap-selisih/ekspor?per=toko');
  ok(xl.status() === 200 && /spreadsheetml/.test(xl.headers()['content-type']) && /rekap_selisih_toko_/.test(xl.headers()['content-disposition']), 'Ekspor Excel');

  // ---------------------------------------------------------------- cakupan
  await bayu.goto(B + '/stok/rekap-selisih?per=toko&bulan=' + bulanLalu);
  ok(await bayu.locator('[data-recap-row]').count() === 0, 'TL Kediri tidak melihat toko Surabaya');
  await bayu.goto(B + '/stok/rekap-selisih');
  ok(await bayu.locator('[data-recap-row]').count() === 1, 'TL Kediri melihat toko wilayahnya');
  env.ungrant('bayu.tl@primaderma.id', ['stok.verifikasi_selisih']);
  ok((await ayu.goto(B + '/stok/rekap-selisih')).status() === 403 && (await ayu.request.get(B + '/stok/rekap-selisih/ekspor')).status() === 403, 'BA: rekap & ekspor ditolak');
  await rina.goto(B + '/stok/rekap-selisih?bulan=2020-01');
  ok(await rina.locator('[data-recap-row]').count() === 1, 'Bulan di luar 24 bulan terakhir → kembali ke bulan ini');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

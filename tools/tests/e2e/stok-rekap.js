// Rekap stok Produk Jual (Stok::rekap, Stock_recap_model): per toko / produk / kota / bulan, cakupan per role,
// dicocokkan dengan hitungan SQL terpisah + skenario barang masuk, kesinambungan antarbulan, filter, dan ekspor Excel.
const fs = require('fs');
const { execFileSync } = require('child_process');
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };
const MONTH = sql("SELECT DATE_FORMAT(CURDATE(), '%Y-%m')");
const PREV = sql("SELECT DATE_FORMAT(CURDATE() - INTERVAL 1 MONTH, '%Y-%m')");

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
  // Baris tabel → { key: [awal, masuk, terjual, opname, akhir] }
  const table = async (p, query) => {
    await p.goto(B + '/stok/rekap?' + query);
    return p.$$eval('[data-recap-row]', rs => Object.fromEntries(rs.map(r => [r.dataset.recapRow,
      [...r.querySelectorAll('td')].slice(1).map((td, i) => { const t = td.textContent.trim(); const n = +t.replace(/[^\d]/g, ''); return i !== 2 && (t.startsWith('−') || t.startsWith('-')) ? -n : n; })])));   // kolom Terjual tampil "−n", dibaca positif
  };
  const total = p => p.$$eval('[data-recap-total] td', tds => tds.map((td, i) => { const t = td.textContent.trim(); const n = +t.replace(/[^\d]/g, ''); return i !== 2 && t.startsWith('−') ? -n : n; }));
  // Hitungan SQL terpisah: akhir bulan M = stok sekarang − pergerakan sesudah M; awal = akhir − pergerakan M (per toko)
  const expected = (m, where) => {
    const net = "IF(jenis_pergerakan = 'Masuk', jumlah, -jumlah)";
    const rows = sql(`SELECT ss.store_id,
        SUM(ss.stok) - IFNULL(SUM(x.after_net), 0),
        IFNULL(SUM(x.masuk), 0), IFNULL(SUM(x.terjual), 0), IFNULL(SUM(x.opname), 0)
      FROM store_stocks ss JOIN products p ON p.id = ss.produk_id AND p.jenis = 'Jual' JOIN stores s ON s.id = ss.store_id
      LEFT JOIN (SELECT store_id, produk_id,
          SUM(IF(DATE_FORMAT(waktu, '%Y-%m') > '${m}', ${net}, 0)) after_net,
          SUM(IF(DATE_FORMAT(waktu, '%Y-%m') = '${m}' AND sumber = 'Penambahan Manual', ${net}, 0)) masuk,
          SUM(IF(DATE_FORMAT(waktu, '%Y-%m') = '${m}' AND sumber = 'LogBook', -${net}, 0)) terjual,
          SUM(IF(DATE_FORMAT(waktu, '%Y-%m') = '${m}' AND sumber IN ('Penyesuaian', 'Penyesuaian Admin'), ${net}, 0)) opname
        FROM stock_movements GROUP BY store_id, produk_id) x ON x.store_id = ss.store_id AND x.produk_id = ss.produk_id
      WHERE s.status_aktif = 1 ${where || ''} GROUP BY ss.store_id`).split(/\r?\n/).filter(Boolean);
    return Object.fromEntries(rows.map(l => { const [id, akhir, masuk, terjual, opname] = l.split('\t').map(Number); return ['s' + id, [akhir - (masuk - terjual + opname), masuk, terjual, opname, akhir]]; }));
  };
  const same = (a, b) => JSON.stringify(Object.keys(a).sort().map(k => [k, a[k]])) === JSON.stringify(Object.keys(b).sort().map(k => [k, b[k]]));

  // ---------------------------------------------------------------- cakupan per role
  const ba = await login('ayu.ba@primaderma.id', { width: 390, height: 844 });
  await ba.goto(B + '/stok');
  ok(await ba.locator('[data-recap-link]').count() === 1 && await ba.locator('[data-batch-link="penyesuaian"]').count() === 0, 'BA: tombol Rekap stok ada (tanpa Penyesuaian stok)');
  let t = await table(ba, 'per=toko');
  ok(same(t, expected(MONTH, 'AND s.kota_id = 1')), `BA: rekap per toko = ${Object.keys(t).length} toko Kediri, angka sama dengan hitungan SQL`);
  ok(await ba.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'HP (390 px): tanpa geser horizontal');
  const v = await axe(ba);
  ok(v.length === 0, 'axe rekap (HP): ' + (v.join(', ') || '0 pelanggaran'));
  const mr = await login('sinta.mr@primaderma.id');
  ok((await mr.goto(B + '/stok/rekap')).status() === 403, 'Manager Retail: tetap tanpa akses Stok (tidak menambah akses)');
  const admin = await login('rina.admin@primaderma.id');
  t = await table(admin, 'per=toko');
  ok(same(t, expected(MONTH)), `Admin: semua ${Object.keys(t).length} toko, angka sama dengan hitungan SQL`);
  t = await table(admin, 'per=toko&bulan=' + PREV);
  ok(same(t, expected(PREV)), 'Bulan lalu: stok awal, masuk, terjual, opname & akhir sama dengan hitungan SQL');

  // ---------------------------------------------------------------- skenario: barang masuk bulan ini
  const STORE = 9, P = sql("SELECT id FROM products WHERE jenis = 'Jual' AND status_aktif = 1 ORDER BY id LIMIT 1");
  const q = `per=produk&toko=${STORE}&produk=${P}`;
  const before = (await table(admin, q))['p' + P], prevBefore = (await table(admin, q + '&bulan=' + PREV))['p' + P];
  const now = +sql(`SELECT stok FROM store_stocks WHERE store_id = ${STORE} AND produk_id = ${P}`);
  const r = await env.api(admin, 'stok/simpan_massal', { store_id: STORE, catatan: 'Uji rekap penyesuaian', [`jumlah[${P}]`]: now + 10 });
  const after = (await table(admin, q))['p' + P], prevAfter = (await table(admin, q + '&bulan=' + PREV))['p' + P];
  ok(r.ok && after[0] === before[0] && after[3] === before[3] + 10 && after[4] === before[4] + 10, `Penyesuaian +10: kolom penyesuaian ${before[3]}→${after[3]}, akhir ${before[4]}→${after[4]}, awal tetap ${after[0]}`);
  ok(JSON.stringify(prevAfter) === JSON.stringify(prevBefore), 'Rekap bulan lalu tidak berubah oleh penyesuaian bulan ini');

  // ---------------------------------------------------------------- per bulan, per kota, filter
  t = await table(admin, `per=bulan&toko=${STORE}`);
  const months = Object.keys(t).sort();
  ok(months.length === 12 && months[11] === MONTH && months.slice(1).every((m, i) => t[m][0] === t[months[i]][4]), 'Per bulan: 12 bulan, stok awal tiap bulan = stok akhir bulan sebelumnya');
  const tot = await total(admin);
  ok(tot[0] === t[months[0]][0] && tot[4] === t[MONTH][4] && tot[1] === months.reduce((s, m) => s + t[m][1], 0), 'Total per bulan: awal = bulan pertama, akhir = bulan terakhir, masuk dijumlah');
  const kota = await table(admin, 'per=kota');
  const tokoKdr = expected(MONTH, 'AND s.kota_id = 1');
  ok(kota.k1 && kota.k1.every((v, i) => v === Object.values(tokoKdr).reduce((s, row) => s + row[i], 0)), 'Per kota: baris Kediri = jumlah semua toko Kediri');
  await admin.goto(B + '/stok/rekap?per=toko&kota=3');
  ok(await admin.$$eval('#rk-toko option[value]:not([value=""])', os => os.length) === +sql('SELECT COUNT(*) FROM stores WHERE kota_id = 3 AND status_aktif = 1')
    && Object.keys(await table(admin, 'per=toko&kota=3')).length === +sql('SELECT COUNT(DISTINCT ss.store_id) FROM store_stocks ss JOIN stores s ON s.id = ss.store_id WHERE s.kota_id = 3 AND s.status_aktif = 1'),
    'Filter kota: pilihan toko & baris hanya kota itu');
  await admin.goto(B + '/stok/rekap?bulan=1999-01');
  ok(await admin.inputValue('#rk-bulan') === MONTH, 'Bulan tidak valid / terlalu lama → bulan ini');
  const tl = await login('bayu.tl@primaderma.id');
  ok(same(await table(tl, 'per=toko'), expected(MONTH, 'AND s.kota_id = 1')), 'TL: hanya toko di wilayahnya (Kediri)');

  // ---------------------------------------------------------------- ekspor Excel
  const res = await admin.request.get(B + '/stok/rekap_export?per=toko');
  const f = env.out('rekap_' + Date.now() + '.xlsx');
  fs.writeFileSync(f, await res.body());
  const x = JSON.parse(execFileSync(env.PHP, [env.XLSX_DUMP, f], { maxBuffer: 64 * 1024 * 1024 }).toString());
  fs.unlinkSync(f);
  const nToko = Object.keys(await table(admin, 'per=toko')).length;
  ok(/spreadsheetml/.test(res.headers()['content-type']) && x.header.join('|') === 'Toko|Kota|Stok Awal|Masuk|Terjual|Penyesuaian|Stok Akhir'
    && x.rows.length === nToko + 1 && x.rows[x.rows.length - 1][0] === 'Total' && x.types.every(row => Object.values(row).slice(2).every(tp => tp === 'n')), `Ekspor Excel per toko: header, ${nToko} toko + Total, angka bertipe angka`);

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  await browser.close();
  process.exit(failures ? 1 : 0);

  async function axe(p) { await p.evaluate(AXE); return p.evaluate(async () => (await axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' '))); }
})().catch(e => { console.error(e); process.exit(2); });

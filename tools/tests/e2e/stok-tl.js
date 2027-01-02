// Stok TL (migrasi 124, keputusan 2 Jan 2027): sample & tester di tangan Team Leader — On Hand / On Reserve / On Available.
// Admin mengisi stok awal & koreksi (alasan wajib, tidak boleh di bawah yang dipesan BA); TL hanya stoknya sendiri; MR & PE
// melihat semua TL tanpa tombol koreksi; PE diberi tahu bila tersedia ≤ batas stok TL (Data Master, bawaan 20).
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
  const id = email => sql(`SELECT id FROM users WHERE email = '${email}'`);
  const BAYU = id('bayu.tl@primaderma.id');
  const DEWI = id('dewi.tl@primaderma.id');
  const [S1, S2] = sql("SELECT id FROM products WHERE jenis = 'Sample' AND status_aktif = 1 ORDER BY id LIMIT 2").split('\n');
  const T1 = sql("SELECT id FROM products WHERE jenis = 'Tester' AND status_aktif = 1 ORDER BY id LIMIT 1");
  const JUAL = sql("SELECT id FROM products WHERE jenis = 'Jual' AND status_aktif = 1 ORDER BY id LIMIT 1");
  const stock = (tl, p) => sql(`SELECT CONCAT(on_hand, '/', reserved) FROM tl_stocks WHERE user_id = ${tl} AND produk_id = ${p}`);
  const moves = tl => sql(`SELECT COUNT(*) FROM tl_stock_moves WHERE user_id = ${tl}`);

  const rina = await login('rina.admin@primaderma.id');
  await rina.goto(B + '/stok-tl');
  ok(await rina.locator('#pilih-tl option').count() === Number(sql("SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.kode = 'tl' AND u.status_aktif = 1"))
    && await rina.locator('[data-tl-koreksi]').count() === 1 && await rina.locator('[data-tl-item]').first().innerText().then(t => /Belum diisi/.test(t)),
    'Admin: pilih semua TL aktif, tombol Koreksi stok, produk belum diisi');

  const why = { user_id: BAYU, alasan: 'Stok awal', catatan: '' };
  let r = await env.api(rina, 'stok-tl/simpan_koreksi', { ...why, [`jumlah[${S1}]`]: 50, [`jumlah[${S2}]`]: 10, [`jumlah[${T1}]`]: 30 });
  ok(r.ok && stock(BAYU, S1) === '50/0' && stock(BAYU, S2) === '10/0' && stock(BAYU, T1) === '30/0' && moves(BAYU) === '3'
    && sql(`SELECT catatan FROM tl_stock_moves WHERE user_id = ${BAYU} AND produk_id = ${S1}`) === 'Stok sebenarnya 50, sistem 0. Stok awal'
    && /3 produk di .+ tersimpan — 3 produk disesuaikan/.test(r.message), 'Stok awal: 3 produk tercatat dengan riwayat & alasan');
  r = await env.api(rina, 'stok-tl/simpan_koreksi', { user_id: BAYU, alasan: 'Lainnya', catatan: 'ok', [`jumlah[${S1}]`]: 40 });
  ok(!r.ok && stock(BAYU, S1) === '50/0', 'Koreksi tanpa alasan cukup (< 5 huruf) ditolak');
  r = await env.api(rina, 'stok-tl/simpan_koreksi', { ...why, [`jumlah[${JUAL}]`]: 5 });
  const r2 = await env.api(rina, 'stok-tl/simpan_koreksi', { ...why, user_id: 99999, [`jumlah[${S1}]`]: 5 });
  ok(!r.ok && !r2.ok && sql(`SELECT COUNT(*) FROM tl_stocks WHERE produk_id = ${JUAL}`) === '0', 'Produk Jual & TL yang tidak ada ditolak');
  sql(`UPDATE tl_stocks SET reserved = 8 WHERE user_id = ${BAYU} AND produk_id = ${S2}`);
  r = await env.api(rina, 'stok-tl/simpan_koreksi', { user_id: BAYU, alasan: 'Barang rusak', catatan: '', [`jumlah[${S1}]`]: 45, [`jumlah[${S2}]`]: 5 });
  ok(!r.ok && /dipesan BA \(8\)/.test(r.message) && stock(BAYU, S1) === '50/0' && moves(BAYU) === '3',
    'Koreksi di bawah yang dipesan BA ditolak, produk lain dalam isian ikut batal');
  r = await env.api(rina, 'stok-tl/simpan_koreksi', { user_id: BAYU, alasan: 'Barang rusak', catatan: '2 pecah', [`jumlah[${S1}]`]: 48, [`jumlah[${S2}]`]: 10 });
  ok(r.ok && stock(BAYU, S1) === '48/0' && moves(BAYU) === '4' && /1 produk disesuaikan/.test(r.message)
    && sql(`SELECT CONCAT(jumlah, '/', saldo) FROM tl_stock_moves WHERE user_id = ${BAYU} ORDER BY id DESC LIMIT 1`) === '-2/48',
    'Koreksi: hanya yang berubah dicatat (−2, saldo 48)');

  await rina.goto(B + '/stok-tl/koreksi?tl=' + BAYU);
  ok(await rina.inputValue('[data-batch-form] [name=user_id]') === BAYU && await rina.locator('[data-batch-row]').count() > 2
    && await rina.locator('input[name=alasan][value="Stok awal"]:checked').count() === 0, 'Halaman koreksi: TL terpilih, alasan tidak dipilih otomatis setelah ada stok');
  await rina.goto(B + '/stok-tl/koreksi?tl=' + DEWI);
  ok(await rina.locator('input[name=alasan][value="Stok awal"]:checked').count() === 1, 'TL tanpa stok: alasan "Stok awal" terpilih');

  const bayu = await login('bayu.tl@primaderma.id');
  await bayu.goto(B + '/stok-tl?tl=' + DEWI);
  const row = bayu.locator(`[data-tl-item="${S2}"]`);
  ok(await bayu.locator('#pilih-tl').count() === 0 && /Bayu/i.test(await bayu.textContent('[data-tl-name]'))
    && await bayu.locator('[data-tl-koreksi]').count() === 0 && await row.getAttribute('data-status') === 'Menipis'
    && await row.locator('[data-col=reserved]').innerText() === '8' && /^2\b/.test(await row.locator('[data-col=available]').innerText()),
    'TL: hanya stoknya sendiri (?tl TL lain diabaikan), On Reserve 8 & On Available 2, tanpa tombol koreksi');
  await Promise.all([bayu.waitForURL(/jenis=Tester/), bayu.click('[data-tl-tab="Tester"]')]);
  ok(/jenis=Tester/.test(bayu.url()) && await bayu.locator(`[data-tl-item="${T1}"]`).count() === 1 && await bayu.locator(`[data-tl-item="${S1}"]`).count() === 0,
    'Tab Tester hanya menampilkan tester');
  ok((await bayu.request.get(B + '/stok-tl/koreksi')).status() === 403
    && (await env.api(bayu, 'stok-tl/simpan_koreksi', { ...why, [`jumlah[${S1}]`]: 99 })).ok === false && stock(BAYU, S1) === '48/0',
    'TL: halaman & simpan koreksi ditolak');

  const sinta = await login('sinta.mr@primaderma.id');
  const pe = await login('pe@primaderma.id');
  const ayu = await login('ayu.ba@primaderma.id');
  await sinta.goto(B + '/stok-tl?tl=' + BAYU);
  ok(await sinta.locator('#pilih-tl option').count() > 1 && await sinta.locator('[data-tl-koreksi]').count() === 0
    && await sinta.locator('[data-tl-move]').count() === 4, 'MR: pilih semua TL, riwayat stok terlihat, tanpa tombol koreksi');
  ok((await pe.request.get(B + '/stok-tl')).status() === 200 && (await ayu.request.get(B + '/stok-tl')).status() === 403
    && (await env.api(pe, 'stok-tl/simpan_koreksi', { ...why, [`jumlah[${S1}]`]: 99 })).ok === false && stock(BAYU, S1) === '48/0',
    'PE terbuka baca saja, BA ditolak');

  const key = () => pe.locator('#notif-menu [data-notif-key^="stok-tl:' + BAYU + ':"]');
  await pe.goto(B + '/stok-tl');
  ok(await key().count() === 1 && /1 produk menipis/.test(await key().innerText())
    && await rina.goto(B + '/stok-tl').then(() => rina.locator('#notif-menu [data-notif-key^="stok-tl:"]').count()) === 0,
    'PE diberi tahu stok TL menipis (Sample tersedia 2 ≤ 20; Sample 48 & Tester 30 tidak); Admin tidak');
  sql(`UPDATE products SET batas_stok_tl = 50 WHERE id = ${T1}`);
  await pe.reload();
  ok(/2 produk menipis/.test(await key().innerText()), 'Batas stok TL per produk dipakai (Tester batas 50 ikut menipis)');
  await rina.goto(B + '/master/produk');
  const fill = JSON.parse(await rina.locator(`[data-fill*='"id":"${T1}"'], [data-fill*='"id":${T1},']`).first().getAttribute('data-fill'));
  const p = sql(`SELECT CONCAT_WS('|', kode_barang, nama_produk, satuan) FROM products WHERE id = ${T1}`).split('|');
  const form = extra => ({ id: T1, kode_barang: p[0], nama_produk: p[1], jenis: 'Tester', satuan: p[2], harga: '', batas_stok_minimum: 0, status_aktif: 1, ...extra });
  const saved = [(await env.api(rina, 'master/simpan/produk', form({ batas_stok_tl: 35 }))).ok, sql(`SELECT batas_stok_tl FROM products WHERE id = ${T1}`)];
  saved.push((await env.api(rina, 'master/simpan/produk', form({}))).ok, sql(`SELECT batas_stok_tl FROM products WHERE id = ${T1}`));
  ok(await rina.locator('#crud-modal [name="batas_stok_tl"]').count() === 1 && String(fill.batas_stok_tl) === '50' && saved.join() === 'true,35,true,35',
    'Data Master → Produk: Batas stok TL terisi saat Ubah, tersimpan, tetap bila tidak dikirim — ' + fill.batas_stok_tl + ' / ' + saved.join());

  for (const vp of [{ width: 390, height: 844 }, { width: 1280, height: 900 }]) {
    await rina.setViewportSize(vp);
    for (const u of ['stok-tl?tl=' + BAYU, 'stok-tl/koreksi?tl=' + BAYU]) {
      await rina.goto(B + '/' + u);
      const wide = await rina.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1);
      await rina.evaluate(AXE);
      const v = await rina.evaluate(async () => (await axe.run('main', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } }))
        .violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
      ok(!wide && v.length === 0, `${u} ${vp.width}px: tanpa gulir samping & tanpa pelanggaran axe` + (v.length ? ' — ' + v.join('; ') : ''));
    }
  }

  ok(!errors.length, 'Tanpa galat JS — ' + errors.join(' | '));
  await browser.close();
  console.log(failures ? `\n${failures} GAGAL` : '\nSEMUA LULUS');
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

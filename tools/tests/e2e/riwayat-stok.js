// Riwayat pergerakan stok (views/stok/_movements.php): dikelompokkan per tanggal, label jenis (Barang masuk / Terjual / Stok opname)
// + rujukan (LogBook #, Surat …), sisa stok sesudah pergerakan, saring jenis (chip), "Muat lebih banyak" (Stok::riwayat).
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
    await p.click('button[type=submit]'); await env.afterLogin(p);
    return p;
  }
  const api = env.api;
  const STORE = 9;   // Surabaya — wilayah TL Kanya
  const [p1, p2] = sql(`SELECT GROUP_CONCAT(p.id ORDER BY p.id) FROM products p JOIN store_stocks s ON s.produk_id = p.id AND s.store_id = ${STORE} WHERE p.jenis = 'Jual' AND p.status_aktif = 1`).split(',');
  const stock = id => +sql(`SELECT stok FROM store_stocks WHERE store_id = ${STORE} AND produk_id = ${id}`);
  const aw = await login('rina.admin@primaderma.id');   // Admin mengelola stok (Admin Wilayah ditiadakan, migrasi 045)

  // ---------------------------------------------------------------- data: penyesuaian Admin +6 & −1 hari ini (migrasi 048)
  let r = await api(aw, 'stok/simpan_massal', { store_id: STORE, catatan: 'Kiriman distributor', [`jumlah[${p1}]`]: stock(p1) + 6 });
  const s1 = stock(p2);
  r = r.ok && await api(aw, 'stok/simpan_massal', { store_id: STORE, catatan: 'Hitung ulang rak', [`jumlah[${p2}]`]: s1 - 1 });
  ok(r && r.ok, 'Data uji: penyesuaian +6 & −1 hari ini');

  await aw.goto(B + '/stok?toko=' + STORE);
  await aw.click('[data-movements-panel] summary');
  const rows = () => aw.$$eval('[data-mv-list] > li:not(.hidden)', ls => ls.map(l => l.hasAttribute('data-mv-day') ? '#' + l.textContent.trim() : l.dataset.mvType + '|' + l.textContent.replace(/\s+/g, ' ').trim()));
  let list = await rows();
  ok(/^#Hari ini · \d+ \w{3}$/.test(list[0]), 'Dikelompokkan per tanggal: judul pertama "Hari ini · <tgl>" — ' + list[0]);
  const opname = list.find(t => t.startsWith('opname|') && /Hitung ulang rak/.test(t)), masuk = list.find(t => t.startsWith('opname|') && /Kiriman distributor/.test(t));
  ok(opname && /Penyesuaian Admin/.test(opname) && /−1 sisa \d+/.test(opname) && !/PRIMADERMA/.test(opname),
    'Penyesuaian turun: label "Penyesuaian Admin", alasan, −1 & sisa stok; nama produk tanpa awalan PRIMADERMA — ' + opname);
  ok(masuk && /Penyesuaian Admin/.test(masuk) && /\+6 sisa \d+/.test(masuk), 'Penyesuaian naik: label, alasan, +6 & sisa stok');
  ok(new RegExp(`sisa ${stock(p2)}$`).test(opname.replace(/\./g, '')), `Sisa stok baris terbaru produk = stok sekarang (${stock(p2)})`);
  // Keluar lewat LogBook: Produk Jual = "Terjual", Sample = "Dibagikan" — urutan baris bergantung data demo hari itu,
  // jadi semua baris keluar di halaman pertama diperiksa (bukan hanya baris pertama, yang bisa saja sample)
  const keluar = list.filter(t => t.startsWith('terjual|'));
  ok(keluar.length > 0 && keluar.every(t => /(Terjual|Dibagikan) LogBook #\d+/.test(t)),
    `Keluar lewat LogBook: label "Terjual" (produk jual) / "Dibagikan" (sample) + nomor LogBook (${keluar.length} baris)`);

  // Sisa stok berurutan: untuk satu produk, sisa baris lebih lama = sisa baris sesudahnya − perubahan baris sesudahnya
  const chain = await aw.$$eval('[data-mv]', ls => ls.map(l => ({ id: l.querySelector('p').title, d: +l.querySelector('.text-right p').textContent.replace(/[^\d−+]/g, '').replace('−', '-'), s: +(l.querySelector('.text-right p + p') || { textContent: 'NaN' }).textContent.replace(/\D/g, '') })));
  const byProduct = {};
  chain.forEach(c => (byProduct[c.id] = byProduct[c.id] || []).push(c));
  const broken = Object.values(byProduct).filter(cs => cs.some((c, i) => i > 0 && cs[i - 1].s - cs[i - 1].d !== c.s));
  ok(chain.length && broken.length === 0, `Sisa stok konsisten antar baris per produk (${Object.keys(byProduct).length} produk)`);

  // ---------------------------------------------------------------- saring jenis
  await aw.click('[data-mv-filter="opname"]');
  list = await rows();
  ok(list.filter(t => !t.startsWith('#')).every(t => t.startsWith('opname|')) && list.filter(t => t.startsWith('#')).length >= 1
    && await aw.getAttribute('[data-mv-filter="opname"]', 'aria-pressed') === 'true', 'Chip "Opname": hanya stok opname; judul tanggal tanpa baris ikut tersembunyi');
  await aw.click('[data-mv-filter=""]');
  ok((await rows()).length === list.length || (await rows()).length > list.length, 'Chip "Semua" menampilkan kembali semuanya');

  // ---------------------------------------------------------------- muat lebih banyak
  const before = await aw.locator('[data-mv]').count();
  const lastId = await aw.getAttribute('[data-mv-more]', 'data-before');
  await aw.click('[data-mv-more]');
  await aw.waitForFunction(n => document.querySelectorAll('[data-mv]').length > n, before);
  const after = await aw.$$eval('[data-mv]', ls => ls.map(l => +l.dataset.mvId));
  const days = await aw.$$eval('[data-mv-day]', ls => ls.map(l => l.dataset.mvDay));
  ok(after.length === before + 20 && new Set(after).size === after.length && after.slice(0, before).includes(+lastId), `"Muat lebih banyak": +20 pergerakan lebih lama, tanpa dobel (${before} → ${after.length})`);
  ok(new Set(days).size === days.length, 'Tanggal yang berlanjut ke halaman berikutnya tidak diulang judulnya');
  const kanya = await login('kanya.tl@primaderma.id');
  const out = await kanya.evaluate(async u => (await fetch(u, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })).status, B + '/stok/riwayat?toko=' + sql("SELECT id FROM stores WHERE kota_id <> 4 LIMIT 1") + '&sebelum=0');
  ok(out === 404, 'Team Leader: riwayat toko di luar kotanya → 404');

  // ---------------------------------------------------------------- surat permohonan diterima → rujukan surat
  const surat = sql(`SELECT r.id FROM stock_requests r WHERE r.status = 'Disetujui' AND r.jalur = 'jual' AND r.diterima_pada IS NULL AND r.store_id = ${STORE} LIMIT 1`);
  if (surat) {
    const item = sql(`SELECT i.produk_id FROM stock_request_items i JOIN products p ON p.id = i.produk_id WHERE i.request_id = ${surat} AND p.jenis = 'Jual' LIMIT 1`);
    const lines = Object.fromEntries(sql(`SELECT id FROM stock_request_items WHERE request_id = ${surat}`).split(/\s+/).filter(Boolean).map(i => [`items[${i}][kondisi]`, 'Sesuai']));
    r = await api(aw, 'permohonan/terima/' + surat, lines);   // penerimaan surat (migrasi 046) → barang masuk merujuk surat
    await aw.goto(B + '/stok?toko=' + STORE); await aw.click('[data-movements-panel] summary');
    const nomor = sql(`SELECT nomor FROM stock_requests WHERE id = ${surat}`);
    ok(r.ok && (await aw.textContent('[data-mv-list]')).includes('Surat ' + nomor), `Penerimaan surat → barang masuk dengan rujukan "Surat ${nomor}"`);
  } else ok(true, 'Tidak ada surat Produk Jual yang menunggu diterima di toko uji (lewati)');

  // ---------------------------------------------------------------- HP
  const hp = await login('rina.admin@primaderma.id', { width: 390, height: 844 });
  await hp.goto(B + '/stok?toko=' + STORE);
  await hp.click('[data-movements-panel] summary');
  const chipsTop = await hp.$$eval('[data-mv-filter]', cs => new Set(cs.map(c => Math.round(c.getBoundingClientRect().top))).size);
  ok(chipsTop === 1, 'HP: chip saring jenis muat satu baris');
  await hp.evaluate(AXE);
  const v = await hp.evaluate(async () => (await axe.run('[data-movements-panel]', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
  ok(v.length === 0 && await hp.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'axe riwayat + tanpa geser horizontal (HP): ' + (v.join(', ') || '0 pelanggaran'));

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

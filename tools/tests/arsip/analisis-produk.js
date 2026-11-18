// Analisis kulit — produk Primaderma yang dipakai customer + tanggal beli (migrasi 035): validasi (hanya produk Jual aktif,
// tanggal wajib & tidak di masa depan, produk sama digabung), saran dari pembelian LogBook & analisis sebelumnya di form impor,
// tampilan di hasil (tunggal & Lama vs Baru), dan ikut terhapus bersama pemeriksaannya.
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };
const METRICS = ['pores', 'wrinkles', 'hidden_wrinkles', 'pigmentation', 'melanin', 'red', 'brown', 'sebum', 'porphyrin', 'skin_tone', 'radiance'];
const HP = '081299990077';

function payload(over) {
  const d = { no_hp: HP, nama_customer: 'Uji Produk Dipakai', gender: 'Perempuan', tipe_kulit: 'Kering', persetujuan: '1', tanggal_pemeriksaan: '2026-10-20',
    usia_kulit: '25', tipe_kulit_mesin: 'Kering', kemerahan: '2', jerawat: '1', kelembapan_total: '14', kelembapan_t: '23', kelembapan_u: '4', fitzpatrick: '3', lingkar_hitam: '1', pdf_sha256: '' };
  METRICS.forEach((k, i) => { d[`metrik[${k}][rata_rata]`] = String(10 + i); d[`metrik[${k}][status]`] = k === 'sebum' ? 'Kering' : 'Baik'; });
  return Object.assign(d, over || {});
}

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, vp) {
    const p = await (await browser.newContext({ viewport: vp || { width: 1280, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    p.on('console', m => { if (m.type() === 'error' && /Content Security Policy/.test(m.text())) errors.push('CSP: ' + m.text()); });
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForURL(/dashboard/);
    return p;
  }
  const save = (p, data) => p.evaluate(async ([d, metrics]) => {
    const blob = await new Promise(r => { const c = document.createElement('canvas'); c.width = 300; c.height = 400; c.getContext('2d').fillRect(0, 0, 300, 400); c.toBlob(r, 'image/webp', 0.8); });
    metrics.forEach(k => { d['foto[' + k + ']'] = new File([blob], k + '.webp', { type: 'image/webp' }); });
    return api('analisis-kulit/simpan', d);
  }, [data, METRICS]);
  const axe = async p => { await p.evaluate(AXE); return p.evaluate(async () => (await axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' '))); };
  const jual = sql("SELECT GROUP_CONCAT(id ORDER BY id) FROM (SELECT id FROM products WHERE jenis = 'Jual' AND status_aktif = 1 ORDER BY id LIMIT 3) x").split(',');
  const tester = sql("SELECT id FROM products WHERE jenis = 'Tester' AND status_aktif = 1 LIMIT 1");
  const name = id => sql(`SELECT nama_produk FROM products WHERE id = ${id}`);

  const ba = await login('ayu.ba@primaderma.id');
  await ba.goto(B + '/analisis-kulit/tambah');

  // ---------------------------------------------------------------- validasi
  let r = await save(ba, payload({ 'produk[0][produk_id]': jual[0], 'produk[0][tanggal_beli]': '' }));
  ok(!r.ok && r.errors && /Tanggal beli/.test(r.errors['produk[0][tanggal_beli]'] || ''), 'Produk tanpa tanggal beli ditolak (error di kolomnya)');
  r = await save(ba, payload({ 'produk[3][produk_id]': jual[0], 'produk[3][tanggal_beli]': '2099-01-01' }));
  ok(!r.ok && r.errors && r.errors['produk[3][tanggal_beli]'], 'Tanggal beli di masa depan ditolak');
  r = await save(ba, payload({ 'produk[0][produk_id]': tester, 'produk[0][tanggal_beli]': '2026-10-01' }));
  ok(!r.ok && /tidak ditemukan atau nonaktif/.test(r.message), 'Produk selain Produk Jual (tester) ditolak');
  ok(sql('SELECT COUNT(*) FROM skin_analyses') === '0' && sql('SELECT COUNT(*) FROM skin_analysis_products') === '0', 'Kiriman yang ditolak tidak menyimpan apa pun');

  // ---------------------------------------------------------------- simpan
  r = await save(ba, payload({ tanggal_pemeriksaan: '2026-09-01', pdf_sha256: 'b'.repeat(64),
    'produk[0][produk_id]': jual[0], 'produk[0][tanggal_beli]': '2026-08-01', 'produk[1][produk_id]': jual[0], 'produk[1][tanggal_beli]': '2026-08-15' }));
  const idA = sql('SELECT MAX(id) FROM skin_analyses');
  ok(r.ok && sql(`SELECT GROUP_CONCAT(CONCAT(produk_id, ':', tanggal_beli)) FROM skin_analysis_products WHERE analysis_id = ${idA}`) === `${jual[0]}:2026-08-15`,
    'Produk yang sama dua kali digabung (tanggal beli terbaru)');
  r = await save(ba, payload({ pdf_sha256: 'c'.repeat(64), 'produk[0][produk_id]': jual[0], 'produk[0][tanggal_beli]': '2026-08-15', 'produk[1][produk_id]': jual[1], 'produk[1][tanggal_beli]': '2026-10-01',
    'produk[2][produk_id]': '', 'produk[2][tanggal_beli]': '' }));
  const idB = sql('SELECT MAX(id) FROM skin_analyses');
  ok(r.ok && sql(`SELECT COUNT(*) FROM skin_analysis_products WHERE analysis_id = ${idB}`) === '2', 'Pemeriksaan kedua: 2 produk tersimpan, baris kosong diabaikan');
  r = await save(ba, payload({ no_hp: '081299990078', nama_customer: 'Tanpa Produk', pdf_sha256: 'd'.repeat(64) }));
  const idC = sql('SELECT MAX(id) FROM skin_analyses');
  ok(r.ok && sql(`SELECT COUNT(*) FROM skin_analysis_products WHERE analysis_id = ${idC}`) === '0', 'Tanpa produk tetap bisa disimpan (opsional)');

  // ---------------------------------------------------------------- tampilan hasil
  await ba.goto(B + '/analisis-kulit/lihat/' + idB);
  const one = await ba.locator('[data-analysis-products]').innerText();
  ok(await ba.locator('[data-products-of="baru"] [data-used-product]').count() === 2 && /dipakai ±19 hari sebelum cek/.test(one) && /dipakai ±66 hari sebelum cek/.test(one),
    'Hasil: kartu "Produk yang dipakai" berisi 2 produk + lama pemakaian sampai tanggal cek');
  ok(await ba.locator('[data-analysis-products]').count() === 1 && await ba.locator('[data-products-of]').count() === 1, 'Tanpa pembanding: satu kartu produk, satu daftar');
  await Promise.all([ba.waitForURL(/banding=/), ba.selectOption('#banding', idA)]);
  ok(await ba.locator('[data-products-of="lama"] [data-used-product]').count() === 1 && await ba.locator('[data-products-of="baru"] [data-used-product]').count() === 2
    && /Lama · 1 Sep/i.test(await ba.locator('[data-analysis-products]').innerText()), 'Bandingkan: produk Lama (1) vs Baru (2) berdampingan');
  const v1 = await axe(ba);
  ok(v1.length === 0, 'axe hasil + produk (lama vs baru): ' + (v1.join(', ') || '0 pelanggaran'));
  await ba.goto(B + '/analisis-kulit/lihat/' + idC);
  ok(await ba.locator('[data-analysis-products]').count() === 0, 'Pemeriksaan tanpa produk: kartu produk tidak ditampilkan');

  // ---------------------------------------------------------------- saran di form impor
  const look = await ba.evaluate(hp => fetch('/index.php/analisis-kulit/cari_customer?hp=' + hp, { headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(x => x.json()), HP);
  ok(JSON.stringify(look.customer.produk.map(p => p.id + ':' + p.tanggal)) === JSON.stringify([jual[1] + ':2026-10-01', jual[0] + ':2026-08-15']), 'Saran: produk dari analisis sebelumnya, tanggal beli terakhir, terbaru dulu');
  const lb = sql(`SELECT CONCAT(c.no_hp, '|', p.id, '|', MAX(l.tanggal)) FROM logbook_items li JOIN logbooks l ON l.id = li.logbook_id JOIN customers c ON c.id = l.customer_id
    JOIN products p ON p.id = li.produk_id AND p.jenis = 'Jual' AND p.status_aktif = 1 WHERE li.jenis_item = 'Purchase' GROUP BY c.no_hp, p.id ORDER BY MAX(l.tanggal) DESC LIMIT 1`).split('|');
  const lbLook = await ba.evaluate(hp => fetch('/index.php/analisis-kulit/cari_customer?hp=' + hp, { headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(x => x.json()), lb[0]);
  ok(lbLook.customer.produk.some(p => String(p.id) === lb[1] && p.tanggal === lb[2]), 'Saran: produk yang pernah dibeli lewat LogBook + tanggal pembelian terakhir');

  await ba.setViewportSize({ width: 390, height: 844 });
  await ba.goto(B + '/analisis-kulit/tambah');
  await ba.evaluate(() => { document.querySelector('[data-analysis-form]').hidden = false; });
  ok(await ba.isVisible('[data-product-empty]') && await ba.locator('[data-product-row]').count() === 0 && await ba.isHidden('[data-product-suggest]'), 'Form: langkah produk kosong, tanpa saran sebelum customer dikenali');
  await ba.fill('[data-phone]', HP);
  await ba.waitForSelector('[data-product-suggest]:not(.hidden) [data-suggest]', { timeout: 10000 });
  ok(await ba.locator('[data-suggest]').count() === 2, 'Customer lama dikenali → 2 saran produk muncul');
  await ba.click(`[data-suggest="${jual[0]}"]`);
  const row = ba.locator('[data-product-row]').first();
  ok(await row.locator('[data-product]').inputValue() === jual[0] && await row.locator('[data-product-date]').inputValue() === '2026-08-15' && await ba.locator('[data-suggest]').count() === 1,
    'Ketuk saran → baris terisi produk & tanggal beli; saran itu hilang dari daftar');
  await ba.click('[data-product-add]');
  const second = ba.locator('[data-product-row]').nth(1);
  ok(await second.locator(`[data-product] option[value="${jual[0]}"]`).isDisabled(), 'Produk yang sudah dipilih tidak bisa dipilih lagi di baris lain');
  const short = name(jual[2]).replace(/^PRIMADERMA\s+/i, '');
  await second.locator('[role=combobox]').fill(short.slice(0, 12));
  await ba.waitForTimeout(200);
  const listbox = second.locator('[role=listbox]');
  ok(await listbox.locator('[role=option]:not([aria-disabled=true])').count() >= 1 && (await listbox.innerText()).includes(short.slice(0, 12)), 'Pilihan produk bisa dicari dengan mengetik (nama ringkas, tanpa "PRIMADERMA")');
  await second.locator('[role=combobox]').fill('zzzqqq');
  await ba.waitForTimeout(200);
  ok(/Tidak ditemukan/.test(await listbox.innerText()), 'Pencarian tanpa hasil: "Tidak ditemukan"');
  const v2 = await axe(ba);
  ok(v2.length === 0, 'axe form impor + baris produk (HP): ' + (v2.join(', ') || '0 pelanggaran'));
  ok(await ba.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'HP (390 px): tanpa geser horizontal');
  await ba.keyboard.press('Escape');
  await second.locator('[data-product-remove]').click();
  ok(await ba.locator('[data-product-row]').count() === 1, 'Hapus baris produk');
  ok(await ba.$eval('[data-product-row] [data-product]', s => /^produk\[\d+\]\[produk_id\]$/.test(s.name)) && await ba.$eval('[data-product-row] [data-product-date]', d => /^produk\[\d+\]\[tanggal_beli\]$/.test(d.name)),
    'Nama field baris produk sesuai yang dibaca server');

  // ---------------------------------------------------------------- hapus pemeriksaan → produknya ikut terhapus
  const admin = await login('rina.admin@primaderma.id');
  const del = await admin.evaluate(u => api(u, {}), 'analisis-kulit/hapus/' + idA);
  ok(del.ok && sql(`SELECT COUNT(*) FROM skin_analysis_products WHERE analysis_id = ${idA}`) === '0' && sql(`SELECT COUNT(*) FROM skin_analysis_products WHERE analysis_id = ${idB}`) === '2',
    'Hapus pemeriksaan: produk yang dipakai ikut terhapus, pemeriksaan lain tetap');
  const blocked = await admin.evaluate(u => api(u, {}), 'master/hapus/produk/' + jual[1]);
  ok(!blocked.ok && /analisis kulit|item LogBook|riwayat stok|surat permohonan/.test(blocked.message), 'Produk yang dipakai di analisis tidak bisa dihapus dari master — ' + blocked.message);

  ok(errors.length === 0, 'Tanpa error JS / pelanggaran CSP: ' + (errors.join(' | ') || '0'));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

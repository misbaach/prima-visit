const env = require('../lib/env');
const fs = require('fs');
const B = env.BASE + '/index.php';
const AXE = env.axe();
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, vp) {
    const p = await (await browser.newContext({ viewport: vp || { width: 1366, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForURL(/dashboard/);
    return p;
  }
  // Revisi UI 25 Des 2026: chip status diganti kelompok Perlu perhatian → Belum diisi / Belum dicek → "n produk aman" (dilipat)
  const st = p => p.evaluate(() => ({
    jenis: document.querySelector('[data-filter-jenis][aria-pressed=true]').dataset.filterJenis,
    open: document.querySelector('[data-safe-toggle]').getAttribute('aria-expanded') === 'true',
    q: document.querySelector('[data-filter-q]').value,
    result: document.querySelector('[data-result]').textContent,
    clear: !document.querySelectorAll('[data-filter-clear]')[0].classList.contains('hidden'),
  }));
  const visible = p => p.$$eval('#stock-table [data-row]', rs => rs.filter(r => r.offsetParent !== null).map(r => ({ id: r.dataset.produk, j: r.dataset.fJenis, s: r.dataset.fStatus, a: r.dataset.fPerhatian, g: r.dataset.fGroup, q: r.dataset.fQ })));
  const groupOf = (p, id) => p.$eval(`[data-row][data-produk="${id}"]`, r => r.dataset.fGroup + '|' + r.closest('[data-stock-group]').dataset.stockGroup);
  const mark = p => p.evaluate(() => { window.__noReload = 1; });
  const notReloaded = p => p.evaluate(() => window.__noReload === 1);
  const submit = async (p, sel) => { const [r] = await Promise.all([p.waitForResponse(x => /stok\/(simpan|kondisi_tester)/.test(x.url())), p.click(sel)]); await p.waitForTimeout(200); return (await r.json()).ok; };
  const nJual = +sql("SELECT COUNT(*) FROM products WHERE status_aktif=1 AND jenis='Jual'");
  const nTester = +sql("SELECT COUNT(*) FROM products WHERE status_aktif=1 AND jenis='Tester'");
  const safeCount = p => p.$eval('[data-stock-group="aman"] [data-group-count]', e => +e.textContent);

  const aw = await login('rina.admin@primaderma.id', { width: 390, height: 844 });
  const store = env.lastStore(10); // toko bawaan BA Ayu
  await aw.goto(B + '/stok?toko=' + store);
  let s = await st(aw);
  let vs = await visible(aw);
  const nSafe = await safeCount(aw);
  ok(s.jenis === 'Jual' && !s.open && s.result.startsWith(nJual + ' produk jual') && !s.clear && vs.length + nSafe === nJual && vs.every(r => r.j === 'Jual' && r.g !== 'aman'),
    `Admin: tab awal "Produk jual" — ${vs.length} yang perlu perhatian / belum diisi tampil, ${nSafe} produk aman dilipat, tanpa "Hapus filter"`);
  ok(await aw.locator('[data-filter-jenis=""]').count() === 0, 'Tab "Semua" dihapus: produk jual (stok) dan tester (kondisi) tidak dicampur');
  const tabCounts = await aw.$$eval('[data-filter-jenis]', bs => bs.map(b => b.dataset.filterJenis + '=' + b.querySelector('[data-count]').textContent));
  const nSample = +sql("SELECT COUNT(*) FROM products WHERE status_aktif=1 AND jenis='Sample'");
  ok(tabCounts.join(',') === `Jual=${nJual},Sample=${nSample},Tester=${nTester}`, `Jumlah per tab sesuai data (${tabCounts.join(', ')})`);
  ok(await aw.locator('[data-filter-status], [data-status-group]').count() === 0 && (await aw.textContent('[data-safe-toggle]')).replace(/\s+/g, ' ').trim() === `${nSafe} produk aman`,
    'Tanpa chip status: kelompok "Perlu perhatian · n", lalu tombol "n produk aman"');
  ok(await aw.locator('#stock-table [data-row] [data-modal-open="#stock-modal"], #stock-modal, [data-min-legend]').count() === 0 && await aw.locator('[data-row][data-f-jenis=Jual] [data-stock-meta]').count() === nJual
    && /^Batas min\. \d+ · laku \d+ minggu ini$/.test((await aw.textContent('[data-row][data-f-jenis=Jual] [data-stock-meta]')).trim()),
    'Kartu produk jual tanpa tombol per baris (teks "Batas min. n · laku n minggu ini")');
  await aw.click('[data-safe-toggle]');
  ok((await st(aw)).open && (await visible(aw)).length === nJual, 'Ketuk "n produk aman" → semua produk jual tampil');
  // Data uji bisa semua aman: urutan & tinggi kartu dicek setelah kelompok aman dibuka
  const rank = { perhatian: 0, belum: 1, aman: 2 };
  const order = (await visible(aw)).map(r => rank[r.g]);
  ok(order.every((g, i) => !i || g >= order[i - 1]), `Urutan: perlu perhatian → belum diisi → aman (${order.filter(g => g === 0).length} perlu perhatian)`);
  const h = await aw.$$eval('#stock-table [data-row]', rs => { const v = rs.filter(r => r.offsetParent !== null); return v.reduce((a, r) => a + r.getBoundingClientRect().height, 0) / v.length; });
  ok(h < 95, `Kartu ringkas di HP: rata-rata ${Math.round(h)} px/kartu`);

  await aw.evaluate(() => window.scrollTo(0, 1600)); await aw.waitForTimeout(200);
  const stickyTop = await aw.$eval('[data-stock-filters]', el => Math.round(el.getBoundingClientRect().top));
  ok(stickyTop === 64 && await aw.isVisible('[data-filter-q]'), `Saat digulir, tab & kotak cari tetap terlihat (menempel di ${stickyTop} px, tepat di bawah topbar)`);

  await aw.fill('[data-filter-q]', 'sunscreen'); await aw.waitForTimeout(250);
  vs = await visible(aw);
  s = await st(aw);
  const nSun = +sql("SELECT COUNT(*) FROM products WHERE status_aktif=1 AND jenis='Jual' AND LOWER(nama_produk) LIKE '%sunscreen%'");
  ok(vs.length === nSun && vs.every(r => r.q.includes('sunscreen')) && s.clear && /q=sunscreen/.test(aw.url()) && s.result === `Menampilkan ${nSun} dari ${nJual} produk jual`,
    `Cari "sunscreen": ${nSun} produk, URL menyimpan pencarian, "Hapus filter" muncul`);
  const kode = sql("SELECT kode_barang FROM products WHERE status_aktif=1 AND jenis='Jual' ORDER BY id LIMIT 1");
  await aw.fill('[data-filter-q]', kode.toLowerCase()); await aw.waitForTimeout(250);
  ok((await visible(aw)).length >= 1 && (await visible(aw))[0].q.startsWith(kode.toLowerCase()), `Cari kode barang "${kode.toLowerCase()}" (huruf kecil) menemukan produknya`);
  const tCount = await aw.$eval('[data-filter-jenis=Tester] [data-count]', e => +e.textContent);
  ok(tCount === +sql(`SELECT COUNT(*) FROM products WHERE status_aktif=1 AND jenis='Tester' AND LOWER(CONCAT(kode_barang,' ',nama_produk)) LIKE '%${kode.toLowerCase()}%'`), 'Jumlah di tab ikut pencarian');
  await aw.fill('[data-filter-q]', 'zzz-tidak-ada'); await aw.waitForTimeout(250);
  ok(await aw.isVisible('[data-empty-row]') && /kata "zzz-tidak-ada"/.test(await aw.textContent('[data-empty-text]')), 'Pencarian tanpa hasil: pesan menyebut kata yang dicari + tombol "Hapus filter"');
  await aw.click('[data-empty-row] [data-filter-clear]');
  s = await st(aw);
  ok(s.q === '' && s.jenis === 'Jual' && !s.clear && (await visible(aw)).length === nJual && !/q=|status=/.test(aw.url())
    && await aw.evaluate(() => document.activeElement.matches('[data-filter-q]')), '"Hapus filter": pencarian kosong, tab & lipatan tetap, fokus ke kotak cari');

  await aw.click('[data-filter-jenis=Tester]');
  s = await st(aw);
  vs = await visible(aw);
  ok(s.jenis === 'Tester' && !s.open && vs.every(r => r.j === 'Tester' && r.g !== 'aman') && (await aw.textContent('[data-stock-group="aman"] [data-group-label]')) === 'tester baik',
    'Pindah ke tab Tester: lipatan kembali tertutup ("n tester baik"), yang perlu perhatian & belum dicek tampil');
  await aw.click('[data-filter-jenis=Jual]');

  // Barang masuk & stok opname kini di halaman isian massal (diuji di stok-massal.js); riwayat & toko lain dilipat
  ok((await aw.getAttribute('[data-batch-link="penyesuaian"]', 'href')).endsWith('/stok/penyesuaian?toko=' + store),
    'Tombol "Hitung ulang stok" membuka halaman isian banyak produk untuk toko ini');
  ok(await aw.$eval('[data-movements-panel]', d => !d.open) && await aw.isHidden('[data-stock-movements]'), 'Riwayat pergerakan dilipat (tertutup) secara bawaan');
  const pageH = await aw.evaluate(() => document.documentElement.scrollHeight);
  ok(pageH < 4200, `Halaman Stok di HP tidak terlalu panjang (${pageH} px)`);
  await aw.click('[data-movements-panel] summary');
  ok(await aw.isVisible('[data-stock-movements]') && await aw.locator('[data-stock-movements] li').count() > 0, 'Ketuk "Riwayat Pergerakan Stok" → daftar terbuka');
  sql(`UPDATE store_stocks SET stok=3 WHERE store_id=${store} AND produk_id=2`);
  await aw.goto(B + '/stok?toko=' + store + '&status=Menipis');
  ok(!(await st(aw)).open && (await visible(aw)).some(r => r.id === '2' && r.g === 'perhatian'), 'Tautan lama ?status=Menipis → produk menipis di "Perlu perhatian"');

  const bat = await login('ayu.ba@primaderma.id', { width: 390, height: 844 });
  await bat.goto(B + '/stok');
  s = await st(bat);
  vs = await visible(bat);
  ok(s.jenis === 'Tester' && vs.length + await safeCount(bat) === nTester && !/jenis=/.test(bat.url()), 'BA: tab awal "Tester" di toko terakhirnya (tugasnya = catat kondisi tester)');
  const bad = vs.find(r => r.a === '1');
  await mark(bat);
  await bat.click(`[data-row][data-produk="${bad.id}"] [data-modal-open="#tester-modal"]`);
  await bat.locator('#tester-modal label', { hasText: 'Masih banyak' }).click();
  await bat.locator('#tester-modal fieldset').nth(1).locator('label', { hasText: /^\s*Baik\s*$/ }).click();
  await bat.locator('#tester-modal fieldset').nth(2).locator('label', { hasText: /^\s*Baik\s*$/ }).click();
  await submit(bat, '#tester-modal button[type=submit]');
  ok(await notReloaded(bat) && await groupOf(bat, bad.id) === 'aman|aman' && sql(`SELECT CONCAT(isi,wadah,kualitas) FROM tester_conditions WHERE store_id=${store} AND produk_id=${bad.id}`) === 'Masih banyakBaikBaik',
    'Kondisi tester disimpan tanpa reload; tester yang kini baik pindah ke kelompok "tester baik"');
  ok((await bat.textContent(`[data-row][data-produk="${bad.id}"] [data-kondisi]`)).includes('Isi: Masih banyak'), 'Chip kondisi di kartu langsung diperbarui');
  const other = sql(`SELECT id FROM stores WHERE status_aktif = 1 AND id <> ${store} AND kota_id = (SELECT kota_id FROM stores WHERE id = ${store}) LIMIT 1`);   // BA: baris toko hari ini (tanpa dropdown)
  await bat.goto(B + '/stok?toko=' + other);
  ok((await st(bat)).jenis === 'Tester' && await bat.locator('[data-modal-open="#tester-modal"]').count() > 0,
    'BA di toko lain sekotanya juga bisa mencatat kondisi tester (tanpa jadwal)');
  const foreign = sql("SELECT id FROM stores WHERE status_aktif = 1 AND kota_id <> (SELECT kota_id FROM users WHERE id = 10) LIMIT 1");
  const tcOf = () => sql(`SELECT IFNULL(MAX(CONCAT(isi, dicatat_pada)), '-') FROM tester_conditions WHERE store_id=${foreign} AND produk_id=${bad.id}`);
  const tc0 = tcOf();
  const rej = await bat.evaluate(d => api('stok/kondisi_tester', d), { store_id: foreign, produk_id: bad.id, isi: 'Masih banyak', wadah: 'Baik', kualitas: 'Baik' });
  ok(!rej.ok && tcOf() === tc0, 'Kondisi tester di toko kota lain ditolak server (data tidak berubah)');

  await aw.fill('[data-filter-q]', 'serum'); await aw.waitForTimeout(250);
  await aw.reload();
  s = await st(aw);
  ok(s.jenis === 'Jual' && s.q === 'serum', 'Refresh: tab dan pencarian tetap (dari URL)');
  const otherAw = await aw.$eval('#pilih-toko', x => [...x.options].find(o => !o.selected).value);
  await Promise.all([aw.waitForNavigation(), aw.selectOption('#pilih-toko', otherAw)]);
  s = await st(aw);
  ok(s.q === 'serum' && new URL(aw.url()).searchParams.get('toko') === otherAw, 'Ganti toko: pencarian tetap');
  await aw.goBack();
  ok((await st(aw)).q === 'serum', 'Tombol Back: pencarian tetap');
  await aw.goto(B + '/stok');
  s = await st(aw);
  ok(s.jenis === 'Jual' && !s.open && s.q === '' && !s.clear, 'Buka Stok dari menu: kembali ke tab awal tanpa filter');

  const ba = await login('ayu.ba@primaderma.id', { width: 390, height: 844 });
  await ba.goto(B + '/dashboard');
  const more = await ba.$$eval('[data-stok-perhatian] a[href*="status=perhatian"]', as => as.map(a => a.href));
  if (more.length) {
    await ba.goto(more[0]);
    ok(!(await st(ba)).open && (await visible(ba)).every(r => r.g !== 'aman'), '"Selengkapnya" dari dashboard: yang perlu perhatian tampil, produk aman dilipat');
  }
  await aw.goto(B + '/stok?jenis=Jual&perhatian=1');
  ok(!(await st(aw)).open && (await st(aw)).jenis === 'Jual', 'Tautan lama ?perhatian=1 tetap didukung');
  await aw.goto(B + '/stok?jenis=<script>&status=Rusak&q=<b>x</b>');
  s = await st(aw);
  ok(s.jenis === 'Jual' && s.q === '<b>x</b>' && await aw.locator('main b:text("x")').count() === 0, 'Nilai filter tidak dikenal diabaikan; teks cari tampil sebagai teks');

  await aw.goto(B + '/stok?toko=' + store);
  await aw.evaluate(AXE);
  let v = await aw.evaluate(async () => (await axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
  ok(v.length === 0, 'axe (HP): 0 pelanggaran' + (v.length ? ' — ' + v.join(', ') : ''));

  const adm = await login('rina.admin@primaderma.id');
  await adm.goto(B + '/stok?toko=1&status=Aman');   // status=Aman → lipatan "produk aman" terbuka (halaman cukup panjang)
  await adm.evaluate(() => window.scrollTo(0, 900)); await adm.waitForTimeout(150);
  ok(await adm.$eval('[data-stock-filters]', el => Math.round(el.getBoundingClientRect().top)) === 64, 'Desktop: bilah filter juga menempel saat digulir');
  await adm.evaluate(AXE);
  v = await adm.evaluate(async () => (await axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
  ok(v.length === 0, 'axe (desktop): 0 pelanggaran' + (v.length ? ' — ' + v.join(', ') : ''));

  console.log('\nJS errors: ' + (errors.length ? errors.join('\n') : 'none'));
  if (errors.length) failures++;
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

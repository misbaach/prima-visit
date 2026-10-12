// Uji Stok Toko (v15): tab Produk jual / Tester (tanpa "Semua"), status per jenis, pencarian kode/nama, bilah filter menempel,
// baris ringkas & urut "perlu perhatian" dulu, simpan tanpa reload (baris yang berubah ditahan), filter bertahan di URL, reset dari menu
const { chromium } = require('playwright-core');
const env = require('../lib/env');
const fs = require('fs');
const B = env.BASE + '/index.php';
const AXE = env.axe();
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await chromium.launch(env.browserOptions());
  const errors = [];
  async function login(email, vp) {
    const p = await (await browser.newContext({ viewport: vp || { width: 1366, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForURL(/dashboard/);
    return p;
  }
  const st = p => p.evaluate(() => {
    const chip = document.querySelector('[data-status-group]:not(.hidden) [data-filter-status][aria-pressed=true]');
    return {
      jenis: document.querySelector('[data-filter-jenis][aria-pressed=true]').dataset.filterJenis,
      status: chip ? chip.dataset.filterStatus : null,
      q: document.querySelector('[data-filter-q]').value,
      result: document.querySelector('[data-result]').textContent,
      clear: !document.querySelectorAll('[data-filter-clear]')[0].classList.contains('hidden'),
    };
  });
  const visible = p => p.$$eval('#stock-table [data-row]:not(.hidden)', rs => rs.map(r => ({ id: r.dataset.produk, j: r.dataset.fJenis, s: r.dataset.fStatus, a: r.dataset.fPerhatian, q: r.dataset.fQ, pin: r.hasAttribute('data-pinned') })));
  const mark = p => p.evaluate(() => { window.__noReload = 1; });
  const notReloaded = p => p.evaluate(() => window.__noReload === 1);
  const submit = async (p, sel) => { const [r] = await Promise.all([p.waitForResponse(x => /stok\/(simpan|kondisi_tester)/.test(x.url())), p.click(sel)]); await p.waitForTimeout(200); return (await r.json()).ok; };
  const stokOf = (s, pr) => +sql(`SELECT stok FROM store_stocks WHERE store_id=${s} AND produk_id=${pr}`);
  const nJual = +sql("SELECT COUNT(*) FROM products WHERE status_aktif=1 AND jenis='Jual'");
  const nTester = +sql("SELECT COUNT(*) FROM products WHERE status_aktif=1 AND jenis='Tester'");

  /* ===== Admin Wilayah (HP) ===== */
  const aw = await login('fajar.aw@primaderma.id', { width: 390, height: 844 });
  const store = +sql('SELECT store_id FROM visits WHERE ba_id=10 AND tanggal=CURDATE()');
  await aw.goto(B + '/stok?toko=' + store);
  let s = await st(aw);
  let vs = await visible(aw);
  ok(s.jenis === 'Jual' && s.status === '' && s.result.startsWith(nJual + ' produk jual') && !s.clear && vs.length === nJual && vs.every(r => r.j === 'Jual'),
    `Admin Wilayah: tab awal "Produk jual" — hanya ${nJual} produk jual tampil (tester di tab sendiri), tanpa "Hapus filter"`);
  ok(await aw.locator('[data-filter-jenis=""]').count() === 0, 'Tab "Semua" dihapus: produk jual (stok) dan tester (kondisi) tidak dicampur');
  const tabCounts = await aw.$$eval('[data-filter-jenis]', bs => bs.map(b => b.dataset.filterJenis + '=' + b.querySelector('[data-count]').textContent));
  ok(tabCounts.join(',') === `Jual=${nJual},Tester=${nTester}`, `Jumlah per tab sesuai data (${tabCounts.join(', ')})`);
  const firstNonUrgent = vs.findIndex(r => r.a === '0');
  ok(vs.slice(firstNonUrgent).every(r => r.a === '0') && vs.slice(0, firstNonUrgent).every(r => r.a === '1'), `Urutan: ${firstNonUrgent} produk yang perlu perhatian di paling atas`);
  const h = await aw.$$eval('#stock-table [data-row]:not(.hidden)', rs => rs.reduce((a, r) => a + r.getBoundingClientRect().height, 0) / rs.length);
  ok(h < 95, `Baris ringkas di HP: rata-rata ${Math.round(h)} px/baris (sebelumnya ±195 px)`);
  const chipSum = await aw.$$eval('[data-status-group="Jual"] [data-filter-status]:not([data-filter-status=""]):not([data-filter-status=perhatian])', bs => bs.reduce((a, b) => a + +b.querySelector('[data-count]').textContent, 0));
  ok(chipSum === nJual && await aw.locator('[data-status-group="Tester"]:not(.hidden)').count() === 0, 'Chip status khusus produk jual (Habis+Menipis+Belum diisi+Aman = jumlah produk jual); chip tester tersembunyi');

  // Bilah filter menempel di bawah topbar saat digulir
  await aw.evaluate(() => window.scrollTo(0, 1600)); await aw.waitForTimeout(200);
  const stickyTop = await aw.$eval('[data-stock-filters]', el => Math.round(el.getBoundingClientRect().top));
  ok(stickyTop === 64 && await aw.isVisible('[data-filter-q]'), `Saat digulir, tab & kotak cari tetap terlihat (menempel di ${stickyTop} px, tepat di bawah topbar)`);

  // Pencarian kode / nama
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
  ok(s.q === '' && s.status === '' && s.jenis === 'Jual' && !s.clear && (await visible(aw)).length === nJual && !/q=|status=/.test(aw.url())
    && await aw.evaluate(() => document.activeElement.matches('[data-filter-q]')), '"Hapus filter": pencarian & status kosong, tab tetap, fokus ke kotak cari');

  await aw.click('[data-status-group]:not(.hidden) [data-filter-status=Menipis]');
  await aw.click('[data-filter-jenis=Tester]');
  s = await st(aw);
  ok(s.jenis === 'Tester' && s.status === '' && (await visible(aw)).every(r => r.j === 'Tester') && await aw.locator('[data-status-group="Tester"] [data-filter-status="Kurang baik"]').isVisible(),
    'Pindah ke tab Tester: status "Menipis" (khusus produk jual) dilepas, chip kondisi tester tampil');
  ok(await aw.isHidden('[data-min-legend]'), 'Keterangan garis batas minimum hanya di tab Produk jual');
  await aw.click('[data-status-group]:not(.hidden) [data-filter-status=perhatian]');
  await aw.click('[data-filter-jenis=Jual]');
  ok((await st(aw)).status === 'perhatian' && (await visible(aw)).every(r => r.a === '1'), '"Perlu perhatian" berlaku di kedua tab (tetap aktif saat pindah tab)');
  await aw.click('[data-status-group]:not(.hidden) [data-filter-status=""]');

  // Simpan stok tanpa reload — filter, posisi gulir, dan fokus tetap
  await mark(aw);
  vs = await visible(aw);
  const target = vs[vs.length - 1];
  const btn = aw.locator(`#stock-table [data-row][data-produk="${target.id}"] [data-modal-open="#stock-modal"][data-title="Barang Masuk"]`);
  await btn.scrollIntoViewIfNeeded();
  const scrollBefore = await aw.evaluate(() => scrollY);
  const awal = stokOf(store, target.id);
  const movBefore = sql(`SELECT COUNT(*) FROM stock_movements WHERE store_id=${store}`);
  await btn.click();
  await aw.fill('#sm-jumlah', '3');
  ok(await submit(aw, '#stock-modal button[type=submit]') && (await aw.getByText(/sekarang [0-9]+ pcs/).count()) > 0, 'Toast hasil simpan tampil');
  ok(await notReloaded(aw) && stokOf(store, target.id) === awal + 3, 'Simpan stok TANPA memuat ulang halaman; stok di DB +3');
  ok((await aw.textContent(`[data-row][data-produk="${target.id}"] .text-lg`)).trim() === String(awal + 3), 'Angka stok di baris langsung diperbarui');
  ok((await st(aw)).jenis === 'Jual' && (await visible(aw)).every(r => r.j === 'Jual'), 'Tab "Produk jual" tetap aktif setelah simpan');
  ok(Math.abs((await aw.evaluate(() => scrollY)) - scrollBefore) < 5, 'Posisi gulir tidak lompat ke atas');
  ok(await aw.evaluate(id => document.activeElement && document.activeElement.closest(`[data-produk="${id}"]`) !== null, target.id), 'Fokus kembali ke tombol + di baris yang diubah');
  ok(+movBefore + 1 === +sql(`SELECT COUNT(*) FROM stock_movements WHERE store_id=${store}`) && (await aw.locator('[data-stock-movements] li', { hasText: sql(`SELECT nama_produk FROM products WHERE id=${target.id}`) }).filter({ hasText: '+3' }).count()) > 0, 'Riwayat pergerakan langsung menampilkan entri baru (+3)');
  const jualQty = sql(`SELECT SUM(ss.stok) FROM store_stocks ss JOIN products p ON p.id=ss.produk_id AND p.jenis='Jual' AND p.status_aktif=1 WHERE ss.store_id=${store}`);
  ok((await aw.textContent('[data-stock-summary]')).replace(/\./g, '').includes(jualQty + ' pcs'), `Kartu ringkasan "Stok produk jual" ikut diperbarui (${jualQty})`);

  // Baris yang tidak lagi cocok filter ditahan + diberi tanda, hilang saat filter diubah
  sql(`UPDATE store_stocks SET stok=3 WHERE store_id=${store} AND produk_id=2`);
  await aw.reload();
  await aw.click('[data-status-group]:not(.hidden) [data-filter-status=Menipis]');
  const menipis = await visible(aw);
  const m = menipis[0];
  const min = +sql(`SELECT batas_stok_minimum FROM products WHERE id=${m.id}`);
  await aw.click(`[data-row][data-produk="${m.id}"] [data-modal-open="#stock-modal"][data-title="Barang Masuk"]`);
  await aw.fill('#sm-jumlah', String(min * 3));
  await submit(aw, '#stock-modal button[type=submit]');
  const row = (await visible(aw)).find(r => r.id === m.id);
  ok(row && row.s === 'Aman' && row.pin && (await aw.textContent(`[data-row][data-produk="${m.id}"] [data-pin-note]`)).includes('tidak cocok dengan filter'),
    'Filter "Menipis": produk yang jadi "Aman" setelah simpan TETAP tampil dengan keterangan (tidak menghilang tiba-tiba)');
  ok((await st(aw)).result === `Menampilkan ${menipis.length - 1} dari ${nJual} produk jual · 1 baru diperbarui`, 'Teks hasil memisahkan baris yang cocok dan baris yang baru diperbarui');
  await aw.click('[data-status-group]:not(.hidden) [data-filter-status=Habis]'); await aw.click('[data-status-group]:not(.hidden) [data-filter-status=Menipis]');
  ok(!(await visible(aw)).some(r => r.id === m.id), 'Setelah filter diubah, baris yang sudah Aman tidak tampil lagi di filter "Menipis"');

  /* ===== BA (HP): tab awal Tester di toko jadwalnya, kondisi tester tanpa reload ===== */
  const bat = await login('ayu.ba@primaderma.id', { width: 390, height: 844 });
  await bat.goto(B + '/stok');
  s = await st(bat);
  ok(s.jenis === 'Tester' && (await visible(bat)).length === nTester && !/jenis=/.test(bat.url()), 'BA di toko jadwalnya: tab awal "Tester" (tugasnya = catat kondisi tester)');
  await bat.click('[data-status-group]:not(.hidden) [data-filter-status=perhatian]');
  const bad = (await visible(bat))[0];
  await mark(bat);
  await bat.click(`[data-row][data-produk="${bad.id}"] [data-modal-open="#tester-modal"]`);
  await bat.locator('#tester-modal label', { hasText: 'Masih banyak' }).click();
  await bat.locator('#tester-modal fieldset').nth(1).locator('label', { hasText: /^\s*Baik\s*$/ }).click();
  await bat.locator('#tester-modal fieldset').nth(2).locator('label', { hasText: /^\s*Baik\s*$/ }).click();
  await submit(bat, '#tester-modal button[type=submit]');
  const r = (await visible(bat)).find(x => x.id === bad.id);
  ok(await notReloaded(bat) && r && r.a === '0' && r.pin && sql(`SELECT CONCAT(isi,wadah,kualitas) FROM tester_conditions WHERE store_id=${store} AND produk_id=${bad.id}`) === 'Masih banyakBaikBaik',
    'Kondisi tester disimpan tanpa reload; tester yang kini baik tetap tampil (ditahan) di filter "Perlu perhatian"');
  ok((await bat.textContent(`[data-row][data-produk="${bad.id}"] [data-kondisi]`)).includes('Isi: Masih banyak'), 'Chip kondisi di baris langsung diperbarui');
  const other = await bat.$eval('#pilih-toko', x => [...x.options].find(o => !o.selected).value);
  await bat.goto(B + '/stok?toko=' + other);
  ok((await st(bat)).jenis === 'Jual', 'BA di toko lain (hanya lihat): tab awal "Produk jual"');

  // Refresh / ganti toko / Back mempertahankan filter; buka dari menu = reset
  await aw.click('[data-status-group]:not(.hidden) [data-filter-status=Aman]');
  await aw.fill('[data-filter-q]', 'serum'); await aw.waitForTimeout(250);
  await aw.reload();
  s = await st(aw);
  ok(s.jenis === 'Jual' && s.status === 'Aman' && s.q === 'serum', 'Refresh: tab, status, dan pencarian tetap (dari URL)');
  const otherAw = await aw.$eval('#pilih-toko', x => [...x.options].find(o => !o.selected).value);
  await Promise.all([aw.waitForNavigation(), aw.selectOption('#pilih-toko', otherAw)]);
  s = await st(aw);
  ok(s.status === 'Aman' && s.q === 'serum' && new URL(aw.url()).searchParams.get('toko') === otherAw, 'Ganti toko: filter & pencarian tetap');
  await aw.goBack();
  ok((await st(aw)).q === 'serum', 'Tombol Back: filter tetap');
  await aw.goto(B + '/stok');
  s = await st(aw);
  ok(s.jenis === 'Jual' && s.status === '' && s.q === '' && !s.clear, 'Buka Stok dari menu: kembali ke tab awal tanpa filter');

  // Tautan dari dashboard BA & tautan lama
  const ba = await login('ayu.ba@primaderma.id', { width: 390, height: 844 });
  await ba.goto(B + '/dashboard');
  const more = await ba.$$eval('[data-stok-perhatian] a[href*="status=perhatian"]', as => as.map(a => a.href));
  if (more.length) {
    await ba.goto(more[0]);
    s = await st(ba);
    ok(s.status === 'perhatian' && (await visible(ba)).every(r => r.a === '1'), '"Selengkapnya" dari dashboard: chip "Perlu perhatian" aktif');
  }
  await aw.goto(B + '/stok?jenis=Jual&perhatian=1');
  ok((await st(aw)).status === 'perhatian', 'Tautan lama ?perhatian=1 tetap didukung');
  await aw.goto(B + '/stok?jenis=<script>&status=Rusak&q=<b>x</b>');
  s = await st(aw);
  ok(s.jenis === 'Jual' && s.status === '' && s.q === '<b>x</b>' && await aw.locator('main b:text("x")').count() === 0, 'Nilai filter tidak dikenal diabaikan; teks cari tampil sebagai teks');

  await aw.goto(B + '/stok?toko=' + store);
  await aw.evaluate(AXE);
  let v = await aw.evaluate(async () => (await axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
  ok(v.length === 0, 'axe (HP): 0 pelanggaran' + (v.length ? ' — ' + v.join(', ') : ''));

  /* ===== Admin Wilayah (desktop): simpan ke toko lain lewat form → reload, filter tetap ===== */
  const adm = await login('fajar.aw@primaderma.id');
  await adm.goto(B + '/stok?toko=1&status=Aman');
  await mark(adm);
  await adm.click('[data-modal-open="#stock-modal"][data-title="Barang Masuk"]:not([data-fill*=produk_id])');
  await adm.selectOption('#sm-toko', '2');
  await adm.selectOption('#sm-produk', sql("SELECT id FROM products WHERE jenis='Jual' AND status_aktif=1 LIMIT 1"));
  await adm.fill('#sm-jumlah', '2');
  await Promise.all([adm.waitForNavigation(), adm.click('#stock-modal button[type=submit]')]);
  s = await st(adm);
  ok(!(await notReloaded(adm)) && s.jenis === 'Jual' && s.status === 'Aman' && new URL(adm.url()).searchParams.get('toko') === '1', 'Menambah stok untuk toko LAIN: halaman dimuat ulang, filter & toko yang dilihat tetap');
  await mark(adm);
  const first = (await visible(adm))[0];
  await adm.click(`[data-row][data-produk="${first.id}"] [data-modal-open="#stock-modal"][data-title="Barang Masuk"]`);
  await adm.fill('#sm-jumlah', '1');
  await submit(adm, '#stock-modal button[type=submit]');
  ok(await notReloaded(adm) && (await st(adm)).jenis === 'Jual', 'Menambah stok di toko yang sedang dilihat: tanpa reload');
  await adm.evaluate(() => window.scrollTo(0, 900)); await adm.waitForTimeout(150);
  ok(await adm.$eval('[data-stock-filters]', el => Math.round(el.getBoundingClientRect().top)) === 64, 'Desktop: bilah filter juga menempel saat digulir');
  await adm.evaluate(AXE);
  v = await adm.evaluate(async () => (await axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
  ok(v.length === 0, 'axe (desktop, setelah update tanpa reload): 0 pelanggaran' + (v.length ? ' — ' + v.join(', ') : ''));

  console.log('\nJS errors: ' + (errors.length ? errors.join('\n') : 'none'));
  if (errors.length) failures++;
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

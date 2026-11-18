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

  const aw = await login('rina.admin@primaderma.id', { width: 390, height: 844 });
  const store = env.lastStore(10); // toko bawaan BA Ayu
  await aw.goto(B + '/stok?toko=' + store);
  let s = await st(aw);
  let vs = await visible(aw);
  ok(s.jenis === 'Jual' && s.status === '' && s.result.startsWith(nJual + ' produk jual') && !s.clear && vs.length === nJual && vs.every(r => r.j === 'Jual'),
    `Admin: tab awal "Produk jual" — hanya ${nJual} produk jual tampil (tester di tab sendiri), tanpa "Hapus filter"`);
  ok(await aw.locator('[data-filter-jenis=""]').count() === 0, 'Tab "Semua" dihapus: produk jual (stok) dan tester (kondisi) tidak dicampur');
  const tabCounts = await aw.$$eval('[data-filter-jenis]', bs => bs.map(b => b.dataset.filterJenis + '=' + b.querySelector('[data-count]').textContent));
  const nSample = +sql("SELECT COUNT(*) FROM products WHERE status_aktif=1 AND jenis='Sample'");
  ok(tabCounts.join(',') === `Jual=${nJual},Sample=${nSample},Tester=${nTester}`, `Jumlah per tab sesuai data (${tabCounts.join(', ')})`);
  const firstNonUrgent = vs.findIndex(r => r.a === '0');
  ok(vs.slice(firstNonUrgent).every(r => r.a === '0') && vs.slice(0, firstNonUrgent).every(r => r.a === '1'), `Urutan: ${firstNonUrgent} produk yang perlu perhatian di paling atas`);
  const h = await aw.$$eval('#stock-table [data-row]:not(.hidden)', rs => rs.reduce((a, r) => a + r.getBoundingClientRect().height, 0) / rs.length);
  ok(h < 95, `Baris ringkas di HP: rata-rata ${Math.round(h)} px/baris (sebelumnya ±195 px)`);
  const chips = await aw.$$eval('[data-status-group="Jual"] [data-filter-status]', bs => bs.map(b => [b.dataset.filterStatus, b.textContent.replace(/\d+/g, '').trim(), +b.querySelector('[data-count]').textContent]));
  const belumDiisi = vs.filter(r => r.s === 'Belum diisi').length;
  ok(chips.map(c => c[1]).join('|') === 'Semua|Perlu diisi|Aman' && chips[1][2] + chips[2][2] + belumDiisi === nJual && await aw.locator('[data-status-group="Tester"]:not(.hidden)').count() === 0,
    'Produk jual cukup 3 pilihan status: Semua · Perlu diisi (menipis/habis) · Aman; chip tester tersembunyi');
  ok(await aw.locator('#stock-table [data-row] [data-modal-open="#stock-modal"], #stock-modal, [data-min-legend]').count() === 0 && await aw.locator('[data-row][data-f-jenis=Jual] [data-stock-meta]').count() === nJual,
    'Baris produk jual tanpa tombol ikon per baris & tanpa bilah garis minimum (teks "Terjual 7 hari · batas min.")');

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
  ok(s.q === '' && s.status === '' && s.jenis === 'Jual' && !s.clear && (await visible(aw)).length === nJual && !/q=|status=/.test(aw.url())
    && await aw.evaluate(() => document.activeElement.matches('[data-filter-q]')), '"Hapus filter": pencarian & status kosong, tab tetap, fokus ke kotak cari');

  await aw.click('[data-status-group]:not(.hidden) [data-filter-status=Aman]');
  await aw.click('[data-filter-jenis=Tester]');
  s = await st(aw);
  ok(s.jenis === 'Tester' && s.status === '' && (await visible(aw)).every(r => r.j === 'Tester') && await aw.locator('[data-status-group="Tester"] [data-filter-status="Belum dicek"]').isVisible(),
    'Pindah ke tab Tester: status "Aman" (khusus produk jual) dilepas, chip kondisi tester tampil');
  await aw.click('[data-status-group]:not(.hidden) [data-filter-status=perhatian]');
  await aw.click('[data-filter-jenis=Jual]');
  ok((await st(aw)).status === 'perhatian' && (await visible(aw)).every(r => r.a === '1'), '"Perlu perhatian" berlaku di kedua tab (tetap aktif saat pindah tab)');
  await aw.click('[data-status-group]:not(.hidden) [data-filter-status=""]');

  // Barang masuk & stok opname kini di halaman isian massal (diuji di stok-massal.js); riwayat & toko lain dilipat
  ok((await aw.getAttribute('[data-batch-link="masuk"]', 'href')).endsWith('/stok/masuk?toko=' + store) && (await aw.getAttribute('[data-batch-link="opname"]', 'href')).endsWith('/stok/opname?toko=' + store),
    'Tombol "Barang masuk" & "Stok opname" membuka halaman isian banyak produk untuk toko ini');
  ok(await aw.$eval('[data-movements-panel]', d => !d.open) && await aw.isHidden('[data-stock-movements]'), 'Riwayat pergerakan dilipat (tertutup) secara bawaan');
  const pageH = await aw.evaluate(() => document.documentElement.scrollHeight);
  ok(pageH < 4200, `Halaman Stok di HP lebih pendek (${pageH} px; sebelumnya ±4.800 px)`);
  await aw.click('[data-movements-panel] summary');
  ok(await aw.isVisible('[data-stock-movements]') && await aw.locator('[data-stock-movements] li').count() > 0, 'Ketuk "Riwayat Pergerakan Stok" → daftar terbuka');
  sql(`UPDATE store_stocks SET stok=3 WHERE store_id=${store} AND produk_id=2`);
  await aw.goto(B + '/stok?toko=' + store + '&status=Menipis');
  ok((await st(aw)).status === 'perhatian' && (await visible(aw)).some(r => r.id === '2'), 'Tautan lama ?status=Menipis → "Perlu diisi"');

  const bat = await login('ayu.ba@primaderma.id', { width: 390, height: 844 });
  await bat.goto(B + '/stok');
  s = await st(bat);
  ok(s.jenis === 'Tester' && (await visible(bat)).length === nTester && !/jenis=/.test(bat.url()), 'BA: tab awal "Tester" di toko terakhirnya (tugasnya = catat kondisi tester)');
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
  const other = sql(`SELECT id FROM stores WHERE status_aktif = 1 AND id <> ${store} AND kota_id = (SELECT kota_id FROM stores WHERE id = ${store}) LIMIT 1`);   // BA: baris toko hari ini (tanpa dropdown)
  await bat.goto(B + '/stok?toko=' + other);
  ok((await st(bat)).jenis === 'Tester' && await bat.locator('[data-modal-open="#tester-modal"]').count() > 0,
    'BA di toko lain sekotanya juga bisa mencatat kondisi tester (tanpa jadwal)');
  const foreign = sql("SELECT id FROM stores WHERE status_aktif = 1 AND kota_id <> (SELECT kota_id FROM users WHERE id = 10) LIMIT 1");
  const tcOf = () => sql(`SELECT IFNULL(MAX(CONCAT(isi, dicatat_pada)), '-') FROM tester_conditions WHERE store_id=${foreign} AND produk_id=${bad.id}`);
  const tc0 = tcOf();
  const rej = await bat.evaluate(d => api('stok/kondisi_tester', d), { store_id: foreign, produk_id: bad.id, isi: 'Masih banyak', wadah: 'Baik', kualitas: 'Baik' });
  ok(!rej.ok && tcOf() === tc0, 'Kondisi tester di toko kota lain ditolak server (data tidak berubah)');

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

  const adm = await login('rina.admin@primaderma.id');
  await adm.goto(B + '/stok?toko=1&status=Aman');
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

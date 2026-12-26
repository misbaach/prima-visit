// Input LogBook — revisi UI 25 Des 2026 (docs/keputusan/2026-12-25-revisi-ui-input-logbook.md): wizard 4 langkah Customer · Kulit &
// edukasi · Produk · Selesai, bilah bawah (status + Lanjut / Simpan), kecamatan "sesuai toko", customer lama (Ubah data · Bukan dia),
// lembar pilih produk, follow up 3/7/14/30 hari, Cek sebelum simpan, layar tersimpan "Yang terjadi otomatis", HP & sidebar ciut.
const env = require('../lib/env');
const wz = require('../lib/logbook');
const B = env.BASE + '/index.php';
const AXE = env.axe();
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, vp, mobile) {
    const p = await (await browser.newContext(Object.assign({ viewport: vp || { width: 1440, height: 900 } }, mobile ? { hasTouch: true, isMobile: true } : {}))).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await env.afterLogin(p);
    return p;
  }
  const axe = async p => { await p.evaluate(AXE); return p.evaluate(async () => (await axe.run('main', { runOnly: ['wcag2a', 'wcag2aa'] })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' '))); };
  const text = async (p, s) => (await p.textContent(s)).replace(/\s+/g, ' ').trim();
  const status = p => text(p, '[data-step-status]');
  const blocked = async p => await p.getAttribute('[data-step-next]', 'aria-disabled') === 'true';
  const day = n => env.today(n);
  const HP = '0812' + String(Date.now()).slice(-8);

  // ---------------------------------------------------------------- desktop: langkah 1 customer baru
  const d = await login('ayu.ba@primaderma.id');
  await d.goto(B + '/logbook/tambah');
  const store = +await d.getAttribute('[data-store-box]', 'data-store-id');
  const toko = sql(`SELECT nama_toko FROM stores WHERE id = ${store}`);
  const tabs = await d.$$eval('[data-step-tab]', bs => bs.map(b => ({ t: b.textContent.replace(/\s+/g, ' ').trim(), off: b.disabled, cur: b.getAttribute('aria-current') })));
  ok(tabs.map(t => t.t).join(' | ') === '1 Customer | 2 Kulit & edukasi | 3 Produk | 4 Selesai' && tabs[0].cur === 'step' && tabs.slice(1).every(t => t.off),
    'Langkah: 1 Customer · 2 Kulit & edukasi · 3 Produk · 4 Selesai; langkah di depan belum bisa dibuka');
  ok(await status(d) === 'Ketik nomor HP customer' && await blocked(d) && await text(d, '[data-step-label]') === 'Langkah 1 dari 4' && await d.isHidden('[data-step-back]'),
    'Bilah bawah: "Langkah 1 dari 4 · Ketik nomor HP customer", Lanjut tertahan, tanpa tombol kembali');
  const usual = sql(`SELECT b.kode FROM customers c JOIN wil_kecamatan k ON k.kode = c.kecamatan_kode JOIN wil_kabupaten b ON b.kode = k.kabupaten_kode
    WHERE c.bergabung_store_id = ${store} OR c.terakhir_store_id = ${store} GROUP BY b.kode ORDER BY COUNT(*) DESC LIMIT 1`);
  const def = JSON.parse(await d.getAttribute('[data-wilayah]', 'data-area-default') || '{}');
  const nKec = +sql(`SELECT COUNT(*) FROM wil_kecamatan WHERE kabupaten_kode = '${usual}'`);
  ok(usual && def.k === usual && await d.$eval('#kecamatan_kode', s => s.options.length - 1) === nKec,
    `Kecamatan "sesuai toko": kabupaten bawaan = yang paling sering dipakai customer toko ini (${usual}, ${nKec} kecamatan siap dipilih)`);

  await d.fill('#no_hp', HP);
  await d.waitForSelector('[data-new]:not(.hidden)');
  ok(await d.isVisible('[data-profile]') && await d.isHidden('[data-profile-locked]') && await status(d) === 'Kurang: nama, gender, kecamatan' && await blocked(d),
    'Nomor baru: lencana "Customer baru", 3 data wajib tampil; status "Kurang: nama, gender, kecamatan"');
  ok(await d.isHidden('#tanggal_lahir') && await d.isHidden('#alamat') && /sesuai toko/.test(await text(d, '[data-area-note]')) && await d.isHidden('#provinsi_kode-cb'),
    'Tanggal lahir & detail alamat dilipat; provinsi & kota tidak perlu dipilih (sesuai toko)');
  await d.click('[data-step-next]', { force: true });
  ok(await wz.step(d) === 1 && await d.isVisible('[data-error=nama_customer]') && await d.isVisible('[data-error=gender]') && await d.isVisible('[data-error=wilayah]')
    && await d.evaluate(() => document.activeElement.id) === 'nama_customer', 'Lanjut saat kurang: pesan di tiap isian, kursor ke nama, tetap di langkah 1');
  await d.fill('#nama_customer', 'Uji Wizard');
  await d.check('input[name=gender][value=Perempuan]', { force: true });
  await wz.area(d);
  ok(await status(d) === 'Data customer baru lengkap' && !await blocked(d) && await d.isHidden('[data-error=nama_customer]'), 'Data lengkap: status berubah, Lanjut aktif, pesan hilang');
  ok(/^Sekarang · \w{3}, \d+ \w{3} \d{4}, \d{2}\.\d{2}$/.test(await text(d, '[data-visit-label]')) && await d.isHidden('#tanggal'), 'Waktu kunjungan: "Sekarang · Kam, 24 Des 2026, 20.51", tanggal & jam dilipat (Ubah = susulan)');
  await d.press('#nama_customer', 'Enter');
  await d.waitForFunction(() => document.querySelector('[data-step-tab][aria-current=step]').dataset.stepTab === '2');
  ok(await text(d, '[data-step-tab="1"]') === '✓ Customer' && await d.isVisible('[data-step-back]'), 'Enter = Lanjut → langkah 2; langkah 1 bertanda ✓, tombol kembali muncul');

  // ---------------------------------------------------------------- langkah 2: kulit opsional, topik wajib
  ok(await status(d) === 'Pilih minimal 1 topik edukasi' && await blocked(d) && await d.$eval('input[name=tipe_kulit]:checked', r => r.value) === '',
    'Langkah 2: tipe kulit bawaan "Belum tahu"; tanpa topik Lanjut tertahan ("Pilih minimal 1 topik edukasi")');
  await d.click('[data-step-next]', { force: true });
  ok(await d.isVisible('[data-error=topik_edukasi]') && await d.evaluate(() => document.activeElement.hasAttribute('data-topic')), 'Lanjut tanpa topik: pesan + kursor ke chip topik pertama');
  const topics = await d.$$eval('[data-topic]', bs => bs.map(b => b.dataset.topic));
  await wz.topic(d, 0); await wz.topic(d, 2);
  ok(await d.$$eval('[data-topic][aria-pressed=true]', bs => bs.length) === 2 && await status(d) === '2 topik edukasi dipilih' && !await blocked(d), 'Chip topik bisa lebih dari satu (aria-pressed)');
  await wz.topic(d, 'Materi uji wizard');
  let v = await axe(d);
  ok(v.length === 0, 'axe langkah 2: ' + (v.join(', ') || '0 pelanggaran'));
  await wz.next(d);

  // ---------------------------------------------------------------- langkah 3: lembar pilih produk
  ok(await status(d) === 'Tambahkan minimal satu produk' && await blocked(d), 'Langkah 3: minimal satu produk');
  const P = +sql(`SELECT ss.produk_id FROM store_stocks ss JOIN products p ON p.id = ss.produk_id WHERE ss.store_id = ${store} AND p.jenis = 'Jual' AND p.status_aktif = 1 AND ss.stok >= 3 ORDER BY ss.produk_id LIMIT 1`);
  const [harga, stok0] = sql(`SELECT CONCAT(p.harga, '|', ss.stok) FROM products p JOIN store_stocks ss ON ss.produk_id = p.id AND ss.store_id = ${store} WHERE p.id = ${P}`).split('|').map(Number);
  await d.click('[data-add-item=Purchase]');
  await d.waitForSelector('#lb-picker [data-pick]');
  ok(await text(d, '[data-picker-title]') === 'Produk dibeli' && await text(d, '[data-picker-sub]') === 'Stok ' + toko && await text(d, '[data-picker-done]') === 'Selesai',
    `Lembar: "Produk dibeli" · "Stok ${toko}", tombol Selesai`);
  await d.click(`#lb-picker [data-pick="${P}"] [data-pick-add]`);
  await d.click(`#lb-picker [data-pick="${P}"] [data-pick-qty="1"]`);
  ok(/^Selesai · 1 produk · Rp\s\d+/.test(await text(d, '[data-picker-done]')) && await text(d, `#lb-picker [data-pick="${P}"] [aria-live]`) === '2', 'Tambah → "− 2 +", tombol "Selesai · 1 produk · Rp …"');
  await d.click('#lb-picker [data-picker-done]');
  await wz.add(d, 'Tester');
  const rb = v2 => 'Rp ' + Math.round(v2 / 1e3).toLocaleString('id-ID') + ' rb';
  ok((await text(d, '[data-group-total]')).replace(/\u00a0/g, ' ') === rb(2 * harga) && await d.locator('[data-group=Tester] [data-item-row]').count() === 1,
    `Kartu Dibeli: total ${rb(2 * harga)}; tester dicatat tanpa jumlah`);
  ok((await status(d)).replace(/\u00a0/g, ' ') === 'Beli 2 · Tester 1 · ' + rb(2 * harga), 'Bilah bawah: "Beli 2 · Tester 1 · Rp … rb"');
  await wz.next(d);

  // ---------------------------------------------------------------- langkah 4: follow up, Cek sebelum simpan
  ok(!await d.isChecked('[data-followup-toggle]') && await d.isHidden('[data-followup]') && await text(d, '[data-step-label]') === 'Siap disimpan' && await d.isVisible('[data-step-save]'),
    'Langkah 4: follow up WA tidak dicentang (bawaan), bilah bawah "Siap disimpan" + Simpan LogBook');
  await d.check('[data-followup-toggle]');
  ok(await d.inputValue('#tanggal_follow_up') === day(7) && await d.isChecked('[data-followup-days="7"]'), 'Centang follow up: 7 hari terpilih (tanggal_follow_up = +7 hari)');
  await d.check('[data-followup-days="3"]', { force: true });
  ok(await d.inputValue('#tanggal_follow_up') === day(3), 'Pilih 3 hari → tanggal_follow_up = +3 hari');
  const review = await d.$$eval('[data-review-row]', rs => Object.fromEntries(rs.map(r => [r.dataset.reviewRow, r.classList.contains('hidden') ? null : r.querySelector('[data-review-value]').textContent])));
  ok(/^Uji Wizard · .+ · customer baru$/.test(review.customer) && review.edukasi === [topics[0], topics[2], 'Materi uji wizard'].join('; ') && /×2 · Rp/.test(review.Purchase) && review.Tester && review.Sample === null,
    'Cek sebelum simpan: Customer, Edukasi, Dibeli (×2 · Rp), Tester; Sample disembunyikan bila kosong');
  await d.click('[data-review-row=edukasi] [data-goto-step]');
  ok(await wz.step(d) === 2, '"Ubah" pada Edukasi kembali ke langkah 2');
  ok(await wz.go(d, 4) === 4, 'Tab langkah 4 tetap bisa dibuka (langkah sebelumnya lengkap)');
  v = await axe(d);
  ok(v.length === 0, 'axe langkah 4: ' + (v.join(', ') || '0 pelanggaran'));

  // ---------------------------------------------------------------- tersimpan
  const fu0 = +sql('SELECT COUNT(*) FROM retail_followups');
  const r = await wz.save(d);
  await d.waitForSelector('[data-success]:not(.hidden)');
  const auto = await d.$$eval('[data-success-auto] li', ls => ls.map(l => l.lastElementChild.textContent.trim()));
  ok(r.ok && await d.isHidden('[data-steps]') && /^Uji Wizard · Rp\s/.test(await text(d, '[data-success-text]')), 'LogBook tersimpan: nama customer · nilai belanja');
  ok(auto.length === 3 && auto[0].startsWith(`Stok ${toko} dikurangi: `) && /×2/.test(auto[0]) && /^Follow up WA dijadwalkan \d+ \w{3} \d{4}$/.test(auto[1]) && auto[2] === 'Masuk Riwayat LogBook dan Laporan Penjualan',
    'Yang terjadi otomatis: stok dikurangi, follow up dijadwalkan, masuk Riwayat & Laporan Penjualan');
  ok(sql(`SELECT CONCAT_WS('|', topik_edukasi, tanggal_follow_up) FROM logbooks WHERE id = ${r.id}`) === [topics[0], topics[2], 'Materi uji wizard'].join('; ') + '|' + day(3)
    && +sql('SELECT COUNT(*) FROM retail_followups') === fu0 + 1 && sql(`SELECT tanggal_rencana FROM retail_followups WHERE logbook_id = ${r.id}`) === day(3)
    && +sql(`SELECT stok FROM store_stocks WHERE store_id = ${store} AND produk_id = ${P}`) === stok0 - 2,
    'Tersimpan: topik "a; b; materi lain", follow up WA +3 hari dibuat, stok berkurang 2');
  await d.click('[data-next]');
  ok(await wz.step(d) === 1 && await d.inputValue('#no_hp') === '' && await d.isDisabled('[data-step-tab="2"]') && await d.locator('[data-item-row]').count() === 0
    && !await d.isChecked('[data-followup-toggle]') && await d.locator('[data-topic][aria-pressed=true]').count() === 0, 'Catat customer berikutnya: kembali ke langkah 1, semua isian & produk kosong');

  // ---------------------------------------------------------------- customer lama: kartu, Ubah data customer, Bukan dia
  ok(await wz.phone(d, HP) === 'found', 'Nomor yang baru dicatat → customer lama');
  ok(await text(d, '[data-found-avatar]') === 'UW' && await text(d, '[data-found-count]') === '· 1 kunjungan' && /^Terakhir \d+ \w{3} di .+ · edukasi ".+" · 1 produk dibeli$/.test(await text(d, '[data-found-last]'))
    && await d.isHidden('[data-profile]') && await status(d) === 'Customer lama ditemukan' && !await blocked(d),
    'Kartu customer lama: inisial, "· 1 kunjungan", kunjungan terakhir; profil dilipat; Lanjut aktif');
  await d.click('[data-edit-customer]');
  await d.click('[data-more-profile]');
  ok(await d.isVisible('[data-profile-locked]') && await d.evaluate(() => nama_customer.readOnly && !tanggal_lahir.readOnly && [...document.querySelectorAll('[name=gender]')].every(g => g.disabled)),
    '"Ubah data customer": data tercatat terkunci (nama, gender), yang masih kosong (tanggal lahir) boleh dilengkapi');
  await d.fill('#tanggal_lahir', '1990-01-02');
  await wz.next(d); await wz.topic(d, 1); await wz.next(d); await wz.add(d, 'Tester');
  const r2 = await wz.save(d);
  ok(r2.ok && sql(`SELECT CONCAT_WS('|', nama_customer, tanggal_lahir) FROM customers WHERE no_hp = '${HP}'`) === 'UJI WIZARD|1990-01-02', 'Tanggal lahir yang dilengkapi BA tersimpan di profil customer');
  ok((await d.$$eval('[data-success-auto] li', ls => ls.map(l => l.lastElementChild.textContent.trim()))).join(' | ') === 'Masuk Riwayat LogBook', 'Hanya tester: tanpa stok & follow up, tidak masuk Laporan Penjualan');
  await d.click('[data-next]');
  await wz.phone(d, HP);
  await d.click('[data-not-them]');
  ok(await d.inputValue('#no_hp') === '' && await d.isHidden('[data-found]') && await d.evaluate(() => document.activeElement.id === 'no_hp' && !nama_customer.readOnly && nama_customer.value === ''),
    '"Bukan dia": nomor dikosongkan & difokuskan, data customer lama dibersihkan');

  // ---------------------------------------------------------------- bilah bawah mengikuti sidebar
  const left = () => d.$eval('[data-logbook-form] [data-lb-bar]', e => Math.round(e.getBoundingClientRect().left));
  const open = await left();
  await d.evaluate(() => document.documentElement.classList.add('sb-ciut'));
  await d.waitForTimeout(400);   // bilah bergerak bersama sidebar (transisi 280 ms)
  ok(open === 256 && await left() === 72, `Bilah bawah mulai dari tepi sidebar (${open} px; sidebar ciut 72 px)`);
  await d.evaluate(() => document.documentElement.classList.remove('sb-ciut'));

  // ---------------------------------------------------------------- HP
  const m = await login('ayu.ba@primaderma.id', { width: 390, height: 844 }, true);
  await m.goto(B + '/logbook/tambah');
  const noScroll = () => m.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1);
  const bar = () => m.$eval('[data-logbook-form] [data-lb-bar]', e => { const b = e.getBoundingClientRect(); return Math.abs(b.bottom - innerHeight) < 2 && b.left === 0; });
  ok(await noScroll() && await bar() && await m.locator('body > nav.fixed.bottom-0, [data-tabbar]').count() === 0, 'HP: tanpa gulir samping; bilah wizard menempel di bawah (menu bawah tidak tampil)');
  const fill = await wz.fill(m, { items: [{ g: 'Purchase', qty: 1 }, { g: 'Tester' }] });
  ok(fill === 4 && await noScroll() && await bar(), 'HP: alur sampai langkah 4 tanpa gulir samping');
  await wz.go(m, 3);
  await m.click('[data-add-item=Sample]');
  await m.waitForSelector('#lb-picker [data-pick]');
  ok(await m.$eval('#lb-picker > div', e => { const b = e.getBoundingClientRect(); return Math.abs(b.bottom - innerHeight) < 2 && b.width === innerWidth; }), 'HP: lembar pilih produk muncul dari bawah, selebar layar');
  const hBtn = await m.$$eval('#lb-picker [data-pick-add]', bs => bs.every(b => b.getBoundingClientRect().height >= 44));
  ok(hBtn, 'HP: tombol Tambah di lembar ≥ 44 px');
  await m.click('#lb-picker [data-picker-done]');
  v = await axe(m);
  ok(v.length === 0, 'axe HP langkah 3: ' + (v.join(', ') || '0 pelanggaran'));

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

// Uji v15: tanda tangan BA (pemohon), isi surat (lokasi toko tanpa retailer, sample tanpa kode),
// LogBook: produk jual stok 0 tidak bisa dipilih & jumlah ≤ stok, riwayat customer lama (repeat) + "Beli lagi".
const { chromium } = require('playwright-core');
const env = require('../lib/env');
const fs = require('fs');
const B = env.BASE + '/index.php';
const AXE = env.axe();
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };
const TTD = env.TTD;

(async () => {
  const browser = await chromium.launch(env.browserOptions());
  const errors = [];
  async function login(email, vp) {
    const p = await (await browser.newContext({ viewport: vp || { width: 1366, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForURL(/dashboard/);
    return p;
  }
  const api = (p, url, data) => p.evaluate(([u, d]) => api(u, d), [url, data || {}]);
  const draw = async (p, sel) => {
    const box = await p.locator(sel).boundingBox();
    await p.mouse.move(box.x + 30, box.y + box.height * 0.6); await p.mouse.down();
    for (let i = 0; i <= 40; i++) await p.mouse.move(box.x + 30 + i * (box.width - 60) / 40, box.y + box.height * 0.5 + Math.sin(i / 3) * box.height * 0.25);
    await p.mouse.up();
  };
  const mark = p => p.evaluate(() => { window.__noReload = 1; });
  const notReloaded = p => p.evaluate(() => window.__noReload === 1);
  const rupiah = v => 'Rp ' + Math.round(v).toLocaleString('id-ID');

  /* ===================== 1. Tanda tangan BA (pemohon) ===================== */
  const putri = await login('putri.ba@primaderma.id', { width: 390, height: 844 });
  ok(sql('SELECT IFNULL(ttd_file,"NULL") FROM users WHERE id=11') === 'NULL', 'Data demo: Putri (BA) belum punya tanda tangan');
  ok(await putri.locator('a[href$="akun/tanda_tangan"]').count() >= 1, 'Menu "Tanda Tangan" kini muncul untuk BA');
  await putri.goto(B + '/permohonan/buat');
  ok((await putri.textContent('[data-my-sign]')).includes('Belum ada') && /Buat tanda tangan/.test(await putri.textContent('[data-my-sign-btn]')), 'Form surat: kartu "Tanda tangan pemohon" meminta membuat tanda tangan');
  await putri.selectOption('#rq-store', '1');
  await putri.fill('#rq-need', 'Sample habis untuk event akhir pekan di toko.');
  await putri.click('[data-add="Tester"]');
  await putri.selectOption('[data-group="Tester"] [data-product]', { index: 1 });
  await putri.click('[data-add="Sample"]');
  await putri.selectOption('[data-group="Sample"] [data-product]', { index: 1 });
  await putri.fill('[data-group="Sample"] [data-qty]', '25');
  const sampleOpt = await putri.$eval('[data-group="Sample"] [data-product]', s => s.options[s.selectedIndex].textContent);
  const testerOpt = await putri.$eval('[data-group="Tester"] [data-product]', s => s.options[s.selectedIndex].textContent);
  ok(!/^SM-|·/.test(sampleOpt) && /^TS-\d+ · /.test(testerOpt), `Pilihan produk: sample tanpa kode ("${sampleOpt.slice(0, 30)}…"), tester dengan kode`);
  const nReq = sql('SELECT COUNT(*) FROM stock_requests');
  await putri.click('[data-request-form] button[type=submit]');
  await putri.waitForTimeout(500);
  ok(await putri.isVisible('[data-my-sign-error]') && sql('SELECT COUNT(*) FROM stock_requests') === nReq && /buat/.test(putri.url()), 'Kirim tanpa tanda tangan: pesan di kartu tanda tangan, surat tidak terkirim');
  let x = await api(putri, 'permohonan/simpan', { store_id: 1, keperluan: 'Uji server tanpa tanda tangan', 'items[0][produk_id]': 35, 'items[0][jumlah]': 5 });
  ok(!x.ok && /tanda tangan/.test(x.message) && sql('SELECT COUNT(*) FROM stock_requests') === nReq, 'Server juga menolak surat dari BA tanpa tanda tangan');

  await mark(putri);
  await putri.click('[data-my-sign-btn]');
  await putri.waitForTimeout(300);
  await putri.click('#my-sign-modal button[type=submit]');
  await putri.waitForTimeout(300);
  ok(/Gambar tanda tangan/.test(await putri.textContent('#my-sign-modal')) && sql('SELECT IFNULL(ttd_file,"NULL") FROM users WHERE id=11') === 'NULL', 'Modal: kanvas kosong tidak dikirim');
  await draw(putri, '#my-sign-modal [data-sign-canvas]');
  await Promise.all([putri.waitForResponse(r => /akun\/simpan_ttd/.test(r.url())), putri.click('#my-sign-modal button[type=submit]')]);
  await putri.waitForTimeout(500);
  const f1 = sql('SELECT ttd_file FROM users WHERE id=11');
  ok(/^11_[0-9a-f]{16}\.png$/.test(f1) && fs.existsSync(TTD + f1), 'Tanda tangan digambar di modal → tersimpan di akun (PNG diproses server)');
  ok(await notReloaded(putri) && await putri.isVisible('[data-my-sign-preview] img') && /Ganti/.test(await putri.textContent('[data-my-sign-btn]'))
    && (await putri.inputValue('#rq-need')).startsWith('Sample habis') && await putri.locator('[data-item]').count() === 2 && await putri.isHidden('#my-sign-modal'),
    'Tanpa reload: pratinjau tanda tangan tampil, isi form (keperluan & 2 produk) tetap utuh');
  await putri.click('[data-request-form] button[type=submit]');
  await putri.waitForURL(/permohonan\/lihat\/\d+/, { timeout: 8000 });
  const pid = putri.url().match(/lihat\/(\d+)/)[1];
  ok(sql(`SELECT ttd_pemohon_file FROM stock_requests WHERE id=${pid}`) === f1, 'Surat menyimpan salinan tanda tangan pemohon');
  ok(await putri.locator('[data-surat] img[alt="Tanda tangan Putri Ramadhani"]').count() === 1, 'Surat menampilkan tanda tangan pemohon (BA)');

  /* ===================== 2. Isi surat: lokasi toko & kode barang ===================== */
  const surat = await putri.textContent('[data-surat]');
  const store1 = sql("SELECT CONCAT(s.nama_toko,'|',IFNULL(s.alamat,''),'|',r.nama_retailer) FROM stores s JOIN retailers r ON r.id=s.retailer_id WHERE s.id=1").split('|');
  ok(surat.includes('Lokasi toko') && surat.includes(store1[1]) && !surat.includes(store1[2]) && !surat.includes('Retailer'), `Surat: toko "${store1[0]}" + lokasi "${store1[1]}", tanpa retailer ("${store1[2]}")`);
  const sampleKode = sql(`SELECT p.kode_barang FROM stock_request_items i JOIN products p ON p.id=i.produk_id WHERE i.request_id=${pid} AND p.jenis='Sample'`);
  const testerKode = sql(`SELECT p.kode_barang FROM stock_request_items i JOIN products p ON p.id=i.produk_id WHERE i.request_id=${pid} AND p.jenis='Tester'`);
  const sampleRow = await putri.$$eval('[data-surat] tbody tr', trs => { const i = trs.findIndex(t => t.textContent.trim() === 'Sample'); return trs[i + 1].querySelectorAll('td').length; });
  ok(!surat.includes(sampleKode) && surat.includes(testerKode) && sampleRow === 4, `Sample tanpa kode barang (${sampleKode} tidak dicetak; nama memakai kolom kode), Tester tetap dengan kode (${testerKode})`);
  const pdfRes = await putri.request.get(B + '/permohonan/pdf/' + pid);
  ok(pdfRes.headers()['content-type'].includes('application/pdf') && (await pdfRes.body()).slice(0, 5).toString() === '%PDF-', 'PDF surat tetap terbentuk');

  /* ===================== 3. Halaman Tanda Tangan BA (gambar / unggah) ===================== */
  await putri.goto(B + '/akun/tanda_tangan');
  ok(await putri.isVisible('[data-ttd-draw] [data-sign-canvas]') && await putri.getAttribute('#tab-gambar', 'aria-selected') === 'true', 'Halaman Tanda Tangan BA: tab "Gambar" (kanvas) aktif lebih dulu — cocok di HP');
  await putri.click('[data-ttd-draw] button[type=submit]');
  await putri.waitForTimeout(300);
  ok(/Gambar tanda tangan/.test(await putri.textContent('[data-ttd-draw]')), 'Kanvas kosong: pesan error di bawah kanvas');
  await draw(putri, '[data-ttd-draw] [data-sign-canvas]');
  await Promise.all([putri.waitForNavigation(), putri.click('[data-ttd-draw] button[type=submit]')]);
  const f2 = sql('SELECT ttd_file FROM users WHERE id=11');
  ok(f2 !== f1 && fs.existsSync(TTD + f1) && sql(`SELECT ttd_pemohon_file FROM stock_requests WHERE id=${pid}`) === f1, 'Ganti tanda tangan: surat lama tetap memakai tanda tangan lamanya (file lama tidak dihapus)');
  await putri.click('#tab-unggah');
  await putri.setInputFiles('#ttd-file', env.fixture('ttd_uji.jpg'));
  await Promise.all([putri.waitForNavigation(), putri.click('[data-ttd-form] button[type=submit]')]);
  const f3 = sql('SELECT ttd_file FROM users WHERE id=11');
  ok(f3 !== f2 && !fs.existsSync(TTD + f2), 'Unggah foto juga bisa; tanda tangan sebelumnya yang belum dipakai surat mana pun langsung dibuang dari disk');
  const bayu = await login('bayu.tl@primaderma.id');
  await bayu.goto(B + '/akun/tanda_tangan');
  ok(/surat permohonan produk yang Anda setujui/.test(await bayu.textContent('main')), 'TL tetap melihat teks penyetuju');

  /* ===================== 4. LogBook: stok produk jual ===================== */
  const ayu = await login('ayu.ba@primaderma.id');
  const store = +sql("SELECT store_id FROM visits WHERE ba_id=10 AND tanggal=CURDATE() AND status='Berjalan'");
  const [pA, pB] = sql("SELECT id FROM products WHERE jenis='Jual' AND status_aktif=1 ORDER BY id LIMIT 2").split(/\s+/);
  sql(`UPDATE store_stocks SET stok=0 WHERE store_id=${store} AND produk_id=${pA}`);
  sql(`UPDATE store_stocks SET stok=2 WHERE store_id=${store} AND produk_id=${pB}`);
  await ayu.goto(B + '/logbook/tambah');
  await ayu.click('[data-add-item="Purchase"]');
  const opts = await ayu.$$eval('[data-group="Purchase"] [data-item-product] option[value]:not([value=""])', os => os.map(o => ({ v: o.value, d: o.disabled, t: o.textContent })));
  const oA = opts.find(o => o.v === pA);
  ok(oA.d && /stok habis/.test(oA.t), 'Produk jual stok 0: tidak bisa dipilih (label "stok habis")');
  ok(opts.findIndex(o => o.d) > opts.findLastIndex(o => !o.d), 'Produk yang ada stoknya di atas, yang habis di bawah');
  ok(/stok 2/.test(opts.find(o => o.v === pB).t), 'Label pilihan menampilkan sisa stok ("stok 2")');
  await ayu.selectOption('[data-group="Purchase"] [data-item-product]', pB);
  for (let i = 0; i < 3; i++) await ayu.click('[data-group="Purchase"] [data-qty="1"]');
  ok(await ayu.inputValue('[data-group="Purchase"] [data-item-qty]') === '2' && /sudah jumlah maksimal/.test(await ayu.textContent('[data-group="Purchase"] [data-item-note]')), 'Tombol + berhenti di jumlah stok (2) dengan keterangan');
  await ayu.fill('[data-group="Purchase"] [data-item-qty]', '5'); await ayu.dispatchEvent('[data-group="Purchase"] [data-item-qty]', 'input');
  ok(/tinggal 2/.test(await ayu.textContent('[data-group="Purchase"] [data-item-note]')), 'Ketik jumlah melebihi stok: peringatan merah "tinggal 2"');
  const nLb = sql('SELECT COUNT(*) FROM logbooks');
  await ayu.fill('#no_hp', '0812-7777-1501'); await ayu.fill('#nama_customer', 'Uji Stok V15');
  await ayu.check('input[name=gender][value=Perempuan]');
  await ayu.evaluate(async () => {
    const f = document.querySelector('[data-logbook-form]');
    f.provinsi_kode.value = '35'; f.provinsi_kode.dispatchEvent(new Event('change'));
  });
  await ayu.waitForTimeout(800);
  await ayu.evaluate(() => { const f = document.querySelector('[data-logbook-form]'); f.kabupaten_kode.value = '35.71'; f.kabupaten_kode.dispatchEvent(new Event('change')); });
  await ayu.waitForTimeout(800);
  await ayu.evaluate(() => { const f = document.querySelector('[data-logbook-form]'); f.kecamatan_kode.value = '35.71.01'; f.kecamatan_kode.dispatchEvent(new Event('change')); });
  await ayu.fill('#topik_edukasi', 'Uji batas stok');
  await ayu.click('[data-logbook-form] button[type=submit]');
  await ayu.waitForTimeout(600);
  ok(sql('SELECT COUNT(*) FROM logbooks') === nLb && (await ayu.locator('#toast-region, [data-toast], [role=status]').allTextContents()).join(' ').includes('melebihi stok'), 'Simpan diblokir di form: "Jumlah produk dibeli melebihi stok toko"');
  // Stok berubah setelah form dibuka (mis. terjual BA lain) → server menolak & form diperbarui
  await ayu.fill('[data-group="Purchase"] [data-item-qty]', '2'); await ayu.dispatchEvent('[data-group="Purchase"] [data-item-qty]', 'input');
  sql(`UPDATE store_stocks SET stok=1 WHERE store_id=${store} AND produk_id=${pB}`);
  const [res] = await Promise.all([ayu.waitForResponse(r => /logbook\/simpan/.test(r.url())), ayu.click('[data-logbook-form] button[type=submit]')]);
  await ayu.waitForTimeout(300);
  const j = await res.json();
  ok(!j.ok && /tinggal 1/.test(j.message) && sql('SELECT COUNT(*) FROM logbooks') === nLb && /tinggal 1/.test(await ayu.textContent('[data-group="Purchase"] [data-item-note]'))
    && /stok 1/.test(await ayu.$eval(`[data-group="Purchase"] option[value="${pB}"]`, o => o.textContent)), 'Stok berubah sementara form terbuka: server menolak, form langsung menampilkan stok terbaru ("tinggal 1")');
  await ayu.fill('[data-group="Purchase"] [data-item-qty]', '1'); await ayu.dispatchEvent('[data-group="Purchase"] [data-item-qty]', 'input');
  await Promise.all([ayu.waitForResponse(r => /logbook\/simpan/.test(r.url())), ayu.click('[data-logbook-form] button[type=submit]')]);
  await ayu.waitForTimeout(300);
  ok(+sql(`SELECT stok FROM store_stocks WHERE store_id=${store} AND produk_id=${pB}`) === 0 && sql('SELECT COUNT(*) FROM logbooks') === String(+nLb + 1), 'Beli 1 (sisa stok): tersimpan, stok jadi 0 — tidak pernah minus');
  await ayu.click('[data-next]');
  await ayu.click('[data-add-item="Purchase"]');
  ok(await ayu.locator(`[data-group="Purchase"] option[value="${pB}"][disabled]`).count() === 1, 'Customer berikutnya: produk yang baru habis langsung tidak bisa dipilih');
  const saved = sql(`SELECT GROUP_CONCAT(CONCAT(produk_id,':',stok)) FROM store_stocks WHERE store_id=${store}`);
  sql(`UPDATE store_stocks ss JOIN products p ON p.id=ss.produk_id SET ss.stok=0 WHERE ss.store_id=${store} AND p.jenis='Jual'`);
  await ayu.goto(B + '/logbook/tambah');
  ok(await ayu.isDisabled('[data-add-item="Purchase"]') && await ayu.isVisible('[data-purchase-empty]'), 'Semua produk jual habis: tombol "Tambah" produk dibeli nonaktif + penjelasan (minta Admin Wilayah)');
  saved.split(',').forEach(s => { const [p, q] = s.split(':'); sql(`UPDATE store_stocks SET stok=${q} WHERE store_id=${store} AND produk_id=${p}`); });

  /* ===================== 5. Riwayat customer lama (repeat) ===================== */
  const cust = sql('SELECT c.id, c.no_hp FROM customers c JOIN logbooks l ON l.customer_id=c.id GROUP BY c.id HAVING COUNT(*) > 5 ORDER BY COUNT(*) DESC LIMIT 1').split('\t');
  const c = sql(`SELECT CONCAT_WS('|', nama_customer, gender, IFNULL(tanggal_lahir,''), IFNULL(alamat,''), IFNULL(kecamatan_kode,'')) FROM customers WHERE id=${cust[0]}`).split('|');
  await ayu.goto(B + '/logbook/tambah');
  await ayu.fill('#no_hp', cust[1]);
  await ayu.waitForSelector('[data-cust-history]:not(.hidden)');
  await ayu.waitForTimeout(1200);
  const filled = await ayu.evaluate(() => { const f = document.querySelector('[data-logbook-form]'); return [f.nama_customer.value, (f.querySelector('[name=gender]:checked') || {}).value, f.tanggal_lahir.value, f.alamat.value, f.kecamatan_kode.value]; });
  ok(filled.join('|') === c.join('|'), 'Customer lama: nama, gender, tanggal lahir, alamat (detail + kecamatan) terisi otomatis');
  const asideOk = await ayu.evaluate(() => { const h = document.querySelector('[data-cust-history]'); return h.parentElement.tagName === 'ASIDE' && h.previousElementSibling && /Ringkasan/.test(h.previousElementSibling.textContent); });
  ok(asideOk, 'Desktop: panel "Riwayat customer" di bawah panel Ringkasan (tombol Simpan tidak bergeser)');
  const n = +sql(`SELECT COUNT(*) FROM logbooks WHERE customer_id=${cust[0]}`);
  const belanja = +sql(`SELECT COALESCE(SUM(li.jumlah * COALESCE(li.harga_satuan, p.harga, 0)),0) FROM logbook_items li JOIN logbooks l ON l.id=li.logbook_id JOIN products p ON p.id=li.produk_id WHERE l.customer_id=${cust[0]} AND li.jenis_item='Purchase'`);
  ok((await ayu.textContent('[data-h-kunjungan]')) === n + '×' && (await ayu.getAttribute('[data-h-belanja]', 'title')) === rupiah(belanja) && /Rp .*(jt|rb)/.test(await ayu.textContent('[data-h-belanja]')),
    `Statistik: ${n}× kunjungan, total belanja ${rupiah(belanja)} (ditampilkan ringkas, lengkap di title)`);
  const topFav = sql(`SELECT p.id FROM logbook_items li JOIN logbooks l ON l.id=li.logbook_id JOIN visits v ON v.id=l.visit_id JOIN products p ON p.id=li.produk_id WHERE l.customer_id=${cust[0]} AND li.jenis_item='Purchase' GROUP BY p.id ORDER BY COUNT(DISTINCT l.id) DESC, SUM(li.jumlah) DESC, MAX(v.tanggal) DESC LIMIT 1`);
  const favCount = await ayu.locator('[data-h-fav] li').count();
  ok(favCount >= 1 && favCount <= 5 && await ayu.locator(`[data-h-fav] li:first-child [data-buy-again="${topFav}"]`).count() === 1, `"Sering dibeli": ${favCount} produk, paling sering di atas`);
  ok(await ayu.locator('[data-h-list] > li').count() === Math.min(5, n) && (await ayu.textContent('[data-h-more]')).includes(`dari total ${n}`), 'Kunjungan terakhir: 5 terbaru dimuat + keterangan jumlah total');
  const lastLb = sql(`SELECT l.topik_edukasi FROM logbooks l JOIN visits v ON v.id=l.visit_id WHERE l.customer_id=${cust[0]} ORDER BY v.tanggal DESC, l.id DESC LIMIT 1`);
  ok((await ayu.textContent('[data-h-list] > li:first-child')).includes(lastLb.slice(0, 20)), 'Kunjungan teratas = LogBook terbaru customer');
  await ayu.click(`[data-buy-again="${topFav}"]`);
  ok(await ayu.$eval('[data-group="Purchase"] [data-item-product]', s => s.value) === topFav && await ayu.inputValue('[data-group="Purchase"] [data-item-qty]') === '1', '"Beli lagi": produk langsung masuk ke Produk Dibeli');
  await ayu.click(`[data-buy-again="${topFav}"]`);
  ok(await ayu.locator('[data-group="Purchase"] [data-item-row]').count() === 1 && await ayu.inputValue('[data-group="Purchase"] [data-item-qty]') === '2', '"Beli lagi" kedua kali: jumlahnya bertambah (tidak membuat baris ganda)');
  await ayu.evaluate(AXE);
  let v = await ayu.evaluate(async () => (await axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
  ok(v.length === 0, 'axe (LogBook + riwayat): 0 pelanggaran' + (v.length ? ' — ' + v.join(', ') : ''));
  await ayu.fill('#no_hp', '0899-1234-5678'); await ayu.waitForTimeout(900);
  ok(await ayu.isHidden('[data-cust-history]') && await ayu.isVisible('[data-new]'), 'Nomor baru: panel riwayat disembunyikan, tampil "Customer baru"');

  // HP: panel tepat di bawah Data Customer + tombol "Lihat riwayat"
  const ayuM = await login('ayu.ba@primaderma.id', { width: 390, height: 844 });
  sql(`UPDATE store_stocks SET stok=0 WHERE store_id=${store} AND produk_id=${topFav}`);
  await ayuM.goto(B + '/logbook/tambah');
  await ayuM.fill('#no_hp', cust[1]);
  await ayuM.waitForSelector('[data-cust-history]:not(.hidden)');
  ok(await ayuM.evaluate(() => document.querySelector('[data-cust-history]').previousElementSibling.hasAttribute('data-customer-section')), 'HP: panel riwayat dipindah tepat di bawah Data Customer (bukan di dasar halaman)');
  ok(/Stok habis/.test(await ayuM.textContent('[data-h-fav] li:first-child')) && await ayuM.locator(`[data-buy-again="${topFav}"]`).count() === 0, '"Sering dibeli" yang stoknya habis: tanpa tombol "Beli lagi"');
  await ayuM.click('[data-show-history]');
  await ayuM.waitForTimeout(700);
  ok(await ayuM.evaluate(() => { const r = document.querySelector('[data-cust-history]').getBoundingClientRect(); return r.top >= 0 && r.top < innerHeight / 2 && document.activeElement.matches('[data-cust-history]'); }), '"Lihat riwayat": menggulir ke panel & memindahkan fokus');

  console.log('\nJS errors: ' + (errors.length ? errors.join('\n') : 'none'));
  if (errors.length) failures++;
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

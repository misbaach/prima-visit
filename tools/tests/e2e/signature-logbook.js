const env = require('../lib/env');
const wz = require('../lib/logbook');
const fs = require('fs');
const B = env.BASE + '/index.php';
const AXE = env.axe();
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };
const TTD = env.TTD;

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, vp) {
    const p = await (await browser.newContext({ viewport: vp || { width: 1366, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForURL(/dashboard/);
    return p;
  }
  const api = env.api;
  const draw = async (p, sel) => {
    const box = await p.locator(sel).boundingBox();
    await p.mouse.move(box.x + 30, box.y + box.height * 0.6); await p.mouse.down();
    for (let i = 0; i <= 40; i++) await p.mouse.move(box.x + 30 + i * (box.width - 60) / 40, box.y + box.height * 0.5 + Math.sin(i / 3) * box.height * 0.25);
    await p.mouse.up();
  };
  const mark = p => p.evaluate(() => { window.__noReload = 1; });
  const notReloaded = p => p.evaluate(() => window.__noReload === 1);
  const rupiah = v => 'Rp ' + Math.round(v).toLocaleString('id-ID');

  const putri = await login('putri.ba@primaderma.id', { width: 390, height: 844 });
  ok(sql('SELECT IFNULL(tanda_tangan_url,"NULL") FROM users WHERE id=11') === 'NULL', 'Data demo: Putri (BA) belum punya tanda tangan');
  ok(await putri.locator('a[href$="akun/tanda_tangan"]').count() >= 1, 'Menu "Tanda Tangan" kini muncul untuk BA');
  await putri.goto(B + '/permohonan/buat');
  ok((await putri.textContent('[data-my-sign]')).includes('Belum ada') && /Buat tanda tangan/.test(await putri.textContent('[data-my-sign-btn]')), 'Form surat: kartu "Tanda tangan pemohon" meminta membuat tanda tangan');
  await putri.selectOption('#rq-store', '1');
  await putri.fill('#rq-need', 'Sample habis untuk event akhir pekan di toko.');
  await putri.click('[data-add="Tester"]');
  await putri.selectOption('[data-group="Tester"] [data-product]', { index: 1 });
  await putri.selectOption('[data-group="Tester"] [data-tester-reason]', 'Habis');
  await putri.setInputFiles('[data-group="Tester"] input[name^=foto_item_]', env.fixture('ttd_uji.jpg'));
  await putri.click('[data-add="Sample"]');
  await putri.selectOption('[data-group="Sample"] [data-product]', { index: 1 });
  await putri.fill('[data-group="Sample"] [data-qty]', '25');
  const sampleOpt = await putri.$eval('[data-group="Sample"] [data-product]', s => s.options[s.selectedIndex].textContent);
  const testerOpt = await putri.$eval('[data-group="Tester"] [data-product]', s => s.options[s.selectedIndex].textContent);
  ok(!/^SM-|·/.test(sampleOpt) && !/^TS-|·/.test(testerOpt), `Pilihan produk: sample & tester tanpa kode ("${sampleOpt.slice(0, 30)}…", "${testerOpt.slice(0, 30)}…")`);
  await putri.setInputFiles('input[name=lampiran_kondisi]', env.fixture('ttd_uji.jpg'));
  await putri.waitForSelector('[data-attach="lampiran_kondisi"] [data-photo-preview].flex:not([data-photo-busy])');
  await putri.waitForFunction(() => !document.querySelector('[data-photo-busy]'));
  const nReq = sql('SELECT COUNT(*) FROM stock_requests');
  await putri.click('[data-request-form] button[type=submit]');
  await putri.waitForTimeout(500);
  ok(await putri.isVisible('[data-my-sign-error]') && sql('SELECT COUNT(*) FROM stock_requests') === nReq && /buat/.test(putri.url()), 'Kirim tanpa tanda tangan: pesan di kartu tanda tangan, surat tidak terkirim');
  let x = await api(putri, 'permohonan/simpan', { store_id: 1, keperluan: 'Uji server tanpa tanda tangan', 'items[0][produk_id]': 35, 'items[0][jumlah]': 5, lampiran_kondisi: '@foto' });
  ok(!x.ok && /tanda tangan/.test(x.message) && sql('SELECT COUNT(*) FROM stock_requests') === nReq, 'Server juga menolak surat dari BA tanpa tanda tangan');

  await mark(putri);
  await putri.click('[data-my-sign-btn]');
  await putri.waitForTimeout(300);
  await putri.click('#my-sign-modal button[type=submit]');
  await putri.waitForTimeout(300);
  ok(/Gambar tanda tangan/.test(await putri.textContent('#my-sign-modal')) && sql('SELECT IFNULL(tanda_tangan_url,"NULL") FROM users WHERE id=11') === 'NULL', 'Modal: kanvas kosong tidak dikirim');
  await draw(putri, '#my-sign-modal [data-sign-canvas]');
  await Promise.all([putri.waitForResponse(r => /akun\/simpan_ttd/.test(r.url())), putri.click('#my-sign-modal button[type=submit]')]);
  await putri.waitForTimeout(500);
  const f1 = sql('SELECT tanda_tangan_url FROM users WHERE id=11');
  ok(/^signatures\/[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\.png$/.test(f1) && fs.existsSync(TTD + f1), 'Tanda tangan digambar di modal → tersimpan di akun (PNG diproses server)');
  ok(await notReloaded(putri) && await putri.isVisible('[data-my-sign-preview] img') && /Ganti/.test(await putri.textContent('[data-my-sign-btn]'))
    && (await putri.inputValue('#rq-need')).startsWith('Sample habis') && await putri.locator('[data-item]').count() === 2 && await putri.isHidden('#my-sign-modal'),
    'Tanpa reload: pratinjau tanda tangan tampil, isi form (keperluan & 2 produk) tetap utuh');
  await putri.click('[data-request-form] button[type=submit]');
  await putri.waitForURL(/permohonan\/lihat\/\d+/, { timeout: 8000 });
  const pid = putri.url().match(/lihat\/(\d+)/)[1];
  ok(sql(`SELECT ttd_pemohon_file FROM stock_requests WHERE id=${pid}`) === f1, 'Surat menyimpan salinan tanda tangan pemohon');
  ok(await putri.locator('[data-surat] img[alt="Tanda tangan Putri Ramadhani"]').count() === 1, 'Surat menampilkan tanda tangan pemohon (BA)');

  const surat = await putri.textContent('[data-surat]');
  const store1 = sql("SELECT CONCAT(s.nama_toko,'|',IFNULL(s.alamat,''),'|',r.nama_retailer) FROM stores s JOIN retailers r ON r.id=s.retailer_id WHERE s.id=1").split('|');
  ok(surat.includes('Lokasi toko') && surat.includes(store1[1]) && !surat.includes(store1[2]) && !surat.includes('Retailer'), `Surat: toko "${store1[0]}" + lokasi "${store1[1]}", tanpa retailer ("${store1[2]}")`);
  const sampleKode = sql(`SELECT p.kode_barang FROM stock_request_items i JOIN products p ON p.id=i.produk_id WHERE i.request_id=${pid} AND p.jenis='Sample'`);
  const testerKode = sql(`SELECT p.kode_barang FROM stock_request_items i JOIN products p ON p.id=i.produk_id WHERE i.request_id=${pid} AND p.jenis='Tester'`);
  const sampleRow = await putri.$$eval('[data-surat] tbody tr', trs => { const i = trs.findIndex(t => t.textContent.trim() === 'Sample'); return trs[i + 1].querySelectorAll('td').length; });
  const suratHead = await putri.textContent('[data-surat] thead');
  ok(!surat.includes(sampleKode) && !surat.includes(testerKode) && sampleRow === 4 && !suratHead.includes('Kode'),
    `Surat Tester & Sample: tanpa kolom Kode, kode ${sampleKode} / ${testerKode} tidak dicetak`);
  const pdfRes = await putri.request.get(B + '/permohonan/pdf/' + pid);
  ok(pdfRes.headers()['content-type'].includes('application/pdf') && (await pdfRes.body()).slice(0, 5).toString() === '%PDF-', 'PDF surat tetap terbentuk');

  await putri.goto(B + '/akun/tanda_tangan');
  ok(await putri.isVisible('[data-ttd-draw] [data-sign-canvas]') && await putri.getAttribute('#tab-gambar', 'aria-selected') === 'true', 'Halaman Tanda Tangan BA: tab "Gambar" (kanvas) aktif lebih dulu — cocok di HP');
  await putri.click('[data-ttd-draw] button[type=submit]');
  await putri.waitForTimeout(300);
  ok(/Gambar tanda tangan/.test(await putri.textContent('[data-ttd-draw]')), 'Kanvas kosong: pesan error di bawah kanvas');
  await draw(putri, '[data-ttd-draw] [data-sign-canvas]');
  await Promise.all([putri.waitForNavigation(), putri.click('[data-ttd-draw] button[type=submit]')]);
  const f2 = sql('SELECT tanda_tangan_url FROM users WHERE id=11');
  ok(f2 !== f1 && fs.existsSync(TTD + f1) && sql(`SELECT ttd_pemohon_file FROM stock_requests WHERE id=${pid}`) === f1, 'Ganti tanda tangan: surat lama tetap memakai tanda tangan lamanya (file lama tidak dihapus)');
  await putri.click('#tab-unggah');
  await putri.setInputFiles('#ttd-file', env.fixture('ttd_uji.jpg'));
  await Promise.all([putri.waitForNavigation(), putri.click('[data-ttd-form] button[type=submit]')]);
  const f3 = sql('SELECT tanda_tangan_url FROM users WHERE id=11');
  ok(f3 !== f2 && !fs.existsSync(TTD + f2), 'Unggah foto juga bisa; tanda tangan sebelumnya yang belum dipakai surat mana pun langsung dibuang dari disk');
  const bayu = await login('bayu.tl@primaderma.id');
  await bayu.goto(B + '/akun/tanda_tangan');
  ok(/surat permohonan produk yang Anda setujui/.test(await bayu.textContent('main')), 'TL tetap melihat teks penyetuju');

  const ayu = await login('ayu.ba@primaderma.id');
  const store = env.lastStore(10); // toko bawaan form LogBook Ayu
  const [pA, pB] = sql("SELECT id FROM products WHERE jenis='Jual' AND status_aktif=1 ORDER BY id LIMIT 2").split(/\s+/);
  sql(`UPDATE store_stocks SET stok=0 WHERE store_id=${store} AND produk_id=${pA}`);
  sql(`UPDATE store_stocks SET stok=2 WHERE store_id=${store} AND produk_id=${pB}`);
  await ayu.goto(B + '/logbook/tambah');
  const nLb = sql('SELECT COUNT(*) FROM logbooks');
  await wz.phone(ayu, '0812-7777-1501');
  await wz.newCustomer(ayu, { nama: 'Uji Stok V15', wil: { p: '35', k: '35.71', c: '35.71.01' } });
  await wz.next(ayu); await wz.topic(ayu, 'Uji batas stok'); await wz.next(ayu);
  await ayu.click('[data-add-item="Purchase"]');
  const ids = await ayu.$$eval('#lb-picker [data-pick]', ls => ls.map(l => l.dataset.pick));
  ok(!ids.includes(pA) && /stok 0 di toko ini tidak bisa dipilih/.test(await ayu.textContent('[data-picker-note]')), 'Produk jual stok 0: tidak tampil di lembar pilih produk (dengan penjelasan)');
  const rowB = `#lb-picker [data-pick="${pB}"]`;
  ok(/stok 2/.test(await ayu.textContent(rowB)), 'Baris produk menampilkan sisa stok ("stok 2")');
  await ayu.click(`${rowB} [data-pick-add]`);
  for (let i = 0; i < 3; i++) await ayu.click(`${rowB} [data-pick-qty="1"]`, { timeout: 1000 }).catch(() => {});
  ok(await ayu.textContent(`${rowB} [aria-live]`) === '2' && await ayu.isDisabled(`${rowB} [data-pick-qty="1"]`), 'Tombol + berhenti di jumlah stok (2)');
  await ayu.click('#lb-picker [data-picker-done]');
  const qtyB = `[data-group="Purchase"] [data-item-row][data-pid="${pB}"]`;
  ok(await ayu.inputValue(`${qtyB} [data-item-qty]`) === '2' && await ayu.isDisabled(`${qtyB} [data-qty="1"]`), 'Kartu Dibeli: jumlah 2, tombol + nonaktif (sudah stok toko)');
  sql(`UPDATE store_stocks SET stok=1 WHERE store_id=${store} AND produk_id=${pB}`);
  const j = await wz.save(ayu);
  ok(!j.ok && /tinggal 1/.test(j.message) && sql('SELECT COUNT(*) FROM logbooks') === nLb && await wz.step(ayu) === 3 && /tinggal 1/.test(await ayu.textContent(`${qtyB} [data-item-note]`))
    && /stok 1/.test(await ayu.textContent(qtyB)), 'Stok berubah sementara form terbuka: server menolak, kembali ke langkah Produk dengan stok terbaru ("tinggal 1")');
  ok(await ayu.getAttribute('[data-step-next]', 'aria-disabled') === 'true' && /tinggal 1/.test(await ayu.textContent('[data-step-status]')), 'Selama jumlah melebihi stok: Lanjut tertahan, alasannya di bilah bawah');
  await ayu.click(`${qtyB} [data-qty="-1"]`);
  const j2 = await wz.save(ayu);
  ok(j2.ok && +sql(`SELECT stok FROM store_stocks WHERE store_id=${store} AND produk_id=${pB}`) === 0 && sql('SELECT COUNT(*) FROM logbooks') === String(+nLb + 1), 'Beli 1 (sisa stok): tersimpan, stok jadi 0 — tidak pernah minus');
  await ayu.click('[data-next]');
  await ayu.evaluate(() => document.querySelector('[data-add-item="Purchase"]').click());
  const ids2 = await ayu.$$eval('#lb-picker [data-pick]', ls => ls.map(l => l.dataset.pick));
  await ayu.click('#lb-picker [data-picker-done]');
  ok(!ids2.includes(pB), 'Customer berikutnya: produk yang baru habis langsung tidak tampil di lembar');
  const saved = sql(`SELECT GROUP_CONCAT(CONCAT(produk_id,':',stok)) FROM store_stocks WHERE store_id=${store}`);
  sql(`UPDATE store_stocks ss JOIN products p ON p.id=ss.produk_id SET ss.stok=0 WHERE ss.store_id=${store} AND p.jenis='Jual'`);
  await ayu.goto(B + '/logbook/tambah');
  ok(await ayu.isDisabled('[data-add-item="Purchase"]') && await ayu.evaluate(() => !document.querySelector('[data-purchase-empty]').classList.contains('hidden')),
    'Semua produk jual habis: tombol "Tambah produk dibeli" nonaktif + penjelasan (minta Admin)');
  saved.split(',').forEach(s => { const [p, q] = s.split(':'); sql(`UPDATE store_stocks SET stok=${q} WHERE store_id=${store} AND produk_id=${p}`); });
  sql(`UPDATE store_stocks SET stok=10 WHERE store_id=${store} AND produk_id IN (${pA}, ${pB})`); // uji stok selesai — produk favorit di bawah harus bisa "Beli lagi"

  const cust = sql('SELECT c.id, c.no_hp FROM customers c JOIN logbooks l ON l.customer_id=c.id WHERE c.no_hp REGEXP "^08[0-9]{8,11}$" GROUP BY c.id HAVING COUNT(*) > 5 ORDER BY COUNT(*) DESC LIMIT 1').split('\t');
  const c = sql(`SELECT CONCAT_WS('|', nama_customer, gender, IFNULL(tanggal_lahir,''), IFNULL(alamat,''), IFNULL(kecamatan_kode,'')) FROM customers WHERE id=${cust[0]}`).split('|');
  await ayu.goto(B + '/logbook/tambah');
  await wz.phone(ayu, cust[1]);
  await ayu.waitForTimeout(1200);
  const filled = await ayu.evaluate(() => { const f = document.querySelector('[data-logbook-form]'); return [f.nama_customer.value, (f.querySelector('[name=gender]:checked') || {}).value, f.tanggal_lahir.value, f.alamat.value, f.kecamatan_kode.value]; });
  ok(filled.join('|') === c.join('|'), 'Customer lama: nama, gender, tanggal lahir, alamat (detail + kecamatan) terisi otomatis');
  ok(await ayu.isHidden('#lb-history') && await ayu.isVisible('[data-found] [data-show-history]'), 'Riwayat customer tidak memenuhi form: dibuka lewat "Lihat riwayat"');
  await ayu.click('[data-show-history]');
  await ayu.waitForSelector('#lb-history [data-h-list]', { state: 'visible' });
  const n = +sql(`SELECT COUNT(*) FROM logbooks WHERE customer_id=${cust[0]}`);
  const belanja = +sql(`SELECT COALESCE(SUM(li.jumlah * COALESCE(li.harga_satuan, p.harga, 0)),0) FROM logbook_items li JOIN logbooks l ON l.id=li.logbook_id JOIN products p ON p.id=li.produk_id WHERE l.customer_id=${cust[0]} AND li.jenis_item='Purchase'`);
  ok((await ayu.textContent('[data-h-kunjungan]')) === n + '×' && (await ayu.getAttribute('[data-h-belanja]', 'title')) === rupiah(belanja) && /Rp\s.*(jt|rb)/.test(await ayu.textContent('[data-h-belanja]')),
    `Statistik: ${n}× kunjungan, total belanja ${rupiah(belanja)} (ditampilkan ringkas, lengkap di title)`);
  const topFav = sql(`SELECT p.id FROM logbook_items li JOIN logbooks l ON l.id=li.logbook_id JOIN visits v ON v.id=l.visit_id JOIN products p ON p.id=li.produk_id WHERE l.customer_id=${cust[0]} AND li.jenis_item='Purchase' GROUP BY p.id ORDER BY COUNT(DISTINCT l.id) DESC, SUM(li.jumlah) DESC, MAX(v.tanggal) DESC LIMIT 1`);
  const favCount = await ayu.locator('[data-h-fav] li').count();
  ok(favCount >= 1 && favCount <= 5 && await ayu.locator(`[data-h-fav] li:first-child [data-buy-again="${topFav}"]`).count() === 1, `"Sering dibeli": ${favCount} produk, paling sering di atas`);
  ok(await ayu.locator('[data-h-list] > li').count() === Math.min(5, n) && (await ayu.textContent('[data-h-more]')).includes(`dari total ${n}`), 'Kunjungan terakhir: 5 terbaru dimuat + keterangan jumlah total');
  const lastLb = sql(`SELECT l.topik_edukasi FROM logbooks l JOIN visits v ON v.id=l.visit_id WHERE l.customer_id=${cust[0]} ORDER BY v.tanggal DESC, l.id DESC LIMIT 1`);
  ok((await ayu.textContent('[data-h-list] > li:first-child')).includes(lastLb.slice(0, 20)), 'Kunjungan teratas = LogBook terbaru customer');
  await ayu.click(`[data-buy-again="${topFav}"]`);
  ok(await ayu.inputValue(`[data-group="Purchase"] [data-item-row][data-pid="${topFav}"] [data-item-qty]`) === '1', '"Beli lagi": produk langsung masuk ke Dibeli');
  await ayu.click(`[data-buy-again="${topFav}"]`);
  ok(await ayu.locator('[data-group="Purchase"] [data-item-row]').count() === 1 && await ayu.inputValue('[data-group="Purchase"] [data-item-qty]') === '2', '"Beli lagi" kedua kali: jumlahnya bertambah (tidak membuat baris ganda)');
  await ayu.evaluate(AXE);
  let v = await ayu.evaluate(async () => (await axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
  ok(v.length === 0, 'axe (LogBook + lembar riwayat): 0 pelanggaran' + (v.length ? ' — ' + v.join(', ') : ''));
  await ayu.click('#lb-history [data-modal-close]');
  await ayu.fill('#no_hp', '0899-1234-5678'); await ayu.waitForTimeout(900);
  ok(await ayu.isHidden('[data-found]') && await ayu.isVisible('[data-new]'), 'Nomor baru: kartu customer lama hilang, tampil "Customer baru"');

  const ayuM = await login('ayu.ba@primaderma.id', { width: 390, height: 844 });
  sql(`UPDATE store_stocks SET stok=0 WHERE store_id=${store} AND produk_id=${topFav}`);
  await ayuM.goto(B + '/logbook/tambah');
  await wz.phone(ayuM, cust[1]);
  ok(await ayuM.evaluate(() => { const r = document.querySelector('[data-found]').getBoundingClientRect(); return r.top > 0 && r.top < innerHeight / 2; }), 'HP: kartu customer lama tepat di bawah nomor HP');
  ok(/Stok habis/.test(await ayuM.textContent('[data-h-fav] li:first-child')) && await ayuM.locator(`[data-buy-again="${topFav}"]`).count() === 0, '"Sering dibeli" yang stoknya habis: tanpa tombol "Beli lagi"');
  await ayuM.click('[data-show-history]');
  await ayuM.waitForTimeout(400);
  ok(await ayuM.evaluate(() => { const r = document.querySelector('[data-cust-history]').getBoundingClientRect(); return Math.abs(r.bottom - innerHeight) < 2 && r.top > 0 && document.activeElement.matches('[data-cust-history]'); }), '"Lihat riwayat" (HP): lembar dari bawah layar & fokus pindah ke lembar');

  console.log('\nJS errors: ' + (errors.length ? errors.join('\n') : 'none'));
  if (errors.length) failures++;
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

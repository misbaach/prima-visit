const env = require('../lib/env');
const { execSync } = require('child_process');
const fs = require('fs');
const B = env.BASE + '/index.php';
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };
const D = env.FIXTURES + '/';

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, vp) {
    const p = await (await browser.newContext({ viewport: vp || { width: 1366, height: 900 }, acceptDownloads: true })).newPage();
    p.on('pageerror', e => errors.push(email + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForURL(/dashboard/);
    return p;
  }
  const api = env.api;
  const notifText = async p => (await p.locator('#notif-menu').textContent()).replace(/\s+/g, ' ');
  const req = id => sql(`SELECT CONCAT(status,'|',IFNULL(tahap,'-')) FROM stock_requests WHERE id=${id}`);
  const approveUi = async (p, id) => {
    await p.goto(B + '/permohonan/lihat/' + id);
    if (await p.locator('[data-periksa-check]').count()) await p.check('[data-periksa-check]');
    await p.click('[data-approve]'); await p.click('[data-confirm-accept]');
    await p.waitForLoadState('networkidle'); await p.waitForTimeout(700);
  };
  const outboxBefore = fs.existsSync(env.OUTBOX) ? fs.readdirSync(env.OUTBOX) : [];

  const ayu = await login('ayu.ba@primaderma.id', { width: 390, height: 844 });
  await ayu.goto(B + '/permohonan');
  ok(await ayu.locator('[data-request-table] tr[data-row]').count() === Math.min(15, +sql('SELECT COUNT(*) FROM stock_requests WHERE ba_id=10')), 'BA hanya melihat suratnya sendiri');
  await ayu.goto(B + '/permohonan/buat');
  const todayStore = String(env.lastStore(10));
  ok((await ayu.inputValue('#rq-store')) === todayStore, 'Toko otomatis = toko terakhir tempat BA mencatat LogBook');
  ok(await ayu.locator('#rq-store option[value]:not([value=""])').count() === 3, 'Pilihan toko hanya 3 toko Kediri');
  await ayu.fill('#rq-need', 'Sample menipis, banyak customer ingin mencoba <script>alert(1)</script>.');
  await ayu.click('button[type=submit]');
  await ayu.waitForTimeout(400);
  ok(ayu.url().includes('/buat'), 'Tanpa produk: surat tidak terkirim');
  await ayu.click('[data-add="Tester"]');
  await ayu.selectOption('[data-group="Tester"] [data-product]', { index: 1 });
  await ayu.fill('[data-group="Tester"] [data-qty]', '2');
  await ayu.selectOption('[data-group="Tester"] [data-tester-reason]', 'Habis');
  await ayu.click('[data-add="Sample"]');
  await ayu.selectOption('[data-group="Sample"] [data-product]', { index: 2 });
  await ayu.fill('[data-group="Sample"] [data-qty]', '30');
  await ayu.fill('[data-group="Sample"] [data-note]', 'Untuk event weekend');
  await ayu.click('[data-add="Jual"]');
  await ayu.selectOption('[data-group="Jual"] [data-product]', { index: 3 });
  await ayu.fill('[data-group="Jual"] [data-qty]', '12');
  ok((await ayu.textContent('[data-summary]')).includes('3 produk · 44 unit'), 'Ringkasan: 3 produk · 44 unit');
  ok(await ayu.isVisible('[data-attach="lampiran_surat"]') && await ayu.isVisible('[data-attach="lampiran_kondisi"]') && await ayu.isVisible('[data-group="Tester"] [data-tester-photo]'),
    'Ada Produk Jual + Sample + Tester: foto surat, foto kondisi sample & foto wadah tester lama wajib tampil');
  await ayu.click('button[type=submit]');
  await ayu.waitForTimeout(400);
  ok(ayu.url().includes('/buat') && await ayu.locator('[data-attach] [data-field-error]').count() === 3, 'Tanpa lampiran: surat tidak terkirim, ketiga lampiran ditandai wajib');
  await ayu.setInputFiles('input[name=lampiran_surat]', D + 'ttd_uji.jpg');
  await ayu.setInputFiles('input[name=lampiran_kondisi]', D + 'ttd_uji.jpg');
  await ayu.setInputFiles('[data-group="Tester"] input[name^=foto_item_]', D + 'ttd_uji.jpg');
  await ayu.waitForFunction(() => document.querySelectorAll('[data-photo-preview].flex').length === 3 && !document.querySelector('[data-photo-busy]'));
  ok(await ayu.$$eval('[data-photo-input]', is => is.every(i => i.files.length === 1 && /^image\/(webp|jpeg)$/.test(i.files[0].type))) && await ayu.locator('[data-attach] [data-field-error]').count() === 0,
    'Foto lampiran dikompres di browser (WebP/JPEG), pratinjau tampil, tanda error hilang');
  await ayu.click('button[type=submit]');
  await ayu.waitForURL(/permohonan\/lihat\/\d+/, { timeout: 8000 });
  const newId = ayu.url().match(/lihat\/(\d+)/)[1];
  const nomor = sql(`SELECT nomor FROM stock_requests WHERE id=${newId}`);
  ok(/^PMH\/KDR\/\d{4}\/\d{2}\/\d{4}$/.test(nomor) && sql(`SELECT CONCAT(jalur,'|',status,'|',tahap,'|',ba_id,'|',store_id) FROM stock_requests WHERE id=${newId}`) === `jual|Menunggu|TL|10|${todayStore}`,
    `Surat ${nomor}: jalur produk jual, menunggu Team Leader`);
  ok((await ayu.textContent('[data-surat]')).includes('<script>alert(1)</script>') && await ayu.locator('[data-surat] script').count() === 0, 'Keperluan berisi tag tampil sebagai teks');
  ok(await ayu.locator('[data-timeline] li').count() === 7 && await ayu.locator('[data-timeline] li[data-step-state=current]').count() === 1, 'Linimasa: Diajukan + 4 tahap + Dikirim ke distributor + Barang diterima; 1 tahap berjalan');
  ok(await ayu.locator('[data-decide], [data-store-sign]').count() === 0, 'BA tidak melihat tombol validasi / TTD toko saat masih di tahap TL');
  const files = sql(`SELECT CONCAT(lampiran_surat,'|',lampiran_kondisi) FROM stock_requests WHERE id=${newId}`).split('|');
  ok(files.every(f => /^permohonan\/[0-9a-f-]{36}\.webp$/.test(f) && fs.existsSync(env.TTD + f)), 'Lampiran tersimpan sebagai WebP di folder unggahan permohonan');
  ok(/^permohonan\/[0-9a-f-]{36}\.webp$/.test(sql(`SELECT i.foto FROM stock_request_items i JOIN products p ON p.id = i.produk_id WHERE i.request_id=${newId} AND p.jenis='Tester'`)), 'Foto wadah tester lama tersimpan per item');
  ok(await ayu.locator('[data-lampiran-card] [data-lampiran-item]').count() === 3 && await ayu.locator('[data-surat] [data-lampiran-item], [data-surat] img[src*="lampiran"]').count() === 0, 'Detail: kartu lampiran berisi 3 foto (surat, sample, tester); lampiran tidak masuk isi surat');
  const lampiranRes = await ayu.request.get(B + '/permohonan/lampiran/' + newId + '/surat');
  ok(lampiranRes.status() === 200 && lampiranRes.headers()['content-type'] === 'image/webp', 'BA pemohon bisa membuka foto lampiran');
  ok((await ayu.request.get(B + '/permohonan/lampiran/' + newId + '/lain')).status() === 404, 'Jenis lampiran tidak dikenal → 404');
  const pdfText = (await (await ayu.request.get(B + '/permohonan/pdf/' + newId)).body()).toString('latin1');
  ok((pdfText.match(/\/Subtype \/Image/g) || []).length <= 2, 'PDF surat tidak memuat foto lampiran (hanya tanda tangan pemohon & logo)');
  await ayu.goto(B + '/permohonan');
  await ayu.click(`[data-request-table] tr[data-row]:has(a[href$="lihat/${newId}"]) [data-lampiran]`);
  await ayu.waitForSelector('#lampiran-modal.flex');
  ok(await ayu.locator('#lampiran-modal [data-lampiran-item]').count() === 3 && (await ayu.textContent('#lampiran-modal')).includes(nomor), 'Daftar surat: tombol mata membuka modal 3 foto lampiran (termasuk foto tester)');
  await ayu.keyboard.press('Escape');
  const noFiles = await api(ayu, 'permohonan/simpan', { store_id: todayStore, keperluan: 'Uji tanpa lampiran lewat API', 'items[0][produk_id]': 1, 'items[0][jumlah]': 1 });
  ok(!noFiles.ok && noFiles.errors && noFiles.errors.lampiran_surat && !noFiles.errors.lampiran_kondisi, 'Server: Produk Jual tanpa foto surat manual ditolak (hanya lampiran yang wajib)');
  const fake = await ayu.evaluate(s => api('permohonan/simpan', { store_id: s, keperluan: 'Uji lampiran palsu', 'items[0][produk_id]': 23, 'items[0][jumlah]': 1, 'items[0][alasan]': 'Rusak',
    foto_item_0: new File(['<?php echo 1;'], 'foto.jpg', { type: 'image/jpeg' }) }), todayStore);
  ok(!fake.ok && fake.errors && /harus berupa foto/.test(fake.errors.foto_item_0) && sql("SELECT COUNT(*) FROM stock_requests WHERE keperluan='Uji lampiran palsu'") === '0',
    'Server: file bukan foto ditolak walau bernama .jpg; surat tidak dibuat');

  const photoCount = () => fs.readdirSync(env.TTD + 'permohonan').filter(f => f.endsWith('.webp')).length;
  const photosBefore = photoCount();
  const bad1 = await api(ayu, 'permohonan/simpan', { store_id: 5, keperluan: 'Uji toko kota lain', 'items[0][produk_id]': 1, 'items[0][jumlah]': 1, lampiran_surat: '@foto' });
  ok(!bad1.ok && /kota tugas/.test(bad1.message), 'Toko di kota lain ditolak');
  ok(photoCount() === photosBefore, 'Surat gagal dibuat → foto lampiran yang sempat tersimpan dihapus lagi');
  const bad3 = await api(ayu, 'permohonan/simpan', { store_id: 1, keperluan: 'Uji jumlah tidak valid', 'items[0][produk_id]': 1, 'items[0][jumlah]': '0' });
  ok(!bad3.ok && /Jumlah/.test(bad3.message), 'Jumlah 0 ditolak');
  const baApprove = await api(ayu, 'permohonan/setujui/' + newId);
  ok(!baApprove.ok && /izin/.test(baApprove.message), 'BA tidak bisa memvalidasi (403)');
  ok((await ayu.goto(B + '/permohonan/lihat/' + sql("SELECT id FROM stock_requests WHERE ba_id=12 LIMIT 1"))).status() === 404, 'BA tidak bisa membuka surat BA lain (404)');

  const bayu = await login('bayu.tl@primaderma.id');
  const waitTl = sql("SELECT COUNT(*) FROM stock_requests r JOIN stores s ON s.id=r.store_id WHERE r.status='Menunggu' AND r.tahap='TL' AND s.kota_id=1");
  ok((await bayu.textContent('#sidebar a[href$="permohonan"]')).replace(/\D/g, '') === waitTl, `Badge menu TL = ${waitTl} surat di tahap TL (Kediri)`);
  ok((await notifText(bayu)).includes(waitTl + ' surat permohonan produk menunggu validasi Anda'), 'Notifikasi TL: surat menunggu validasinya');
  await bayu.goto(B + '/permohonan?status=aksi');
  ok((await bayu.$$eval('[data-request-table] tr[data-row]', rs => rs.every(r => r.dataset.aksi === '1' && r.textContent.includes('Kediri')))) && await bayu.locator('[data-request-table] tr[data-row]').count() === +waitTl, 'Tab "Perlu tindakan": hanya surat Kediri di tahap TL');
  const sinta = await login('sinta.mr@primaderma.id');
  const fajar = await login('fajar.aw@primaderma.id');
  let x = await api(sinta, 'permohonan/setujui/' + newId);
  let y = await api(fajar, 'permohonan/setujui/' + newId);
  ok(!x.ok && /bukan tahap Anda/.test(x.message) && !y.ok && req(newId) === 'Menunggu|TL', 'Manager Retail & Admin Wilayah tidak bisa melompati tahap Team Leader');
  ok(await bayu.locator(`[data-request-table] tr[data-row]:has(a[href$="lihat/${newId}"]) [data-lampiran]`).count() === 1, 'TL: tombol mata lampiran di daftar surat');
  ok((await bayu.request.get(B + '/permohonan/lampiran/' + newId + '/kondisi')).status() === 200, 'TL bisa membuka foto kondisi tester/sample');
  await bayu.goto(B + '/permohonan/lihat/' + newId);
  ok(await bayu.locator('[data-periksa]').count() === 1 && !(await bayu.isEnabled('[data-approve]')), 'TL: tombol Setujui nonaktif sampai lampiran dicentang sudah diperiksa');
  await bayu.check('[data-periksa-check]');
  ok(await bayu.isEnabled('[data-approve]'), 'Setelah dicentang, tombol Setujui aktif');
  x = await api(bayu, 'permohonan/setujui/' + newId);
  ok(!x.ok && /Lampiran sudah saya periksa/.test(x.message) && req(newId) === 'Menunggu|TL', 'Server menolak persetujuan TL tanpa tanda "lampiran sudah diperiksa"');
  await approveUi(bayu, newId);
  const bayuTtd = sql('SELECT tanda_tangan_url FROM users WHERE id=2');
  ok(req(newId) === 'Menunggu|MR' && sql(`SELECT CONCAT(keputusan,'|',user_id,'|',ttd_file) FROM stock_request_approvals WHERE request_id=${newId} AND tahap='TL'`) === `Disetujui|2|${bayuTtd}`, 'TL menyetujui → lanjut ke Manager Retail; tanda tangan TL tercatat');
  ok(await bayu.locator('[data-surat] img[alt^="Tanda tangan"]').count() === 2, 'Surat menampilkan tanda tangan pemohon (BA) + TL');
  x = await api(bayu, 'permohonan/setujui/' + newId);
  ok(!x.ok && /bukan tahap Anda/.test(x.message), 'TL tidak bisa menyetujui dua kali (surat sudah di tahap MR)');

  await sinta.goto(B + '/dashboard');
  ok(await sinta.locator(`[data-mr-queue] a[href$="permohonan/lihat/${newId}"]`).count() === 1, 'Dashboard MR: surat masuk antrean validasi');
  const mrMenu = await sinta.$$eval('#sidebar nav a', as => as.map(a => a.textContent.trim().replace(/jumlah[\s\S]*$/, '').trim()));
  ok(mrMenu.join('|') === 'Dashboard|Permohonan Produk|Kunjungan TL|Performa BA|Data Customer|Riwayat LogBook|Target & KPI|Kota|Retailer|Toko' && (await sinta.goto(B + '/stok')).status() === 403,
    'Manager Retail: menu surat, pantau TL & BA (kota tanpa TL), Data Master Kota/Retailer/Toko; tanpa Stok — ' + mrMenu.join('|'));
  await sinta.goto(B + '/permohonan/lihat/' + newId);
  ok(await sinta.locator('[data-periksa]').count() === 0 && await sinta.locator('[data-lampiran-card] [data-lampiran-item]').count() === 3, 'MR: 3 lampiran tetap terlihat, tanpa centang pemeriksaan (sudah diperiksa TL)');
  await approveUi(sinta, newId);
  ok(req(newId) === 'Menunggu|AW', 'MR menyetujui → lanjut ke Admin Wilayah');

  const kanya = await login('kanya.tl@primaderma.id');
  ok((await kanya.goto(B + '/permohonan/lihat/' + newId)).status() === 404, 'TL Surabaya tidak bisa membuka surat Kediri (404)');
  await approveUi(fajar, newId);
  ok(req(newId) === 'Menunggu|TOKO', 'Admin Wilayah menyetujui → menunggu tanda tangan toko');
  ok(await fajar.locator('[data-surat] img[alt^="Tanda tangan"]').count() === 4, 'Surat memuat 4 tanda tangan (Pemohon, TL, MR, Admin Wilayah)');

  await ayu.goto(B + '/dashboard');
  ok((await notifText(ayu)).includes('menunggu tanda tangan toko'), 'Notifikasi BA: surat menunggu tanda tangan toko');
  const siti = await login('siti.ba@primaderma.id', { width: 390, height: 844 });
  x = await api(siti, 'permohonan/ttd_toko/' + newId, { nama: 'Orang Lain', ttd: 'data:image/png;base64,AAAA' });
  ok(!x.ok && sql(`SELECT IFNULL(ttd_toko_file,'NULL') FROM stock_requests WHERE id=${newId}`) === 'NULL', 'BA lain tidak bisa menandatangani surat orang lain');
  x = await api(ayu, 'permohonan/ttd_toko/' + newId, { nama: 'Ibu Ratna', ttd: 'data:image/png;base64,QUJD' });
  ok(!x.ok && x.errors && x.errors.ttd, 'Data tanda tangan tidak valid ditolak server');
  await ayu.goto(B + '/permohonan/lihat/' + newId);
  ok(await ayu.locator('[data-store-sign]').count() === 1, 'BA melihat panel "Tanda tangan toko"');
  await ayu.click('[data-modal-open="#store-sign-modal"]');
  await ayu.waitForTimeout(300);
  await ayu.fill('#st-nama', 'Ibu Ratna <b>Sari</b>');
  await ayu.fill('#st-jabatan', 'Pemilik toko');
  await ayu.click('#store-sign-modal button[type=submit]');
  await ayu.waitForTimeout(400);
  ok(/gambar tanda tangan/.test(await ayu.textContent('#store-sign-modal')) && req(newId) === 'Menunggu|TOKO', 'Kanvas kosong: tidak terkirim, ada pesan');
  const box = await ayu.locator('[data-sign-canvas]').boundingBox();
  await ayu.mouse.move(box.x + 30, box.y + 110); await ayu.mouse.down();
  for (let i = 0; i <= 40; i++) await ayu.mouse.move(box.x + 30 + i * 6, box.y + 95 + Math.sin(i / 3) * 35);
  await ayu.mouse.up();
  ok(await ayu.locator('[data-sign-hint].hidden').count() === 1, 'Petunjuk kanvas hilang setelah menggambar');
  await Promise.all([ayu.waitForResponse(r => /ttd_toko/.test(r.url())), ayu.click('#store-sign-modal button[type=submit]')]);
  await ayu.waitForLoadState('networkidle');
  // Halaman dimuat ulang setelah TTD toko: tunggu surat lengkap (5 tanda tangan) alih-alih jeda tetap
  await ayu.waitForFunction(() => document.readyState === 'complete' && typeof window.api === 'function'
    && document.querySelectorAll('[data-surat] img[alt^="Tanda tangan"]').length === 5, null, { timeout: 10000 }).catch(() => {});
  const done = sql(`SELECT CONCAT(status,'|',IFNULL(tahap,'-'),'|',ttd_toko_nama,'|',ttd_toko_jabatan,'|',ttd_toko_file) FROM stock_requests WHERE id=${newId}`).split('|');
  ok(done[0] === 'Disetujui' && done[1] === '-' && done[2] === 'Ibu Ratna <b>Sari</b>' && done[3] === 'Pemilik toko' && /^signatures\/[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\.png$/.test(done[4]) && fs.existsSync(env.TTD + done[4]),
    'TTD toko tersimpan (PNG baru) → surat Disetujui');
  const tokoPng = execSync(`"${env.PHP}" -r "$i=getimagesize('${env.TTD}${done[4]}'); echo $i['mime'];"`).toString();
  ok(tokoPng === 'image/png', 'Gambar kanvas diproses ulang menjadi PNG');
  ok(await ayu.locator('[data-surat] img[alt^="Tanda tangan"]').count() === 5 && (await ayu.textContent('[data-surat]')).includes('Ibu Ratna <b>Sari</b>') && await ayu.locator('[data-surat] b:has-text("Sari")').count() === 0,
    'Surat lengkap: 4 tanda tangan (TL, MR, Admin Wilayah, Toko); nama toko tampil sebagai teks');

  const log = sql(`SELECT CONCAT(status,'|',penerima) FROM email_log WHERE request_id=${newId} ORDER BY id DESC LIMIT 1`);
  ok(log === 'Disimpan|distributor.kediri@example.com, fajar.aw@primaderma.id', 'Email tercatat ke distributor Kediri + Admin Wilayah (SMTP belum diatur → outbox)');
  const outbox = fs.readdirSync(env.OUTBOX).filter(f => !outboxBefore.includes(f));
  const eml = outbox.length ? fs.readFileSync(env.OUTBOX + '/' + outbox[0], 'latin1') : '';
  ok(outbox.length === 1 && /To: distributor\.kediri@example\.com, fajar\.aw@primaderma\.id/.test(eml) && /Content-Type: application\/pdf/.test(eml) && eml.includes(nomor.replace(/\//g, '-') + '.pdf'),
    'File .eml di outbox: penerima benar & PDF surat terlampir');
  const pdfB64 = (eml.split('Content-Disposition: attachment')[1] || '').split('\r\n\r\n')[1] || '';
  ok(Buffer.from(pdfB64.replace(/[\r\n-]|b[0-9a-f]+$/g, ''), 'base64').slice(0, 5).toString() === '%PDF-', 'Lampiran email adalah PDF valid');
  ok((await ayu.textContent('[data-email-log]')).includes('distributor.kediri@example.com') && await ayu.locator('[data-timeline] li[data-step-state=done]').count() === 6, 'Halaman surat: riwayat email & semua tahap selesai');
  x = await api(ayu, 'permohonan/kirim_email/' + newId);
  y = await api(bayu, 'permohonan/kirim_email/' + newId);
  ok(!x.ok && !y.ok, 'BA & TL tidak bisa mengirim ulang email');
  x = await api(fajar, 'permohonan/kirim_email/' + newId);
  ok(x.ok && sql(`SELECT COUNT(*) FROM email_log WHERE request_id=${newId}`) === '2', 'Admin Wilayah bisa mengirim ulang email');
  ok(sql("SELECT GROUP_CONCAT(DISTINCT CONCAT(e.status,'|',e.penerima)) FROM email_log e JOIN stock_requests r ON r.id=e.request_id JOIN stores s ON s.id=r.store_id WHERE s.kota_id=4") === 'Disimpan|fajar.aw@primaderma.id',
    'Surabaya (tanpa email distributor): surat tetap terkirim ke Admin Wilayah provinsi Jawa Timur');

  const pdfRes = await bayu.request.get(B + '/permohonan/pdf/' + newId);
  const pdf = await pdfRes.body();
  fs.writeFileSync(env.out('pm_surat.pdf'), pdf);
  ok(pdfRes.headers()['content-type'].includes('application/pdf') && pdf.slice(0, 5).toString() === '%PDF-' && /Surat-Permohonan-PMH-KDR-/.test(pdfRes.headers()['content-disposition']), `Ekspor PDF (${Math.round(pdf.length / 1024)} KB)`);
  ok((pdf.toString('latin1').match(/\/Subtype \/Image/g) || []).length >= 4, 'PDF memuat 4 gambar tanda tangan');

  x = await api(ayu, 'permohonan/simpan', { store_id: todayStore, keperluan: 'Sample untuk event akhir pekan di toko', 'items[0][produk_id]': 35, 'items[0][jumlah]': 10, 'items[1][produk_id]': 35, 'items[1][jumlah]': 5, lampiran_kondisi: '@foto' });
  const std = sql('SELECT MAX(id) FROM stock_requests');
  ok(x.ok && sql(`SELECT CONCAT(jalur,'|',(SELECT CONCAT(COUNT(*),':',SUM(jumlah)) FROM stock_request_items WHERE request_id=${std})) FROM stock_requests WHERE id=${std}`) === 'standar|1:15', 'Surat hanya sample → jalur standar; produk sama digabung (10 + 5)');
  await api(bayu, 'permohonan/setujui/' + std, { lampiran_ok: 1 });
  y = await api(sinta, 'permohonan/setujui/' + std);
  ok(req(std) === 'Disetujui|-' && /semua tahap selesai/.test(y.message) && sql(`SELECT COUNT(*) FROM email_log WHERE request_id=${std}`) === '0', 'Jalur standar selesai setelah MR (tanpa TTD toko & email)');

  await api(ayu, 'permohonan/simpan', { store_id: todayStore, keperluan: 'Tester rusak, perlu pengganti segera', 'items[0][produk_id]': 23, 'items[0][jumlah]': 2, 'items[0][alasan]': 'Rusak', foto_item_0: '@foto' });
  const rj = sql('SELECT MAX(id) FROM stock_requests');
  await api(bayu, 'permohonan/setujui/' + rj, { lampiran_ok: 1 });
  x = await api(sinta, 'permohonan/tolak/' + rj, { alasan: '' });
  ok(!x.ok && x.errors && x.errors.alasan, 'Tolak tanpa alasan ditolak');
  await sinta.goto(B + '/permohonan/lihat/' + rj);
  await sinta.click('[data-modal-open="#reject-modal"]');
  await sinta.fill('#rj-alasan', 'Stok tester pusat kosong, ajukan lagi bulan depan.');
  await sinta.click('#reject-modal [data-modal-submit]');
  await sinta.waitForLoadState('networkidle'); await sinta.waitForTimeout(700);
  ok(req(rj) === 'Ditolak|-' && sql(`SELECT CONCAT(keputusan,'|',alasan) FROM stock_request_approvals WHERE request_id=${rj} AND tahap='MR'`) === 'Ditolak|Stok tester pusat kosong, ajukan lagi bulan depan.', 'MR menolak dengan alasan → surat berhenti (Ditolak)');
  ok((await sinta.textContent('[data-alasan]')).includes('Stok tester pusat kosong') && (await sinta.textContent('[data-surat]')).includes('DITOLAK oleh Sinta Maharani'), 'Alasan tampil di halaman & di surat');
  await ayu.goto(B + '/dashboard');
  ok((await notifText(ayu)).includes('ditolak oleh Sinta Maharani: Stok tester pusat kosong'), 'Notifikasi BA: ditolak + alasannya');
  x = await api(fajar, 'permohonan/setujui/' + rj);
  ok(!x.ok && /sudah ditolak/.test(x.message), 'Surat yang ditolak tidak bisa diputuskan lagi');

  await bayu.goto(B + '/akun/tanda_tangan'); await bayu.click('#tab-unggah');
  await bayu.setInputFiles('#ttd-file', D + 'ttd_uji.jpg');
  await Promise.all([bayu.waitForNavigation(), bayu.click('[data-ttd-form] button[type=submit]')]);
  ok(sql('SELECT tanda_tangan_url FROM users WHERE id=2') !== bayuTtd && sql(`SELECT ttd_file FROM stock_request_approvals WHERE request_id=${newId} AND tahap='TL'`) === bayuTtd && fs.existsSync(env.TTD + bayuTtd),
    'Ganti tanda tangan: surat lama tetap memakai tanda tangan saat disetujui');
  const dewi = await login('dewi.tl@primaderma.id');
  const silvy = await login('silvy.ba@primaderma.id', { width: 390, height: 844 });
  await api(silvy, 'permohonan/simpan', { store_id: 4, keperluan: 'Butuh sample untuk customer baru', 'items[0][produk_id]': 36, 'items[0][jumlah]': 20, lampiran_kondisi: '@foto' });
  const jbg = sql('SELECT MAX(id) FROM stock_requests');
  await dewi.goto(B + '/permohonan/lihat/' + jbg);
  ok(await dewi.locator('[data-no-ttd]').count() === 1 && !(await dewi.isEnabled('[data-approve]')), 'TL tanpa tanda tangan: peringatan & tombol Setujui nonaktif');
  x = await api(dewi, 'permohonan/setujui/' + jbg);
  ok(!x.ok && /Unggah tanda tangan/.test(x.message), 'Server menolak persetujuan tanpa tanda tangan');
  await dewi.goto(B + '/akun/tanda_tangan'); await dewi.click('#tab-unggah');
  for (const [file, re, label] of [['ttd_palsu.png', /PNG atau JPG/, 'File bukan gambar ditolak'], ['ttd_kosong.png', /tidak terdeteksi/, 'Gambar kosong (tanpa coretan) ditolak']]) {
    await dewi.setInputFiles('#ttd-file', D + file);
    await dewi.click('[data-ttd-form] button[type=submit]');
    await dewi.waitForTimeout(900);
    ok(re.test(await dewi.locator('[data-ttd-form] [data-field-error]').textContent().catch(() => '')) && sql('SELECT IFNULL(tanda_tangan_url,"NULL") FROM users WHERE id=3') === 'NULL', label);
  }
  await dewi.setInputFiles('#ttd-file', D + 'ttd_uji.jpg');
  await Promise.all([dewi.waitForNavigation(), dewi.click('[data-ttd-form] button[type=submit]')]);
  x = await api(dewi, 'permohonan/setujui/' + jbg, { lampiran_ok: 1 });
  ok(x.ok && req(jbg) === 'Menunggu|MR', 'Setelah unggah tanda tangan, Dewi bisa menyetujui → lanjut ke MR');

  const ad = await login('rina.admin@primaderma.id');
  const sbyTl = sql("SELECT r.id FROM stock_requests r JOIN stores s ON s.id=r.store_id WHERE r.tahap='TL' AND s.kota_id=4 LIMIT 1") || sql("SELECT id FROM stock_requests WHERE tahap='TL' LIMIT 1");
  x = await api(ad, 'permohonan/setujui/' + sbyTl);
  ok(x.ok && sql(`SELECT user_id FROM stock_request_approvals WHERE request_id=${sbyTl} AND tahap='TL'`) === '1', 'Admin bisa mewakili tahap mana pun (mis. kota tanpa TL bertanda tangan)');
  ok([ad, sinta, fajar].length && (await sinta.goto(B + '/akun/tanda_tangan')).status() === 200 && (await fajar.goto(B + '/akun/tanda_tangan')).status() === 200 && (await ayu.goto(B + '/akun/tanda_tangan')).status() === 200,
    'Halaman tanda tangan: MR, Admin Wilayah, dan BA (pemohon, v15) boleh');
  x = await api(ad, 'pengguna/simpan', { nama_lengkap: 'MR Uji', email: 'mr.uji@primaderma.id', role: 'manager_retail', password: 'Rahasia123', status_aktif: 1 });
  ok(x.ok, 'Admin membuat akun Manager Retail (tanpa kota = nasional)');
  sql("DELETE FROM users WHERE email='mr.uji@primaderma.id'");
  sql('UPDATE cities SET email_distributor=NULL WHERE id=3');
  const bdg = sql("SELECT r.id FROM stock_requests r JOIN stores s ON s.id=r.store_id WHERE s.kota_id=3 AND r.jalur='jual' AND r.status='Disetujui' LIMIT 1");
  await api(ad, 'permohonan/kirim_email/' + bdg);
  ok(sql(`SELECT CONCAT(status,'|',keterangan) FROM email_log WHERE request_id=${bdg} ORDER BY id DESC LIMIT 1`) === 'Gagal|Tidak ada penerima: email distributor kota Bandung belum diatur dan belum ada Admin Wilayah provinsi Jawa Barat.',
    'Bandung: tanpa email distributor & tanpa Admin Wilayah Jawa Barat → email tercatat Gagal dengan alasan jelas');
  await ad.goto(B + '/permission');
  ok(/Manager Retail/.test(await ad.textContent('main')) && /tahap Manager Retail/.test(await ad.textContent('main')), 'Matriks permission: role Manager Retail & permission validasi per tahap');
  await ad.goto(B + '/master/kota');
  ok((await ad.textContent('main table')).includes('distributor.kediri@example.com'), 'Data Master Kota: kolom email distributor');
  x = await api(ad, 'master/simpan/kota', { id: 4, nama_kota: 'Surabaya', kode_kota: 'SBY', email_distributor: 'bukan-email' });
  ok(!x.ok && x.errors && x.errors.email_distributor, 'Email distributor tidak valid ditolak');
  x = await api(ad, 'master/simpan/kota', { id: 4, nama_kota: 'Surabaya', kode_kota: 'SBY', provinsi_kode: '35', email_distributor: 'a@example.com; b@example.com' });
  ok(x.ok && sql('SELECT email_distributor FROM cities WHERE id=4') === 'a@example.com, b@example.com', 'Beberapa email distributor disimpan rapi (dipisah koma)');
  await ad.goto(B + '/master/produk');
  ok((await ad.textContent('main table thead')).includes('HNA'), 'Kolom harga di Data Master Produk berlabel HNA');

  console.log('\nJS errors: ' + (errors.length ? errors.join('\n') : 'none'));
  if (errors.length) failures++;
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

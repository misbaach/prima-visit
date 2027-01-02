const env = require('../lib/env');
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
  /** Tunggu respons POST dari server (bukan jeda tetap): saat respons tiba, keputusan sudah tersimpan di database */
  const posted = (p, path) => p.waitForResponse(r => r.request().method() === 'POST' && r.url().includes(path));
  const approveUi = async (p, id) => {
    await p.goto(B + '/permohonan/lihat/' + id);
    if (await p.locator('[data-periksa-check]').count()) await p.check('[data-periksa-check]');
    await p.click('[data-approve]');
    await Promise.all([posted(p, '/permohonan/setujui/'), p.click('[data-confirm-accept]')]);
    await p.waitForLoadState('networkidle');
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
  ok(ayu.url().includes('/buat') && /surat tersendiri/.test(await ayu.textContent('[data-toast-body]')), 'Kota ber-TL: Produk Jual + Sample & Tester tidak bisa satu surat (migrasi 126)');
  for (const g of ['Tester', 'Sample']) await ayu.click(`[data-group="${g}"] [data-remove]`);
  await ayu.click('button[type=submit]');
  await ayu.waitForFunction(() => document.querySelectorAll('[data-attach] [data-field-error]').length === 1, null, { timeout: 5000 }).catch(() => {});
  ok(ayu.url().includes('/buat') && await ayu.locator('[data-attach] [data-field-error]').count() === 1 && await ayu.isHidden('[data-attach="lampiran_kondisi"]'),
    'Tanpa lampiran: surat tidak terkirim, foto surat manual ditandai wajib (foto kondisi sample tersembunyi)');
  await ayu.setInputFiles('input[name=lampiran_surat]', D + 'ttd_uji.jpg');
  await ayu.waitForFunction(() => document.querySelectorAll('[data-photo-preview].flex').length === 1 && !document.querySelector('[data-photo-busy]'));
  ok(await ayu.$$eval('[data-attach]:not(.hidden) [data-photo-input]', is => is.every(i => i.files.length === 1 && /^image\/(webp|jpeg)$/.test(i.files[0].type))) && await ayu.locator('[data-attach] [data-field-error]').count() === 0,
    'Foto lampiran dikompres di browser (WebP/JPEG), pratinjau tampil, tanda error hilang');
  await ayu.click('button[type=submit]');
  await ayu.waitForURL(/permohonan\/lihat\/\d+/, { timeout: 8000 });
  const newId = ayu.url().match(/lihat\/(\d+)/)[1];
  const nomor = sql(`SELECT nomor FROM stock_requests WHERE id=${newId}`);
  ok(/^PMH\/KDR\/\d{4}\/\d{2}\/\d{4}$/.test(nomor) && sql(`SELECT CONCAT(jalur,'|',status,'|',tahap,'|',ba_id,'|',store_id) FROM stock_requests WHERE id=${newId}`) === `jual|Menunggu|TL|10|${todayStore}`,
    `Surat ${nomor}: jalur produk jual, menunggu Team Leader`);
  ok((await ayu.textContent('[data-surat]')).includes('<script>alert(1)</script>') && await ayu.locator('[data-surat] script').count() === 0, 'Keperluan berisi tag tampil sebagai teks');
  ok(await ayu.locator('[data-timeline] li').count() === 5 && await ayu.locator('[data-timeline] li[data-step-state=current]').count() === 1, 'Linimasa: Diajukan + TL + MR + Dikirim ke distributor + Barang diterima; 1 tahap berjalan');
  ok(await ayu.locator('[data-decide], [data-store-sign]').count() === 0, 'BA tidak melihat tombol validasi');
  const files = [sql(`SELECT lampiran_surat FROM stock_requests WHERE id=${newId}`)];
  ok(files.every(f => /^permohonan\/[0-9a-f-]{36}\.webp$/.test(f) && fs.existsSync(env.TTD + f)), 'Lampiran tersimpan sebagai WebP di folder unggahan permohonan');
  ok(await ayu.locator('[data-lampiran-card] [data-lampiran-item]').count() === 1 && await ayu.locator('[data-surat] [data-lampiran-item], [data-surat] img[src*="lampiran"]').count() === 0, 'Detail: kartu lampiran berisi foto surat manual; lampiran tidak masuk isi surat');
  const lampiranRes = await ayu.request.get(B + '/permohonan/lampiran/' + newId + '/surat');
  ok(lampiranRes.status() === 200 && lampiranRes.headers()['content-type'] === 'image/webp', 'BA pemohon bisa membuka foto lampiran');
  ok((await ayu.request.get(B + '/permohonan/lampiran/' + newId + '/lain')).status() === 404, 'Jenis lampiran tidak dikenal → 404');
  const pdfText = (await (await ayu.request.get(B + '/permohonan/pdf/' + newId)).body()).toString('latin1');
  ok((pdfText.match(/\/Subtype \/Image/g) || []).length <= 2, 'PDF surat tidak memuat foto lampiran (hanya tanda tangan pemohon & logo)');
  await ayu.goto(B + '/permohonan');
  await ayu.click(`[data-request-table] tr[data-row]:has(a[href$="lihat/${newId}"]) [data-lampiran]`);
  await ayu.waitForSelector('#lampiran-modal.flex');
  ok(await ayu.locator('#lampiran-modal [data-lampiran-item]').count() === 1 && (await ayu.textContent('#lampiran-modal')).includes(nomor), 'Daftar surat: tombol mata membuka modal foto lampiran');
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
  const tlItems = await bayu.locator('#notif-menu [data-notif-group="aksi"] [data-notif-key^="setuju:"]').count();
  const tlMore = +((await notifText(bayu)).match(/\+(\d+) surat lain menunggu validasi Anda/) || [0, 0])[1];
  ok(tlItems + tlMore === +waitTl && (await notifText(bayu)).includes(sql(`SELECT nomor FROM stock_requests WHERE id=${newId}`) + ' dari '), `Notifikasi TL: ${waitTl} surat menunggu validasinya (per surat, di "Perlu tindakan")`);
  await bayu.goto(B + '/permohonan?status=aksi');
  ok((await bayu.$$eval('[data-request-table] tr[data-row]', rs => rs.every(r => r.dataset.aksi === '1' && r.textContent.includes('Kediri')))) && await bayu.locator('[data-request-table] tr[data-row]').count() === +waitTl, 'Tab "Perlu tindakan": hanya surat Kediri di tahap TL');
  const sinta = await login('sinta.mr@primaderma.id');
  let x = await api(sinta, 'permohonan/setujui/' + newId), y;
  ok(!x.ok && /bukan tahap Anda/.test(x.message) && req(newId) === 'Menunggu|TL', 'Manager Retail tidak bisa melompati tahap Team Leader');
  ok(await bayu.locator(`[data-request-table] tr[data-row]:has(a[href$="lihat/${newId}"]) [data-lampiran]`).count() === 1, 'TL: tombol mata lampiran di daftar surat');
  ok((await bayu.request.get(B + '/permohonan/lampiran/' + newId + '/surat')).status() === 200, 'TL bisa membuka foto lampiran surat');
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
  ok(mrMenu.join('|') === 'Dashboard|Kunjungan TL|Jadwal & Kehadiran|Data Customer|Riwayat LogBook|Follow up|Permohonan Produk|Stok TL|Kiriman TL|Laporan Kiriman|Laporan Penjualan|Performa BA|Target & KPI|Laporan|Produk|Waktu|Pelanggan|Toko & tim|Follow up & kampanye|Sample & tester|Stok' && (await sinta.goto(B + '/stok')).status() === 403,
    'Manager Retail: menu surat, pantau TL & BA (kota tanpa TL), tanpa Stok, Analisis Kulit, Selisih Stok, Data Master & Penugasan BA (migrasi 111) — ' + mrMenu.join('|'));
  await sinta.goto(B + '/permohonan/lihat/' + newId);
  ok(await sinta.locator('[data-periksa]').count() === 0 && await sinta.locator('[data-lampiran-card] [data-lampiran-item]').count() === 1, 'MR: lampiran tetap terlihat, tanpa centang pemeriksaan (sudah diperiksa TL)');
  await approveUi(sinta, newId);
  ok(req(newId) === 'Disetujui|-', 'MR menyetujui → surat Produk Jual selesai (tanpa Admin Wilayah & tanda tangan toko)');
  ok(await sinta.locator('[data-surat] img[alt^="Tanda tangan"]').count() === 3, 'Surat memuat 3 tanda tangan (Pemohon, TL, MR)');

  const kanya = await login('kanya.tl@primaderma.id');
  ok((await kanya.goto(B + '/permohonan/lihat/' + newId)).status() === 404, 'TL Surabaya tidak bisa membuka surat Kediri (404)');

  const log = sql(`SELECT CONCAT(status,'|',penerima,'|',dikirim_oleh) FROM email_log WHERE request_id=${newId} ORDER BY id DESC LIMIT 1`);
  ok(log === 'Disimpan|distributor.kediri@example.com|7', 'Email otomatis ke distributor Kediri saat MR menyetujui (SMTP belum diatur → outbox)');
  const outbox = fs.readdirSync(env.OUTBOX).filter(f => !outboxBefore.includes(f));
  const eml = outbox.length ? fs.readFileSync(env.OUTBOX + '/' + outbox[0], 'latin1') : '';
  ok(outbox.length === 1 && /To: distributor\.kediri@example\.com\s/.test(eml) && /Content-Type: application\/pdf/.test(eml) && eml.includes(nomor.replace(/\//g, '-') + '.pdf'),
    'File .eml di outbox: penerima benar & PDF surat terlampir');
  const html = Buffer.from((eml.match(/Content-Type: text\/html[^\r\n]*\r?\n(?:[^\r\n]+\r?\n)*\r?\n([A-Za-z0-9+\/=\r\n]+)/) || ['', ''])[1].replace(/\s/g, ''), 'base64').toString('utf8');
  ok(!/Admin Wilayah|ditandatangani pihak toko/.test(html) && /disetujui Team Leader dan Manager Retail/.test(html), 'Isi email: disetujui Team Leader dan Manager Retail (tanpa Admin Wilayah / TTD toko)');
  const pdfB64 = (eml.split('Content-Disposition: attachment')[1] || '').split('\r\n\r\n')[1] || '';
  ok(Buffer.from(pdfB64.replace(/[\r\n-]|b[0-9a-f]+$/g, ''), 'base64').slice(0, 5).toString() === '%PDF-', 'Lampiran email adalah PDF valid');
  await ayu.goto(B + '/permohonan/lihat/' + newId);
  ok((await ayu.textContent('[data-email-log]')).includes('distributor.kediri@example.com') && await ayu.locator('[data-timeline] li[data-step-state=done]').count() === 4, 'Halaman surat: riwayat email & semua tahap selesai (Diajukan, TL, MR, Dikirim)');
  ok(!/Tanda tangan toko|Admin Wilayah/.test(await ayu.textContent('main')), 'Halaman surat tanpa "Tanda tangan toko" / "Admin Wilayah"');
  const ad = await login('rina.admin@primaderma.id');
  x = await api(ayu, 'permohonan/kirim_email/' + newId);
  y = await api(bayu, 'permohonan/kirim_email/' + newId);
  const z = await api(sinta, 'permohonan/kirim_email/' + newId);
  ok(!x.ok && !y.ok && !z.ok, 'BA, TL & MR tidak bisa mengirim ulang email');
  x = await api(ad, 'permohonan/kirim_email/' + newId);
  ok(x.ok && sql(`SELECT COUNT(*) FROM email_log WHERE request_id=${newId}`) === '2', 'Admin bisa mengirim ulang email (izin permohonan.email)');
  ok(sql("SELECT GROUP_CONCAT(DISTINCT CONCAT(e.status,'|',e.penerima)) FROM email_log e JOIN stock_requests r ON r.id=e.request_id JOIN stores s ON s.id=r.store_id WHERE s.kota_id=4 AND r.jalur='jual'") === 'Disimpan|order@sakajaya.example.com',
    'Surabaya (tanpa email distributor kota): surat terkirim ke email distributor bawaan di Pengaturan');

  const pdfRes = await bayu.request.get(B + '/permohonan/pdf/' + newId);
  const pdf = await pdfRes.body();
  fs.writeFileSync(env.out('pm_surat.pdf'), pdf);
  ok(pdfRes.headers()['content-type'].includes('application/pdf') && pdf.slice(0, 5).toString() === '%PDF-' && /Surat-Permohonan-PMH-KDR-/.test(pdfRes.headers()['content-disposition']), `Ekspor PDF (${Math.round(pdf.length / 1024)} KB)`);
  ok((pdf.toString('latin1').match(/\/Subtype \/Image/g) || []).length >= 4, 'PDF memuat 3 tanda tangan + logo');

  x = await api(ayu, 'permohonan/simpan', { store_id: todayStore, keperluan: 'Sample untuk event akhir pekan di toko', 'items[0][produk_id]': 35, 'items[0][jumlah]': 10, 'items[1][produk_id]': 35, 'items[1][jumlah]': 5, lampiran_kondisi: '@foto' });
  const std = sql('SELECT MAX(id) FROM stock_requests');
  ok(x.ok && sql(`SELECT CONCAT(jalur,'|',(SELECT CONCAT(COUNT(*),':',SUM(jumlah)) FROM stock_request_items WHERE request_id=${std})) FROM stock_requests WHERE id=${std}`) === 'tl|1:15', 'Surat hanya sample → jalur stok TL; produk sama digabung (10 + 5)');
  env.oldFlow(std);   // sisanya menguji surat lama jalur standar
  await api(bayu, 'permohonan/setujui/' + std, { lampiran_ok: 1 });
  y = await api(sinta, 'permohonan/setujui/' + std, { cara_kirim: 'Antar', pengantar: 'TL' });
  ok(req(std) === 'Disetujui|-' && /semua tahap selesai/.test(y.message) && sql(`SELECT penerima FROM email_log WHERE request_id=${std}`) === 'gudang@primaderma.example.com', 'Jalur standar selesai setelah MR → email ke pabrik / gudang (bukan distributor)');

  await api(ayu, 'permohonan/simpan', { store_id: todayStore, keperluan: 'Tester rusak, perlu pengganti segera', 'items[0][produk_id]': 23, 'items[0][jumlah]': 2, 'items[0][alasan]': 'Rusak', foto_item_0: '@foto' });
  const rj = sql('SELECT MAX(id) FROM stock_requests');
  await api(bayu, 'permohonan/setujui/' + rj, { lampiran_ok: 1 });
  x = await api(sinta, 'permohonan/tolak/' + rj, { alasan: '' });
  ok(!x.ok && x.errors && x.errors.alasan, 'Tolak tanpa alasan ditolak');
  await sinta.goto(B + '/permohonan/lihat/' + rj);
  await sinta.click('[data-modal-open="#reject-modal"]');
  await sinta.fill('#rj-alasan', 'Stok tester pusat kosong, ajukan lagi bulan depan.');
  await Promise.all([posted(sinta, '/permohonan/tolak/'), sinta.click('#reject-modal [data-modal-submit]')]);
  await sinta.waitForSelector('[data-alasan]', { timeout: 10000 }).catch(() => {});
  ok(req(rj) === 'Ditolak|-' && sql(`SELECT CONCAT(keputusan,'|',alasan) FROM stock_request_approvals WHERE request_id=${rj} AND tahap='MR'`) === 'Ditolak|Stok tester pusat kosong, ajukan lagi bulan depan.', 'MR menolak dengan alasan → surat berhenti (Ditolak)');
  ok((await sinta.textContent('[data-alasan]')).includes('Stok tester pusat kosong') && (await sinta.textContent('[data-surat]')).includes('DITOLAK oleh Sinta Maharani'), 'Alasan tampil di halaman & di surat');
  await ayu.goto(B + '/dashboard');
  ok((await notifText(ayu)).includes('ditolak oleh Sinta Maharani: Stok tester pusat kosong'), 'Notifikasi BA: ditolak + alasannya');
  x = await api(ad, 'permohonan/setujui/' + rj);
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
    await Promise.all([posted(dewi, '/akun/simpan_ttd'), dewi.click('[data-ttd-form] button[type=submit]')]);
    await dewi.waitForFunction(src => new RegExp(src).test((document.querySelector('[data-ttd-form] [data-field-error]') || {}).textContent || ''),
      re.source, { timeout: 5000 }).catch(() => {});
    ok(re.test(await dewi.locator('[data-ttd-form] [data-field-error]').textContent().catch(() => '')) && sql('SELECT IFNULL(tanda_tangan_url,"NULL") FROM users WHERE id=3') === 'NULL', label);
  }
  await dewi.setInputFiles('#ttd-file', D + 'ttd_uji.jpg');
  await Promise.all([dewi.waitForNavigation(), dewi.click('[data-ttd-form] button[type=submit]')]);
  x = await api(dewi, 'permohonan/setujui/' + jbg, { lampiran_ok: 1 });
  ok(x.ok && req(jbg) === 'Menunggu|MR', 'Setelah unggah tanda tangan, Dewi bisa menyetujui → lanjut ke MR');

  const sbyTl = sql("SELECT r.id FROM stock_requests r JOIN stores s ON s.id=r.store_id WHERE r.tahap='TL' AND s.kota_id=4 LIMIT 1") || sql("SELECT id FROM stock_requests WHERE tahap='TL' LIMIT 1");
  x = await api(ad, 'permohonan/setujui/' + sbyTl);
  ok(x.ok && sql(`SELECT user_id FROM stock_request_approvals WHERE request_id=${sbyTl} AND tahap='TL'`) === '1', 'Admin bisa mewakili tahap mana pun (mis. kota tanpa TL bertanda tangan)');
  ok((await sinta.goto(B + '/akun/tanda_tangan')).status() === 200 && (await ayu.goto(B + '/akun/tanda_tangan')).status() === 200,
    'Halaman tanda tangan: MR dan BA (pemohon, v15) boleh');
  x = await api(ad, 'pengguna/simpan', { nama_lengkap: 'MR Uji', email: 'mr.uji@primaderma.id', role: 'manager_retail', password: 'Rahasia123', status_aktif: 1 });
  ok(x.ok, 'Admin membuat akun Manager Retail (tanpa kota = nasional)');
  sql("DELETE FROM users WHERE email='mr.uji@primaderma.id'");
  sql('UPDATE cities SET email_distributor=NULL WHERE id=3');
  const bdg = sql("SELECT r.id FROM stock_requests r JOIN stores s ON s.id=r.store_id WHERE s.kota_id=3 AND r.jalur='jual' AND r.status='Disetujui' LIMIT 1");
  await api(ad, 'permohonan/kirim_email/' + bdg);
  ok(sql(`SELECT CONCAT(status,'|',penerima) FROM email_log WHERE request_id=${bdg} ORDER BY id DESC LIMIT 1`) === 'Disimpan|order@sakajaya.example.com', 'Bandung tanpa email distributor kota → email distributor bawaan');
  sql("UPDATE app_settings SET nilai='' WHERE kunci='email_distributor_bawaan'");
  await api(ad, 'permohonan/kirim_email/' + bdg);
  ok(sql(`SELECT CONCAT(status,'|',keterangan) FROM email_log WHERE request_id=${bdg} ORDER BY id DESC LIMIT 1`) === 'Gagal|Tidak ada penerima: email distributor kota Bandung dan email distributor bawaan di Pengaturan belum diisi.',
    'Email kota & email bawaan kosong → email tercatat Gagal dengan alasan jelas');
  sql("UPDATE app_settings SET nilai='order@sakajaya.example.com' WHERE kunci='email_distributor_bawaan'");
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

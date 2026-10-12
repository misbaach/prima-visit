// Uji perilaku UI/UX baru: hapus tanda tangan, konfirmasi nonaktif akun, nada dialog, error a11y,
// state loading, header tabel sticky, fokus terlihat, satu submit per form, audit axe-core (WCAG AA)
const { chromium } = require('playwright-core');
const env = require('../lib/env');
const fs = require('fs');
const B = env.BASE + '/index.php';
const TTD = env.TTD;
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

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

  /* ===== Hapus tanda tangan (opsi B) ===== */
  const bayu = await login('bayu.tl@primaderma.id');
  const oldFile = sql('SELECT ttd_file FROM users WHERE id=2');
  const usedByLetters = +sql(`SELECT (SELECT COUNT(*) FROM stock_requests WHERE ttd_file='${oldFile}') + (SELECT COUNT(*) FROM stock_request_approvals WHERE ttd_file='${oldFile}')`);
  await bayu.goto(B + '/akun/tanda_tangan'); await bayu.click('#tab-unggah');
  await bayu.click('[data-ttd-delete]');
  ok(await bayu.isVisible('#confirm-modal') && (await bayu.getAttribute('[data-confirm-accept]', 'class')).includes('bg-red-700'), 'Hapus tanda tangan meminta konfirmasi (tombol destruktif merah)');
  await bayu.click('[data-confirm-accept]');
  await bayu.waitForLoadState('networkidle'); await bayu.waitForTimeout(700);
  ok(sql('SELECT IFNULL(ttd_file,"NULL") FROM users WHERE id=2') === 'NULL', 'Tanda tangan aktif terhapus dari akun');
  ok(usedByLetters > 0 && fs.existsSync(TTD + oldFile), `File lama TETAP ada karena dipakai ${usedByLetters} surat yang sudah disetujui`);
  ok(await bayu.locator('[data-ttd-delete]').count() === 0 && (await bayu.textContent('[data-current]')).includes('Belum ada tanda tangan'), 'Setelah dihapus: area kosong & tombol hapus hilang');
  const pending = sql("SELECT id FROM stock_requests WHERE status='Menunggu' AND tahap='TL' AND store_id IN (1,2,3) LIMIT 1");
  await bayu.goto(B + '/permohonan/lihat/' + pending);
  ok(!(await bayu.isEnabled('[data-approve]')) && await bayu.locator('[data-no-ttd]').count() === 1, 'Tanpa tanda tangan: tombol Setujui nonaktif');
  // Unggah baru lalu hapus → file tidak dipakai surat mana pun → ikut terhapus dari disk
  await bayu.goto(B + '/akun/tanda_tangan'); await bayu.click('#tab-unggah');
  await bayu.setInputFiles('#ttd-file', env.fixture('ttd_uji.jpg'));
  ok((await bayu.textContent('[data-file-name]')) === 'ttd_uji.jpg' && await bayu.isVisible('[data-preview]'), 'Pilih file: nama file & pratinjau tampil (teks Indonesia)');
  await bayu.click('[data-ttd-reset]');
  ok(!(await bayu.isVisible('[data-preview-wrap]')) && (await bayu.textContent('[data-file-name]')) === 'Belum ada file dipilih', 'Tombol "Pilih ulang" mengosongkan pilihan');
  await bayu.setInputFiles('#ttd-file', env.fixture('ttd_uji.jpg'));
  await bayu.click('[data-ttd-form] button[type=submit]');
  await bayu.waitForLoadState('networkidle'); await bayu.waitForTimeout(700);
  const freshFile = sql('SELECT ttd_file FROM users WHERE id=2');
  await bayu.click('[data-ttd-delete]'); await bayu.click('[data-confirm-accept]');
  await bayu.waitForLoadState('networkidle'); await bayu.waitForTimeout(700);
  ok(/^2_/.test(freshFile) && !fs.existsSync(TTD + freshFile), 'File yang tidak dipakai surat ikut dihapus dari disk');
  const r = await bayu.evaluate(() => api('akun/hapus_ttd', {}));
  ok(!r.ok && /Belum ada tanda tangan/.test(r.message), 'Hapus saat kosong ditolak dengan pesan jelas');

  /* ===== Nada dialog konfirmasi ===== */
  const kanya = await login('kanya.tl@primaderma.id');
  const sby = sql("SELECT id FROM stock_requests WHERE status='Menunggu' AND store_id IN (8,9,10) LIMIT 1");
  await kanya.goto(B + '/permohonan/lihat/' + sby);
  await kanya.click('[data-approve]');
  const acc = await kanya.getAttribute('[data-confirm-accept]', 'class');
  ok(acc.includes('bg-accent') && !acc.includes('bg-red-700') && await kanya.isVisible('[data-confirm-icon="primary"]'), 'Konfirmasi "Setujui" memakai nada primer (bukan merah)');
  await kanya.click('#confirm-modal [data-modal-close]');

  /* ===== Konfirmasi menonaktifkan akun ===== */
  const ad = await login('rina.admin@primaderma.id');
  await ad.goto(B + '/pengguna');
  const cb = ad.locator('[data-toggle-active="11"]');
  await ad.click('label:has([data-toggle-active="11"])');
  ok(await ad.isVisible('#confirm-modal') && (await ad.textContent('[data-confirm-text]')).includes('Putri Ramadhani'), 'Menonaktifkan akun memunculkan konfirmasi dengan nama pengguna');
  await ad.click('#confirm-modal [data-modal-close]'); await ad.waitForTimeout(300);
  ok(await cb.isChecked() && sql('SELECT status_aktif FROM users WHERE id=11') === '1', 'Batal → akun tetap aktif (toggle kembali)');
  await ad.click('label:has([data-toggle-active="11"])'); await ad.click('[data-confirm-accept]');
  await ad.waitForTimeout(900);
  ok(!(await cb.isChecked()) && sql('SELECT status_aktif FROM users WHERE id=11') === '0', 'Konfirmasi → akun nonaktif');
  await ad.click('label:has([data-toggle-active="11"])'); await ad.waitForTimeout(900);
  ok(!(await ad.isVisible('#confirm-modal')) && sql('SELECT status_aktif FROM users WHERE id=11') === '1', 'Mengaktifkan kembali tanpa konfirmasi (tidak destruktif)');

  /* ===== Error per field (aria) & state loading ===== */
  await ad.goto(B + '/master/produk');
  await ad.click('button:has-text("Tambah Produk")');
  await ad.fill('#crud-modal [name=kode_barang]', 'UJI-001');
  await ad.fill('#crud-modal [name=nama_produk]', 'Uji');
  await ad.selectOption('#crud-modal [name=jenis]', 'Jual'); await ad.selectOption('#crud-modal [name=satuan]', 'pcs');
  await ad.route('**/master/simpan/produk', async route => { await new Promise(res => setTimeout(res, 700)); route.continue(); });
  await ad.click('#crud-modal [data-modal-submit]');
  await ad.waitForTimeout(250);
  const busy = await ad.getAttribute('#crud-modal [data-modal-submit]', 'aria-busy');
  ok(busy === 'true' && await ad.locator('#crud-modal [data-modal-submit] [data-spinner]').count() === 1, 'Saat menyimpan: tombol aria-busy + spinner');
  await ad.waitForTimeout(1200);
  const harga = ad.locator('#crud-modal [name=harga]');
  const desc = await harga.getAttribute('aria-describedby');
  ok((await harga.getAttribute('aria-invalid')) === 'true' && desc && desc.includes('err-harga') && /wajib/.test(await ad.textContent('#err-harga')), 'Error field: aria-invalid + aria-describedby → pesan di bawah field');
  await ad.unroute('**/master/simpan/produk');

  /* ===== Tabel: header sticky & kolom aksi ===== */
  await ad.goto(B + '/logbook?dari=2020-01-01');
  ok(await ad.$eval('main table thead th', th => getComputedStyle(th).position) === 'sticky', 'Header tabel LogBook sticky');
  await ad.goto(B + '/permohonan');
  ok(await ad.$eval('[data-request-table] tbody tr td:last-child', td => /Lihat|Tinjau/.test(td.textContent)), 'Kolom aksi di posisi paling kanan');

  /* ===== Fokus keyboard terlihat & navigasi aktif ===== */
  await ad.goto(B + '/dashboard');
  await ad.keyboard.press('Tab');
  ok((await ad.evaluate(() => document.activeElement.textContent.trim())) === 'Lewati ke konten' && await ad.isVisible('a[href="#konten"]'), 'Tab pertama: tautan "Lewati ke konten" terlihat');
  await ad.keyboard.press('Tab');
  const outline = await ad.evaluate(() => { const s = getComputedStyle(document.activeElement); return s.outlineStyle + ' ' + s.outlineColor; });
  ok(/solid rgb\(154, 48, 56\)/.test(outline), 'Fokus keyboard: outline aksen #9A3038 (' + outline + ')');
  const active = ad.locator('#sidebar a[aria-current="page"]');
  ok(await active.count() === 1 && (await active.textContent()).includes('Dashboard') && await active.locator('span.bg-accent').count() === 1, 'Menu aktif: aria-current + bilah kiri aksen');

  /* ===== Satu submit per form (semua halaman utama) ===== */
  const pages = ['dashboard', 'jadwal', 'stok', 'permohonan', 'performa', 'logbook', 'target', 'laporan/penjualan', 'master/produk', 'pengguna', 'permission', 'akun/password', 'akun/tanda_tangan'];
  const multi = [];
  for (const u of pages) {
    await ad.goto(B + '/' + u);
    const bad = await ad.$$eval('form', fs => fs.filter(f => f.querySelectorAll('[type=submit]').length > 1).map(f => f.getAttribute('action') || f.className.slice(0, 30)));
    if (bad.length) multi.push(u + ': ' + bad.join(','));
  }
  const ba = await login('ayu.ba@primaderma.id', { width: 390, height: 844 });
  for (const u of ['logbook/tambah', 'permohonan/buat', 'kunjungan']) {
    await ba.goto(B + '/' + u);
    const bad = await ba.$$eval('form', fs => fs.filter(f => f.querySelectorAll('[type=submit]').length > 1).length);
    if (bad) multi.push(u);
  }
  ok(multi.length === 0, 'Setiap form hanya punya satu tombol submit' + (multi.length ? ': ' + multi.join(' | ') : ''));

  /* ===== Audit axe-core: kontras & aturan WCAG AA ===== */
  async function axe(p, label) {
    await p.evaluate(AXE);
    const res = await p.evaluate(async () => (await axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(v => ({ id: v.id, n: v.nodes.length, ex: v.nodes[0].target.join(' ') })));
    return res;
  }
  const audit = [['anon', 'login'], ['bayu.tl@primaderma.id', 'dashboard'], ['bayu.tl@primaderma.id', 'permohonan'], ['bayu.tl@primaderma.id', 'permohonan/lihat/' + pending],
    ['bayu.tl@primaderma.id', 'logbook'], ['bayu.tl@primaderma.id', 'jadwal'], ['bayu.tl@primaderma.id', 'stok'], ['bayu.tl@primaderma.id', 'target'], ['bayu.tl@primaderma.id', 'akun/tanda_tangan'],
    ['rina.admin@primaderma.id', 'pengguna'], ['rina.admin@primaderma.id', 'master/produk'], ['ayu.ba@primaderma.id', 'dashboard'], ['ayu.ba@primaderma.id', 'logbook/tambah'], ['ayu.ba@primaderma.id', 'permohonan/buat']];
  const sess = { 'bayu.tl@primaderma.id': bayu, 'rina.admin@primaderma.id': ad, 'ayu.ba@primaderma.id': ba };
  const anon = await (await browser.newContext()).newPage();
  const allViol = {};
  for (const [who, u] of audit) {
    const p = who === 'anon' ? anon : sess[who];
    await p.goto(B + '/' + u);
    for (const v of await axe(p, u)) { (allViol[v.id] = allViol[v.id] || []).push(`${u} (${v.n}× ${v.ex})`); }
  }
  ok(!allViol['color-contrast'], 'axe: tidak ada pelanggaran kontras warna di 14 halaman' + (allViol['color-contrast'] ? ': ' + allViol['color-contrast'].join(' | ') : ''));
  const rest = Object.keys(allViol).filter(k => k !== 'color-contrast');
  console.log('INFO axe pelanggaran lain: ' + (rest.length ? rest.map(k => k + ' → ' + allViol[k].join(' | ')).join('\n     ') : 'tidak ada'));
  fs.writeFileSync(env.out('axe_report.json'), JSON.stringify(allViol, null, 1));

  console.log('\nJS errors: ' + (errors.length ? errors.join('\n') : 'none'));
  if (errors.length) failures++;
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

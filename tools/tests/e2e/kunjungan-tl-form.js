// Kunjungan TL — checklist per bagian (migrasi 039, Tl_checklist_model): validasi tiap jenis bagian, foto wajib Display,
// simpan per bagian (ganti foto), skor, check-out butuh bagian wajib, detail kunjungan & hak lihat, Pantau, ekspor, dan kartu di dashboard BA.
const fs = require('fs');
const { execFileSync } = require('child_process');
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
const DIR = env.TTD + 'kunjungan/';
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, vp) {
    const p = await (await browser.newContext({ viewport: vp || { width: 1280, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForURL(/dashboard/);
    return p;
  }
  const api = env.api, C = env.CHECKLIST;
  const files = () => (fs.existsSync(DIR) ? fs.readdirSync(DIR).filter(f => f.endsWith('.webp')).length : 0);
  const axe = async p => { await p.evaluate(AXE); return p.evaluate(async () => (await axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' '))); };
  const rate = (bagian, v) => Object.fromEntries([['bagian', bagian]].concat(C[bagian].map(b => [`jawaban[${b}]`, v])));
  const STORE = env.lastStore(10);   // toko aktif BA Ayu (Kediri)

  const tl = await login('bayu.tl@primaderma.id', { width: 390, height: 844 });
  let r = await api(tl, 'kunjungan-tl/simpan_bagian', rate('stok', 'Sesuai'));
  ok(!r.ok && /check-in dulu/.test(r.message), 'Simpan bagian tanpa kunjungan berjalan ditolak');
  r = await api(tl, 'kunjungan-tl/check_in', { store_id: STORE });
  const vid = sql("SELECT MAX(id) FROM tl_visits");
  ok(r.ok, 'TL check-in di toko aktif BA Ayu');

  // ---------------------------------------------------------------- validasi per jenis bagian
  r = await api(tl, 'kunjungan-tl/simpan_bagian', rate('display', 'Sesuai'));
  ok(!r.ok && r.errors && r.errors.foto, 'Display tanpa foto ditolak (foto wajib)');
  r = await api(tl, 'kunjungan-tl/simpan_bagian', { bagian: 'stok', 'jawaban[laris]': 'Sesuai', 'jawaban[tester]': 'Bagus', foto: '' });
  ok(!r.ok && r.errors['jawaban[tester]'] && r.errors['jawaban[sample]'] && !r.errors['jawaban[laris]'], 'Butir tanpa penilaian / nilai tak dikenal ditandai per butir');
  r = await api(tl, 'kunjungan-tl/simpan_bagian', { bagian: 'kompetitor', 'jawaban[promo]': 'Ya', 'jawaban[promo_ket]': '', 'jawaban[produk_baru]': 'Tidak' });
  ok(!r.ok && r.errors['jawaban[promo_ket]'], 'Kompetitor: "Ya" wajib diberi keterangan');
  r = await api(tl, 'kunjungan-tl/simpan_bagian', { bagian: 'kesimpulan', 'jawaban[nilai]': '', 'jawaban[catatan_ba]': 'ok', 'jawaban[tenggat]': '2020-01-01' });
  ok(!r.ok && r.errors['jawaban[nilai]'] && r.errors['jawaban[catatan_ba]'] && r.errors['jawaban[tenggat]'], 'Kesimpulan: nilai, catatan untuk BA (min. 5) & tenggat lampau ditolak');
  r = await api(tl, 'kunjungan-tl/simpan_bagian', { bagian: 'rahasia' });
  ok(!r.ok && /tidak dikenal/.test(r.message) && sql(`SELECT COUNT(*) FROM tl_visit_sections WHERE visit_id = ${vid}`) === '0', 'Bagian tak dikenal ditolak; belum ada yang tersimpan');

  // ---------------------------------------------------------------- simpan & ganti foto
  const f0 = files();
  r = await api(tl, 'kunjungan-tl/simpan_bagian', Object.assign(rate('display', 'Sesuai'), { 'jawaban[posm]': 'Perlu perbaikan', foto: '@foto', catatan: 'Standee miring' }));
  const foto1 = sql(`SELECT foto FROM tl_visit_sections WHERE visit_id = ${vid} AND bagian = 'display'`);
  ok(r.ok && /^kunjungan\/[0-9a-f-]{36}\.webp$/.test(foto1) && files() === f0 + 1 && r.tersimpan.join() === 'display' && r.kurang.length === 5, 'Display tersimpan dengan foto WebP; 5 bagian wajib lagi');
  r = await api(tl, 'kunjungan-tl/simpan_bagian', Object.assign(rate('display', 'Sesuai'), { 'jawaban[posm]': 'Perlu perbaikan' }));
  ok(r.ok && sql(`SELECT foto FROM tl_visit_sections WHERE visit_id = ${vid} AND bagian = 'display'`) === foto1, 'Simpan ulang tanpa foto baru: foto lama dipertahankan');
  r = await api(tl, 'kunjungan-tl/simpan_bagian', Object.assign(rate('display', 'Sesuai'), { 'jawaban[posm]': 'Perlu perbaikan', foto: '@foto' }));
  const foto2 = sql(`SELECT foto FROM tl_visit_sections WHERE visit_id = ${vid} AND bagian = 'display'`);
  ok(r.ok && foto2 !== foto1 && !fs.existsSync(env.TTD + foto1) && fs.existsSync(env.TTD + foto2) && files() === f0 + 1, 'Ganti foto: file lama dihapus dari disk');

  // ---------------------------------------------------------------- isi lewat tampilan (HP)
  await tl.goto(B + '/kunjungan-tl');
  ok(await tl.locator('[data-section="display"] [data-section-status]').textContent().then(t => /Tersimpan/.test(t)) && await tl.$eval('[data-section="display"]', d => !d.open)
    && await tl.$eval('[data-section="stok"]', d => d.open) && await tl.locator('[data-section="display"] [data-saved-photo] img').count() === 1, 'Bagian tersimpan dilipat (✓ + foto tersimpan), yang belum diisi terbuka');
  const stok = tl.locator('[data-section="stok"]');
  for (const b of C.stok) await stok.locator(`label:has(input[name="jawaban[${b}]"][value="${b === 'sample' ? 'Tidak berlaku' : 'Sesuai'}"])`).click();
  await Promise.all([tl.waitForResponse(x => /simpan_bagian/.test(x.url())), stok.locator('button[type=submit]').click()]);
  await tl.waitForFunction(() => document.querySelector('[data-section="ba"]').open);
  ok(await tl.$eval('[data-section="stok"]', d => !d.open) && /Tersimpan/.test(await stok.locator('[data-section-status]').textContent()) && /Belum lengkap: BA/.test(await tl.textContent('[data-progress-text]'))
    && await tl.isDisabled('[data-checkout-btn]'), 'Simpan dari form: ✓ tanpa reload, bagian berikutnya terbuka, check-out masih nonaktif');
  const v1 = await axe(tl);
  ok(v1.length === 0, 'axe checklist kunjungan (HP): ' + (v1.join(', ') || '0 pelanggaran'));
  ok(await tl.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'HP (390 px): tanpa geser horizontal');

  for (const bagian of ['ba', 'pelayanan', 'kebersihan']) await api(tl, 'kunjungan-tl/simpan_bagian', rate(bagian, 'Sesuai'));
  r = await api(tl, 'kunjungan-tl/check_out');
  ok(!r.ok && /Kesimpulan/.test(r.message), 'Check-out tanpa Kesimpulan ditolak');
  await api(tl, 'kunjungan-tl/simpan_bagian', { bagian: 'kompetitor', 'jawaban[promo]': 'Ya', 'jawaban[promo_ket]': 'Merek X diskon 20%', 'jawaban[produk_baru]': 'Tidak', 'jawaban[harga]': 'Serum X Rp 89.000' });
  const tenggat = sql("SELECT CURDATE() + INTERVAL 3 DAY");
  r = await api(tl, 'kunjungan-tl/simpan_bagian', { bagian: 'kesimpulan', 'jawaban[nilai]': 'Cukup', 'jawaban[catatan_ba]': 'Display sudah rapi, tolong rapikan standee & tawarkan analisis kulit.', 'jawaban[tindak_lanjut]': 'Ganti standee', 'jawaban[tenggat]': tenggat });
  // Skor: 19 butir; display 1 Perlu perbaikan; stok 1 Tidak berlaku → 17 Sesuai dari 18 berlaku = 94%
  ok(r.ok && r.kurang.length === 0 && r.skor === 94, 'Semua bagian wajib tersimpan; skor sementara 94% (17 dari 18 butir berlaku)');
  await tl.goto(B + '/kunjungan-tl');
  await Promise.all([tl.waitForNavigation(), tl.click('[data-checkout-btn]')]);
  ok(/kunjungan-tl\/lihat\/\d+$/.test(tl.url()) && sql(`SELECT CONCAT_WS('|', status, skor, nilai, tindak_lanjut, tenggat, catatan = catatan_ba) FROM tl_visits WHERE id = ${vid}`) === `Selesai|94|Cukup|Ganti standee|${tenggat}|1`,
    'Check-out: ringkasan (skor, nilai, tindak lanjut, tenggat) tersimpan, lalu ke halaman detail');
  ok(/94%/.test(await tl.textContent('[data-visit-score]')) && await tl.locator('[data-visit-section]').count() === 6 && /Merek X diskon 20%/.test(await tl.textContent('[data-visit-section="kompetitor"]'))
    && await tl.locator('[data-visit-section="display"] [data-visit-photo] img').count() === 1, 'Detail: skor, 6 bagian (jawaban, catatan kompetitor) & foto display');
  r = await api(tl, 'kunjungan-tl/simpan_bagian', rate('stok', 'Sesuai'));
  ok(!r.ok, 'Setelah check-out bagian tidak bisa diubah lagi');

  // ---------------------------------------------------------------- hak lihat
  const photo = B + `/kunjungan-tl/foto/${vid}/display`;
  ok((await tl.request.get(photo)).headers()['content-type'] === 'image/webp', 'TL pemilik membuka foto bagian');
  const kanya = await login('kanya.tl@primaderma.id');
  ok((await kanya.goto(B + '/kunjungan-tl/lihat/' + vid)).status() === 404 && (await kanya.request.get(photo)).status() === 404, 'TL lain tidak bisa membuka detail / foto (404)');
  const ayu = await login('ayu.ba@primaderma.id');
  ok((await ayu.goto(B + '/kunjungan-tl/lihat/' + vid)).status() === 404, 'BA tidak membuka detail penilaian per butir (404)');
  const sinta = await login('sinta.mr@primaderma.id');
  await sinta.goto(B + '/kunjungan-tl/pantau?status=Selesai');
  const row = sinta.locator('tr', { has: sinta.locator(`a[href$="/kunjungan-tl/lihat/${vid}"]`) });
  ok(/Cukup/.test(await row.locator('[data-visit-result]').textContent()) && /94%/.test(await row.locator('[data-visit-result]').textContent()), 'Pantau (Manager Retail): kolom hasil nilai + skor & tombol Detail');
  ok((await sinta.goto(B + '/kunjungan-tl/lihat/' + vid)).status() === 200 && (await sinta.request.get(photo)).status() === 200, 'Manager Retail membuka detail & foto kunjungan');
  const v2 = await axe(sinta);
  ok(v2.length === 0, 'axe detail kunjungan: ' + (v2.join(', ') || '0 pelanggaran'));
  const admin = await login('rina.admin@primaderma.id');
  const res = await admin.request.get(B + '/kunjungan-tl/export?status=Selesai');
  const f = env.out('tlv_' + Date.now() + '.xlsx');
  fs.writeFileSync(f, await res.body());
  const x = JSON.parse(execFileSync(env.PHP, [env.XLSX_DUMP, f], { maxBuffer: 64 * 1024 * 1024 }).toString());
  fs.unlinkSync(f);
  const xr = x.rows.find(rw => rw[x.header.indexOf('Tindak Lanjut')] === 'Ganti standee');
  ok(['Skor (%)', 'Nilai', 'Catatan untuk BA', 'Tindak Lanjut', 'Tenggat'].every(h => x.header.includes(h)) && xr && +xr[x.header.indexOf('Skor (%)')] === 94, 'Ekspor Excel: kolom skor, nilai, catatan untuk BA, tindak lanjut, tenggat');

  // ---------------------------------------------------------------- dashboard BA
  await ayu.goto(B + '/dashboard');
  const card = await ayu.textContent('[data-ba-tl-visit]');
  ok(/Cukup/.test(card) && /tolong rapikan standee/.test(card) && /Ganti standee/.test(card) && /Bayu/.test(card) && !/Perlu perbaikan|planogram/i.test(card),
    'Dashboard BA: kartu kunjungan TL terakhir (nilai, catatan untuk BA, tindak lanjut) tanpa penilaian per butir');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

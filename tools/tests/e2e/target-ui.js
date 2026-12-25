// Target & KPI — revisi UI 26 Des 2026 (docs/keputusan/2026-12-26-revisi-ui-target.md). Data fiktif dari seed demo (target Nov & Des):
// capaian (total tim per KPI, garis waktu, status), bulan tanpa target (realisasi + salin dari bulan lalu), Atur target (KPI dipakai,
// Samakan untuk semua BA, hitung perubahan, simpan → kembali ke Target & KPI, KPI dilepas = dikosongkan), peringatan bulan berjalan,
// tab KPI di HP, axe, tanpa geser horizontal di HP.
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, vp) {
    const p = await (await browser.newContext({ viewport: vp || { width: 1440, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await env.afterLogin(p);
    return p;
  }
  const axe = async (p, sel) => {
    await p.evaluate(AXE);
    return p.evaluate(async s => (await axe.run(s, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations
      .map(v => v.id + ' ' + v.nodes[0].target.join(' ')), sel);
  };
  const noHScroll = p => p.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1);
  const text = async (p, sel) => ((await p.textContent(sel)) || '').replace(/\s+/g, ' ').trim();
  const NOW = sql("SELECT DATE_FORMAT(CURDATE(), '%Y-%m')");
  const NEXT = sql("SELECT DATE_FORMAT(CURDATE() + INTERVAL 1 MONTH, '%Y-%m')");      // kosong; bulan lalunya (bulan ini) bertarget
  const FREE = sql("SELECT DATE_FORMAT(CURDATE() + INTERVAL 3 MONTH, '%Y-%m')");      // kosong; bulan lalunya juga kosong
  const NEXT_NAME = sql("SELECT ELT(MONTH(CURDATE() + INTERVAL 1 MONTH), 'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember')");

  // ---------------------------------------------------------------- bulan ber-target: total tim + capaian per BA
  const rina = await login('rina.admin@primaderma.id');
  await rina.goto(B + '/target');
  const teams = await rina.$$eval('[data-team]', els => els.map(e => e.dataset.team));
  ok(teams.join() === 'konsumen,penjualan,terjual,konversi', 'Kartu total tim untuk KPI dipakai, urut Data konsumen → Konversi: ' + teams.join());
  ok(/Waktu berjalan/.test(await text(rina, 'main [data-stat-tile]')) && /Garis = waktu berjalan \d+%/.test(await text(rina, 'main')),
    'Kartu Waktu berjalan + keterangan garis waktu');
  const rows = await rina.$$eval('#target-table tr[data-entity]', t => t.length);
  ok(rows >= 5 && await rina.locator('#target-table tr[data-entity] td:last-child span').count() === rows, `Capaian per BA: ${rows} BA, tiap baris ber-status`);
  ok(/Ubah target/.test(await text(rina, '[data-target-edit]')), 'Tombol "Ubah target" bila bulan sudah ber-target');
  let v = await axe(rina, 'main');
  ok(v.length === 0, 'axe capaian: ' + (v.join(', ') || '0 pelanggaran'));

  // ---------------------------------------------------------------- bulan tanpa target: realisasi + salin dari bulan lalu
  await rina.goto(B + '/target?periode=' + NEXT);
  ok(await rina.isVisible('[data-target-empty]') && new RegExp(NEXT_NAME + ' belum punya target').test(await text(rina, '[data-target-empty]')),
    'Bulan tanpa target: kartu ajakan "<bulan> belum punya target"');
  ok(/Atur target/.test(await text(rina, 'main')) && await rina.$$eval('#target-table thead th', t => t.length) === 5,
    'Realisasi keempat KPI per BA (tabel 5 kolom)');
  v = await axe(rina, 'main');
  ok(v.length === 0, 'axe bulan tanpa target: ' + (v.join(', ') || '0 pelanggaran'));
  await rina.click('[data-copy-prev]');
  await Promise.all([rina.waitForEvent('load'), rina.click('[data-confirm-accept]')]);
  ok(+sql(`SELECT COUNT(*) FROM kpi_targets WHERE periode = '${NEXT}-01'`) > 0 && await rina.locator('[data-team]').count() > 0,
    'Salin dari bulan lalu → halaman berganti ke capaian');

  // ---------------------------------------------------------------- Atur target: KPI bawaan, isi semua, simpan
  await rina.goto(B + '/target/atur?periode=' + FREE);
  const used = await rina.$$eval('[data-kpi-use]:checked', c => c.map(x => x.value));
  ok(used.join() === 'konsumen,penjualan', 'KPI bawaan bulan kosong: Data konsumen + Nilai penjualan');
  ok(!await rina.isVisible('#target-table [data-field][data-kpi-col="terjual"]') && await rina.isVisible('#target-table [data-field][data-kpi-col="konsumen"]'),
    'Kolom KPI tidak dipakai tersembunyi');
  ok(await rina.isDisabled('[data-save]') && !await rina.isVisible('[data-target-late]'), 'Simpan nonaktif sebelum ada perubahan; bulan depan tanpa peringatan');
  const n = await rina.$$eval('#target-table [data-entity]', t => t.length);
  await rina.fill('[data-fill-all="konsumen"]', '90');
  await rina.click('[data-apply-all="konsumen"]');
  await rina.fill('[data-fill-all="penjualan"]', '5000000');
  await rina.click('[data-apply-all="penjualan"]');
  ok(await text(rina, '[data-dirty-text]') === (n * 2) + ' target diubah', `Hitung perubahan: ${await text(rina, '[data-dirty-text]')}`);
  ok(await rina.inputValue('#target-table input[data-m="penjualan"]') === '5.000.000'
    && /bg-accent-soft/.test(await rina.getAttribute('#target-table input[data-m="konsumen"]', 'class')), 'Rupiah bertitik ribuan, isian berubah diberi warna');
  v = await axe(rina, 'main');
  ok(v.length === 0, 'axe Atur target: ' + (v.join(', ') || '0 pelanggaran'));
  await Promise.all([rina.waitForURL(new RegExp('/target\\?periode=' + FREE)), rina.click('[data-save]')]);
  ok(sql(`SELECT CONCAT(COUNT(*), '|', MIN(konsumen), '|', MAX(penjualan), '|', COUNT(terjual)) FROM kpi_targets WHERE periode = '${FREE}-01'`)
    === n + '|90|5000000|0', 'Simpan → semua BA 90 org + Rp 5.000.000, Unit terjual kosong; kembali ke Target & KPI');
  ok(await rina.locator('[data-team]').count() === 2, 'Capaian hanya menampilkan 2 KPI dipakai');

  // KPI dilepas = dikosongkan untuk semua BA
  await rina.goto(B + '/target/atur?periode=' + FREE);
  ok((await rina.$$eval('[data-kpi-use]:checked', c => c.map(x => x.value))).join() === 'konsumen,penjualan', 'Buka lagi: KPI terpilih = KPI bulan ini');
  await rina.click('label:has([data-kpi-use][value="penjualan"])');
  ok(await text(rina, '[data-dirty-text]') === n + ' target diubah', 'Melepas Nilai penjualan menghitung ' + n + ' perubahan');
  await Promise.all([rina.waitForURL(/\/target\?/), rina.click('[data-save]')]);
  ok(sql(`SELECT CONCAT(COUNT(penjualan), '|', MIN(konsumen)) FROM kpi_targets WHERE periode = '${FREE}-01'`) === '0|90',
    'Nilai penjualan dikosongkan untuk semua BA, Data konsumen tetap');

  // Bulan berjalan: peringatan target berlaku seluruh bulan (mulai hari ke-8) + perubahan terakhir
  await rina.goto(B + '/target/atur?periode=' + NOW);
  const day = +sql('SELECT DAY(CURDATE())'), left = +sql('SELECT DAY(LAST_DAY(CURDATE())) - DAY(CURDATE())');
  const late = await rina.isVisible('[data-target-late]');
  ok(day >= 8 ? late && new RegExp(left + ' hari tersisa').test(await text(rina, '[data-target-late]')) : !late,
    `Peringatan bulan berjalan (hari ke-${day}): ${late ? left + ' hari tersisa' : 'tidak tampil'}`);
  ok((await rina.$$eval('[data-kpi-use]:checked', c => c.length)) === 4, 'Bulan berjalan (demo): keempat KPI terpilih');

  // ---------------------------------------------------------------- HP: tab KPI
  const phone = await login('rina.admin@primaderma.id', { width: 390, height: 844 });
  await phone.goto(B + '/target');
  ok(await phone.locator('[data-kpi-tabs] [data-kpi-tab]').count() === 4 && await phone.isVisible('ul[data-kpi-panel="konsumen"]')
    && !await phone.isVisible('#target-table'), 'HP: tab KPI, daftar Data konsumen tampil, tabel desktop tersembunyi');
  await phone.click('[data-kpi-tab="penjualan"]');
  ok(await phone.isVisible('ul[data-kpi-panel="penjualan"]') && !await phone.isVisible('ul[data-kpi-panel="konsumen"]')
    && await phone.getAttribute('[data-kpi-tab="penjualan"]', 'aria-selected') === 'true', 'HP: tab Nilai penjualan mengganti daftar');
  ok(await noHScroll(phone), 'HP Target & KPI: tanpa geser horizontal');

  await phone.goto(B + '/target/atur?periode=' + FREE);
  ok(await phone.isVisible('#target-table input[data-m="konsumen"]') && !await phone.isVisible('[data-kpi-off]'), 'HP Atur target: tab Data konsumen berisi isian');
  await phone.click('[data-kpi-edit-tab="penjualan"]');
  ok(await phone.isVisible('[data-kpi-off]') && /Nilai penjualan belum dipakai/.test(await text(phone, '[data-kpi-off]')),
    'HP: tab KPI tidak dipakai → ajakan "Pakai KPI ini"');
  await phone.click('[data-kpi-on]');
  ok(await phone.isVisible('#target-table input[data-m="penjualan"]') && await phone.getAttribute('[data-kpi-edit-tab="penjualan"]', 'data-used') !== null,
    'HP: Pakai KPI ini → isian Nilai penjualan tampil, tab bertanda ✓');
  ok(await noHScroll(phone), 'HP Atur target: tanpa geser horizontal');
  v = await axe(phone, 'main');
  ok(v.length === 0, 'axe Atur target di HP: ' + (v.join(', ') || '0 pelanggaran'));

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  await browser.close();
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

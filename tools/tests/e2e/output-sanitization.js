// Uji sanitasi output: data berisi HTML/skrip tidak tereksekusi, sel Excel berawalan formula tetap teks
const { chromium } = require('playwright-core');
const env = require('../lib/env');
const { execSync } = require('child_process');
const B = env.BASE + '/index.php';
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

// Data jahat (disimpan langsung ke DB, seolah lolos dari input lain)
sql(`UPDATE stores SET nama_toko='Galuh </script><script>window.__xs=1</script>' WHERE id=2`);
sql(`UPDATE products SET nama_produk='PRIMADERMA </script><img src=x onerror=window.__xp=1>' WHERE id=5`);
sql(`UPDATE cities SET nama_kota='Kediri<img src=x onerror=window.__xc=1>' WHERE id=1`);
sql(`UPDATE users SET nama_lengkap='<b>Ayu</b> Pratiwi' WHERE id=10`);
sql(`UPDATE logbooks l JOIN visits v ON v.id=l.visit_id SET l.nama_customer='=HYPERLINK("http://evil","klik")' WHERE v.store_id=1 ORDER BY l.id DESC LIMIT 1`);
sql(`UPDATE logbooks l JOIN visits v ON v.id=l.visit_id SET l.topik_edukasi='+cmd|calc' WHERE v.store_id=1 ORDER BY l.id DESC LIMIT 1`);

(async () => {
  const browser = await chromium.launch(env.browserOptions());
  const errors = [];
  async function login(email, vp) {
    const p = await (await browser.newContext({ viewport: vp || { width: 1366, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    p.on('dialog', d => { errors.push('dialog: ' + d.message()); d.dismiss(); });
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForURL(/dashboard/);
    return p;
  }
  const pwned = p => p.evaluate(() => !!(window.__xs || window.__xp || window.__xc));

  const pages = ['dashboard', 'jadwal', 'stok?toko=2', 'performa', 'performa/ba/10', 'logbook', 'riwayat/kunjungan', 'target', 'target?tab=ba', 'laporan/penjualan?periode=30', 'master/produk', 'master/toko', 'master/ba', 'master/kota', 'pengguna'];
  const ad = await login('rina.admin@primaderma.id');
  for (const u of pages) {
    await ad.goto(B + '/' + u);
    ok(!(await pwned(ad)), `Admin /${u}: tidak ada skrip dari data yang tereksekusi`);
  }
  // Modal jadwal: toko dirakit lewat JS dari nama toko
  await ad.goto(B + '/jadwal');
  await ad.click('button:has-text("Jadwal Manual")');
  await ad.selectOption('#sc-ba', '11');
  const optText = await ad.$$eval('#sc-store option', os => os.map(o => o.textContent));
  ok(optText.some(t => t.includes('</script><script>')) && !(await pwned(ad)), 'Pilihan toko di form jadwal menampilkan nama sebagai teks');
  // Avatar BA (inisial) & nama ber-HTML tampil sebagai teks
  await ad.goto(B + '/performa');
  ok((await ad.locator('#perf-table').textContent()).includes('<b>Ayu</b> Pratiwi'), 'Nama BA berisi tag tampil apa adanya (ter-escape)');

  const tl = await login('bayu.tl@primaderma.id');
  for (const u of ['dashboard', 'jadwal', 'logbook', 'stok?toko=2', 'laporan/penjualan?periode=30']) {
    await tl.goto(B + '/' + u);
    ok(!(await pwned(tl)), `TL /${u}: aman`);
  }
  ok((await tl.textContent('[data-wilayah]')).includes('<img'), 'Nama kota di header tampil sebagai teks');
  // Halaman surat permohonan: subjudul page_header berisi nama BA, toko, kota (dulu tidak di-escape)
  const surat = sql("SELECT r.id FROM stock_requests r WHERE r.ba_id=10 LIMIT 1");
  for (const u of ['permohonan', 'permohonan/lihat/' + surat]) {
    await tl.goto(B + '/' + u);
    const injected = await tl.evaluate(() => document.querySelectorAll('main > div:first-of-type img, main > div:first-of-type b').length);
    ok(!(await pwned(tl)) && injected === 0, `TL /${u}: subjudul halaman tidak merender HTML dari data`);
  }
  ok((await tl.textContent('main h1 + p')).includes('<b>Ayu</b> Pratiwi'), 'Subjudul surat menampilkan nama sebagai teks apa adanya');

  // BA: data produk & toko ditanam di <script> (js_json)
  const ba = await login('siti.ba@primaderma.id', { width: 390, height: 844 });
  for (const u of ['dashboard', 'kunjungan', 'logbook/tambah', 'stok']) {
    await ba.goto(B + '/' + u);
    ok(!(await pwned(ba)), `BA /${u}: aman`);
  }
  await ba.goto(B + '/logbook/tambah');
  if (await ba.locator('[data-add-item=Purchase]').count()) {
    await ba.click('[data-add-item=Purchase]');
    const names = await ba.$$eval('[data-group=Purchase] [data-item-product] option', os => os.map(o => o.textContent));
    ok(names.some(t => t.includes('</script><img')) && !(await pwned(ba)), 'Form LogBook: nama produk berisi tag tetap jadi teks (JSON aman di <script>)');
  }

  // Excel: teks berawalan = + - @ disimpan sebagai teks (inline string), tidak ada sel rumus; angka tetap angka
  const xl = async url => {
    const r = await ad.request.get(B + url);
    const f = env.out('dl_' + Date.now() + '.xlsx');
    require('fs').writeFileSync(f, await r.body());
    const j = JSON.parse(execSync(JSON.stringify(env.PHP) + ' ' + JSON.stringify(env.XLSX_DUMP) + ' ' + JSON.stringify(f)).toString());
    require('fs').unlinkSync(f);
    j.ctype = r.headers()['content-type'];
    return j;
  };
  const lbx = await xl('/logbook/export?dari=2020-01-01');
  const cell = (j, col, re) => j.rows.map((r, i) => ({ v: r[j.header.indexOf(col)], t: j.types[i][j.header.indexOf(col)] })).find(c => re.test(c.v || ''));
  const evil = cell(lbx, 'Customer', /^=HYPERLINK/), plus = cell(lbx, 'Topik Edukasi', /^\+cmd/);
  ok(/spreadsheetml/.test(lbx.ctype) && lbx.formulas === 0 && evil && evil.t === 's' && evil.v === '=HYPERLINK("http://evil","klik")', 'Excel: nama customer berawalan "=" tersimpan sebagai teks apa adanya (bukan rumus)');
  ok(plus && plus.t === 's', 'Excel: topik berawalan "+" tersimpan sebagai teks');
  const hp = cell(lbx, 'No. HP', /^08/);
  ok(hp && hp.t === 's', 'Excel: nomor HP 08… tetap teks (angka 0 di depan tidak hilang)');
  const lap = await xl('/laporan/export?periode=30');
  const nilai = lap.rows.map((r, i) => lap.types[i][lap.header.indexOf('Nilai Penjualan (Rp)')]).filter(Boolean);
  ok(nilai.length && nilai.every(t => t === 'n'), 'Excel: kolom nilai penjualan bertipe angka');

  console.log('\nJS errors: ' + (errors.length ? errors.join('\n') : 'none'));
  if (errors.length) failures++;
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

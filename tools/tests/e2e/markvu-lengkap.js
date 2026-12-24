// Analisis Kulit Mark-Vu Retail — Tahap 3A (migrasi 106, docs/keputusan/2026-12-24-markvu-retail.md): laporan lengkap 3 sisi wajah.
// Tablet mengambil daftar sisi, laporan, Baumann, indikator & foto cahaya sisi depan → server memeriksa & menyimpan; foto depan lengkap
// (indikator 800 px), sisi kiri/kanan foto wajah saja; QR sisi lain dari sesi yang sama dikenali "sudah disimpan"; gagal → ringkasan
// sisi QR saja; hasil lama dilengkapi lewat "Lengkapi laporan".
// Tahap 3B: tampilan — ringkasan dari sisi depan, tab Depan/Kiri/Kanan, indikator per kategori, kartu Baumann, foto berkelompok.
// API Mark-Vu DICEGAT (ctx.route) dan dijawab jawaban fiktif tools/tests/fixtures/markvu/ — tidak ada panggilan ke vendor.
// Satu sesi = 3 kode pemeriksaan dengan 12 digit akhir sama (depan 11111111-…, kiri 22222222-…, kanan 33333333-…); cffz sesi
// = aaaaaaaa-bbbb-4ccc-8ddd-<12 digit itu>.
const env = require('../lib/env');
const fs = require('fs');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

const FIX = {};
for (const k of ['laporan', 'pengukuran', 'sisi', 'baumann', 'cahaya', 'indikator']) FIX[k] = fs.readFileSync(env.fixture('markvu/' + k + '.json'), 'utf8');
const C0 = '11111111-2222-4333-8444-555555555555';
const J = 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';
const tail = n => String(n).padStart(12, '0');
const side = (prefix, n) => prefix + '-2222-4333-8444-' + tail(n);
const cf = n => side('11111111', n);
const left = n => side('22222222', n);
const QR = c => `https://aisiausa.umersoft.com:8861/index.html?activeKey=2&jgbm=${J}&cfxh=${c}&xtyy=Indonesia`;
const PHONE = {};
const NO_SIDES = {};   // 12 digit akhir → daftar sisi gagal diambil (tablet memakai ringkasan sisi QR saja)
const FRONT_81 = {};   // 12 digit akhir → laporan sisi depan berskor 81, usia kulit 27, masalah serius Kerutan (sisi lain 74)
const json = o => JSON.stringify(o);
/** Jawaban fiktif: kode pemeriksaan & folder foto per sisi (alamat foto tiap sisi berbeda, seperti aslinya) */
const forSide = (text, c) => text.split(C0).join(c).split('/uji/uji/').join('/uji/' + c + '/');
const reply = (path, q) => {
  const c = (q.get('cfxh') || '').toLowerCase(), cffz = (q.get('cffz') || '').toLowerCase();
  if (/GetSkinMeasurement/.test(path)) return forSide(FIX.pengukuran, c).split(J).join('aaaaaaaa-bbbb-4ccc-8ddd-' + c.slice(-12));
  if (/GetCfxxkByCffz/.test(path)) {
    if (NO_SIDES[cffz.slice(-12)]) return null;
    return FIX.sisi.split('-2222-4333-8444-555555555555').join('-2222-4333-8444-' + cffz.slice(-12)).split(J).join(cffz);
  }
  if (/GetReportResultItemNewVersion/.test(path)) {
    const d = JSON.parse(forSide(FIX.laporan, c));
    if (c in PHONE) d.api_data.Hyxx.sjhm = PHONE[c];
    if (FRONT_81[c.slice(-12)] && c.startsWith('11111111')) {
      Object.assign(d.api_data, { zhjcz: '81', PredictAge: '27' });
      d.api_data.SeriousProblem.SkinIndicators = 'Kerutan';
    }
    return json(d);
  }
  if (/GetJffxResultItems/.test(path)) return forSide(FIX.baumann, c);
  if (/GetFacePhotosNew/.test(path)) return forSide(FIX.cahaya, c);
  if (/GetPfjcResultItem/.test(path)) return forSide(FIX.indikator, c).split('{kode}').join(q.get('jclx'));
  return null;
};
const calls = {};

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, vp) {
    const ctx = await browser.newContext({ viewport: vp || { width: 1280, height: 900 } });
    await ctx.route('https://aisiausa.umersoft.com:8871/**', route => {
      const u = new URL(route.request().url());
      const name = u.pathname.split('/').pop();
      calls[name] = (calls[name] || 0) + 1;
      const body = reply(u.pathname, u.searchParams);
      if (body === null) return route.fulfill({ status: 500, headers: { 'Access-Control-Allow-Origin': '*' }, body: '' });
      route.fulfill({ status: 200, contentType: 'application/json', headers: { 'Access-Control-Allow-Origin': '*' }, body });
    });
    const p = await ctx.newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await env.afterLogin(p);
    return p;
  }
  const text = async (p, sel) => ((await p.locator(sel).first().textContent()) || '').replace(/\s+/g, ' ').trim();
  const status = async (p, path) => (await p.goto(B + '/' + path)).status();
  const scan = async (p, link) => {
    await p.goto(B + '/analisis-kulit/pindai');
    await p.click('[data-markvu-paste-toggle]');
    await p.fill('[data-markvu-link]', link);
    await p.click('[data-markvu-paste] button[type=submit]');
    await p.waitForFunction(() => !document.querySelector('[data-markvu-preview]').hidden
      || document.querySelector('[data-markvu-status]').classList.contains('text-red-700'), null, { timeout: 30000 });
  };
  const save = async p => {
    await p.check('[data-markvu-form] input[name=persetujuan]');
    await Promise.all([p.waitForURL(/analisis-kulit\/lihat\/\d+$/), p.click('[data-markvu-form] button[type=submit]')]);
    return +p.url().split('/').pop();
  };
  const photosDone = p => p.waitForSelector('[data-markvu-photos]:not([data-markvu-photo-pending])', { timeout: 60000 });
  const count = (table, where) => sql(`SELECT COUNT(*) FROM ${table} WHERE ${where}`);

  // ---------------------------------------------------------------- migrasi 106
  const col = (t, c) => sql(`SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '${t}' AND COLUMN_NAME = '${c}'`);
  ok(sql("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'markvu_check_sides'") === '1'
    && col('markvu_checks', 'lengkap_pada') === '1' && ['ukuran', 'sisi', 'jenis', 'kode'].every(c => col('markvu_photos', c) === '1'),
    'Migrasi 106: tabel markvu_check_sides, markvu_checks.lengkap_pada, markvu_photos ukuran/sisi/jenis/kode');

  // ---------------------------------------------------------------- pindai → laporan lengkap 3 sisi
  const ayu = await login('ayu.ba@primaderma.id');
  PHONE[cf(1)] = '081277710001';
  await scan(ayu, QR(cf(1)));
  ok(/^Laporan lengkap terbaca \(3 sisi wajah · 54 indikator · 30 foto\)\./.test(await text(ayu, '[data-markvu-status]'))
    && calls.GetCfxxkByCffz === 1 && calls.GetReportResultItemNewVersion === 3 && calls.GetJffxResultItems === 3
    && calls.GetFacePhotosNew === 1 && calls.GetPfjcResultItem === 54,
    'Pratinjau: laporan lengkap 3 sisi terbaca (tablet: daftar sisi, 3 laporan, 3 Baumann, foto cahaya depan, 54 indikator)');
  ok((await ayu.inputValue('[data-markvu-field="lengkap"]')).length > 10000, 'Kiriman lengkap ikut di form simpan');
  const id1 = await save(ayu);
  ok(sql(`SELECT lengkap_pada IS NOT NULL FROM markvu_checks WHERE id = ${id1}`) === '1'
    && sql(`SELECT GROUP_CONCAT(CONCAT(sisi, '=', LEFT(cfxh, 8)) ORDER BY sisi) FROM markvu_check_sides WHERE check_id = ${id1}`)
      === 'depan=11111111,kanan=33333333,kiri=22222222',
    'Tersimpan: waktu laporan lengkap + kode 3 sisi');
  ok(sql(`SELECT CONCAT_WS('|', JSON_LENGTH(data, '$.lengkap.sisi'), JSON_LENGTH(data, '$.lengkap.sisi.depan.indikator'),
      JSON_UNQUOTE(JSON_EXTRACT(data, '$.lengkap.sisi.depan.baumann.tipe')), JSON_UNQUOTE(JSON_EXTRACT(data, '$.lengkap.sisi.depan.indikator."1024".nama')))
    FROM markvu_checks WHERE id = ${id1}`) === '3|18|OSPW|Tabir surya', 'Data lengkap: 3 sisi, 18 indikator per sisi, Baumann, nama indikator Indonesia');
  ok(sql(`SELECT CONCAT_WS('|', COUNT(*), SUM(jenis = 'cahaya'), SUM(jenis = 'indikator' AND ukuran = 800), SUM(jenis = 'wajah'), SUM(sisi = 'depan'))
    FROM markvu_photos WHERE check_id = ${id1}`) === '30|9|18|3|28', 'Antrean foto: depan 28 (wajah, 9 cahaya, 18 indikator 800 px), kiri & kanan wajah');

  // ---------------------------------------------------------------- foto diunduh bertahap
  await photosDone(ayu);
  ok(sql(`SELECT COUNT(*) FROM markvu_photos WHERE check_id = ${id1} AND foto IS NOT NULL`) === '30'
    && await ayu.locator('[data-markvu-photo] img').count() === 30, 'Halaman hasil: 30 foto diunduh server bertahap (diulang otomatis)');
  const size = label => ayu.locator('[data-markvu-photo]').filter({ has: ayu.getByText(label, { exact: true }) }).locator('img')
    .evaluate(i => new Promise(res => {
      const done = () => res(Math.max(i.naturalWidth, i.naturalHeight));
      i.scrollIntoView(); if (i.complete && i.naturalWidth) done(); else i.addEventListener('load', done);
    }));
  await ayu.click('[data-markvu-photo-group="indikator"] summary');
  ok(await size('Depan · Wajah') === 1200 && await size('Depan · Sebum zona T') === 800 && await size('Kiri · Wajah') === 1200,
    'Ukuran salinan: foto wajah 1200 px, gambar indikator 800 px');
  ok(/Lengkap · 3 sisi wajah \(Depan, Kiri, Kanan\)/.test(await text(ayu, '[data-markvu-meta]')) && await ayu.locator('[data-markvu-complete]').count() === 0
    && !(await ayu.content()).includes('aliyuncs'), 'Isi laporan: Lengkap 3 sisi; tanpa tombol Lengkapi; alamat foto vendor tidak muncul');

  // ---------------------------------------------------------------- 3B: tampilan laporan lengkap
  const groups = await ayu.$$eval('[data-markvu-photo-group]', g => g.map(x => x.dataset.markvuPhotoGroup + ':' + x.querySelectorAll('[data-markvu-photo]').length));
  ok(groups.join() === 'wajah:3,cahaya:9,indikator:18' && await ayu.locator('[data-markvu-photo-group="cahaya"] figcaption').first().textContent() === 'Depan · Cahaya putih',
    'Foto berkelompok: wajah per sisi (3), 9 jenis cahaya, gambar indikator (18, dilipat)');
  await ayu.reload();
  const tabs = await ayu.$$eval('[data-markvu-side-tab]', t => t.map(x => x.textContent.replace(/\s+/g, ' ').trim() + '=' + x.getAttribute('aria-selected')));
  ok(tabs.join() === 'Depan 74=true,Kiri 74=false,Kanan 74=false' && await ayu.isVisible('[data-markvu-side="depan"]')
    && await ayu.isHidden('[data-markvu-side="kiri"]') && await ayu.isVisible('[data-markvu-main-note]'),
    'Tab sisi Depan/Kiri/Kanan (skor tiap sisi), Depan terbuka; catatan ringkasan dari sisi depan');
  const depan = ayu.locator('[data-markvu-side="depan"]');
  ok(await depan.locator('[data-markvu-category]').count() === 7 && await depan.locator('[data-markvu-indicator]').count() === 18
    && (await depan.locator('[data-markvu-category="matahari"]').textContent()).includes('Tabir surya'),
    'Sisi depan: 7 kategori, 18 indikator berlabel Indonesia');
  await depan.locator('[data-markvu-indicator="1008"] summary').click();
  const ind = depan.locator('[data-markvu-indicator="1008"]');
  ok(/Rentang: Rentang uji/.test(await text(ayu, '[data-markvu-side="depan"] [data-markvu-indicator="1008"]'))
    && (await ind.textContent()).includes('Uraian uji indikator 1008.') && await ind.locator('[data-markvu-indicator-image]').waitFor({ timeout: 10000 }).then(() => true, () => false),
    'Indikator dibuka: rentang, uraian, perhatian, gambar analisisnya');
  ok(await depan.locator('[data-markvu-baumann-type]').textContent() === 'OSPW'
    && (await depan.locator('[data-markvu-pole-on]').evaluateAll(p => p.map(x => x.dataset.markvuPole).join(''))) === 'OSPW'
    && (await depan.locator('[data-markvu-baumann]').textContent()).includes('Saran Baumann uji.'),
    'Kartu Baumann: tipe OSPW, kutub terpilih ditandai, teks saran');
  await ayu.click('[data-markvu-side-tab="kiri"]');
  ok(await ayu.isVisible('[data-markvu-side="kiri"]') && await ayu.isHidden('[data-markvu-side="depan"]')
    && await ayu.getAttribute('[data-markvu-side-tab="kiri"]', 'aria-selected') === 'true'
    && await ayu.locator('[data-markvu-side="kiri"] [data-markvu-indicator-image]').count() === 0,
    'Tab Kiri: panel kiri tampil (tanpa gambar indikator — foto lengkap hanya sisi depan)');

  // ---------------------------------------------------------------- 3B: QR sisi kiri dipindai pertama → ringkasan tetap dari sisi depan
  FRONT_81[tail(5)] = true;
  PHONE[left(5)] = '';
  await scan(ayu, QR(left(5)));
  ok(await ayu.locator('[data-markvu-preview] [data-markvu-lengkap]').count() === 1 && /^Skor kulit\s*81/.test(await text(ayu, '[data-markvu-skor]')),
    'Pratinjau QR sisi kiri: laporan per sisi tampil, ringkasan dari sisi depan (81)');
  const id5 = await save(ayu);
  ok(sql(`SELECT CONCAT_WS('|', cfxh = '${left(5)}', skor, usia_kulit, masalah_utama) FROM markvu_checks WHERE id = ${id5}`) === '1|81|27|Kerutan'
    && /Kiri 74/.test(await text(ayu, '[data-markvu-side-tab="kiri"]')) && /Depan 81/.test(await text(ayu, '[data-markvu-side-tab="depan"]')),
    'Tersimpan dengan kode QR sisi kiri; skor, usia kulit & masalah utama dari sisi depan');

  // ---------------------------------------------------------------- QR sisi lain dari sesi yang sama
  await scan(ayu, QR(left(1)));
  ok(await ayu.isVisible('[data-markvu-sudah]') && (await ayu.getAttribute('[data-markvu-sudah-link]', 'href')).endsWith('/analisis-kulit/lihat/' + id1)
    && await ayu.isDisabled('[data-markvu-form] button[type=submit]'), 'QR sisi kiri dari sesi yang sama: "sudah pernah disimpan" + tautan ke hasilnya');
  const STORE = sql(`SELECT store_id FROM markvu_checks WHERE id = ${id1}`);
  const body = (c, extra) => Object.assign({ tautan: QR(c), laporan: reply('GetReportResultItemNewVersion', new URLSearchParams({ cfxh: c })),
    pengukuran: reply('GetSkinMeasurement', new URLSearchParams({ cfxh: c })), store_id: STORE, nama: 'UJI', gender: 'Perempuan', persetujuan: '1' }, extra || {});
  let r = await env.api(ayu, 'analisis-kulit/simpan', body(left(1)));
  ok(!r.ok && /sudah pernah disimpan/.test(r.message) && count('markvu_checks', `cfxh = '${left(1)}'`) === '0', 'Simpan QR sisi kiri lewat API → ditolak');

  // ---------------------------------------------------------------- daftar sisi gagal → ringkasan sisi QR saja
  NO_SIDES[tail(2)] = true;
  PHONE[cf(2)] = '';
  await scan(ayu, QR(cf(2)));
  ok(/^Laporan terbaca\. Periksa/.test(await text(ayu, '[data-markvu-status]')) && await ayu.inputValue('[data-markvu-field="lengkap"]') === '',
    'Daftar sisi gagal diambil: tetap lanjut dengan ringkasan sisi QR');
  const id2 = await save(ayu);
  ok(sql(`SELECT IFNULL(lengkap_pada, 'NULL') FROM markvu_checks WHERE id = ${id2}`) === 'NULL' && count('markvu_check_sides', `check_id = ${id2}`) === '0'
    && count('markvu_photos', `check_id = ${id2}`) === '5', 'Tersimpan tanpa laporan lengkap: 5 foto ringkasan, tanpa sisi');
  await photosDone(ayu);
  ok(await ayu.isVisible('[data-markvu-complete-link]') && /Ringkasan sisi wajah dari QR/.test(await text(ayu, '[data-markvu-meta]')),
    'Halaman hasil: tombol Lengkapi laporan + isi laporan "Ringkasan sisi wajah dari QR"');

  // ---------------------------------------------------------------- Lengkapi laporan
  const sinta = await login('sinta.mr@primaderma.id');
  const maya = await login('maya.ba@primaderma.id');
  ok(await status(sinta, 'analisis-kulit/pindai?lengkapi=' + id2) === 403 && await status(maya, 'analisis-kulit/pindai?lengkapi=' + id2) === 404
    && await status(ayu, 'analisis-kulit/pindai?lengkapi=' + id1) === 404, 'Lengkapi: MR 403, BA toko lain 404, hasil yang sudah lengkap 404');
  await sinta.goto(B + '/analisis-kulit/lihat/' + id2);
  ok(await sinta.locator('[data-markvu-complete]').count() === 0, 'MR: tanpa tombol Lengkapi laporan');
  await ayu.goto(B + '/analisis-kulit/lihat/' + id2);
  await Promise.all([ayu.waitForURL(/pindai\?lengkapi=\d+$/), ayu.click('[data-markvu-complete-link]')]);
  ok(await ayu.isVisible('[data-markvu-lengkapi]'), 'Halaman Lengkapi laporan: kartu keterangan, dibaca otomatis');
  ok(/Data 3 sisi wajah tidak bisa diambil/.test(await ayu.waitForFunction(() => {
    const s = document.querySelector('[data-markvu-status]');
    return s.classList.contains('text-red-700') && s.textContent;
  }, null, { timeout: 30000 }).then(h => h.jsonValue())) && await ayu.isHidden('[data-markvu-form]'),
  'Daftar sisi masih gagal → pesan galat, form customer tidak muncul');
  delete NO_SIDES[tail(2)];
  await Promise.all([ayu.waitForURL(/analisis-kulit\/lihat\/\d+$/, { timeout: 30000 }), ayu.click('[data-markvu-ulang-retry]')]);
  ok(+ayu.url().split('/').pop() === id2 && sql(`SELECT lengkap_pada IS NOT NULL FROM markvu_checks WHERE id = ${id2}`) === '1'
    && count('markvu_check_sides', `check_id = ${id2}`) === '3' && sql(`SELECT JSON_LENGTH(data, '$.lengkap.sisi') FROM markvu_checks WHERE id = ${id2}`) === '3'
    && sql(`SELECT CONCAT_WS('|', skor, IFNULL(customer_id, 'NULL')) FROM markvu_checks WHERE id = ${id2}`) === '74|NULL',
    'Coba lagi → laporan lengkap tersimpan ke hasil yang sama (ringkasan & customer tetap)');
  ok(count('markvu_photos', `check_id = ${id2}`) === '34' && count('markvu_photos', `check_id = ${id2} AND foto IS NOT NULL AND jenis IS NULL`) === '5',
    'Foto: 5 foto ringkasan tetap + 29 foto baru (wajah depan yang sama tidak diantrekan dua kali)');
  await photosDone(ayu);
  ok(await ayu.locator('[data-markvu-photo] img').count() === 34 && await ayu.locator('[data-markvu-complete]').count() === 0,
    'Halaman hasil: 34 foto, tombol Lengkapi hilang');
  await ayu.goto(B + '/analisis-kulit');
  r = await env.api(ayu, 'analisis-kulit/lengkapi/' + id2, body(cf(2)));
  ok(!r.ok && /sudah lengkap/.test(r.message), 'Lengkapi hasil yang sudah lengkap lewat API → ditolak');
  r = await env.api(ayu, 'analisis-kulit/simpan', body(cf(3), { no_hp: '' }));
  const id3 = r.ok ? +r.redirect.split('/').pop() : 0;
  r = await env.api(ayu, 'analisis-kulit/lengkapi/' + id3, body(cf(4)));
  ok(id3 && !r.ok && /bukan milik/.test(r.message), 'Lengkapi dengan QR hasil lain → ditolak');
  r = await env.api(ayu, 'analisis-kulit/lengkapi/' + id3, body(cf(3)));
  ok(!r.ok && /belum terbaca/.test(r.message) && sql(`SELECT IFNULL(lengkap_pada, 'NULL') FROM markvu_checks WHERE id = ${id3}`) === 'NULL',
    'Lengkapi tanpa data 3 sisi → ditolak');

  // ---------------------------------------------------------------- HP: aksesibilitas & tanpa geser horizontal
  NO_SIDES[tail(3)] = true;   // halaman Lengkapi tetap terbuka (tidak langsung tersimpan & berpindah)
  const phone = await login('ayu.ba@primaderma.id', { width: 390, height: 844 });
  for (const path of ['lihat/' + id1, 'lihat/' + id3, 'pindai?lengkapi=' + id3]) {
    await phone.goto(B + '/analisis-kulit/' + path);
    await phone.evaluate(AXE);
    const v = await phone.evaluate(async () => (await axe.run('main', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
    ok(v.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
      'HP ' + path + ': axe + tanpa geser horizontal — ' + (v.join(', ') || '0 pelanggaran'));
  }

  ok(errors.length === 0, 'Tanpa error JavaScript' + (errors.length ? ' — ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

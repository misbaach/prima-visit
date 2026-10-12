// Uji perbaikan Admin Wilayah: subtitle Master Produk & hari libur Jadwal (AW diberi izin lewat pengecualian akun)
const { chromium } = require('playwright-core');
const env = require('../lib/env');
const B = env.BASE;
const sql = env.sql;
let fail = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) fail++; };

(async () => {
  sql("INSERT INTO user_permissions (user_id, permission_id, boleh_akses) SELECT 6, id, 1 FROM permissions WHERE kode_fitur IN ('master.produk','jadwal.view','jadwal.holiday')");
  const provCities = sql("SELECT c.id FROM cities c JOIN users u ON u.id=6 WHERE c.provinsi_kode=u.provinsi_kode ORDER BY c.id").split(/\s+/).map(Number);
  const outside = Number(sql("SELECT c.id FROM cities c JOIN users u ON u.id=6 WHERE c.provinsi_kode<>u.provinsi_kode LIMIT 1"));
  const browser = await chromium.launch(env.browserOptions());
  const errors = [];
  const login = async email => {
    const p = await (await browser.newContext()).newPage();
    p.on('pageerror', e => errors.push(email + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
    return p;
  };
  const api = (p, url, data) => p.evaluate(([u, d]) => api(u, d), [url, data]);
  // Tanggal uji: hari kerja (Senin–Jumat) n hari ke depan — demo menandai tiap Minggu sebagai libur nasional
  const day = n => { const d = new Date(Date.now() + n * 864e5); while ([0, 6].includes(d.getDay())) d.setDate(d.getDate() + 1); return d.toISOString().slice(0, 10); };

  // Admin Wilayah (provinsi)
  const aw = await login('fajar.aw@primaderma.id');
  await aw.goto(B + '/master/produk');
  const sub = await aw.textContent('main');
  ok(!/belum punya wilayah/.test(sub) && /angka stok hanya dari \d+ toko aktif di wilayah Anda \(/.test(sub), 'AW: subtitle Master Produk menyebut toko di provinsinya');
  await aw.goto(B + '/jadwal');
  const opts = await aw.$$eval('form[action$="jadwal/libur_tambah"] select[name=kota_id] option', os => os.map(o => [o.value, o.textContent]));
  ok(opts.length === provCities.length + 1 && opts[0][1] === 'Pilih kota…' && opts.slice(1).every(o => provCities.includes(Number(o[0]))), `AW: pilihan kota libur = ${provCities.length} kota di provinsinya, tanpa "nasional"`);
  ok(await aw.getAttribute('form[action$="jadwal/libur_tambah"] select[name=kota_id]', 'required') !== null, 'AW: kota libur wajib dipilih');
  let r = await api(aw, 'jadwal/libur_tambah', { tanggal: day(20), keterangan: 'Uji AW tanpa kota' });
  ok(!r.ok && /Pilih kota/.test(r.message), 'AW: tanpa kota ditolak dengan pesan yang benar — ' + r.message);
  r = await api(aw, 'jadwal/libur_tambah', { tanggal: day(20), keterangan: 'Uji AW luar wilayah', kota_id: outside });
  ok(!r.ok, 'AW: kota di luar provinsi ditolak — ' + r.message);
  r = await api(aw, 'jadwal/libur_tambah', { tanggal: day(20), keterangan: 'Uji AW', kota_id: provCities[1] });
  ok(r.ok && sql(`SELECT kota_id FROM holidays WHERE keterangan='Uji AW'`) === String(provCities[1]), 'AW: libur kota di provinsinya tersimpan');

  // Team Leader (satu kota): tanpa pilihan kota, otomatis kotanya
  const tl = await login('bayu.tl@primaderma.id');
  await tl.goto(B + '/jadwal');
  ok(await tl.$('form[action$="jadwal/libur_tambah"] select[name=kota_id]') === null, 'TL: form libur tetap tanpa pilihan kota');
  r = await api(tl, 'jadwal/libur_tambah', { tanggal: day(24), keterangan: 'Uji TL' });
  ok(r.ok && sql(`SELECT kota_id FROM holidays WHERE keterangan='Uji TL'`) === sql('SELECT kota_id FROM users WHERE id=2'), 'TL: libur otomatis untuk kotanya');
  await tl.goto(B + '/master/produk').catch(() => {});

  // Admin (tanpa batas wilayah): pilihan nasional tetap ada
  const adm = await login('rina.admin@primaderma.id');
  await adm.goto(B + '/jadwal');
  const first = await adm.$eval('form[action$="jadwal/libur_tambah"] select[name=kota_id] option', o => o.textContent);
  ok(first === 'Libur nasional (semua kota)', 'Admin: pilihan pertama tetap libur nasional');
  r = await api(adm, 'jadwal/libur_tambah', { tanggal: day(28), keterangan: 'Uji nasional' });
  ok(r.ok && sql(`SELECT IFNULL(kota_id,'NULL') FROM holidays WHERE keterangan='Uji nasional'`) === 'NULL', 'Admin: libur nasional tersimpan');
  await adm.goto(B + '/master/produk');
  ok(/kolom stok di sini = total semua toko/.test(await adm.textContent('main')), 'Admin: subtitle Master Produk tidak berubah');

  console.log('\nJS errors: ' + (errors.length ? errors.join('\n') : 'none'));
  console.log(fail ? fail + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(fail ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

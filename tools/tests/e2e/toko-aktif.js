// Toko aktif BA = toko hari ini (migrasi 030 → 040, lihat juga toko-hari-ini.js): satu pilihan toko berlaku di dashboard, LogBook, Stok, Permohonan & Analisis Kulit;
// mengganti toko saat ada isian yang belum disimpan meminta konfirmasi; pesan sukses LogBook menyebut tokonya.
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  const p = await (await browser.newContext({ viewport: { width: 390, height: 844 } })).newPage();
  p.on('pageerror', e => errors.push(e.message));
  await p.goto(B + '/login'); await p.fill('#email', 'siti.ba@primaderma.id'); await p.fill('#password', 'Primaderma123');
  await p.click('button[type=submit]'); await p.waitForURL(/dashboard/);
  const siti = sql("SELECT id FROM users WHERE email = 'siti.ba@primaderma.id'");
  const name = id => sql(`SELECT nama_toko FROM stores WHERE id = ${id}`);

  // ---------------------------------------------------------------- bawaan = toko LogBook terakhir, ganti di dashboard
  const last = env.lastStore(siti);
  ok(+await p.inputValue('[data-store-picker]') === last && await p.isVisible('[data-store-box] a[href$="logbook/tambah"]'),
    `Dashboard BA: kartu "Toko aktif" = toko LogBook terakhir (${name(last)}) + tombol Input LogBook`);
  const other = await p.$eval('[data-store-picker]', s => [...s.options].find(o => !o.selected).value);
  await Promise.all([p.waitForNavigation(), p.selectOption('[data-store-picker]', other)]);
  ok(await p.inputValue('[data-store-picker]') === other && (await p.textContent('[data-stok-perhatian] h2 + p')).includes(name(other)), `Ganti toko di dashboard → ringkasan stok ikut toko ${name(other)}`);

  const seen = {};
  for (const [u, sel] of [['logbook/tambah', '[data-store-picker]'], ['stok', '#pilih-toko'], ['permohonan/buat', '#rq-store'], ['analisis-kulit/tambah', '[data-store-picker]']]) {
    await p.goto(B + '/' + u); seen[u] = await p.inputValue(sel);
  }
  ok(Object.values(seen).every(v => v === other), 'Toko aktif dipakai otomatis di LogBook, Stok, Permohonan & Analisis Kulit — ' + JSON.stringify(seen));
  ok((await p.textContent('label[for=pilih-toko]')).trim() === 'Toko hari ini', 'Label pemilih toko sama di semua form: "Toko hari ini"');

  // ---------------------------------------------------------------- isian belum disimpan → konfirmasi dulu
  await p.goto(B + '/logbook/tambah');
  await p.fill('#nama_customer', 'Uji Toko Aktif');
  await p.selectOption('[data-store-picker]', String(last));
  await p.waitForSelector('#confirm-modal:not(.hidden)');
  ok(/logbook\/tambah$/.test(p.url()) && await p.inputValue('[data-store-picker]') === other && /belum disimpan/.test(await p.textContent('#confirm-modal')),
    'Ada isian: ganti toko menampilkan konfirmasi, halaman & pilihan tidak berubah dulu');
  await Promise.all([p.waitForNavigation(), p.click('[data-confirm-accept]')]);
  ok(+new URL(p.url()).searchParams.get('toko') === last && +await p.inputValue('[data-store-picker]') === last, 'Setuju → pindah ke toko yang dipilih');

  // ---------------------------------------------------------------- simpan LogBook: pesan menyebut toko, toko aktif = toko simpan
  const sample = sql("SELECT id FROM products WHERE jenis = 'Sample' AND status_aktif = 1 LIMIT 1");
  const w = sql('SELECT CONCAT(k.provinsi_kode, \'|\', k.kode, \'|\', kc.kode) FROM wil_kecamatan kc JOIN wil_kabupaten k ON k.kode = kc.kabupaten_kode LIMIT 1').split('|');
  const res = await p.evaluate(d => api('logbook/simpan', d), { store_id: other, no_hp: '081300009010', nama_customer: 'Uji Toko Aktif', gender: 'Perempuan',
    provinsi_kode: w[0], kabupaten_kode: w[1], kecamatan_kode: w[2], jam_kunjungan: '10:00', topik_edukasi: 'Uji toko aktif',
    'items[0][produk_id]': sample, 'items[0][jenis_item]': 'Sample', 'items[0][jumlah]': 1 });
  await p.goto(B + '/dashboard');
  ok(res.ok && sql(`SELECT v.store_id FROM logbooks l JOIN visits v ON v.id = l.visit_id WHERE l.id = ${res.id}`) === other && await p.inputValue('[data-store-picker]') === other,
    'LogBook tersimpan di toko yang dikirim & toko itu menjadi toko aktif');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

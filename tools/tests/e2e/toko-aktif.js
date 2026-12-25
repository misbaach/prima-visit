// Toko aktif BA = toko hari ini (migrasi 030 → 040, lihat juga toko-hari-ini.js): satu baris toko + "Ganti" di dashboard, LogBook, Stok
// & Analisis Kulit (form Permohonan memakai sebagai bawaan); "Ganti" saat ada isian yang belum disimpan meminta konfirmasi lalu kembali
// ke halaman asal; pesan sukses LogBook menyebut tokonya.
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
  const other = sql(`SELECT id FROM stores WHERE kota_id = (SELECT kota_id FROM users WHERE id = ${siti}) AND status_aktif = 1 AND id <> ${last} ORDER BY id LIMIT 1`);
  const pickStore = async id => { await p.check(`[data-today-option] input[value="${id}"]`); await Promise.all([p.waitForNavigation(), p.click('[data-today-form] button[type=submit]')]); };
  ok(await p.isVisible('[data-store-box] [data-store-change]') && await p.locator('[data-store-box] select').count() === 0, 'Dashboard BA: toko hari ini satu baris + tombol "Ganti" (tanpa dropdown)');
  await Promise.all([p.waitForNavigation(), p.click('[data-store-change]')]);
  ok(/toko-hari-ini/.test(p.url()) && await p.isVisible('[data-today-current]'), '"Ganti" membuka halaman pilih toko (menampilkan toko sekarang)');
  await pickStore(other);
  ok(/dashboard/.test(p.url()) && await p.inputValue('[data-store-picker]') === other && (await p.textContent('[data-stok-perhatian] h2 + p')).includes(name(other)),
    `Pilih ${name(other)} → kembali ke dashboard, ringkasan stok ikut toko itu`);

  const seen = {};
  for (const [u, sel] of [['logbook/tambah', '[data-store-picker]'], ['stok', '[data-store-picker]'], ['permohonan/buat', '#rq-store']]) {
    await p.goto(B + '/' + u); seen[u] = await p.inputValue(sel);
  }
  ok(Object.values(seen).every(v => v === other), 'Toko aktif dipakai otomatis di LogBook, Stok & Permohonan — ' + JSON.stringify(seen));
  await p.goto(B + '/logbook/tambah');
  ok((await p.textContent('[data-store-box]')).includes('stok toko ini dipakai') && (await p.textContent('[data-store-box] [data-store-name]')).trim() === name(other) && await p.isVisible('[data-store-box] [data-store-change]'),
    'Kepala Input LogBook: nama toko · kota · "stok toko ini dipakai" + Ganti toko');

  // ---------------------------------------------------------------- isian belum disimpan → konfirmasi dulu
  await p.goto(B + '/logbook/tambah');
  await p.fill('#no_hp', '0812-5555-0123');
  await p.click('[data-store-change]');
  await p.waitForSelector('#confirm-modal:not(.hidden)');
  ok(/logbook\/tambah$/.test(p.url()) && await p.inputValue('[data-store-picker]') === other && /belum disimpan/.test(await p.textContent('#confirm-modal')),
    'Ada isian: "Ganti" menampilkan konfirmasi, halaman & toko tidak berubah dulu');
  await Promise.all([p.waitForNavigation(), p.click('[data-confirm-accept]')]);
  await pickStore(last);
  ok(/logbook\/tambah/.test(p.url()) && +await p.inputValue('[data-store-picker]') === last, 'Setuju → pilih toko → kembali ke form LogBook dengan toko yang dipilih');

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

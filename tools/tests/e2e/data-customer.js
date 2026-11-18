// Data Customer (migrasi 032 & 034): kode KOTA-KODETOKO-NOMOR (urut per toko), asal bergabung (LogBook / Analisis Kulit) yang tidak berubah,
// ringkasan aktivitas, toko yang pernah didatangi (customer_toko), status Baru / Aktif / Tidak aktif (90 hari), semua role melihat customer
// se-Indonesia, filter toko/kota "bergabung atau pernah datang", detail, ekspor, dan tampilan di form LogBook & ekspor LogBook.
// Migrasi 032–034 diuji naik-turun (kode & ringkasan toko sama).
const { execFileSync } = require('child_process');
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };
const METRICS = ['pores', 'wrinkles', 'hidden_wrinkles', 'pigmentation', 'melanin', 'red', 'brown', 'sebum', 'porphyrin', 'skin_tone', 'radiance'];
const CODE = /^[A-Z0-9]{1,10}-[A-Z0-9]{1,10}-\d{6}$/;

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, vp) {
    const p = await (await browser.newContext({ viewport: vp || { width: 1366, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await env.afterLogin(p);   // BA/TL baru: pilih toko hari ini dulu
    return p;
  }
  const status = async (p, url) => (await p.goto(B + '/' + url)).status();
  const cust = (where, cols) => sql(`SELECT ${cols} FROM customers WHERE ${where}`);

  // ---------------------------------------------------------------- data lama diisi migrasi / data demo
  ok(sql("SELECT COUNT(*) = COUNT(kode) AND COUNT(*) = COUNT(DISTINCT kode) FROM customers") === '1'
    && sql('SELECT kode FROM customers').split(/\r?\n/).every(k => CODE.test(k)), 'Semua customer punya kode unik KOTA-KODETOKO-NOMOR');
  const joinDiff = sql(`SELECT COUNT(*) FROM customers c JOIN logbooks l ON l.customer_id = c.id AND NOT EXISTS (SELECT 1 FROM logbooks e WHERE e.customer_id = l.customer_id AND e.id < l.id)
    JOIN visits v ON v.id = l.visit_id JOIN stores s ON s.id = v.store_id JOIN cities k ON k.id = s.kota_id
    WHERE NOT (c.bergabung_pada <=> v.tanggal AND c.bergabung_store_id <=> v.store_id AND c.bergabung_kota_id <=> s.kota_id AND c.bergabung_ba_id <=> v.ba_id AND c.bergabung_via = 'LogBook'
      AND c.kode LIKE CONCAT(UPPER(k.kode_kota), '-%'))`);
  ok(joinDiff === '0', 'Asal bergabung = LogBook pertama (tanggal, toko, kota, BA) — dihitung ulang dengan SQL lain');
  const seqGap = sql(`SELECT COUNT(*) FROM (SELECT bergabung_store_id, COUNT(*) n, MAX(nomor) m, COUNT(DISTINCT nomor) d FROM customers WHERE bergabung_store_id IS NOT NULL GROUP BY bergabung_store_id) x WHERE n <> m OR n <> d`);
  ok(seqGap === '0', 'Nomor urut per toko berurutan 1…n tanpa lompat/ganda');
  const actDiff = sql(`SELECT COUNT(*) FROM customers c LEFT JOIN (SELECT customer_id, COUNT(*) n, SUM(nilai) t, MAX(tanggal) d FROM logbooks GROUP BY customer_id) x ON x.customer_id = c.id
    WHERE c.kunjungan <> IFNULL(x.n, 0) OR c.total_belanja <> IFNULL(x.t, 0) OR (x.d IS NOT NULL AND c.terakhir_datang < x.d)`);
  ok(actDiff === '0', 'Ringkasan aktivitas (kunjungan, total belanja, terakhir datang) sesuai LogBook');
  const storeDiff = sql(`SELECT COUNT(*) FROM (SELECT l.customer_id, v.store_id, COUNT(*) n, SUM(l.nilai) t, MIN(l.tanggal) a, MAX(l.tanggal) z FROM logbooks l JOIN visits v ON v.id = l.visit_id
    GROUP BY l.customer_id, v.store_id) x LEFT JOIN customer_toko ct ON ct.customer_id = x.customer_id AND ct.store_id = x.store_id
    WHERE ct.customer_id IS NULL OR ct.kunjungan <> x.n OR ct.total_belanja <> x.t OR ct.pertama_datang > x.a OR ct.terakhir_datang < x.z`);
  ok(storeDiff === '0' && +sql('SELECT COUNT(*) FROM customer_toko') > 0, 'Ringkasan per toko (customer_toko) sesuai LogBook: kunjungan, belanja, pertama & terakhir datang');

  // ---------------------------------------------------------------- customer baru lewat LogBook → kode toko berikutnya
  const ayu = await login('ayu.ba@primaderma.id');
  const ayuId = sql("SELECT id FROM users WHERE email = 'ayu.ba@primaderma.id'");
  const store = env.lastStore(ayuId);
  const [kotaKode, tokoKode] = sql(`SELECT CONCAT(UPPER(c.kode_kota), '|', UPPER(REGEXP_REPLACE(s.kode, '[^A-Za-z0-9]', ''))) FROM stores s JOIN cities c ON c.id = s.kota_id WHERE s.id = ${store}`).split('|');
  const next = +sql(`SELECT IFNULL(MAX(nomor), 0) + 1 FROM customers WHERE bergabung_store_id = ${store}`);
  await ayu.goto(B + '/logbook/tambah');
  const w = sql("SELECT CONCAT(k.provinsi_kode, '|', k.kode, '|', kc.kode) FROM wil_kecamatan kc JOIN wil_kabupaten k ON k.kode = kc.kabupaten_kode LIMIT 1").split('|');
  const jual = sql(`SELECT p.id FROM products p JOIN store_stocks s ON s.produk_id = p.id AND s.store_id = ${store} WHERE p.jenis = 'Jual' AND p.status_aktif = 1 AND s.stok > 5 LIMIT 1`);
  const entry = (over) => Object.assign({ store_id: store, no_hp: '081300007001', nama_customer: 'Uji Data Customer', gender: 'Perempuan', provinsi_kode: w[0], kabupaten_kode: w[1],
    kecamatan_kode: w[2], jam_kunjungan: '11:00', topik_edukasi: 'Uji data customer', 'items[0][produk_id]': jual, 'items[0][jenis_item]': 'Purchase', 'items[0][jumlah]': 2 }, over);
  let r = await ayu.evaluate(d => api('logbook/simpan', d), entry({}));
  const newId = sql("SELECT id FROM customers WHERE no_hp = '081300007001'");
  const value = +sql(`SELECT nilai FROM logbooks WHERE id = ${r.id}`);
  ok(r.ok && cust(`id = ${newId}`, 'kode') === `${kotaKode}-${tokoKode}-${String(next).padStart(6, '0')}`, `Customer baru di toko aktif → kode ${kotaKode}-${tokoKode}-${String(next).padStart(6, '0')} (nomor berikutnya di toko itu)`);
  ok(cust(`id = ${newId}`, "CONCAT_WS('|', bergabung_pada, bergabung_via, bergabung_store_id, bergabung_ba_id, kunjungan, total_belanja, terakhir_datang, terakhir_store_id)")
    === [sql('SELECT CURDATE()'), 'LogBook', store, ayuId, 1, value, sql('SELECT CURDATE()'), store].join('|'), 'Asal bergabung & aktivitas tercatat (hari ini, LogBook, toko, BA, 1 kunjungan, total belanja)');
  const code = cust(`id = ${newId}`, 'kode');
  const other = sql(`SELECT id FROM stores WHERE kota_id = (SELECT kota_id FROM stores WHERE id = ${store}) AND id <> ${store} AND status_aktif = 1 LIMIT 1`);
  r = await ayu.evaluate(d => api('logbook/simpan', d), entry({ store_id: other, 'items[0][jenis_item]': 'Sample', 'items[0][produk_id]': sql("SELECT id FROM products WHERE jenis = 'Sample' AND status_aktif = 1 LIMIT 1"), 'items[0][jumlah]': 1 }));
  ok(r.ok && cust(`id = ${newId}`, "CONCAT_WS('|', kode, bergabung_store_id, kunjungan, total_belanja, terakhir_store_id)") === [code, store, 2, value, other].join('|'),
    'Datang lagi di toko lain: kode & asal bergabung tetap, kunjungan +1, toko terakhir berubah');
  ok(sql(`SELECT GROUP_CONCAT(CONCAT(store_id, ':', kunjungan, ':', total_belanja) ORDER BY store_id = ${store} DESC) FROM customer_toko WHERE customer_id = ${newId}`) === `${store}:1:${value},${other}:1:0`,
    'customer_toko: dua toko tercatat terpisah (kunjungan & belanja per toko)');

  // ---------------------------------------------------------------- customer baru lewat Analisis Kulit
  await ayu.goto(B + '/analisis-kulit/tambah');
  const picked = await ayu.inputValue('[data-store-picker]');
  const d = { store_id: picked, no_hp: '081300007002', nama_customer: 'Uji Customer Analisis', gender: 'Perempuan', tanggal_lahir: '1995-01-02', tipe_kulit: 'Normal', persetujuan: '1',
    tanggal_pemeriksaan: sql('SELECT CURDATE()'), usia_kulit: '28', tipe_kulit_mesin: 'Normal', kemerahan: '1', jerawat: '1', kelembapan_total: '20', kelembapan_t: '20', kelembapan_u: '20',
    fitzpatrick: '3', lingkar_hitam: '1', pdf_sha256: '' };
  METRICS.forEach(k => { d[`metrik[${k}][rata_rata]`] = '40'; d[`metrik[${k}][status]`] = k === 'sebum' ? 'Kering' : 'Baik'; });
  r = await ayu.evaluate(async ([data, metrics]) => {
    const blob = await new Promise(res => { const c = document.createElement('canvas'); c.width = 300; c.height = 400; c.getContext('2d').fillRect(0, 0, 300, 400); c.toBlob(res, 'image/webp', 0.8); });
    metrics.forEach(k => { data['foto[' + k + ']'] = new File([blob], k + '.webp', { type: 'image/webp' }); });
    return api('analisis-kulit/simpan', data);
  }, [d, METRICS]);
  ok(r.ok && cust("no_hp = '081300007002'", "CONCAT_WS('|', bergabung_via, bergabung_store_id, kunjungan)") === `Analisis Kulit|${picked}|0` && CODE.test(cust("no_hp = '081300007002'", 'kode')),
    'Customer pertama kali lewat Analisis Kulit: kode toko + asal "Analisis Kulit" (belum ada kunjungan LogBook)' + (r.ok ? '' : ' — ' + JSON.stringify(r)));
  ok(sql(`SELECT CONCAT_WS('|', ct.store_id, ct.kunjungan, ct.terakhir_datang) FROM customer_toko ct JOIN customers c ON c.id = ct.customer_id WHERE c.no_hp = '081300007002'`)
    === [picked, 0, sql('SELECT CURDATE()')].join('|'), 'Analisis kulit mencatat toko yang didatangi (tanpa menambah kunjungan LogBook)');

  // ---------------------------------------------------------------- migrasi 032–034 naik-turun: kode & ringkasan toko tetap sama
  const before = sql("SELECT GROUP_CONCAT(CONCAT(id, ':', kode) ORDER BY id) FROM customers WHERE no_hp NOT LIKE '0813000070%'");
  const storesBefore = sql("SELECT MD5(GROUP_CONCAT(CONCAT_WS(':', customer_id, store_id, kota_id, kunjungan, total_belanja, pertama_datang, terakhir_datang) ORDER BY customer_id, store_id)) FROM customer_toko");
  const migrate = v => execFileSync(env.PHP, ['index.php', 'migrate'].concat(v ? ['version', String(v)] : []), { cwd: env.ROOT,
    env: { ...process.env, DB_NAME: env.DB, DB_USER: process.env.PF_TEST_DB_USER || 'root', DB_PASS: process.env.PF_TEST_DB_PASS || '', DB_HOST: '127.0.0.1' }, stdio: ['ignore', 'pipe', 'ignore'] }).toString();
  migrate(31);
  const down = sql("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'customers' AND column_name = 'kode'");
  migrate();
  sql(`INSERT IGNORE INTO daily_stores VALUES (${ayuId}, CURDATE(), ${store}, NOW())`);   // turun ke 031 ikut menghapus toko hari ini (migrasi 040)
  ok(down === '0' && sql("SELECT GROUP_CONCAT(CONCAT(id, ':', kode) ORDER BY id) FROM customers WHERE no_hp NOT LIKE '0813000070%'") === before, 'Migrasi 032 turun-naik: kolom dihapus lalu kode customer lama terbentuk sama persis');
  ok(sql("SELECT MD5(GROUP_CONCAT(CONCAT_WS(':', customer_id, store_id, kota_id, kunjungan, total_belanja, pertama_datang, terakhir_datang) ORDER BY customer_id, store_id)) FROM customer_toko") === storesBefore,
    'Migrasi 034 turun-naik: customer_toko dari pengisian ulang = hasil pencatatan langsung (LogBook & analisis)');
  const mixed = ['customers:nama_customer', 'logbooks:nama_customer', 'users:nama_lengkap', 'stores:nama_toko'].map(t => { const [tb, col] = t.split(':'); return +sql(`SELECT COUNT(*) FROM ${tb} WHERE BINARY ${col} <> BINARY UPPER(TRIM(${col}))`); });
  ok(mixed.every(n => n === 0) && /^[A-Z ]+$/.test(sql('SELECT nama_lengkap FROM users WHERE id = 10')), 'Migrasi 051 (naik ulang): nama customer, LogBook, pengguna & toko lama jadi HURUF BESAR — sisa campuran ' + mixed.join('/'));

  // ---------------------------------------------------------------- menu & cakupan se-Indonesia
  for (const email of ['ayu.ba@primaderma.id', 'bayu.tl@primaderma.id', 'rina.admin@primaderma.id', 'sinta.mr@primaderma.id']) {
    const p = email === 'ayu.ba@primaderma.id' ? ayu : await login(email);
    const st = await status(p, 'customer');
    ok(st === 200 && await p.locator('#sidebar a[href$="/customer"]').count() === 1, `${email}: menu & halaman Data Customer terbuka`);
  }
  const kediri = sql('SELECT kota_id FROM users WHERE id = ' + ayuId);
  const outside = sql(`SELECT c.id FROM customers c LEFT JOIN stores t ON t.id = c.terakhir_store_id WHERE c.bergabung_kota_id <> ${kediri} AND (t.kota_id IS NULL OR t.kota_id <> ${kediri}) LIMIT 1`);
  const outsideCode = cust(`id = ${outside}`, 'kode');
  await ayu.goto(B + '/customer?q=' + encodeURIComponent(outsideCode));
  ok(await ayu.locator('[data-customer-row]').count() === 1 && await status(ayu, 'customer/lihat/' + outside) === 200, 'BA: customer kota lain juga terlihat (daftar & detail) — se-Indonesia');
  await ayu.goto(B + '/customer');
  const allCount = +(await ayu.textContent('[data-status-card="semua"] p:nth-child(2)')).replace(/\D/g, '');
  ok(allCount === +sql('SELECT COUNT(*) FROM customers'), `BA: kartu "Semua customer" = seluruh customer se-Indonesia (${allCount})`);
  ok(await ayu.locator('select[name=kota] option[value]:not([value=""])').count() === +sql('SELECT COUNT(*) FROM cities'), 'BA: filter kota berisi semua kota');
  const outsideKota = sql(`SELECT bergabung_kota_id FROM customers WHERE id = ${outside}`);
  await ayu.goto(B + '/customer?kota=' + outsideKota + '&q=' + encodeURIComponent(outsideCode));
  const inKota = +(await ayu.textContent('[data-status-card="semua"] p:nth-child(2)')).replace(/\D/g, '');
  const onlyKediri = cust("no_hp = '081300007002'", 'kode');   // customer uji analisis: hanya pernah datang ke satu toko Kediri
  await ayu.goto(B + '/customer?kota=' + outsideKota + '&q=' + encodeURIComponent(onlyKediri));
  ok(inKota === 1 && await ayu.locator('[data-customer-row]').count() === 0, 'BA: filter kota lain menampilkan customer kota itu; customer yang tak pernah ke kota itu tidak');
  const admin = await login('rina.admin@primaderma.id');
  await admin.goto(B + '/customer?q=' + encodeURIComponent(outsideCode));
  ok(await admin.locator('[data-customer-row]').count() === 1 && await status(admin, 'customer/lihat/' + outside) === 200, 'Admin: semua customer terlihat');
  const tl = await login('bayu.tl@primaderma.id');
  ok(await status(tl, 'customer/lihat/' + outside) === 200 && await status(tl, 'customer/lihat/' + newId) === 200, 'TL: customer di luar wilayahnya juga terlihat');
  await tl.goto(B + '/customer');
  ok(await tl.locator('select[name=kota] option[value]:not([value=""])').count() === +sql('SELECT COUNT(*) FROM cities'), 'TL: filter kota berisi semua kota (bukan hanya wilayahnya)');

  // ---------------------------------------------------------------- belanja di beberapa toko
  await ayu.goto(B + '/customer?toko=' + other);
  ok(await ayu.locator(`[data-customer-row="${newId}"]`).count() === 1, 'Filter toko: customer yang pernah datang ke toko itu ikut tampil (walau bergabung di toko lain)');
  await ayu.goto(B + '/customer?toko=' + store);
  ok(await ayu.locator(`[data-customer-row="${newId}"]`).count() === 1, 'Filter toko tempat bergabung tetap menampilkannya');
  await ayu.goto(B + '/customer?kota=' + kediri + '&toko=' + sql(`SELECT id FROM stores WHERE kota_id <> ${kediri} LIMIT 1`));
  ok((await ayu.inputValue('select[name=toko]')) === '', 'Toko di luar kota terpilih diabaikan (filter toko kosong)');
  await ayu.goto(B + '/customer?q=' + code);
  ok((await ayu.textContent(`[data-customer-row="${newId}"] [data-n-toko]`)).trim() === '2 toko', 'Daftar: customer dengan 2 toko diberi keterangan "2 toko"');

  // ---------------------------------------------------------------- daftar, status & pencarian
  await ayu.goto(B + '/customer?q=' + code);
  ok(await ayu.locator('[data-customer-row]').count() === 1 && (await ayu.textContent('[data-customer-code]')) === code, 'Cari dengan kode customer');
  await ayu.goto(B + '/customer?q=' + code.split('-').pop());
  ok(await ayu.locator(`[data-customer-row="${newId}"]`).count() === 1, 'Cari dengan nomor saja (bagian akhir kode)');
  const old = sql(`SELECT id FROM customers WHERE bergabung_kota_id = ${kediri} AND id <> ${newId} ORDER BY id LIMIT 1`);
  sql(`UPDATE customers SET bergabung_pada = CURDATE() - INTERVAL 200 DAY, terakhir_datang = CURDATE() - INTERVAL 120 DAY WHERE id = ${old}`);
  await ayu.goto(B + '/customer?status=tidak_aktif');
  const inactive = await ayu.$$eval('[data-customer-row]', rs => rs.map(x => x.dataset.customerRow));
  await ayu.goto(B + '/customer?status=baru');
  const fresh = await ayu.$$eval('[data-customer-row]', rs => rs.map(x => x.dataset.customerRow));
  ok(inactive.includes(old) && !inactive.includes(newId) && fresh.includes(newId) && !fresh.includes(old), 'Status: tidak datang 120 hari → Tidak aktif; bergabung bulan ini → Baru');
  const nums = await ayu.$$eval('[data-status-card] p:nth-child(2)', ps => ps.map(p => +p.textContent.replace(/\D/g, '')));
  ok(nums[0] === nums[1] + nums[2] + nums[3] && nums[0] > 0, `Kartu status: Semua (${nums[0]}) = Baru + Aktif + Tidak aktif`);

  // ---------------------------------------------------------------- detail
  await ayu.goto(B + '/customer/lihat/' + newId);
  const join = await ayu.textContent('[data-customer-join]'), act = await ayu.textContent('[data-customer-activity]');
  ok((await ayu.textContent('[data-customer-head] [data-customer-code]')) === code && join.includes(sql(`SELECT nama_toko FROM stores WHERE id = ${store}`)) && /AYU PRATIWI/.test(join)
    && /2×/.test(act) && await ayu.locator('[data-customer-history] li').count() === 2, 'Detail: kode, asal bergabung (toko & BA), 2 kunjungan & riwayat LogBook');
  const storeRows = await ayu.$$eval('[data-customer-stores] [data-store-row]', rs => rs.map(r => r.dataset.storeRow + ':' + (/Tempat bergabung/.test(r.textContent) ? 'B' : '')));
  ok(storeRows.length === 2 && storeRows.includes(store + ':B') && storeRows.includes(other + ':') && /2 toko/.test(act), 'Detail: daftar 2 toko yang pernah didatangi, toko bergabung ditandai');

  // ---------------------------------------------------------------- form LogBook & ekspor
  await ayu.goto(B + '/logbook/tambah');
  await ayu.fill('#no_hp', '081300007001');
  await ayu.waitForSelector('[data-found]:not(.hidden)');
  await ayu.waitForFunction(() => document.querySelector('[data-found-code]').textContent.length > 0);
  ok((await ayu.textContent('[data-found-code]')) === code && /Bergabung .+ di /.test(await ayu.textContent('[data-found-join]')), 'Form LogBook: customer lama menampilkan kode & asal bergabung');
  ok((await ayu.request.get(B + '/customer/export')).status() === 403, 'BA tidak bisa mengekspor data customer (butuh izin ekspor)');
  const xl = await admin.request.get(B + '/customer/export');
  ok(xl.status() === 200 && /spreadsheetml/.test(xl.headers()['content-type'] || ''), 'Admin: ekspor Excel data customer');
  const xf = env.out('customer_' + Date.now() + '.xlsx');
  require('fs').writeFileSync(xf, await xl.body());
  const xj = JSON.parse(execFileSync(env.PHP, [env.XLSX_DUMP, xf], { maxBuffer: 64 * 1024 * 1024 }).toString());
  require('fs').unlinkSync(xf);
  const xrow = xj.rows.find(rw => rw[0] === code), col = xj.header.indexOf('Toko yang Pernah Didatangi');
  ok(col > 0 && xrow && xrow[col].split('; ').length === 2, 'Ekspor: kolom "Toko yang Pernah Didatangi" berisi 2 toko customer uji');
  const lx = await admin.request.get(B + '/logbook/export?dari=2020-01-01');
  ok(lx.status() === 200, 'Ekspor LogBook tetap jalan (kolom kode & asal bergabung customer)');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

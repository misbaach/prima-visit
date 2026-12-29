// Edit LogBook oleh Admin (izin logbook.edit, migrasi 105): semua isian; stok toko, hitungan customer, penanda customer pertama &
// follow up WA ikut dikoreksi; hari kerja dipindah (hari kerja lama yang kosong dihapus); riwayat perubahan + alasan; hanya Admin.
const fs = require('fs');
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
    const p = await (await browser.newContext({ viewport: vp || { width: 1280, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await env.afterLogin(p);
    return p;
  }
  const status = async (p, url) => (await p.request.get(B + url)).status();
  const user = email => sql(`SELECT id FROM users WHERE email = '${email}'`);
  const stok = (s, p) => +sql(`SELECT IFNULL((SELECT stok FROM store_stocks WHERE store_id = ${s} AND produk_id = ${p}), 0)`);
  const lb = (id, col) => sql(`SELECT ${col} FROM logbooks WHERE id = ${id}`);
  const cust = (id, col) => sql(`SELECT ${col} FROM customers WHERE id = ${id}`);
  const edits = id => +sql(`SELECT COUNT(*) FROM logbook_edits WHERE logbook_id = ${id}`);

  // ---------------------------------------------------------------- izin (migrasi 105)
  ok(sql(`SELECT GROUP_CONCAT(r.kode) FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id
    WHERE p.kode_fitur = 'logbook.edit'`) === 'admin', 'Izin logbook.edit hanya untuk Admin');

  const ayu = await login('ayu.ba@primaderma.id');
  const rina = await login('rina.admin@primaderma.id');
  const bayu = await login('bayu.tl@primaderma.id');
  const AYU = user('ayu.ba@primaderma.id'), SITI = user('siti.ba@primaderma.id'), RINA = user('rina.admin@primaderma.id');
  const store = env.lastStore(AYU);
  const w = sql("SELECT CONCAT(k.provinsi_kode, '|', k.kode, '|', kc.kode) FROM wil_kecamatan kc JOIN wil_kabupaten k ON k.kode = kc.kabupaten_kode LIMIT 1").split('|');
  const w2 = sql(`SELECT CONCAT(k.provinsi_kode, '|', k.kode, '|', kc.kode) FROM wil_kecamatan kc JOIN wil_kabupaten k ON k.kode = kc.kabupaten_kode
    WHERE k.provinsi_kode <> '${w[0]}' LIMIT 1`).split('|');
  const product = jenis => sql(`SELECT p.id FROM products p JOIN store_stocks s ON s.produk_id = p.id AND s.store_id = ${store}
    WHERE p.jenis = '${jenis}' AND p.status_aktif = 1 AND s.stok > 10 ORDER BY p.id LIMIT 1`);
  const JUAL = product('Jual'), SAMPLE = product('Sample');
  const HARGA = +sql(`SELECT harga FROM products WHERE id = ${JUAL}`);

  // ---------------------------------------------------------------- LogBook asal (BA)
  sql("UPDATE app_settings SET nilai = '' WHERE kunci IN ('retail_fu_sample', 'retail_fu_pembelian', 'retail_fu_lama', 'retail_fu_ultah')");
  const s0 = { jual: stok(store, JUAL), sample: stok(store, SAMPLE) };
  const entry = (hp, nama, over) => Object.assign({ store_id: store, no_hp: hp, nama_customer: nama, gender: 'Perempuan', provinsi_kode: w[0],
    kabupaten_kode: w[1], kecamatan_kode: w[2], jam_kunjungan: '10:00', topik_edukasi: 'Uji edit LogBook',
    'items[0][produk_id]': JUAL, 'items[0][jenis_item]': 'Purchase', 'items[0][jumlah]': 2,
    'items[1][produk_id]': SAMPLE, 'items[1][jenis_item]': 'Sample', 'items[1][jumlah]': 1 }, over);
  let r = await env.api(ayu, 'logbook/simpan', entry('081300007001', 'WULAN UJI EDIT', { tanggal_follow_up: env.today(3), catatan_follow_up: 'Tanya hasil' }));
  const LB = r.id, C1 = +lb(LB, 'customer_id'), V0 = +lb(LB, 'visit_id');
  r = await env.api(ayu, 'logbook/simpan', entry('081300007002', 'RARA UJI EDIT', { 'items[1][produk_id]': '' }));
  const LB2 = r.id, C2 = +lb(LB2, 'customer_id');
  const F = sql(`SELECT id FROM retail_followups WHERE asal_logbook_id = ${LB}`);
  ok(LB && LB2 && F && stok(store, JUAL) === s0.jual - 4 && stok(store, SAMPLE) === s0.sample - 1, 'Dua LogBook BA tersimpan + follow up direncanakan');

  // ---------------------------------------------------------------- akses
  ok(await status(rina, '/logbook/ubah/' + LB) === 200 && await status(bayu, '/logbook/ubah/' + LB) === 403
    && await status(ayu, '/logbook/ubah/' + LB) === 403 && await status(rina, '/logbook/ubah/999999') === 404,
    'Form edit: Admin 200 · TL & BA 403 · LogBook tidak ada 404');
  await bayu.goto(B + '/logbook');
  r = await env.api(bayu, 'logbook/perbarui/' + LB, { alasan: 'coba coba' });
  ok(!r.ok && /izin/.test(r.message) && edits(LB) === 0, 'TL tidak bisa menyimpan perubahan (403)');

  // Isian form = keadaan LogBook sekarang; tiap uji mengubah sebagian
  let cur = { tanggal: env.today(), jam_kunjungan: '10:00', ba_id: AYU, store_id: store, no_hp: '081300007001', nama_customer: 'WULAN UJI EDIT',
    provinsi_kode: w[0], kabupaten_kode: w[1], kecamatan_kode: w[2], alamat: '', kebutuhan_lain: '', topik_edukasi: 'Uji edit LogBook',
    tanggal_follow_up: env.today(3), catatan_follow_up: 'Tanya hasil',
    'items[0][produk_id]': JUAL, 'items[0][jenis_item]': 'Purchase', 'items[0][jumlah]': 2,
    'items[1][produk_id]': SAMPLE, 'items[1][jenis_item]': 'Sample', 'items[1][jumlah]': 1 };
  const save = async (over, alasan) => {
    const d = Object.assign({}, cur, over, { alasan: alasan || 'Koreksi uji otomatis' });
    Object.keys(d).forEach(k => { if (d[k] === undefined) delete d[k]; });
    const res = await env.api(rina, 'logbook/perbarui/' + LB, d);
    if (res.ok) cur = Object.assign(cur, over);
    Object.keys(cur).forEach(k => { if (cur[k] === undefined || k === 'foto' || k === 'hapus_foto') delete cur[k]; });   // foto: sekali kirim
    return res;
  };
  await rina.goto(B + '/logbook/ubah/' + LB);

  // ---------------------------------------------------------------- tanpa perubahan / validasi
  r = await save({});
  ok(!r.ok && /Tidak ada isian yang berubah/.test(r.message) && edits(LB) === 0, 'Tanpa isian berubah → ditolak, riwayat tidak bertambah');
  r = await env.api(rina, 'logbook/perbarui/' + LB, Object.assign({}, cur, { topik_edukasi: 'Topik baru', alasan: '' }));
  ok(!r.ok && r.errors && r.errors.alasan, 'Alasan perubahan wajib');
  r = await save({ tanggal: env.today(1), topik_edukasi: 'Topik baru' });
  ok(!r.ok && r.errors && /setelah hari ini/.test(r.errors.tanggal || ''), 'Tanggal setelah hari ini ditolak');
  r = await save({ 'items[0][jumlah]': 999 });
  ok(!r.ok && /Stok/.test(r.message) && stok(store, JUAL) === s0.jual - 4 && edits(LB) === 0, 'Tambahan melebihi stok toko → ditolak, stok tetap: ' + r.message);

  // ---------------------------------------------------------------- jumlah & item: stok, nilai, customer, follow up
  r = await save({ 'items[0][jumlah]': 3, 'items[1][produk_id]': undefined, 'items[1][jenis_item]': undefined, 'items[1][jumlah]': undefined,
    alamat: 'Jl. Uji No. 1', provinsi_kode: w2[0], kabupaten_kode: w2[1], kecamatan_kode: w2[2], topik_edukasi: 'Cara pakai sunscreen',
    tanggal_follow_up: env.today(5), catatan_follow_up: 'Tanya ulang' }, 'BA salah isi jumlah');
  const moves = sql(`SELECT GROUP_CONCAT(CONCAT(produk_id, ':', jenis_pergerakan, ':', jumlah, ':', dicatat_oleh) ORDER BY produk_id)
    FROM stock_movements WHERE referensi_id = ${LB} AND sumber = 'LogBook' AND catatan LIKE 'Koreksi LogBook #${LB}%'`);
  ok(r.ok && stok(store, JUAL) === s0.jual - 5 && stok(store, SAMPLE) === s0.sample
    && moves === [`${JUAL}:Keluar:1:${RINA}`, `${SAMPLE}:Masuk:1:${RINA}`].sort((a, b) => +a.split(':')[0] - +b.split(':')[0]).join(','),
    'Jumlah dibeli 2 → 3 & sample dihapus: stok dikoreksi bersih per produk (sumber LogBook, oleh Admin) — ' + moves);
  ok(lb(LB, "CONCAT_WS('|', terjual, nilai, sample, alamat, kecamatan_kode, topik_edukasi, diubah_oleh)")
    === [3, 3 * HARGA, 0, 'Jl. Uji No. 1', w2[2], 'Cara pakai sunscreen', RINA].join('|'), 'Ringkasan item, alamat & topik LogBook diperbarui');
  ok(cust(C1, "CONCAT_WS('|', kunjungan, total_belanja)") === `1|${3 * HARGA}` && sql(`SELECT CONCAT_WS('|', kunjungan, total_belanja)
    FROM customer_toko WHERE customer_id = ${C1} AND store_id = ${store}`) === `1|${3 * HARGA}`, 'Total belanja customer & per toko ikut dikoreksi, kunjungan tetap 1');
  ok(sql(`SELECT CONCAT_WS('|', status, tanggal_rencana, catatan) FROM retail_followups WHERE id = ${F}`) === `direncanakan|${env.today(5)}|Tanya ulang`,
    'Follow up direncanakan ikut diperbarui');
  const h = sql(`SELECT CONCAT_WS('|', diubah_oleh, alasan) FROM logbook_edits WHERE logbook_id = ${LB}`);
  const changes = JSON.parse(sql(`SELECT perubahan FROM logbook_edits WHERE logbook_id = ${LB}`)).map(c => c[0]);
  ok(h === `${RINA}|BA salah isi jumlah` && ['Detail alamat', 'Kecamatan', 'Topik edukasi', 'Produk', 'Tanggal follow-up', 'Catatan follow-up']
    .every(x => changes.includes(x)) && !changes.includes('Nomor HP'), 'Riwayat: alasan + isian yang berubah saja — ' + changes.join(', '));

  // ---------------------------------------------------------------- pindah tanggal & BA: hari kerja
  ok(+lb(LB2, 'visit_id') === V0, 'LogBook kedua di hari kerja yang sama (BA × toko × hari ini)');
  r = await save({ tanggal: env.today(-1), ba_id: SITI });
  const V1 = +lb(LB, 'visit_id');
  ok(r.ok && sql(`SELECT CONCAT_WS('|', ba_id, store_id, tanggal) FROM visits WHERE id = ${V1}`) === `${SITI}|${store}|${env.today(-1)}`
    && lb(LB, 'tanggal') === env.today(-1) && sql(`SELECT COUNT(*) FROM visits WHERE id = ${V0}`) === '1',
    'Tanggal & BA diganti → hari kerja SITI kemarin; hari kerja lama tetap (masih ada LogBook kedua)');
  ok(sql(`SELECT ba_id FROM retail_followups WHERE id = ${F}`) === String(SITI), 'Follow up pindah ke BA baru');
  r = await save({ tanggal: env.today(-2) });
  ok(r.ok && sql(`SELECT COUNT(*) FROM visits WHERE id = ${V1}`) === '0', 'Hari kerja yang jadi kosong dihapus');

  // ---------------------------------------------------------------- nomor HP: customer lama lain / customer baru
  r = await save({ no_hp: '081300007002', nama_customer: 'RARA UJI EDIT' });
  ok(r.ok && +lb(LB, 'customer_id') === C2 && cust(C1, "CONCAT_WS('|', kunjungan, total_belanja)") === '0|0'
    && cust(C2, "CONCAT_WS('|', kunjungan, total_belanja)") === `2|${5 * HARGA}`, 'Nomor customer lain → LogBook pindah, hitungan kedua customer dikoreksi');
  ok(lb(LB, 'pertama') === (LB < LB2 ? '1' : '0') && lb(LB2, 'pertama') === (LB < LB2 ? '0' : '1'), 'Penanda customer pertama dihitung ulang');
  ok(sql(`SELECT customer_id FROM retail_followups WHERE id = ${F}`) === String(C2), 'Follow up ikut customer baru');
  const n0 = +sql('SELECT COUNT(*) FROM customers');
  r = await save({ no_hp: '081300007099', nama_customer: 'tari uji baru' });
  const C3 = +lb(LB, 'customer_id');
  ok(r.ok && +sql('SELECT COUNT(*) FROM customers') === n0 + 1 && cust(C3, "CONCAT_WS('|', nama_customer, no_hp, kunjungan, kode IS NOT NULL)")
    === `TARI UJI BARU|081300007099|1|1` && lb(LB, 'pertama') === '1', 'Nomor baru → customer baru (nama huruf besar, dapat kode), jadi customer pertama');

  // ---------------------------------------------------------------- follow up dikosongkan / toko diganti
  r = await save({ tanggal_follow_up: '', catatan_follow_up: '' });
  ok(r.ok && sql(`SELECT status FROM retail_followups WHERE id = ${F}`) === 'batal' && lb(LB, 'IFNULL(tanggal_follow_up, 0)') === '0',
    'Tanggal follow-up dikosongkan → follow up direncanakan dibatalkan');
  const other = sql(`SELECT id FROM stores WHERE id <> ${store} AND status_aktif = 1 AND unit = 'lapangan' ORDER BY id LIMIT 1`);
  if (other) sql(`INSERT INTO store_stocks (store_id, produk_id, stok) VALUES (${other}, ${JUAL}, 20) ON DUPLICATE KEY UPDATE stok = stok + 20`);
  if (other) {
    const a = stok(store, JUAL), b = stok(other, JUAL);
    r = await save({ store_id: other });
    ok(r.ok && stok(store, JUAL) === a + 3 && stok(other, JUAL) === b - 3 && sql(`SELECT store_id FROM visits WHERE id = ${lb(LB, 'visit_id')}`) === other,
      'Toko diganti → stok dikembalikan ke toko lama & dikurangi di toko baru');
    r = await save({ store_id: store });
  } else ok(false, 'Tidak ada toko lapangan aktif kedua untuk uji ganti toko');

  // ---------------------------------------------------------------- foto: tambah, ganti, hapus
  r = await save({ foto: '@foto' });
  const f1 = lb(LB, 'foto');
  r = await save({ foto: '@foto' });
  const f2 = lb(LB, 'foto');
  ok(r.ok && /^logbook\/.+\.webp$/.test(f2) && f1 !== f2 && fs.existsSync(env.TTD + f2) && !fs.existsSync(env.TTD + f1),
    'Ganti foto → foto baru tersimpan, foto lama dihapus');
  r = await save({ hapus_foto: 1 });
  ok(r.ok && lb(LB, 'IFNULL(foto, 0)') === '0' && !fs.existsSync(env.TTD + f2), 'Hapus foto → kolom kosong & berkas dihapus');

  // ---------------------------------------------------------------- tampilan: laci, form, riwayat
  const list = B + '/logbook?q=' + encodeURIComponent('TARI UJI BARU') + '&dari=' + env.today(-13);
  await rina.goto(list);
  await rina.click(`[data-lb-open*='"id":${LB},']`);
  await rina.waitForSelector('#lb-drawer:not(.hidden)');
  ok((await rina.getAttribute('[data-lb-edit]', 'href')).endsWith('/logbook/ubah/' + LB)
    && (await rina.locator('[data-lb="diubah"]').textContent()).includes(sql(`SELECT nama_lengkap FROM users WHERE id = ${RINA}`)),
    'Laci LogBook Admin: tombol Edit + "Diubah Admin" (tanggal · nama Admin)');
  await bayu.goto(list);
  ok(await bayu.locator('[data-lb-edit]').count() === 0, 'Laci LogBook TL tanpa tombol Edit');
  await rina.goto(B + '/logbook/ubah/' + LB);
  ok(await rina.inputValue('#tanggal') === env.today(-2) && await rina.inputValue('#no_hp') !== '' && await rina.locator('[data-history] > li').count() === edits(LB),
    'Form terisi keadaan sekarang & riwayat perubahan tampil (' + edits(LB) + ')');
  await rina.fill('#jam_kunjungan', '15:30');
  await rina.click('[data-add-item="Sample"]');
  await rina.locator('[data-group="Sample"] [data-item-row]:last-child select').selectOption(String(SAMPLE));
  await rina.fill('#alasan', 'Uji lewat form');
  const sampleBefore = stok(store, SAMPLE);
  await Promise.all([rina.waitForNavigation(), rina.click('[data-logbook-edit] button[type=submit]')]);
  ok(lb(LB, 'jam_kunjungan') === '15:30:00' && lb(LB, 'sample') === '1' && stok(store, SAMPLE) === sampleBefore - 1,
    'Simpan lewat form: jam & sample baru tersimpan, stok sample dikurangi');
  const crumb = await rina.locator('[data-breadcrumb] a[href$="/logbook"]').count();
  const back = await Promise.all([rina.waitForNavigation(), rina.click('[data-back]')]).then(([res]) => res && res.status());
  ok(crumb === 1 && back === 200 && new URL(rina.url()).pathname.replace(/^\/index\.php/, '') === '/logbook',
    'Kembali & breadcrumb "Riwayat LogBook" setelah simpan → /logbook (bukan 404)');
  for (const vp of [{ width: 390, height: 844 }, { width: 1280, height: 900 }]) {
    await rina.setViewportSize(vp);
    await rina.goto(B + '/logbook/ubah/' + LB);
    const wide = await rina.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1);
    await rina.evaluate(AXE);
    const v = await rina.evaluate(async () => (await axe.run('main', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } }))
      .violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
    ok(!wide && v.length === 0, `Form edit ${vp.width}px: tanpa gulir samping & tanpa pelanggaran axe` + (v.length ? ' — ' + v.join('; ') : ''));
  }

  ok(errors.length === 0, 'Tanpa galat JavaScript' + (errors.length ? ' — ' + errors.join(' | ') : ''));
  await browser.close();
  console.log(failures ? `\n${failures} GAGAL` : '\nSEMUA LULUS');
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

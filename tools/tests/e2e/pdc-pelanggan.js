// Pelanggan Primaderma Center (/pdc/pelanggan, migrasi 074, keputusan 15 Des 2026 — docs/keputusan/2026-12-15-pelanggan-pdc.md):
// daftar pembeli POS per segmen RFM, profil 3 tab, catatan bertanggal, persetujuan WA & "jangan dihubungi". Izin pdc.serve:
// Admin & semua peran PDC; peran lapangan tidak (K6). Identitas tetap hanya diubah Admin di Data Customer.
// Data order ditulis langsung ke DB uji (sinkron Jubelio sendiri diuji di pdc-jubelio.js).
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
  const text = async (p, sel) => (await p.locator(sel).first().innerText()).replace(/\s+/g, ' ').trim();
  const attrs = (p, sel, a) => p.$$eval(sel, (ls, n) => ls.map(l => l.getAttribute(n)), a);
  const confirm = async (p, sel) => { await p.click(sel); await Promise.all([p.waitForNavigation(), p.click('[data-confirm-accept]')]); };

  // ---------------------------------------------------------------- migrasi 074
  const holders = sql(`SELECT GROUP_CONCAT(r.kode ORDER BY r.kode) FROM role_permissions rp JOIN roles r ON r.id = rp.role_id
    JOIN permissions p ON p.id = rp.permission_id WHERE p.kode_fitur = 'pdc.serve'`);
  ok(holders === 'admin,admin_pdc,ba_pdc,supervisor_pdc', 'Migrasi 074: pdc.serve = Admin & semua peran PDC — ' + holders);
  ok(sql("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('pdc_customer_notes', 'pdc_customer_contact')") === '2',
    'Migrasi 074: tabel catatan & status kontak');

  // ---------------------------------------------------------------- toko PDC, akun PDC & order uji
  const rina = await login('rina.admin@primaderma.id');
  const KOTA = sql('SELECT id FROM cities ORDER BY id LIMIT 1');
  await env.api(rina, 'pdc/simpan_toko', { nama_toko: 'Primaderma Center', kode: 'PDC', kota_id: KOTA, retailer_id: sql('SELECT id FROM retailers ORDER BY id LIMIT 1') });
  const PDC = sql("SELECT id FROM stores WHERE unit = 'pdc'");
  const USERS = [['ba.pdc', 'ba_pdc'], ['ba2.pdc', 'ba_pdc'], ['spv.pdc', 'supervisor_pdc'], ['admin.pdc', 'admin_pdc']];
  for (const [u, role] of USERS) {
    sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
      SELECT 'UJI ${u}', '${u}@primaderma.id', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), ${KOTA}, 1, 0, NOW() FROM users WHERE email = 'rina.admin@primaderma.id'`);
  }
  const uid = u => sql(`SELECT id FROM users WHERE email = '${u}@primaderma.id'`);
  const ids = sql('SELECT id FROM customers WHERE kode IS NOT NULL ORDER BY id LIMIT 8').split(/\s+/);
  const [A, Bc, C, D, E, F, G, RETAIL] = ids;
  let id = 80000;
  const order = (customer, days, total, items = [], hour = 10) => {
    id++;
    sql(`INSERT INTO jubelio_orders (salesorder_id, salesorder_no, nama_pembeli, customer_id, store_id, tanggal, grand_total, disinkron_pada)
      VALUES (${id}, 'SO-${id}', 'PEMBELI', ${customer || 'NULL'}, ${PDC}, '${env.today(-days)} ${String(hour).padStart(2, '0')}:00:00', ${total}, NOW())`);
    for (const [kode, nama, qty] of items) {
      sql(`INSERT INTO jubelio_order_items (salesorder_id, kode_barang, nama_barang, qty, harga, jumlah) VALUES (${id}, '${kode}', '${nama}', ${qty}, 1000, ${qty * 1000})`);
    }
  };
  const SERUM = ['PDC-SERUM', 'SERUM UJI', 1], TONER = ['PDC-TONER', 'TONER UJI', 2];
  // A Setia: 3 hari belanja (2 transaksi di hari yang sama) · B Potensial · C & G Baru (G: 2 transaksi 1 hari) · D/E/F per rentang hari
  order(A, 1, 100000, [SERUM]); order(A, 10, 50000, [SERUM, TONER], 9); order(A, 10, 25000, [TONER], 15); order(A, 20, 75000, [SERUM]);
  order(Bc, 5, 40000); order(Bc, 30, 60000);
  order(C, 2, 30000);
  order(G, 3, 10000, [], 9); order(G, 3, 15000, [], 16);
  order(D, 90, 20000); order(E, 200, 20000); order(F, 300, 20000);
  order(null, 0, 99000);   // pembeli umum (nomor tersamar) — bukan pelanggan

  // ---------------------------------------------------------------- hak akses
  const silvy = await login('silvy.ba@primaderma.id');
  const tl = await login('bayu.tl@primaderma.id');
  ok(await status(silvy, '/pdc/pelanggan') === 403 && await status(tl, '/pdc/pelanggan') === 403
    && await status(tl, '/pdc/pelanggan/lihat/' + A) === 403, 'BA & TL lapangan: daftar & profil pelanggan PDC ditolak (403)');
  const tlNote = await env.api(tl, 'pdc/pelanggan/catatan/' + A, { isi: 'coba' });
  ok(!tlNote.ok && sql('SELECT COUNT(*) FROM pdc_customer_notes') === '0', 'TL lapangan: tidak bisa menulis catatan PDC');
  const ba = await login('ba.pdc@primaderma.id');
  ok(await ba.locator('nav a[href$="/pdc/pelanggan"]').count() > 0, 'BA PDC: menu Pelanggan tampil');
  for (const u of ['spv.pdc', 'admin.pdc']) ok(await status(await login(u + '@primaderma.id'), '/pdc/pelanggan') === 200, u + ': halaman Pelanggan 200');
  ok(await status(rina, '/pdc/pelanggan') === 200, 'Admin: halaman Pelanggan 200');

  // ---------------------------------------------------------------- daftar & segmen
  await ba.goto(B + '/pdc/pelanggan');
  const counts = Object.fromEntries((await ba.$$eval('[data-pdc-segment]', ls => ls.map(l => [l.dataset.pdcSegment, l.querySelector('[data-pdc-segment-count]').textContent.trim()]))));
  ok(JSON.stringify(counts) === JSON.stringify({ semua: '7', setia: '1', potensial: '1', baru: '2', perhatian: '1', hampir_hilang: '1', tidak_aktif: '1' }),
    'Segmen: 7 pelanggan (pembeli umum tidak), 1/1/2/1/1/1 — ' + JSON.stringify(counts));
  const order1 = await attrs(ba, '[data-pdc-customer-row]', 'data-pdc-customer-row');
  ok(order1.join(',') === [A, C, G, Bc, D, E, F].join(','), 'Urut belanja terakhir terbaru — ' + order1.join(','));
  const segs = Object.fromEntries((await ba.$$eval('[data-pdc-customer-row]', ls => ls.map(l => [l.dataset.pdcCustomerRow, l.querySelector('[data-pdc-customer-segment]').dataset.pdcCustomerSegment]))));
  ok(segs[A] === 'setia' && segs[Bc] === 'potensial' && segs[C] === 'baru' && segs[G] === 'baru' && segs[D] === 'perhatian'
    && segs[E] === 'hampir_hilang' && segs[F] === 'tidak_aktif', 'Segmen per pelanggan sesuai ambang (G: 2 transaksi sehari = Baru)');
  ok(/3 hari belanja/.test(await text(ba, `[data-pdc-customer-row="${A}"] [data-pdc-customer-days]`)), 'A: 4 transaksi = 3 hari belanja');
  await ba.goto(B + '/pdc/pelanggan?segmen=baru');
  ok((await attrs(ba, '[data-pdc-customer-row]', 'data-pdc-customer-row')).sort().join(',') === [C, G].sort().join(',')
    && await ba.locator('[data-pdc-segment="baru"][aria-current]').count() === 1, 'Filter segmen Baru: C & G');
  const kodeA = sql(`SELECT kode FROM customers WHERE id = ${A}`);
  await ba.goto(B + '/pdc/pelanggan?q=' + encodeURIComponent(kodeA));
  ok((await attrs(ba, '[data-pdc-customer-row]', 'data-pdc-customer-row')).join(',') === A && /^Semua 1/.test(await text(ba, '[data-pdc-segment="semua"]')),
    'Cari kode customer: hanya A, hitungan segmen ikut pencarian');
  await ba.goto(B + '/pdc/pelanggan?segmen=setia&q=' + encodeURIComponent(kodeA));
  ok(await ba.locator('[data-pdc-customer-row]').count() === 1 && await ba.locator('[data-pdc-customer-search] input[name="segmen"][value="setia"]').count() === 1,
    'Cari + segmen: segmen ikut terkirim saat mencari');
  await ba.goto(B + '/pdc/pelanggan?segmen=xx');
  ok(await ba.locator('[data-pdc-customer-row]').count() === 7, 'Segmen tidak dikenal → semua');

  // ---------------------------------------------------------------- profil: segmen sama dengan daftar (SQL = PHP), ringkasan, riwayat
  let same = true;
  for (const [cid, seg] of Object.entries(segs)) {
    await ba.goto(B + '/pdc/pelanggan/lihat/' + cid);
    if (await ba.getAttribute('[data-pdc-profile-segment]', 'data-pdc-profile-segment') !== seg) same = false;
  }
  ok(same, 'Segmen di profil (PHP) sama dengan daftar (SQL) untuk ketujuh pelanggan');
  await ba.goto(B + '/pdc/pelanggan/lihat/' + A);
  const spend = await text(ba, '[data-pdc-profile-spend]');
  ok(/Total belanja Rp 250\.000/.test(spend) && /4× · 3 hari belanja/.test(spend) && /Rata-rata per transaksi Rp 62\.500/.test(spend) && /kemarin/.test(spend),
    'Ringkasan A: Rp 250.000, 4 transaksi / 3 hari, rata-rata, terakhir kemarin — ' + spend);
  const items = await ba.$$eval('[data-pdc-profile-item]', ls => ls.map(l => l.textContent.replace(/\s+/g, ' ').trim()));
  ok(items.length === 2 && /^SERUM UJI 3×/.test(items[0]) && /^TONER UJI 2×/.test(items[1]), 'Sering dibeli: SERUM (3 transaksi) lalu TONER — ' + items.join(' | '));
  ok(await ba.locator('[data-pdc-profile-tab="riwayat"]').innerText().then(t => /4/.test(t)), 'Tab Riwayat menunjukkan jumlah transaksi');
  ok(await ba.locator('[data-customer-edit-open], [data-modal-open="#customer-edit-modal"]').count() === 0, 'Profil PDC tanpa tombol ubah identitas (tetap Admin di Data Customer)');
  await ba.goto(B + '/pdc/pelanggan/lihat/' + A + '?tab=riwayat');
  ok((await attrs(ba, '[data-pdc-profile-order]', 'data-pdc-profile-order')).join(',') === 'SO-80001,SO-80003,SO-80002,SO-80004'
    && /1× SERUM UJI 2× TONER UJI/.test(await text(ba, '[data-pdc-profile-order="SO-80002"]')), 'Riwayat: terbaru dulu (jam ikut urutan) + barangnya');
  await ba.goto(B + '/pdc/pelanggan/lihat/' + A + '?tab=analisis');
  const nAnalisis = +sql(`SELECT LEAST(COUNT(*), 10) FROM skin_analyses WHERE customer_id = ${A}`);
  ok(nAnalisis ? await ba.locator('[data-pdc-profile-analysis]').count() === nAnalisis : /Belum ada hasil Analisis Kulit/.test(await text(ba, '[data-pdc-profile-analyses]')),
    'Tab Analisis Kulit: ' + (nAnalisis ? nAnalisis + ' hasil' : 'kosong + keterangan Tahap 6'));
  await ba.goto(B + '/pdc/pelanggan/lihat/' + RETAIL);
  ok(await ba.getAttribute('[data-pdc-profile-segment]', 'data-pdc-profile-segment') === '' && /Belum pernah/.test(await text(ba, '[data-pdc-profile-head]')),
    'Customer retail yang belum belanja di PDC: profil terbuka, segmen "Belum pernah"');
  ok(await status(ba, '/pdc/pelanggan/lihat/999999') === 404, 'Customer tidak ada → 404');

  // ---------------------------------------------------------------- catatan
  await ba.goto(B + '/pdc/pelanggan/lihat/' + A);
  await ba.fill('[data-pdc-note-form] textarea', 'Alergi pewangi <img src=x onerror=alert(1)>');
  await Promise.all([ba.waitForNavigation(), ba.click('[data-pdc-note-form] button[type=submit]')]);
  const note = sql(`SELECT id FROM pdc_customer_notes WHERE customer_id = ${A}`);
  ok(note !== '' && sql(`SELECT dibuat_oleh FROM pdc_customer_notes WHERE id = ${note}`) === uid('ba.pdc'), 'BA PDC menulis catatan (penulis tercatat)');
  ok(/Alergi pewangi <img src=x onerror=alert\(1\)>/.test(await text(ba, `[data-pdc-note="${note}"]`)) && await ba.locator('[data-pdc-profile-notes] img').count() === 0
    && /\(Anda\)/.test(await text(ba, `[data-pdc-note="${note}"]`)), 'Catatan tampil sebagai teks (tanpa HTML), bertanda "(Anda)"');
  let r = await env.api(ba, 'pdc/pelanggan/catatan/' + A, { isi: '   ' });
  ok(!r.ok && r.errors && r.errors.isi, 'Catatan kosong ditolak');
  r = await env.api(ba, 'pdc/pelanggan/catatan/' + A, { isi: 'x'.repeat(501) });
  ok(!r.ok && r.errors && r.errors.isi, 'Catatan > 500 karakter ditolak');
  const ba2 = await login('ba2.pdc@primaderma.id');
  await ba2.goto(B + '/pdc/pelanggan/lihat/' + A);
  ok(await ba2.locator(`[data-pdc-note="${note}"]`).count() === 1 && await ba2.locator(`[data-pdc-note="${note}"] [data-pdc-note-delete]`).count() === 0,
    'BA PDC lain melihat catatan, tanpa tombol hapus');
  r = await env.api(ba2, 'pdc/pelanggan/hapus_catatan/' + note, {});
  ok(!r.ok && sql(`SELECT COUNT(*) FROM pdc_customer_notes WHERE id = ${note}`) === '1', 'BA PDC lain tidak bisa menghapus catatan orang lain');
  const apdc = await login('admin.pdc@primaderma.id');
  await apdc.goto(B + '/pdc/pelanggan/lihat/' + A);
  ok(await apdc.locator(`[data-pdc-note="${note}"] [data-pdc-note-delete]`).count() === 1, 'Admin PDC: tombol hapus catatan siapa pun');
  await confirm(ba, `[data-pdc-note="${note}"] [data-pdc-note-delete]`);
  ok(sql('SELECT COUNT(*) FROM pdc_customer_notes') === '0' && await ba.locator('[data-pdc-notes-empty]').count() === 1, 'Penulis menghapus catatannya sendiri');

  // ---------------------------------------------------------------- status kontak
  await confirm(ba, '[data-pdc-contact-toggle="wa"]');
  ok(await ba.getAttribute('[data-pdc-contact="wa"]', 'data-pdc-contact-on') === '1' && sql(`SELECT wa_setuju_oleh FROM pdc_customer_contact WHERE customer_id = ${A}`) === uid('ba.pdc')
    && /dicatat UJI ba\.pdc/.test(await text(ba, '[data-pdc-contact="wa"]')), 'Persetujuan WA dicatat (waktu & akun)');
  await ba.goto(B + '/pdc/pelanggan');
  ok(/Setuju WA/.test(await text(ba, `[data-pdc-customer-row="${A}"] [data-pdc-customer-contact]`)), 'Daftar: tanda Setuju WA');
  await ba.goto(B + '/pdc/pelanggan/lihat/' + A);
  await confirm(ba, '[data-pdc-contact-toggle="jangan"]');
  await ba.goto(B + '/pdc/pelanggan');
  ok(/Jangan dihubungi/.test(await text(ba, `[data-pdc-customer-row="${A}"] [data-pdc-customer-contact]`))
    && sql(`SELECT wa_setuju_pada IS NOT NULL FROM pdc_customer_contact WHERE customer_id = ${A}`) === '1', 'Jangan dihubungi didahulukan di daftar; persetujuan WA tetap tersimpan');
  r = await env.api(ba, 'pdc/pelanggan/kontak/' + A, { jenis: 'jangan', nilai: '0' });
  ok(r.ok && sql(`SELECT jangan_hubungi_pada IS NULL AND jangan_hubungi_oleh IS NULL FROM pdc_customer_contact WHERE customer_id = ${A}`) === '1', 'Tanda jangan dihubungi dihapus');
  r = await env.api(ba, 'pdc/pelanggan/kontak/' + A, { jenis: 'telepon', nilai: '1' });
  ok(!r.ok, 'Jenis status kontak tidak dikenal ditolak');

  // ---------------------------------------------------------------- Data Customer ↔ Profil PDC
  await ba.goto(B + '/customer/lihat/' + A);
  ok(await ba.locator(`[data-customer-pdc-profile][href$="/pdc/pelanggan/lihat/${A}"]`).count() === 1, 'Data Customer (BA PDC): tautan Profil PDC');
  await tl.goto(B + '/customer/lihat/' + A);
  ok(await tl.locator('[data-customer-pdc-profile]').count() === 0, 'Data Customer (TL): tanpa tautan Profil PDC');

  // ---------------------------------------------------------------- HP: aksesibilitas & tanpa geser horizontal
  const hp = await login('ba.pdc@primaderma.id', { width: 390, height: 844 });
  for (const url of ['/pdc/pelanggan', '/pdc/pelanggan/lihat/' + A]) {
    await hp.goto(B + url);
    await hp.evaluate(AXE);
    const v = await hp.evaluate(async () => (await axe.run('main', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
    ok(v.length === 0 && await hp.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `axe + tanpa geser horizontal (HP) ${url}: ` + (v.join(', ') || '0 pelanggaran'));
  }

  ok(errors.length === 0, 'Tanpa error JavaScript' + (errors.length ? ' — ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

// Tester Primaderma Center (migrasi 081; revisi 23 Des 2026, migrasi 095 — docs/keputusan/2026-12-23-revisi-tester-pdc.md): semua
// peran PDC (pdc.tester) memajang beberapa tester sekaligus (exp per barang, kondisi awal bersama), Edit, Tandai sudah dicek (satu /
// banyak), Ganti, Tarik (satu / banyak); Perlu tindakan = exp ≤ 30 hari atau kondisi bermasalah, Belum dicek = > 7 hari (terpisah;
// lencana menu & Tugas Hari Ini menghitung keduanya). Cakupan = barang terjual 90 hari (kecuali "tidak perlu tester") yang punya
// tester layak; sisanya di tab Tanpa tester (belum pernah / ditarik / tester habis). Peran lapangan tidak melihatnya.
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
  const clickReload = async (p, sel) => Promise.all([p.waitForNavigation(), p.click(sel)]);
  const reasons = (p, id) => p.$$eval(`[data-tester="${id}"] [data-tester-reasons] li`, ls => ls.map(l => l.textContent.trim()));
  const listed = p => p.$$eval('[data-tester]', ls => ls.map(l => l.dataset.tester).join());
  const stat = async (p, k) => text(p, `[data-tester-stat="${k}"]`);
  const chip = async (p, k) => text(p, `[data-tester-chip="${k}"]`);
  const base = { isi: 'Masih banyak', wadah: 'Baik', kualitas: 'Baik' };
  const one = (kode, exp, extra) => Object.assign({ 'items[0][kode_barang]': kode, 'items[0][exp]': exp }, base, extra || {});

  // ---------------------------------------------------------------- migrasi 081 & 095
  ok(['pdc_testers', 'pdc_tester_logs', 'pdc_tester_skips'].every(t => sql(`SHOW TABLES LIKE '${t}'`) === t)
    && sql("SELECT GROUP_CONCAT(r.kode ORDER BY r.kode) FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id WHERE p.kode_fitur = 'pdc.tester'")
      === 'admin,admin_pdc,ba_pdc,pe,supervisor_pdc',
    'Migrasi 081 & 095: tabel pdc_testers, pdc_tester_logs, pdc_tester_skips; izin pdc.tester = Admin + semua peran PDC + PE pantau');

  // ---------------------------------------------------------------- toko PDC, akun, barang Jubelio
  const rina = await login('rina.admin@primaderma.id');
  const KOTA = sql('SELECT id FROM cities ORDER BY id LIMIT 1');
  await env.api(rina, 'pdc/simpan_toko', { nama_toko: 'Primaderma Center', kode: 'PDC', kota_id: KOTA, retailer_id: sql('SELECT id FROM retailers ORDER BY id LIMIT 1') });
  const PDC = sql("SELECT id FROM stores WHERE unit = 'pdc'");
  for (const [u, role] of [['ba.pdc', 'ba_pdc'], ['spv.pdc', 'supervisor_pdc']]) {
    sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
      SELECT 'UJI ${u}', '${u}@primaderma.id', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), ${KOTA}, 1, 0, NOW() FROM users WHERE email = 'rina.admin@primaderma.id'`);
  }
  let oid = 86000;
  const PRODUCTS = [['SRM-01', 'SERUM TESTER UJI', 0], ['TNR-02', 'TONER TESTER UJI', 0], ['MSK-03', 'MASKER TESTER UJI', 5],
    ['BRU-05', 'BARU TANPA TESTER UJI', 1], ['LMA-04', 'LAMA TESTER UJI', 200]];
  for (const [kode, nama, ago] of PRODUCTS) {
    oid++;
    sql(`INSERT INTO jubelio_orders (salesorder_id, salesorder_no, nama_pembeli, store_id, tanggal, grand_total, disinkron_pada, penjual_dibaca)
      VALUES (${oid}, 'SO-${oid}', 'Umum', ${PDC}, NOW() - INTERVAL ${ago} DAY, 50000, NOW(), 1)`);
    sql(`INSERT INTO jubelio_order_items (salesorder_id, kode_barang, nama_barang, qty, harga, jumlah) VALUES (${oid}, '${kode}', '${nama}', 1, 50000, 50000)`);
  }

  // ---------------------------------------------------------------- akses
  const ayu = await login('ayu.ba@primaderma.id');
  ok(await status(ayu, '/pdc/tester') === 403 && await ayu.locator('#sidebar a[href$="pdc/tester"]').count() === 0, 'BA lapangan: tanpa menu & halaman Tester PDC (403)');
  await ayu.goto(B + '/dashboard');
  const deny = await env.api(ayu, 'pdc/tester/tidak_perlu', { kode_barang: 'SRM-01' });
  ok(!deny.ok && sql('SELECT COUNT(*) FROM pdc_tester_skips') === '0', 'BA lapangan tidak bisa menandai "tidak perlu tester"');
  const ba = await login('ba.pdc@primaderma.id');
  ok(await ba.locator('#sidebar a[href$="pdc/tester"]').count() === 1, 'BA PDC: menu Tester tampil');

  // ---------------------------------------------------------------- halaman kosong & cakupan
  await ba.goto(B + '/pdc/tester');
  ok(/Belum ada tester dipajang/.test(await text(ba, 'main')) && /0 dari 4/.test(await stat(ba, 'cakupan')) && /0% produk/.test(await stat(ba, 'cakupan'))
    && await text(ba, '[data-tester-tab="tanpa"] [data-tester-tab-count]') === '4',
    'Kosong: ajakan memajang; cakupan 0 dari 4 (barang terjual 90 hari; yang 200 hari lalu tidak dihitung); tab Tanpa tester 4');

  // ---------------------------------------------------------------- pajang 2 tester sekaligus (UI, dua langkah)
  await ba.click('[data-tester-add]');
  await ba.waitForSelector('#tester-add-modal:not(.hidden) [data-tester-step="1"]:not(.hidden)');
  const radios = await ba.$eval('[data-tester-add-form]', f => [f.isi.value, f.wadah.value, f.kualitas.value].join('|'));
  ok(radios === 'Masih banyak|Baik|Baik' && await ba.locator('[data-tester-catalog-item]').count() === 5
    && await ba.locator('[data-tester-next]').isDisabled(),
    'Modal pajang: 5 barang Jubelio (termasuk yang lama), kondisi bawaan tester baru, Lanjut nonaktif sebelum memilih');
  await ba.fill('[data-tester-catalog-q]', 'toner');
  const shown = await ba.$$eval('[data-tester-catalog-row]:not(.hidden) [data-tester-catalog-item]', bs => bs.map(b => b.value).join());
  await ba.fill('[data-tester-catalog-q]', '');
  await ba.check('[data-tester-catalog-item][value="SRM-01"]');
  await ba.check('[data-tester-catalog-item][value="TNR-02"]');
  ok(shown === 'TNR-02' && /2 produk dipilih/.test(await text(ba, '[data-tester-picked]')) && /Lanjut dengan 2 produk/.test(await text(ba, '[data-tester-next]')),
    'Cari produk menyaring daftar; 2 produk dipilih → "Lanjut dengan 2 produk"');
  await ba.click('[data-tester-next]');
  await ba.fill('[data-tester-exp-date][data-kode="SRM-01"]', env.today(90));
  await ba.click('[data-tester-back]');
  await ba.click('[data-tester-next]');
  const kept = await ba.inputValue('[data-tester-exp-date][data-kode="SRM-01"]');
  ok(/Atur 2 tester/.test(await text(ba, '#tester-add-title')) && await ba.locator('[data-tester-exp-date]').count() === 2 && kept === env.today(90),
    'Langkah 2 "Atur 2 tester": tanggal exp per produk; Kembali lalu Lanjut tetap menyimpan exp yang sudah diisi');
  await ba.fill('[data-tester-exp-date][data-kode="TNR-02"]', env.today(10));
  await clickReload(ba, '[data-tester-add-form] [data-tester-step="2"] button[type=submit]');
  const T1 = sql("SELECT id FROM pdc_testers WHERE kode_barang = 'SRM-01'");
  const T2 = sql("SELECT id FROM pdc_testers WHERE kode_barang = 'TNR-02'");
  ok(sql(`SELECT CONCAT(nama_barang, '|', exp, '|', status, '|', isi) FROM pdc_testers WHERE id = ${T1}`) === `SERUM TESTER UJI|${env.today(90)}|dipajang|Masih banyak`
    && sql(`SELECT exp FROM pdc_testers WHERE id = ${T2}`) === env.today(10)
    && sql(`SELECT COUNT(*) FROM pdc_tester_logs WHERE tester_id IN (${T1}, ${T2}) AND aksi = 'pajang'`) === '2',
    '2 tester dipajang sekaligus: nama dari Jubelio, exp masing-masing, kondisi bersama, riwayat "pajang"');

  // ---------------------------------------------------------------- validasi
  const bad = await Promise.all([
    env.api(ba, 'pdc/tester/simpan', one('MSK-03', env.today(-1))),
    env.api(ba, 'pdc/tester/simpan', one('TIDAK-ADA', env.today(30))),
    env.api(ba, 'pdc/tester/simpan', one('MSK-03', env.today(30), { isi: 'Penuh sekali' })),
    env.api(ba, 'pdc/tester/simpan', base),
  ]);
  ok(/lewat exp/.test(bad[0].errors['items[0][exp]']) && /tidak ditemukan/.test(bad[1].errors['items[0][exp]']) && bad[2].errors.isi && bad[3].errors.items
    && sql('SELECT COUNT(*) FROM pdc_testers') === '2',
    'Ditolak per baris: exp sudah lewat, barang di luar Jubelio; pilihan kondisi di luar daftar; tanpa barang');
  await ba.goto(B + '/pdc/tester');
  await ba.click('[data-tester-add]');
  ok(await ba.locator('[data-tester-catalog-item][value="SRM-01"]').isDisabled()
    && /Sudah ada tester/.test(await text(ba, '[data-tester-catalog-row]:has([value="SRM-01"])')),
    'Modal pajang: barang yang sudah punya tester tidak bisa dipilih ("Sudah ada tester")');
  await ba.click('#tester-add-modal [data-modal-close]');

  // ---------------------------------------------------------------- perlu tindakan vs belum dicek
  await env.api(ba, 'pdc/tester/simpan', one('MSK-03', env.today(200)));
  const T3 = sql("SELECT id FROM pdc_testers WHERE kode_barang = 'MSK-03'");
  sql(`UPDATE pdc_testers SET dicek_pada = NOW() - INTERVAL 8 DAY WHERE id = ${T3}`);
  const spv = await login('spv.pdc@primaderma.id');
  await spv.goto(B + '/pdc/tester');
  await spv.click(`[data-tester="${T1}"] [data-tester-check]`);
  await spv.waitForSelector('#tester-check-modal:not(.hidden)');
  const filled = await spv.$eval('[data-tester-check-form]', f => [f.id.value, f.exp.value, f.isi.value].join('|'));
  await spv.click('[data-tester-check-form] label:has(input[name="isi"][value="Hampir habis"])');
  await spv.fill('[data-tester-check-form] [name="catatan"]', 'Sisa sedikit');
  await clickReload(spv, '[data-tester-check-form] button[type=submit]');
  ok(filled === `${T1}|${env.today(90)}|Masih banyak` && sql(`SELECT CONCAT(isi, '|', catatan, '|', dicek_oleh) FROM pdc_testers WHERE id = ${T1}`)
      === `Hampir habis|Sisa sedikit|${sql("SELECT id FROM users WHERE email = 'spv.pdc@primaderma.id'")}`,
    'Edit (Supervisor PDC): modal terisi kondisi terakhir; pil "Hampir habis" + catatan tersimpan dengan pengecek');
  ok((await reasons(spv, T1)).join() === 'Isi hampir habis' && (await reasons(spv, T2)).join() === 'Exp 10 hari lagi'
    && (await reasons(spv, T3)).join() === 'Belum dicek 8 hari' && await listed(spv) === [T2, T1, T3].join(),
    'Label: kondisi bermasalah, exp ≤ 30 hari, belum dicek > 7 hari; urut exp terdekat');
  ok(/^Perlu tindakan 2/.test(await stat(spv, 'perlu')) && /hari 1 paling/.test(await stat(spv, 'exp')) && /paling dekat 10 hari lagi/.test(await stat(spv, 'exp'))
    && /^Belum dicek 1/.test(await stat(spv, 'idle')) && /3 dari 4/.test(await stat(spv, 'cakupan')) && /75%/.test(await stat(spv, 'cakupan')),
    'Ringkasan: perlu tindakan 2 (belum dicek terpisah: 1), exp ≤ 30 hari 1 (paling dekat 10 hari), cakupan 3 dari 4 (75%)');
  ok(await chip(spv, 'semua') === 'Semua 3' && await chip(spv, 'perlu') === 'Perlu tindakan 2' && await chip(spv, 'exp') === 'Exp ≤ 30 hari 1'
    && await chip(spv, 'idle') === 'Belum dicek 1', 'Chip saring: Semua 3, Perlu tindakan 2, Exp ≤ 30 hari 1, Belum dicek 1');
  await spv.goto(B + '/pdc/tester?f=perlu');
  const perlu = await listed(spv);
  await spv.goto(B + '/pdc/tester?f=idle');
  const idle = await listed(spv);
  await spv.goto(B + '/pdc/tester?q=toner');
  const q = await listed(spv);
  await spv.goto(B + '/pdc/tester?perlu=1');
  ok(perlu === [T2, T1].join() && idle === String(T3) && q === String(T2)
    && await spv.getAttribute('[data-tester-chip="perlu"]', 'aria-current') === 'true',
    'Saring Perlu tindakan / Belum dicek / cari nama; tautan lama ?perlu=1 = chip Perlu tindakan');
  ok(/\b3\b/.test(await spv.textContent('#sidebar a[href$="pdc/tester"]')), 'Lencana menu Tester = 3 (perlu tindakan + belum dicek)');

  // ---------------------------------------------------------------- Tugas Hari Ini
  await ba.goto(B + '/pdc/tugas');
  ok(await ba.locator('[data-task="tester"]').count() === 3 && await text(ba, '[data-task-tile="tester"] [data-task-total]') === '3'
    && /Belum dicek 8 hari/.test(await text(ba, `[data-task-tester="${T3}"]`)),
    'Tugas Hari Ini: bagian tester (3) termasuk yang belum dicek > 7 hari');

  // ---------------------------------------------------------------- tandai sudah dicek: banyak & satu (menu ⋯)
  await ba.goto(B + '/pdc/tester');
  ok(await ba.locator('[data-tester-bulk]').isHidden(), 'Bilah "tester dipilih" tersembunyi sebelum memilih');
  await ba.check(`[data-tester="${T3}"] [data-tester-pick]`);
  ok(await ba.locator('[data-tester-bulk]').isVisible() && /1 tester dipilih/.test(await text(ba, '[data-tester-bulk]')),
    'Pilih tester → bilah bawah "1 tester dipilih"');
  await clickReload(ba, '[data-tester-bulk-check]');
  await ba.click(`[data-tester="${T2}"] [data-tester-more]`);
  ok(await ba.locator(`#tester-menu-${T2}`).isVisible(), 'Menu ⋯ terbuka');
  await clickReload(ba, `[data-tester="${T2}"] [data-tester-mark]`);
  ok(sql(`SELECT COUNT(*) FROM pdc_tester_logs WHERE aksi = 'cek' AND tester_id IN (${T2}, ${T3})`) === '2'
    && sql(`SELECT CONCAT(exp, '|', isi) FROM pdc_testers WHERE id = ${T3}`) === `${env.today(200)}|Masih banyak`
    && (await reasons(ba, T3)).length === 0 && /^Belum dicek 0/.test(await stat(ba, 'idle')),
    'Tandai sudah dicek (bilah bawah & menu ⋯): waktu cek diperbarui, exp & kondisi tetap; Belum dicek jadi 0');

  // ---------------------------------------------------------------- ganti tester
  await ba.click(`[data-tester="${T1}"] [data-tester-more]`);
  await ba.click(`[data-tester="${T1}"] [data-tester-replace]`);
  await ba.waitForSelector('#tester-replace-modal:not(.hidden)');
  const rep = await ba.$eval('[data-tester-replace-form]', f => [f.id.value, f.isi.value, f.wadah.value].join('|'));
  await ba.fill('[data-tester-replace-form] [name="exp"]', env.today(120));
  await clickReload(ba, '[data-tester-replace-form] button[type=submit]');
  const T4 = sql("SELECT MAX(id) FROM pdc_testers WHERE kode_barang = 'SRM-01'");
  ok(rep === `${T1}|Masih banyak|Baik` && sql(`SELECT CONCAT(status, '|', alasan_tarik) FROM pdc_testers WHERE id = ${T1}`) === 'ditarik|Diganti tester baru'
    && T4 !== T1 && sql(`SELECT CONCAT(status, '|', exp, '|', isi) FROM pdc_testers WHERE id = ${T4}`) === `dipajang|${env.today(120)}|Masih banyak`,
    'Ganti tester: yang lama ditarik "Diganti tester baru", tester baru barang yang sama dipajang (kondisi bawaan tester baru)');

  // ---------------------------------------------------------------- tarik banyak
  let r = await env.api(ba, 'pdc/tester/tarik', { 'ids[]': T2, alasan: '' });
  await ba.check(`[data-tester="${T2}"] [data-tester-pick]`);
  await ba.check(`[data-tester="${T3}"] [data-tester-pick]`);
  await ba.click('[data-tester-bulk-pull]');
  await ba.waitForSelector('#tester-pull-modal:not(.hidden)');
  const pullIds = await ba.$$eval('#tester-pull-modal [name="ids[]"]', is => is.map(i => i.value).sort().join());
  const pullTitle = await text(ba, '#tester-pull-title');
  await ba.fill('[data-tester-pull-form] [name="alasan"]', 'Exp dekat');
  await clickReload(ba, '[data-tester-pull-form] button[type=submit]');
  ok(!r.ok && r.errors.alasan && pullTitle === 'Tarik 2 tester' && pullIds === [T2, T3].sort().join()
    && sql(`SELECT COUNT(*) FROM pdc_testers WHERE id IN (${T2}, ${T3}) AND status = 'ditarik' AND alasan_tarik = 'Exp dekat'`) === '2'
    && await listed(ba) === String(T4),
    'Tarik 2 tester sekaligus: alasan wajib, satu alasan untuk semuanya; keduanya pindah dari tab Dipajang');
  await ba.goto(B + '/pdc/tester?tab=ditarik');
  ok(/Exp dekat/.test(await text(ba, `[data-tester="${T2}"] [data-tester-pulled]`)) && await ba.locator('[data-tester-list] [data-tester-check], [data-tester-list] [data-tester-pick]').count() === 0,
    'Tab Ditarik: siapa, kapan, alasan; tanpa tombol Edit / pilih');
  r = await env.api(ba, 'pdc/tester/cek', Object.assign({ id: T2, exp: env.today(10) }, base));
  const r2 = await env.api(ba, 'pdc/tester/cek_massal', { ids: [T4, T2] });
  ok(!r.ok && /sudah ditarik/.test(r.message) && !r2.ok && sql(`SELECT COUNT(*) FROM pdc_tester_logs WHERE tester_id = ${T4} AND aksi = 'cek'`) === '0',
    'Edit / tandai dicek tester yang sudah ditarik ditolak (409); tandai banyak batal seluruhnya');

  // ---------------------------------------------------------------- tanpa tester: belum / ditarik / habis
  await env.api(ba, 'pdc/tester/cek', Object.assign({ id: T4, exp: env.today(120) }, base, { isi: 'Habis' }));
  await ba.goto(B + '/pdc/tester?tab=tanpa');
  const kinds = await ba.$$eval('[data-tester-missing]', ls => ls.map(l => l.dataset.testerMissing + ':' + l.dataset.jenis).sort().join());
  ok(kinds === 'BRU-05:belum,MSK-03:ditarik,SRM-01:habis,TNR-02:ditarik' && /0 dari 4/.test(await stat(ba, 'cakupan'))
    && await chip(ba, 'semua') === 'Semua 4' && await chip(ba, 'ditarik') === 'Ditarik 2' && await chip(ba, 'habis') === 'Tester habis 1'
    && /karena exp dekat/.test(await text(ba, '[data-tester-missing="TNR-02"]')) && /belum diganti/.test(await text(ba, '[data-tester-missing="SRM-01"]')),
    'Tanpa tester: belum pernah dipajang, ditarik (+ alasan), tester habis (isi Habis = tidak dihitung punya tester); cakupan 0 dari 4');
  await ba.goto(B + '/pdc/tester?tab=tanpa&f=belum');
  ok((await ba.$$eval('[data-tester-missing]', ls => ls.map(l => l.dataset.testerMissing))).join() === 'BRU-05', 'Chip Belum pernah');

  // tidak perlu tester → daftar & batalkan
  await ba.click('[data-tester-missing="BRU-05"] [data-tester-skip]');
  await ba.waitForSelector('#confirm-modal:not(.hidden)');
  await clickReload(ba, '#confirm-modal [data-confirm-accept]');
  await ba.goto(B + '/pdc/tester?tab=tanpa');
  ok(sql("SELECT CONCAT(nama_barang, '|', oleh) FROM pdc_tester_skips WHERE kode_barang = 'BRU-05'") === `BARU TANPA TESTER UJI|${sql("SELECT id FROM users WHERE email = 'ba.pdc@primaderma.id'")}`
    && await ba.locator('[data-tester-missing="BRU-05"]').count() === 0 && /0 dari 3/.test(await stat(ba, 'cakupan'))
    && /1 produk ditandai tidak perlu tester/.test(await text(ba, '[data-tester-skip-note]')),
    'Tidak perlu tester (BA PDC): dicatat siapa; keluar dari daftar & cakupan (0 dari 3); catatan "1 produk ditandai"');
  await ba.click('[data-tester-skip-note] a');
  ok(/UJI ba\.pdc/.test(await text(ba, '[data-tester-skip-row="BRU-05"]')), 'Daftar "tidak perlu tester": produk, siapa, kapan');
  r = await env.api(ba, 'pdc/tester/tidak_perlu', { kode_barang: 'TIDAK-ADA' });
  await ba.click('[data-tester-skip-row="BRU-05"] [data-tester-unskip]');
  await ba.waitForSelector('#confirm-modal:not(.hidden)');
  await clickReload(ba, '#confirm-modal [data-confirm-accept]');
  ok(!r.ok && sql('SELECT COUNT(*) FROM pdc_tester_skips') === '0', 'Perlu tester lagi membatalkan tanda; barang di luar Jubelio ditolak');

  // pajang dari baris Tanpa tester → langsung langkah 2
  await ba.goto(B + '/pdc/tester?tab=tanpa');
  await ba.click('[data-tester-missing="MSK-03"] [data-tester-add-one]');
  await ba.waitForSelector('#tester-add-modal:not(.hidden) [data-tester-step="2"]:not(.hidden)');
  const rows = await ba.$$eval('[data-tester-exp-date]', ds => ds.map(d => d.dataset.kode).join());
  await ba.fill('[data-tester-exp-date][data-kode="MSK-03"]', env.today(60));
  await clickReload(ba, '[data-tester-add-form] [data-tester-step="2"] button[type=submit]');
  ok(rows === 'MSK-03' && sql("SELECT COUNT(*) FROM pdc_testers WHERE kode_barang = 'MSK-03' AND status = 'dipajang'") === '1'
    && await ba.locator('[data-tester-missing="MSK-03"]').count() === 0 && /1 dari 4/.test(await stat(ba, 'cakupan')),
    '"Pajang tester" di baris Tanpa tester: langsung ke langkah 2 dengan produk itu; produk keluar dari daftar');

  // ---------------------------------------------------------------- riwayat
  await ba.goto(B + `/pdc/tester/lihat/${T1}`);
  ok((await ba.$$eval('[data-tester-log-row]', ls => ls.map(l => l.dataset.testerLogRow))).join() === 'tarik,cek,pajang'
    && /Sisa sedikit/.test(await text(ba, '[data-tester-log]')) && /Diganti tester baru/.test(await text(ba, '[data-tester-facts]')),
    'Riwayat tester: tarik (diganti), cek (dengan catatan), pajang');
  ok(await status(ba, '/pdc/tester/lihat/999999') === 404, 'Tester yang tidak ada → 404');

  // ---------------------------------------------------------------- aksesibilitas & HP
  const phone = await login('ba.pdc@primaderma.id', { width: 390, height: 844 });
  const run = async label => {
    await phone.evaluate(AXE);
    const v = await phone.evaluate(async () => (await axe.run('main', { runOnly: ['wcag2a', 'wcag2aa'] })).violations.map(x => x.id));
    ok(v.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `axe + tanpa geser horizontal (HP) ${label}: ` + (v.join(', ') || '0 pelanggaran'));
  };
  for (const url of ['/pdc/tester', '/pdc/tester?tab=tanpa', '/pdc/tester?tab=tanpa&lihat=tidak_perlu', '/pdc/tester?tab=ditarik', `/pdc/tester/lihat/${T1}`, '/pdc/tugas']) {
    await phone.goto(B + url);
    await run(url);
  }
  await phone.goto(B + '/pdc/tester');
  await phone.check(`[data-tester="${T4}"] [data-tester-pick]`);
  await run('/pdc/tester + bilah bawah');
  await phone.click('[data-tester-add]');
  await phone.check('[data-tester-catalog-item][value="LMA-04"]');
  await phone.click('[data-tester-next]');
  await run('/pdc/tester + modal pajang langkah 2');
  ok(errors.length === 0, 'Tanpa galat JavaScript' + (errors.length ? ': ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

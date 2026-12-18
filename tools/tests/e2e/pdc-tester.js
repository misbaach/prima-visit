// Tester Primaderma Center (migrasi 081, keputusan 16 Des 2026 — docs/keputusan/2026-12-16-tester-pdc.md): semua peran PDC
// (pdc.tester) memajang tester per barang Jubelio dengan exp & kondisi (isi/wadah/kualitas seperti retail), mengecek, dan menarik
// dengan alasan; riwayat per tester. Perlu tindakan = exp ≤ 30 hari, kondisi bermasalah, belum dicek 14 hari → lencana menu,
// filter, dan bagian "Tester perlu tindakan" di Tugas Hari Ini. Peran lapangan tidak melihatnya.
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

  // ---------------------------------------------------------------- migrasi 081
  ok(['pdc_testers', 'pdc_tester_logs'].every(t => sql(`SHOW TABLES LIKE '${t}'`) === t)
    && sql("SELECT GROUP_CONCAT(r.kode ORDER BY r.kode) FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id WHERE p.kode_fitur = 'pdc.tester'")
      === 'admin,admin_pdc,ba_pdc,supervisor_pdc',
    'Migrasi 081: tabel pdc_testers & pdc_tester_logs; izin pdc.tester = Admin + semua peran PDC');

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
  for (const [kode, nama] of [['SRM-01', 'SERUM TESTER UJI'], ['TNR-02', 'TONER TESTER UJI']]) {
    oid++;
    sql(`INSERT INTO jubelio_orders (salesorder_id, salesorder_no, nama_pembeli, store_id, tanggal, grand_total, disinkron_pada, penjual_dibaca)
      VALUES (${oid}, 'SO-${oid}', 'Umum', ${PDC}, NOW(), 50000, NOW(), 1)`);
    sql(`INSERT INTO jubelio_order_items (salesorder_id, kode_barang, nama_barang, qty, harga, jumlah) VALUES (${oid}, '${kode}', '${nama}', 1, 50000, 50000)`);
  }

  // ---------------------------------------------------------------- akses
  const ayu = await login('ayu.ba@primaderma.id');
  ok(await status(ayu, '/pdc/tester') === 403 && await ayu.locator('#sidebar a[href$="pdc/tester"]').count() === 0, 'BA lapangan: tanpa menu & halaman Tester PDC (403)');
  const ba = await login('ba.pdc@primaderma.id');
  ok(await ba.locator('#sidebar a[href$="pdc/tester"]').count() === 1, 'BA PDC: menu Tester tampil');

  // ---------------------------------------------------------------- pajang (BA PDC, lewat UI)
  await ba.goto(B + '/pdc/tester');
  ok(/Belum ada tester dipajang/.test(await text(ba, 'main')), 'Halaman Tester kosong: ajakan memajang tester');
  await ba.click('[data-tester-add]');
  await ba.waitForSelector('#tester-add-modal:not(.hidden)');
  const radios = await ba.$eval('[data-tester-add-form]', f => [f.isi.value, f.wadah.value, f.kualitas.value].join('|'));
  ok(radios === 'Masih banyak|Baik|Baik' && await ba.locator('[data-tester-add-form] select[name="kode_barang"] option[value]:not([value=""])').count() === 2,
    'Modal pajang: kondisi bawaan tester baru (Masih banyak · Baik · Baik), daftar 2 barang Jubelio');
  await ba.selectOption('[data-tester-add-form] [name="kode_barang"]', 'SRM-01');
  await ba.fill('[data-tester-add-form] [name="exp"]', env.today(90));
  await clickReload(ba, '[data-tester-add-form] button[type=submit]');
  const T1 = sql("SELECT id FROM pdc_testers WHERE kode_barang = 'SRM-01'");
  ok(T1 !== '' && sql(`SELECT CONCAT(nama_barang, '|', exp, '|', status, '|', isi) FROM pdc_testers WHERE id = ${T1}`) === `SERUM TESTER UJI|${env.today(90)}|dipajang|Masih banyak`
    && sql(`SELECT GROUP_CONCAT(aksi) FROM pdc_tester_logs WHERE tester_id = ${T1}`) === 'pajang' && (await reasons(ba, T1)).length === 0,
    'Tester dipajang: nama dari Jubelio, exp & kondisi tersimpan, riwayat "pajang", tanpa tanda perlu tindakan');

  const base = { isi: 'Masih banyak', wadah: 'Baik', kualitas: 'Baik' };
  let r = await env.api(ba, 'pdc/tester/simpan', Object.assign({ kode_barang: 'SRM-01', exp: env.today(-1) }, base));
  const r2 = await env.api(ba, 'pdc/tester/simpan', Object.assign({ kode_barang: 'TIDAK-ADA', exp: env.today(30) }, base));
  const r3 = await env.api(ba, 'pdc/tester/simpan', Object.assign({ kode_barang: 'SRM-01', exp: env.today(30) }, base, { isi: 'Penuh sekali' }));
  ok(!r.ok && r.errors.exp && !r2.ok && r2.errors.kode_barang && !r3.ok && r3.errors.isi && sql('SELECT COUNT(*) FROM pdc_testers') === '1',
    'Ditolak: exp sudah lewat, barang di luar Jubelio, pilihan kondisi di luar daftar');

  // ---------------------------------------------------------------- perlu tindakan: exp dekat, kondisi, belum dicek
  r = await env.api(ba, 'pdc/tester/simpan', Object.assign({ kode_barang: 'TNR-02', exp: env.today(10) }, base));
  await env.api(ba, 'pdc/tester/simpan', Object.assign({ kode_barang: 'SRM-01', exp: env.today(200) }, base));
  const T2 = sql("SELECT id FROM pdc_testers WHERE kode_barang = 'TNR-02'");
  const T3 = sql(`SELECT MAX(id) FROM pdc_testers WHERE kode_barang = 'SRM-01'`);
  sql(`UPDATE pdc_testers SET dicek_pada = NOW() - INTERVAL 15 DAY WHERE id = ${T3}`);
  const spv = await login('spv.pdc@primaderma.id');
  await spv.goto(B + '/pdc/tester');
  await spv.click(`[data-tester="${T1}"] [data-tester-check]`);
  await spv.waitForSelector('#tester-check-modal:not(.hidden)');
  const filled = await spv.$eval('[data-tester-check-form]', f => [f.id.value, f.exp.value, f.isi.value].join('|'));
  await spv.check('[data-tester-check-form] input[name="isi"][value="Hampir habis"]');
  await spv.fill('[data-tester-check-form] [name="catatan"]', 'Sisa sedikit');
  await clickReload(spv, '[data-tester-check-form] button[type=submit]');
  ok(filled === `${T1}|${env.today(90)}|Masih banyak` && sql(`SELECT CONCAT(isi, '|', catatan, '|', dicek_oleh) FROM pdc_testers WHERE id = ${T1}`)
      === `Hampir habis|Sisa sedikit|${sql("SELECT id FROM users WHERE email = 'spv.pdc@primaderma.id'")}`,
    'Supervisor PDC mengecek: modal terisi kondisi terakhir, isi "Hampir habis" + catatan tersimpan dengan pengecek');
  ok((await reasons(spv, T1)).join() === 'Isi hampir habis' && (await reasons(spv, T2)).join() === 'Exp 10 hari lagi'
    && (await reasons(spv, T3)).join() === 'Belum dicek 15 hari',
    'Alasan perlu tindakan: kondisi bermasalah, exp ≤ 30 hari, belum dicek 14 hari');
  ok((await spv.$$eval('[data-tester]', ls => ls.map(l => l.dataset.tester))).join() === [T2, T1, T3].join(), 'Urutan: perlu tindakan, exp terdekat dulu');
  ok(/\b3\b/.test(await spv.textContent('#sidebar a[href$="pdc/tester"]')) && /\(3\)/.test(await text(spv, '[data-tester-due-filter]')),
    'Lencana menu Tester & tombol filter = 3 perlu tindakan');

  // ---------------------------------------------------------------- Tugas Hari Ini
  await ba.goto(B + '/pdc/tugas');
  ok(await ba.locator('[data-task="tester"]').count() === 3 && await text(ba, '[data-task-tile="tester"] [data-task-total]') === '3'
    && /Exp 10 hari lagi/.test(await text(ba, `[data-task-tester="${T2}"]`)),
    'Tugas Hari Ini: bagian "Tester perlu tindakan" (3) dengan alasannya');

  // ---------------------------------------------------------------- tarik
  await ba.goto(B + '/pdc/tester');
  await ba.click(`[data-tester="${T2}"] [data-tester-pull]`);
  await ba.waitForSelector('#tester-pull-modal:not(.hidden)');
  r = await env.api(ba, 'pdc/tester/tarik', { id: T2, alasan: '' });
  await ba.fill('[data-tester-pull-form] [name="alasan"]', 'Exp dekat, diganti baru');
  await clickReload(ba, '[data-tester-pull-form] button[type=submit]');
  ok(!r.ok && r.errors.alasan && sql(`SELECT CONCAT(status, '|', alasan_tarik) FROM pdc_testers WHERE id = ${T2}`) === 'ditarik|Exp dekat, diganti baru'
    && await ba.locator(`[data-tester="${T2}"]`).count() === 0, 'Tarik: alasan wajib; tester pindah dari tab Dipajang');
  await ba.goto(B + '/pdc/tester?tab=ditarik');
  ok(/Exp dekat, diganti baru/.test(await text(ba, `[data-tester="${T2}"] [data-tester-pulled]`)) && await ba.locator(`[data-tester="${T2}"] [data-tester-check]`).count() === 0,
    'Tab Ditarik: siapa, kapan, alasan; tanpa tombol Cek / Tarik');
  r = await env.api(ba, 'pdc/tester/cek', Object.assign({ id: T2, exp: env.today(10) }, base));
  ok(!r.ok && /sudah ditarik/.test(r.message), 'Cek tester yang sudah ditarik ditolak (409)');

  // ---------------------------------------------------------------- riwayat
  await ba.goto(B + `/pdc/tester/lihat/${T1}`);
  ok((await ba.$$eval('[data-tester-log-row]', ls => ls.map(l => l.dataset.testerLogRow))).join() === 'cek,pajang'
    && /Sisa sedikit/.test(await text(ba, '[data-tester-log]')) && /Isi hampir habis/.test(await text(ba, '[data-tester-reasons]')),
    'Riwayat tester: cek (dengan catatan) lalu pajang, alasan perlu tindakan');
  ok(await status(ba, '/pdc/tester/lihat/999999') === 404, 'Tester yang tidak ada → 404');

  // ---------------------------------------------------------------- aksesibilitas
  const phone = await login('ba.pdc@primaderma.id', { width: 390, height: 844 });
  for (const url of ['/pdc/tester', '/pdc/tester?tab=ditarik', `/pdc/tester/lihat/${T1}`, '/pdc/tugas']) {
    await phone.goto(B + url);
    await phone.evaluate(AXE);
    const v = await phone.evaluate(async () => (await axe.run('main', { runOnly: ['wcag2a', 'wcag2aa'] })).violations.map(x => x.id));
    ok(v.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `axe + tanpa geser horizontal (HP) ${url}: ` + (v.join(', ') || '0 pelanggaran'));
  }
  ok(errors.length === 0, 'Tanpa galat JavaScript' + (errors.length ? ': ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

// Siklus belanja pribadi Primaderma Center (Analitik tahap G, migrasi 101 — docs/keputusan/2026-12-23-progres-siklus-ringkasan-pdc.md):
// jarak biasa = median jarak antar hari belanja (≥ 3 hari belanja); tugas "Siklus belanja" di Tugas Hari Ini sejak 1,25 × jarak
// sampai sebelum 2 × jarak / 61 hari, Follow up (template sendiri) / Lewati; jarak biasa di profil › Riwayat belanja.
// Data order fiktif (DB uji).
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

const migrate = v => require('child_process').execSync(JSON.stringify(env.PHP) + ' index.php migrate version ' + v, {
  cwd: require('path').join(__dirname, '..', '..', '..'), env: Object.assign({}, process.env, { DB_NAME: process.env.PF_TEST_DB,
    DB_USER: process.env.PF_TEST_DB_USER || 'root', DB_PASS: process.env.PF_TEST_DB_PASS || '', DB_HOST: '127.0.0.1' }) }).toString();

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
  const text = async (p, sel) => ((await p.locator(sel).first().textContent()) || '').replace(/\s+/g, ' ').trim();
  const clickReload = async (p, sel) => Promise.all([p.waitForNavigation(), p.click(sel)]);

  // ---------------------------------------------------------------- migrasi 101
  const TSIK = sql("SELECT id FROM pdc_wa_templates WHERE jenis = 'siklus'");
  const enums = () => sql(`SELECT GROUP_CONCAT(COLUMN_TYPE LIKE '%''siklus''%') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
    AND ((TABLE_NAME = 'pdc_followups' AND COLUMN_NAME = 'sumber') OR (TABLE_NAME IN ('pdc_task_skips', 'pdc_wa_templates') AND COLUMN_NAME = 'jenis'))`);
  ok(TSIK !== '' && /\{produk\}/.test(sql(`SELECT isi FROM pdc_wa_templates WHERE id = ${TSIK}`)) && enums() === '1,1,1',
    'Migrasi 101: template "Siklus belanja" ({produk}, {tanggal_belanja}) + jenis siklus di sumber follow up, lewati & template');

  // ---------------------------------------------------------------- toko PDC, akun & belanja fiktif
  const rina = await login('rina.admin@primaderma.id');
  const KOTA = sql('SELECT id FROM cities ORDER BY id LIMIT 1');
  await env.api(rina, 'pdc/simpan_toko', { nama_toko: 'Primaderma Center', kode: 'PDC', kota_id: KOTA,
    retailer_id: sql('SELECT id FROM retailers ORDER BY id LIMIT 1') });
  const PDC = sql("SELECT id FROM stores WHERE unit = 'pdc'");
  for (const [u, role] of [['ba.pdc', 'ba_pdc'], ['admin.pdc', 'admin_pdc']]) {
    sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
      SELECT 'UJI ${u}', '${u}@primaderma.id', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), ${KOTA}, 1, 0, NOW() FROM users WHERE email = 'rina.admin@primaderma.id'`);
  }
  const baId = sql("SELECT id FROM users WHERE email = 'ba.pdc@primaderma.id'");
  const ids = sql('SELECT id FROM customers WHERE kode IS NOT NULL ORDER BY id LIMIT 9').split(/\r?\n/);
  const [A, Bc, C, D, E, F, G, H, I] = ids;
  sql(`UPDATE customers SET no_hp = CONCAT('0812345', LPAD(id, 5, '0')) WHERE id IN (${ids.join()})`);
  let oid = 88000;
  const buy = (customer, ...daysAgo) => daysAgo.forEach(d => {
    oid++;
    sql(`INSERT INTO jubelio_orders (salesorder_id, salesorder_no, nama_pembeli, customer_id, store_id, tanggal, grand_total, penjual_dibaca,
      disinkron_pada) VALUES (${oid}, 'SO-${oid}', 'UJI', ${customer}, ${PDC}, '${env.today(-d)} 11:00:00', 100000, 1, NOW())`);
    sql(`INSERT INTO jubelio_order_items (salesorder_id, kode_barang, nama_barang, qty, harga, diskon, jumlah)
      VALUES (${oid}, 'SIK-1', 'SERUM SIKLUS', 1, 100000, 0, 100000)`);
  });
  buy(A, 98, 68, 38, 38);   // jarak 30, 38 hari lalu → hari pertama (1,25 × 30 = 37,5 → 38); dua nota sehari = satu hari belanja
  buy(Bc, 119, 89, 59);     // jarak 30, 59 hari → hari terakhir (sebelum 2 × 30)
  buy(C, 97, 67, 37);       // jarak 30, 37 hari → belum
  buy(D, 120, 90, 60);      // jarak 30, 60 hari → sudah 2 × jarak
  buy(E, 140, 100, 60);     // jarak 40, 60 hari → masih (berhenti sebelum 61 = Perlu diajak kembali)
  buy(F, 70, 40);           // baru 2 hari belanja
  buy(G, 16, 13, 10);       // jarak 3 hari (rutin) → tanpa tugas
  buy(H, 98, 68, 38);       // seperti A tetapi jangan dihubungi
  buy(I, 70, 40, 10);       // jarak 30, 10 hari → perkiraan kembali 20 hari lagi
  sql(`INSERT INTO pdc_customer_contact (customer_id, jangan_hubungi_pada, jangan_hubungi_oleh) VALUES (${H}, NOW(), ${baId})`);

  // ---------------------------------------------------------------- Tugas Hari Ini
  const ba = await login('ba.pdc@primaderma.id');
  await ba.goto(B + '/pdc/tugas');
  const rows = async () => ba.$$eval('[data-task="siklus"]', r => r.map(x => x.dataset.taskCustomer + '@' + x.dataset.taskKey));
  ok((await rows()).join() === [`${E}@${env.today(-60)}`, `${Bc}@${env.today(-59)}`, `${A}@${env.today(-38)}`].join()
    && await text(ba, '[data-task-tile="siklus"] [data-task-total]') === '3'
    && /Siklus belanja\s*Sudah lewat dari jarak belanja biasanya/.test(await text(ba, '[data-task-section="siklus"]')),
    'Tugas Hari Ini: Siklus belanja untuk E (40 hari, 60 hari lalu), B (59) & A (38); bukan C (belum), D (2 × jarak), F (2 hari), G (rutin), H (jangan dihubungi) — '
    + (await rows()).join());
  ok(await text(ba, `[data-task="siklus"][data-task-customer="${E}"] [data-task-cycle]`) === 'Biasanya tiap ±40 hari'
    && await text(ba, `[data-task="siklus"][data-task-customer="${A}"] [data-task-cycle]`) === 'Biasanya tiap ±30 hari',
    'Tiap baris menyebut jarak belanja biasanya');
  await ba.click(`[data-task="siklus"][data-task-customer="${A}"] [data-fu-open]`);
  await ba.waitForSelector('#followup-modal:not(.hidden)');
  const pesan = await ba.inputValue('[data-fu-pesan]');
  const year = env.today(-38).slice(0, 4);
  ok(await ba.inputValue('[data-fu-template]') === TSIK && pesan.includes('SERUM SIKLUS') && pesan.includes(year) && !/\{(?!nama_ba\})/.test(pesan),
    'Follow up: template Siklus belanja terpilih, {produk} & {tanggal_belanja} terisi — ' + pesan);
  await clickReload(ba, '[data-fu-form] button[type=submit]');
  ok(sql(`SELECT CONCAT(sumber, '|', kunci, '|', template_id) FROM pdc_followups WHERE customer_id = ${A} AND otomatis_kunci IS NULL`)
    === `siklus|${env.today(-38)}|${TSIK}` && !(await rows()).includes(`${A}@${env.today(-38)}`)
    && /Siklus belanja/.test(await text(ba, `[data-task-section="follow_up"]`)),
    'Simpan follow up: sumber siklus + kunci tanggal belanja terakhir; tugas A hilang, follow up berlabel Siklus belanja');
  let r = await env.api(ba, 'pdc/tugas/lewati', { customer_id: Bc, jenis: 'siklus', kunci: env.today(-59) });
  await ba.reload();
  ok(r.ok && (await rows()).join() === `${E}@${env.today(-60)}`
    && sql(`SELECT COUNT(*) FROM pdc_task_skips WHERE customer_id = ${Bc} AND jenis = 'siklus' AND kunci = '${env.today(-59)}'`) === '1',
    'Lewati B → hilang, tercatat dengan kunci tanggal belanja terakhir (belanja lagi → bisa muncul lagi)');
  r = await env.api(ba, 'pdc/tugas/lewati', { customer_id: C, jenis: 'siklus', kunci: env.today(-37) });
  ok(!r.ok, 'Lewati pelanggan yang belum jatuh tempo ditolak');

  // ---------------------------------------------------------------- profil › Riwayat belanja
  const cycle = async id => {
    await ba.goto(B + `/customer/lihat/${id}?tab=riwayat`);
    return text(ba, '[data-pdc-profile-stats] > div:nth-child(4)');
  };
  ok(await cycle(A) === 'Biasanya belanja Tiap ±30 hari Lewat 8 hari dari perkiraan', 'Profil A: tiap ±30 hari, lewat 8 hari dari perkiraan');
  ok(/^Biasanya belanja Tiap ±30 hari Perkiraan kembali \d{1,2} \S+ \d{4}$/.test(await cycle(I)), 'Profil I: perkiraan kembali (tanggal)');
  ok(await cycle(F) === 'Biasanya belanja — Perlu ≥ 3 hari belanja', 'Profil F (2 hari belanja): belum ada jarak biasa');

  // ---------------------------------------------------------------- Follow up → Template WA
  const apdc = await login('admin.pdc@primaderma.id');
  await apdc.goto(B + '/pdc/follow-up/template');
  ok(/Siklus belanja/.test(await text(apdc, 'main')), 'Follow up → Template WA: template Siklus belanja (jenis Siklus belanja)');

  // ---------------------------------------------------------------- HP: aksesibilitas & tanpa geser horizontal
  const phone = await login('ba.pdc@primaderma.id', { width: 390, height: 844 });
  for (const url of ['/pdc/tugas', `/customer/lihat/${A}?tab=riwayat`]) {
    await phone.goto(B + url);
    await phone.evaluate(AXE);
    const v = await phone.evaluate(async () => (await axe.run('main', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
    ok(v.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `axe + tanpa geser horizontal (HP) ${url}: ` + (v.join(', ') || '0 pelanggaran'));
  }

  // ---------------------------------------------------------------- migrasi turun & naik lagi
  migrate(100);
  ok(enums() === '0,0,0' && sql(`SELECT sumber FROM pdc_followups WHERE customer_id = ${A} AND otomatis_kunci IS NULL`) === 'manual'
    && sql(`SELECT COUNT(*) FROM pdc_task_skips WHERE customer_id = ${Bc}`) === '0' && sql(`SELECT jenis FROM pdc_wa_templates WHERE id = ${TSIK}`) === 'umum',
    'Migrasi turun ke 100: follow up siklus → manual, lewati siklus dihapus, template → umum');
  migrate(101);
  ok(enums() === '1,1,1', 'Migrasi naik lagi ke 101');

  ok(errors.length === 0, 'Tanpa error JavaScript' + (errors.length ? ' — ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

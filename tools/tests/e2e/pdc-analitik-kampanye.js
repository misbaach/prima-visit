// Analitik Primaderma Center — hasil kampanye follow up (tab Follow up & kampanye, PR 8B; dulu /pdc/analitik/kampanye, migrasi 100, keputusan 23 Des 2026 —
// docs/keputusan/2026-12-23-kampanye-retensi-pdc.md): follow up lama "Dari analitik" dikelompokkan jadi kampanye saat migrasi,
// nama kampanye (bawaan dari filter) saat membuat follow up, corong dibuat → terkirim → dibalas → membeli dengan belanja tertaut
// (atribusi 14 hari), pembanding follow up biasa, per pengirim, daftar pelanggan per status, tautan filter asal. Izin pdc.sales.
// Data order & nomor fiktif (DB uji).
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

const TODAY = env.today();
const K = '/pdc/analitik/laporan/follow-up';
const D = '/pdc/analitik/kampanye';   // detail /<id>; tanpa id = alamat lama (dialihkan ke K)
const migrate = v => require('child_process').execSync(JSON.stringify(env.PHP) + ' index.php migrate' + (v ? ' version ' + v : ''), {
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
  const status = async (p, url) => (await p.request.get(B + url)).status();
  const text = async (p, sel) => ((await p.locator(sel).first().textContent()) || '').replace(/\s+/g, ' ').trim();

  // ---------------------------------------------------------------- toko PDC, akun PDC, pelanggan & order fiktif
  const rina = await login('rina.admin@primaderma.id');
  const KOTA = sql('SELECT id FROM cities ORDER BY id LIMIT 1');
  await env.api(rina, 'pdc/simpan_toko', { nama_toko: 'Primaderma Center', kode: 'PDC', kota_id: KOTA,
    retailer_id: sql('SELECT id FROM retailers ORDER BY id LIMIT 1') });
  const PDC = sql("SELECT id FROM stores WHERE unit = 'pdc'");
  for (const [email, role] of [['ba.pdc@primaderma.id', 'ba_pdc'], ['spv.pdc@primaderma.id', 'supervisor_pdc']]) {
    sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
      SELECT 'UJI ${role}', '${email}', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), ${KOTA}, 1, 0, NOW() FROM users WHERE email = 'rina.admin@primaderma.id'`);
  }
  const SPV = sql("SELECT id FROM users WHERE email = 'spv.pdc@primaderma.id'");
  const BAPDC = sql("SELECT id FROM users WHERE email = 'ba.pdc@primaderma.id'");
  const [CA, CB, CC, CD] = sql('SELECT id FROM customers WHERE kode IS NOT NULL ORDER BY id LIMIT 4').split(/\r?\n/);
  [[CA, '081200000201'], [CB, '081200000202'], [CC, '081200000203'], [CD, '081200000204']].forEach(([c, hp]) =>
    sql(`UPDATE customers SET no_hp = '${hp}' WHERE id = ${c}`));
  let id = 83000;
  const order = (at, customer, total) => {
    id++;
    sql(`INSERT INTO jubelio_orders (salesorder_id, salesorder_no, nama_pembeli, customer_id, store_id, tanggal, grand_total, penjual_dibaca,
      disinkron_pada) VALUES (${id}, 'SO-${id}', 'UJI', ${customer}, ${PDC}, ${at}, ${total}, 1, NOW())`);
    sql(`INSERT INTO jubelio_order_items (salesorder_id, kode_barang, nama_barang, qty, harga, diskon, jumlah)
      VALUES (${id}, 'PDC-SERUM', 'SERUM UJI', 1, ${total}, 0, ${total})`);
    return id;
  };
  // jam dini hari: order sudah lewat saat uji berjalan (order setelah follow up terkirim ikut teratribusi)
  order(`'${TODAY} 00:01:00'`, CA, 250000);
  order(`'${TODAY} 00:02:00'`, CB, 150000);
  order(`'${TODAY} 00:03:00'`, CC, 300000);
  order(`'${TODAY} 00:04:00'`, CD, 50000);   // di bawah filter
  const TPL = sql('SELECT id FROM pdc_wa_templates WHERE aktif = 1 ORDER BY urutan, id LIMIT 1');

  // ---------------------------------------------------------------- migrasi: follow up analitik lama → kampanye
  migrate(99);
  const fu = (c, at) => {
    sql(`INSERT INTO pdc_followups (customer_id, sumber, template_id, pesan, tanggal_rencana, status, dibuat_oleh, dibuat_pada, diubah_pada)
      VALUES (${c}, 'analitik', ${TPL}, 'Halo lama', '${TODAY}', 'batal', ${SPV}, '${at}', '${at}')`);
    sql(`INSERT INTO pdc_followup_log (followup_id, status, oleh, pada) SELECT MAX(id), 'direncanakan', ${BAPDC}, '${at}' FROM pdc_followups`);
  };
  fu(CD, '2026-12-01 08:15:00'); fu(CC, '2026-12-01 08:15:00'); fu(CB, '2026-12-02 09:00:00');
  migrate(100);
  ok(sql("SELECT GROUP_CONCAT(CONCAT(nama, '|', jumlah, '|', pemilik, '|', dibuat_oleh) ORDER BY id SEPARATOR ';') FROM pdc_campaigns")
    === `Follow up dari analitik 01/12/2026 08.15|2|${SPV}|${BAPDC};Follow up dari analitik 02/12/2026 09.00|1|${SPV}|${BAPDC}`,
    'Migrasi 100: follow up analitik lama dikelompokkan per waktu dibuat (2 kampanye), pembuat dari jejak "direncanakan"');
  ok(sql("SELECT COUNT(*) FROM pdc_followups WHERE sumber = 'analitik' AND kampanye_id IS NULL") === '0', 'Semua follow up analitik lama punya kampanye');
  migrate();   // kembali ke versi terbaru: kode memakai kolom dari migrasi sesudah 100 (mis. users.username, 112)
  sql("UPDATE pdc_followups SET kampanye_id = NULL WHERE sumber = 'analitik'"); sql('DELETE FROM pdc_campaigns');
  sql("DELETE FROM pdc_followups WHERE sumber = 'analitik'");

  // ---------------------------------------------------------------- akses & tab
  const spv = await login('spv.pdc@primaderma.id');
  const baPdc = await login('ba.pdc@primaderma.id');
  sql("UPDATE pdc_followups SET status = 'batal' WHERE otomatis_kunci IS NOT NULL");   // follow up otomatis saat login: di luar skenario
  ok(await status(spv, K) === 200 && await status(rina, K) === 200 && await status(baPdc, K) === 403 && await status(spv, D + '/999999') === 404,
    'Tab Follow up & kampanye: Supervisor PDC & Admin; BA PDC (tanpa pdc.sales) tidak; kampanye tak dikenal 404');
  await spv.goto(B + D + '?periode=bulan-lalu');
  ok(/\/pdc\/analitik\/laporan\/follow-up\?periode=bulan-lalu$/.test(spv.url()) && await spv.locator('[data-an-team="retail"]').count() === 0
    && await spv.locator('[data-an-team="pdc"] [data-pdc-kp-list]').count() === 1,
    'Alamat lama /pdc/analitik/kampanye → tab Follow up & kampanye, periode ikut; Supervisor PDC: bagian kampanye saja (PR 8B)');
  await spv.goto(B + K);
  ok(await spv.locator('[data-an-tab="follow-up"][aria-current="page"]').count() === 1 && /Belum ada kampanye/.test(await text(spv, '[data-pdc-kp-list]')),
    'Tab Follow up & kampanye aktif; kosong: ajakan membuat dari tab Transaksi');
  await rina.goto(B + K);
  ok(await rina.locator('[data-an-team="retail"] [data-an-kpi="terkirim"]').count() === 1 && await rina.locator('[data-an-team="pdc"] [data-pdc-kp-list]').count() === 1,
    'Admin: follow up WA Retail lalu kampanye Primaderma Center, bertumpuk');

  // ---------------------------------------------------------------- buat kampanye bernama
  sql(`INSERT INTO pdc_followups (customer_id, sumber, pesan, tanggal_rencana, status, dibuat_oleh, terkirim_oleh, terkirim_pada, dibuat_pada, diubah_pada)
    VALUES (${CD}, 'manual', 'Halo', '${TODAY}', 'terkirim', ${SPV}, ${SPV}, NOW(), NOW(), NOW())`);   // pembanding: follow up biasa
  await spv.goto(B + '/pdc/analitik/follow-up?min=100000');
  const preset = await spv.inputValue('[data-pdc-fu-name]');
  ok(/^Belanja ≥ Rp100\.000 · /.test(preset), 'Nama kampanye bawaan dari filter + periode: ' + preset);
  let r = await env.api(spv, 'pdc/analitik/follow-up/simpan', { periode: 'bulan', min: '100000', template_id: TPL, tanggal: TODAY,
    pemilik: SPV, nama: 'x'.repeat(121) });
  ok(!r.ok && /120 karakter/.test(r.message), 'Nama lebih dari 120 karakter ditolak');
  await spv.fill('[data-pdc-fu-name]', '  Promo   serum Desember ');
  await Promise.all([spv.waitForURL(/\/pdc\/follow-up/), spv.click('[data-pdc-fu-create] button[type=submit]')]);
  const camp = sql(`SELECT CONCAT(id, '|', nama, '|', filter, '|', jumlah, '|', pemilik, '|', dibuat_oleh, '|', template_id, '|', periode_dari, '|', tautan) FROM pdc_campaigns`).split('|');
  const CID = camp[0];
  ok(camp[1] === 'Promo serum Desember' && camp[2] === 'Belanja ≥ Rp100.000' && camp[3] === '3' && camp[4] === SPV && camp[5] === SPV && camp[6] === TPL
    && camp[7] === TODAY.slice(0, 8) + '01', 'Kampanye tersimpan: nama dirapikan, label filter, 3 follow up, pemilik & pembuat, template, periode');
  ok(/^pdc\/analitik\/transaksi\?periode=pilih&dari=\d{4}-\d{2}-01&sampai=\d{4}-\d{2}-\d{2}&min=100000&lihat=pelanggan$/.test(camp[8]),
    'Tautan filter asal memakai tanggal tetap: ' + camp[8]);
  ok(sql(`SELECT COUNT(*) FROM pdc_followups WHERE kampanye_id = ${CID} AND sumber = 'analitik'`) === '3', '3 follow up tertaut ke kampanye');
  ok(/Kampanye: Promo serum Desember/.test(await text(spv, 'main')), 'Kartu follow up menampilkan nama kampanye');

  // ---------------------------------------------------------------- kirim, balas, belanja → atribusi
  const fid = c => sql(`SELECT id FROM pdc_followups WHERE kampanye_id = ${CID} AND customer_id = ${c}`);
  for (const c of [CA, CB]) {
    r = await env.api(baPdc, 'pdc/follow-up/status/' + fid(c), { status: 'terkirim' });
    ok(r.ok, 'BA PDC menandai terkirim (' + c + ')');
  }
  await env.api(baPdc, 'pdc/follow-up/status/' + fid(CB), { status: 'dibalas' });
  const SO = order('NOW() + INTERVAL 1 MINUTE', CA, 175000);   // A belanja setelah pesan dikirim
  await spv.goto(B + K);
  ok(sql(`SELECT CONCAT(status, '|', salesorder_id) FROM pdc_followups WHERE id = ${fid(CA)}`) === 'membeli|' + SO,
    'Membuka tab Kampanye menjalankan atribusi: A membeli, order tertaut');
  const kpi = async k => (await text(spv, `[data-pdc-kp-kpi="${k}"]`));
  ok(/^Kampanye 1 3 follow up dibuat/.test(await kpi('kampanye')) && /^Terkirim 2 1 belum dikirim/.test(await kpi('terkirim')),
    'Ringkasan: 1 kampanye, 3 follow up, 2 terkirim, 1 belum dikirim');
  ok(/^Membeli 1 50% dari terkirim · dibalas 50%/.test(await kpi('membeli')) && /follow up biasa 0% dari 1 terkirim/.test(await kpi('membeli')),
    'Membeli 1 (50% dari terkirim), dibalas 50%; pembanding follow up biasa 0% dari 1 terkirim');
  ok(/Rp\s?175/.test(await kpi('omzet')), 'Omzet tertaut = belanja A');
  const row = `[data-pdc-kp-row="${CID}"]`;
  ok(/Promo serum Desember/.test(await text(spv, row)) && (await text(spv, row + ' [data-pdc-kp-bought]')).startsWith('1 50%'),
    'Baris kampanye: nama & membeli 1 (50%)');

  // ---------------------------------------------------------------- detail
  await Promise.all([spv.waitForNavigation(), spv.click(row + ' a')]);
  const steps = [];
  for (let i = 0; i < 4; i++) steps.push(await text(spv, `[data-pdc-kp-step="${i}"] [data-pdc-kp-step-n]`));
  ok(steps.join(',') === '3,2,1,1', 'Corong: dibuat 3 → terkirim 2 → dibalas 1 → membeli 1');
  ok(await spv.locator('[data-pdc-kp-sender]').count() === 1 && /UJI ba_pdc.*2 terkirim · 1 dibalas.*1 membeli/.test(await text(spv, '[data-pdc-kp-sender]')),
    'Per pengirim: BA PDC 2 terkirim, 1 dibalas, 1 membeli');
  ok(await spv.locator('[data-pdc-kp-person]').count() === 3, 'Daftar pelanggan: 3');
  await spv.click('[data-pdc-kp-status="membeli"]');
  await spv.waitForURL(/status=membeli/);
  ok(await spv.locator('[data-pdc-kp-person]').count() === 1 && /SO-\d+/.test(await text(spv, `[data-pdc-kp-person="${CA}"]`))
    && /175\.000/.test(await text(spv, '[data-pdc-kp-person-value]')), 'Saring Membeli: A dengan nomor order & nilai belanja');
  await Promise.all([spv.waitForNavigation(), spv.click('[data-pdc-kp-origin]')]);
  ok(/\/pdc\/analitik\/transaksi\?periode=pilih/.test(spv.url()) && /Belanja ≥ Rp100\.000/.test(await text(spv, 'main')),
    'Buka filter asal → tab Transaksi dengan periode & filter yang sama');
  await spv.goto(B + D + '/' + CID);
  ok(/\/pdc\/analitik\/laporan\/follow-up$/.test(await spv.locator('[data-back]').getAttribute('href')), 'Detail: tombol Kembali ke tab Follow up & kampanye');

  // ---------------------------------------------------------------- aksesibilitas (HP)
  const phone = await login('spv.pdc@primaderma.id', { width: 390, height: 844 });
  for (const url of [K, D + '/' + CID]) {
    await phone.goto(B + url);
    await phone.evaluate(AXE);
    const v = await phone.evaluate(async () => (await axe.run('main', { runOnly: ['wcag2a', 'wcag2aa'] })).violations.map(x => x.id));
    ok(v.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
      'axe + tanpa geser horizontal (HP) ' + url + ': ' + (v.join(', ') || '0 pelanggaran'));
  }
  ok(errors.length === 0, 'Tanpa galat JavaScript' + (errors.length ? ': ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

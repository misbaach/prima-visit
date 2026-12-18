// Follow up WhatsApp PDC bagian 2 (migrasi 076, keputusan 16 Des 2026 — docs/keputusan/2026-12-16-follow-up-otomatis-pdc.md):
// aturan "N hari setelah belanja" = grup tugas di Tugas Hari Ini (belanja terakhir N s.d. N+6 hari lalu, template aturan terpilih);
// atribusi: belanja PDC ≤ 14 hari setelah ditandai terkirim → status membeli otomatis + order tertaut; rekap 30 hari di Follow up.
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
  const text = async (p, sel) => (await p.locator(sel).first().innerText()).replace(/\s+/g, ' ').trim();
  // Lewati tanpa memuat ulang (revisi UI 17 Des 2026): baris dilepas dari tabel
  const skip = async (p, sel) => { await p.click(sel); await p.waitForSelector(sel, { state: 'detached' }); };
  const clickReload = async (p, sel) => Promise.all([p.waitForNavigation(), p.click(sel)]);
  const fu = where => sql(`SELECT id FROM pdc_followups WHERE ${where} ORDER BY id DESC LIMIT 1`);

  // ---------------------------------------------------------------- migrasi 076
  const R1 = sql("SELECT id FROM pdc_followup_rules WHERE nama = 'Tanya hasil pemakaian'");
  const TPAKAI = sql("SELECT id FROM pdc_wa_templates WHERE jenis = 'pemakaian'");
  ok(R1 !== '' && sql(`SELECT CONCAT(hari, '|', template_id, '|', aktif) FROM pdc_followup_rules WHERE id = ${R1}`) === `14|${TPAKAI}|1`,
    'Migrasi 076: aturan awal "Tanya hasil pemakaian" 14 hari → template pemakaian, aktif');
  ok(/aturan follow up/.test(sql("SELECT nama_fitur FROM permissions WHERE kode_fitur = 'pdc.settings'")), 'Migrasi 076: nama izin pdc.settings menyebut aturan');

  // ---------------------------------------------------------------- toko PDC, akun, pelanggan & order uji
  const rina = await login('rina.admin@primaderma.id');
  const KOTA = sql('SELECT id FROM cities ORDER BY id LIMIT 1');
  await env.api(rina, 'pdc/simpan_toko', { nama_toko: 'Primaderma Center', kode: 'PDC', kota_id: KOTA, retailer_id: sql('SELECT id FROM retailers ORDER BY id LIMIT 1') });
  const PDC = sql("SELECT id FROM stores WHERE unit = 'pdc'");
  for (const [u, role] of [['ba.pdc', 'ba_pdc'], ['admin.pdc', 'admin_pdc']]) {
    sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
      SELECT 'UJI ${u}', '${u}@primaderma.id', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), ${KOTA}, 1, 0, NOW() FROM users WHERE email = 'rina.admin@primaderma.id'`);
  }
  const [G, H, I, J, K, L, M] = sql('SELECT id FROM customers WHERE kode IS NOT NULL ORDER BY id LIMIT 7').split(/\s+/);
  sql(`UPDATE customers SET tanggal_lahir = NULL WHERE id IN (${[G, H, I, J, K, L, M].join()})`);
  let id = 82000;
  const order = (customer, days, item = 'SERUM UJI', total = 50000) => {
    id++;
    sql(`INSERT INTO jubelio_orders (salesorder_id, salesorder_no, nama_pembeli, customer_id, store_id, tanggal, grand_total, disinkron_pada)
      VALUES (${id}, 'SO-${id}', 'X', ${customer}, ${PDC}, '${env.today(-days)} 10:00:00', ${total}, NOW())`);
    sql(`INSERT INTO jubelio_order_items (salesorder_id, kode_barang, nama_barang, qty, harga, jumlah) VALUES (${id}, 'K-${id}', '${item}', 1, ${total}, ${total})`);
    return id;
  };
  // G 15 hari & J 16 hari (masuk aturan 14: hari 14–20) · H 10 hari (belum) · I 21 hari (lewat) · K 31 hari (untuk aturan 30 baru)
  order(G, 40, 'TONER UJI'); order(G, 15, 'SUNSCREEN UJI'); order(J, 16); order(H, 10); order(I, 21); order(K, 31); order(L, 45); order(M, 50);

  // ---------------------------------------------------------------- Tugas Hari Ini: grup aturan
  const ba = await login('ba.pdc@primaderma.id');
  await ba.goto(B + '/pdc/tugas');
  const ids = g => ba.$$eval(`[data-task="${g}"]`, ls => ls.map(l => l.dataset.taskCustomer));
  const RG = 'aturan_' + R1;
  ok((await ids(RG)).sort().join() === [G, J].sort().join(), 'Aturan 14 hari: G (15 hari) & J (16 hari); H (10) dan I (21) tidak');
  ok(/Tanya hasil pemakaian/.test(await text(ba, `[data-task-section="${RG}"] h2`)) && /14–20 hari lalu/.test(await text(ba, `[data-task-section="${RG}"]`)),
    'Judul grup = nama aturan, keterangan "Belanja terakhir 14–20 hari lalu"');
  const order_ = await ba.$$eval('[data-task-section]', ss => ss.map(s => s.dataset.taskSection));
  ok(order_.indexOf(RG) >= 0 && (order_.indexOf('perhatian') === -1 || order_.indexOf(RG) < order_.indexOf('perhatian')), 'Urutan grup: aturan sebelum Perlu perhatian — ' + order_.join(' > '));

  await ba.click(`[data-task="${RG}"][data-task-customer="${G}"] [data-fu-open]`);
  await ba.waitForSelector('#followup-modal:not(.hidden)');
  const hidden = await ba.$eval('[data-fu-form]', f => [f.sumber.value, f.aturan_id.value, f.kunci.value].join('|'));
  ok(hidden === `aturan|${R1}|${env.today(-15)}` && await ba.inputValue('[data-fu-template]') === TPAKAI
    && /hasil pemakaian SUNSCREEN UJI/.test(await ba.inputValue('[data-fu-pesan]')),
    'Modal: sumber aturan + id + kunci tanggal belanja, template aturan terpilih, {produk} = barang terakhir — ' + hidden);
  await clickReload(ba, '[data-fu-form] button[type=submit]');
  const fG = fu(`customer_id = ${G}`);
  ok(sql(`SELECT CONCAT(sumber, '|', aturan_id, '|', kunci, '|', template_id) FROM pdc_followups WHERE id = ${fG}`) === `aturan|${R1}|${env.today(-15)}|${TPAKAI}`,
    'Follow up tersimpan dengan sumber aturan, aturan_id, kunci & template');
  ok(!(await ids(RG)).includes(G), 'G hilang dari grup aturan setelah dibuatkan follow up');

  await skip(ba, `[data-task="${RG}"][data-task-customer="${J}"] [data-task-skip]`);
  ok(!(await ids(RG)).includes(J) && sql(`SELECT COUNT(*) FROM pdc_task_skips WHERE customer_id = ${J} AND jenis = 'aturan' AND aturan_id = ${R1} AND kunci = '${env.today(-16)}'`) === '1',
    'Lewati J: tercatat per aturan & tanggal belanja terakhir');
  let r = await env.api(ba, 'pdc/follow-up/simpan', { customer_id: H, sumber: 'aturan', aturan_id: 99999, kunci: env.today(-10), template_id: '',
    produk: '', tanggal_rencana: env.today(), pesan: 'Halo' });
  ok(!r.ok && r.errors && r.errors.aturan_id, 'Simpan follow up dengan aturan yang tidak ada ditolak');
  r = await env.api(ba, 'pdc/template/aturan', { nama: 'x', hari: 3, template_id: TPAKAI, aktif: 1 });
  ok(!r.ok && sql("SELECT COUNT(*) FROM pdc_followup_rules WHERE nama = 'x'") === '0', 'BA PDC tidak bisa menyimpan aturan');

  // ---------------------------------------------------------------- Admin PDC: kelola aturan
  const apdc = await login('admin.pdc@primaderma.id');
  await apdc.goto(B + '/pdc/template');
  ok(await apdc.locator('[data-rule]').count() === 1 && /14 hari setelah belanja · Tanya hasil pemakaian/.test(await text(apdc, `[data-rule="${R1}"]`)),
    'Halaman Template WA: daftar aturan (14 hari · template)');
  await apdc.click('[data-rule-add]');
  await apdc.fill('[data-rule-form] [name="nama"]', 'Ingatkan stok');
  await apdc.fill('[data-rule-form] [name="hari"]', '0');
  await apdc.selectOption('[data-rule-form] [name="template_id"]', { label: 'Kangen belanja' });
  ok(await apdc.$eval('[data-rule-form] [name="hari"]', el => el.validity.rangeUnderflow), 'Hari 0 ditahan browser (min 1)');
  r = await env.api(apdc, 'pdc/template/aturan', { nama: 'Ingatkan stok', hari: 0, template_id: TPAKAI, aktif: 1 });
  ok(!r.ok && r.errors && r.errors.hari && sql("SELECT COUNT(*) FROM pdc_followup_rules WHERE nama = 'Ingatkan stok'") === '0', 'Hari 0 ditolak server');
  await apdc.fill('[data-rule-form] [name="hari"]', '30');
  await clickReload(apdc, '[data-rule-form] button[type=submit]');
  const R2 = sql("SELECT id FROM pdc_followup_rules WHERE nama = 'Ingatkan stok'");
  const TKANGEN = sql("SELECT id FROM pdc_wa_templates WHERE nama = 'Kangen belanja'");
  ok(R2 !== '' && sql(`SELECT CONCAT(hari, '|', template_id, '|', aktif) FROM pdc_followup_rules WHERE id = ${R2}`) === `30|${TKANGEN}|1`, 'Tambah aturan 30 hari → Kangen belanja');
  await ba.goto(B + '/pdc/tugas');
  ok((await ids('aturan_' + R2)).join() === K, 'Aturan baru langsung jadi grup tugas: K (31 hari)');
  await ba.click(`[data-task-customer="${K}"] [data-fu-open]`);
  await ba.waitForSelector('#followup-modal:not(.hidden)');
  ok(await ba.inputValue('[data-fu-template]') === TKANGEN, 'Template aturan 30 hari terpilih otomatis');
  await ba.click('#followup-modal [data-modal-close]');
  r = await env.api(apdc, 'pdc/template/aturan', { nama: 'y', hari: 5, template_id: sql("SELECT id FROM pdc_wa_templates WHERE aktif = 0 LIMIT 1") || 99999, aktif: 1 });
  ok(!r.ok && r.errors && r.errors.template_id, 'Template nonaktif / tidak ada ditolak');
  await apdc.goto(B + '/pdc/template');
  await apdc.click(`[data-rule="${R2}"] [data-rule-edit]`);
  await apdc.uncheck('[data-rule-form] [name="aktif"]');
  await clickReload(apdc, '[data-rule-form] button[type=submit]');
  ok(/Nonaktif/.test(await text(apdc, `[data-rule="${R2}"]`)), 'Nonaktifkan aturan');
  await ba.goto(B + '/pdc/tugas');
  ok(await ba.locator(`[data-task-section="aturan_${R2}"]`).count() === 0, 'Aturan nonaktif tidak tampil di Tugas Hari Ini');
  r = await env.api(ba, 'pdc/tugas/lewati', { customer_id: K, jenis: 'aturan_' + R2, kunci: env.today(-31) });
  ok(!r.ok, 'Lewati tugas aturan nonaktif ditolak');

  // ---------------------------------------------------------------- atribusi pembelian ≤ 14 hari setelah terkirim
  await ba.goto(B + '/pdc/follow-up');
  await clickReload(ba, `[data-fu-item="${fG}"] [data-fu-status="terkirim"]`);
  const baId = sql("SELECT id FROM users WHERE email = 'ba.pdc@primaderma.id'");
  ok(sql(`SELECT CONCAT(terkirim_oleh, '|', terkirim_pada IS NOT NULL) FROM pdc_followups WHERE id = ${fG}`) === `${baId}|1`, 'Tandai terkirim mencatat pengirim & waktunya');
  const sentAt = sql(`SELECT terkirim_pada FROM pdc_followups WHERE id = ${fG}`);
  const orderAt = (oid, expr) => sql(`UPDATE jubelio_orders SET tanggal = ${expr} WHERE salesorder_id = ${oid}`);
  const early = order(G, 0, 'SERUM UJI', 12000); orderAt(early, `'${sentAt}' - INTERVAL 1 HOUR`);
  await ba.goto(B + '/pdc/follow-up?tab=menunggu');
  ok(sql(`SELECT CONCAT(status, '|', IFNULL(salesorder_id, '-')) FROM pdc_followups WHERE id = ${fG}`) === 'terkirim|-', 'Belanja SEBELUM pesan terkirim tidak dihitung');
  const late = order(G, 0, 'SERUM UJI', 75000); orderAt(late, `'${sentAt}' + INTERVAL 2 DAY`);
  await ba.goto(B + '/pdc/follow-up?tab=selesai');
  ok(sql(`SELECT CONCAT(status, '|', salesorder_id) FROM pdc_followups WHERE id = ${fG}`) === `membeli|${late}`
    && sql(`SELECT COUNT(*) FROM pdc_followup_log WHERE followup_id = ${fG} AND status = 'membeli' AND oleh IS NULL`) === '1',
    'Belanja 2 hari setelah terkirim → membeli otomatis, order tertaut, jejak tanpa akun');
  ok(/Belanja Rp\s?75\.000/.test(await text(ba, `[data-fu-item="${fG}"] [data-fu-order]`)) && /SO-/.test(await text(ba, `[data-fu-item="${fG}"] [data-fu-order]`))
    && /Membeli otomatis/.test(await text(ba, `[data-fu-item="${fG}"]`)), 'Follow up menampilkan belanja tertaut & "Membeli otomatis"');
  await ba.goto(B + '/pdc/follow-up?tab=selesai');
  ok(sql(`SELECT COUNT(*) FROM pdc_followup_log WHERE followup_id = ${fG} AND status = 'membeli'`) === '1', 'Buka halaman lagi: tidak tercatat ganda');

  // L: terkirim 20 hari lalu, belanja 5 hari lalu (= 15 hari setelah terkirim) → di luar jendela
  const mk = (cid, status, sentDaysAgo) => {
    sql(`INSERT INTO pdc_followups (customer_id, sumber, kunci, pesan, tanggal_rencana, status, terkirim_oleh, terkirim_pada, dibuat_oleh, dibuat_pada, diubah_pada)
      VALUES (${cid}, 'manual', '', 'Halo', '${env.today(-sentDaysAgo)}', '${status}', ${baId}, '${env.today(-sentDaysAgo)} 09:00:00', ${baId}, NOW(), NOW())`);
    return fu(`customer_id = ${cid}`);
  };
  const fL = mk(L, 'terkirim', 20); order(L, 5);
  const fM = mk(M, 'membeli', 6); const mOrder = order(M, 3, 'SERUM UJI', 30000);
  await ba.goto(B + '/pdc/follow-up?tab=menunggu');
  ok(sql(`SELECT CONCAT(status, '|', IFNULL(salesorder_id, '-')) FROM pdc_followups WHERE id = ${fL}`) === 'terkirim|-', 'Belanja 15 hari setelah terkirim tidak dihitung (batas 14 hari)');
  ok(sql(`SELECT CONCAT(status, '|', salesorder_id) FROM pdc_followups WHERE id = ${fM}`) === `membeli|${mOrder}`
    && sql(`SELECT COUNT(*) FROM pdc_followup_log WHERE followup_id = ${fM}`) === '0', 'Sudah ditandai membeli manual: order ditautkan tanpa jejak baru');

  // ---------------------------------------------------------------- rekap 30 hari
  const recap = async sel => (await text(ba, `[data-fu-recap] ${sel}`));
  ok(await recap('[data-recap-sent]') === '3' && await recap('[data-recap-bought]') === '2' && /66,7%/.test(await recap('[data-recap-rate]'))
    && /105/.test(await recap('[data-recap-value]')), 'Rekap 30 hari: 3 terkirim, 2 membeli, konversi 66,7%, nilai Rp105rb');
  await ba.click('[data-recap-detail] summary');
  ok(/Tanya hasil pemakaian 1 1/.test(await text(ba, '[data-recap-table="template"]')) && /Tanpa template 2 1/.test(await text(ba, '[data-recap-table="template"]'))
    && /UJI ba\.pdc 3 2/.test(await text(ba, '[data-recap-table="ba"]')), 'Rincian per template & per pengirim');

  // ---------------------------------------------------------------- HP: aksesibilitas & tanpa geser horizontal
  const phone = await login('admin.pdc@primaderma.id', { width: 390, height: 844 });
  for (const url of ['/pdc/template', '/pdc/follow-up?tab=selesai', '/pdc/tugas']) {
    await phone.goto(B + url);
    await phone.evaluate(AXE);
    const v = await phone.evaluate(async () => (await axe.run('main', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
    ok(v.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `axe + tanpa geser horizontal (HP) ${url}: ` + (v.join(', ') || '0 pelanggaran'));
  }

  ok(errors.length === 0, 'Tanpa error JavaScript' + (errors.length ? ' — ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

// Follow up WhatsApp & Tugas Hari Ini Primaderma Center (migrasi 075, keputusan 15 Des 2026 — docs/keputusan/2026-12-15-follow-up-wa-pdc.md):
// tugas otomatis (ulang tahun, pelanggan baru, perlu perhatian) → modal follow up dengan template terisi → Buka WhatsApp (api.whatsapp.com) →
// status direncanakan → terkirim → dibalas → membeli | batal; satu daftar bersama tim; template dikelola Admin & Admin PDC (pdc.settings).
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
  const raw = async (p, sel) => (await p.locator(sel).first().textContent()).replace(/\s+/g, ' ').trim();   // juga isi yang tersembunyi
  const confirm = async (p, sel) => { await p.click(sel); await Promise.all([p.waitForNavigation(), p.click('[data-confirm-accept]')]); };
  // Lewati tanpa memuat ulang (revisi UI 17 Des 2026): baris dilepas dari tabel
  const skip = async (p, sel) => { await p.click(sel); await p.waitForSelector(sel, { state: 'detached' }); };
  const clickReload = async (p, sel) => Promise.all([p.waitForNavigation(), p.click(sel)]);
  const fu = where => sql(`SELECT id FROM pdc_followups WHERE ${where} ORDER BY id DESC LIMIT 1`);

  // ---------------------------------------------------------------- migrasi 075
  const holders = sql(`SELECT GROUP_CONCAT(r.kode ORDER BY r.kode) FROM role_permissions rp JOIN roles r ON r.id = rp.role_id
    JOIN permissions p ON p.id = rp.permission_id WHERE p.kode_fitur = 'pdc.settings'`);
  ok(holders === 'admin,admin_pdc', 'Migrasi 075: pdc.settings = Admin & Admin PDC — ' + holders);
  ok(sql("SELECT GROUP_CONCAT(jenis ORDER BY urutan) FROM pdc_wa_templates WHERE aktif = 1") === 'pemakaian,ulang_tahun,baru,perhatian,habis,cek_kulit,umum,siklus',
    'Migrasi 075 + 080 + 091 + 092 + 101: 8 template awal (080 pengingat hampir habis, 091 ajakan cek kulit ulang, 092 saran produk dari hasil cek kulit, 101 siklus belanja)');

  // ---------------------------------------------------------------- toko PDC, akun, pelanggan & order uji
  const rina = await login('rina.admin@primaderma.id');
  const KOTA = sql('SELECT id FROM cities ORDER BY id LIMIT 1');
  await env.api(rina, 'pdc/simpan_toko', { nama_toko: 'Primaderma Center', kode: 'PDC', kota_id: KOTA, retailer_id: sql('SELECT id FROM retailers ORDER BY id LIMIT 1') });
  const PDC = sql("SELECT id FROM stores WHERE unit = 'pdc'");
  for (const [u, role] of [['ba.pdc', 'ba_pdc'], ['ba2.pdc', 'ba_pdc'], ['admin.pdc', 'admin_pdc']]) {
    sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
      SELECT 'UJI ${u}', '${u}@primaderma.id', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), ${KOTA}, 1, 0, NOW() FROM users WHERE email = 'rina.admin@primaderma.id'`);
  }
  const [A, Bc, C, D, E, F] = sql('SELECT id FROM customers WHERE kode IS NOT NULL ORDER BY id LIMIT 6').split(/\s+/);
  let id = 81000;
  const order = (customer, days, item = 'SERUM UJI') => {
    id++;
    sql(`INSERT INTO jubelio_orders (salesorder_id, salesorder_no, nama_pembeli, customer_id, store_id, tanggal, grand_total, disinkron_pada)
      VALUES (${id}, 'SO-${id}', 'X', ${customer}, ${PDC}, '${env.today(-days)} 10:00:00', 50000, NOW())`);
    sql(`INSERT INTO jubelio_order_items (salesorder_id, kode_barang, nama_barang, qty, harga, jumlah) VALUES (${id}, 'K-${id}', '${item}', 1, 50000, 50000)`);
  };
  // A & E perlu perhatian (70 / 90 hari) · B belanja 9 hari lalu · C ulang tahun 3 hari lagi (belanja 200 hari lalu) · D perhatian tapi
  // jangan dihubungi. Aturan "N hari setelah belanja" dimatikan: suite ini menguji follow up manual (otomatis: pdc-follow-up-otomatis)
  sql('UPDATE pdc_followup_rules SET aktif = 0');
  order(A, 100, 'TONER UJI'); order(A, 70, 'SERUM UJI'); order(E, 90); order(Bc, 9); order(C, 200); order(D, 75);
  const bday = env.today(3), F_bday = env.today(1);
  sql(`UPDATE customers SET tanggal_lahir = '${+bday.slice(0, 4) - 30}${bday.slice(4)}' WHERE id = ${C}`);
  sql(`UPDATE customers SET tanggal_lahir = '${+F_bday.slice(0, 4) - 25}${F_bday.slice(4)}' WHERE id = ${F}`);   // F: bukan pembeli PDC
  sql(`UPDATE customers SET no_hp = '0812345${String(A).padStart(5, '0')}' WHERE id = ${A}`);   // nomor pasti valid untuk tautan WhatsApp
  sql(`UPDATE customers SET tanggal_lahir = NULL WHERE id IN (${A}, ${Bc}, ${D}, ${E})`);
  const baId = sql("SELECT id FROM users WHERE email = 'ba.pdc@primaderma.id'");
  sql(`INSERT INTO pdc_customer_contact (customer_id, jangan_hubungi_pada, jangan_hubungi_oleh) VALUES (${D}, NOW(), ${baId})`);
  const first = cid => sql(`SELECT SUBSTRING_INDEX(TRIM(nama_customer), ' ', 1) FROM customers WHERE id = ${cid}`);

  // ---------------------------------------------------------------- hak akses
  const tl = await login('bayu.tl@primaderma.id');
  ok(await status(tl, '/pdc/tugas') === 403 && await status(tl, '/pdc/follow-up') === 403 && await status(tl, '/pdc/pengaturan') === 403,
    'TL lapangan: Tugas, Follow up & Pengaturan PDC ditolak (403)');
  const ba = await login('ba.pdc@primaderma.id');
  ok(await ba.locator('nav a[href$="/pdc/tugas"]').count() > 0 && await ba.locator('nav a[href$="/pdc/follow-up"]').count() > 0
    && await ba.locator('nav a[href$="/pdc/pengaturan"]').count() === 0 && await status(ba, '/pdc/pengaturan') === 403
    && await status(ba, '/pdc/template') === 403,
    'BA PDC: menu Tugas Hari Ini & Follow up; Pengaturan (juga URL lama Template WA) ditolak (403)');

  // ---------------------------------------------------------------- Tugas Hari Ini
  await ba.goto(B + '/pdc/tugas')
  const ids = type => ba.$$eval(`[data-task="${type}"]`, ls => ls.map(l => l.dataset.taskCustomer));
  ok((await ids('ulang_tahun')).join() === C, 'Ulang tahun 7 hari: hanya C (F bukan pembeli PDC)');
  ok(/3 hari lagi · 30 tahun/.test(await text(ba, `[data-task="ulang_tahun"][data-task-customer="${C}"]`)), 'Ulang tahun: "3 hari lagi · 30 tahun"');
  ok(await ba.locator('[data-task-section="baru"]').count() === 0, 'Sapa pelanggan baru bukan tugas lagi (otomatis jadi follow up, migrasi 088)');
  ok((await ids('perhatian')).join() === [A, E].join(), 'Perlu perhatian: A (70 hari) lalu E (90 hari); D jangan dihubungi tidak muncul');
  ok(await ba.locator('[data-task-section="follow_up"]').count() === 0, 'Belum ada follow up jatuh tempo');

  // buat follow up dari tugas A: template "Kangen belanja" otomatis, variabel terisi
  await ba.click(`[data-task-customer="${A}"] [data-fu-open]`);
  await ba.waitForSelector('#followup-modal:not(.hidden)');
  const msg = await ba.inputValue('[data-fu-pesan]');
  ok(await ba.$eval('[data-fu-template]', s => s.options[s.selectedIndex].text) === 'Kangen belanja'
    && new RegExp(`^Halo Kak ${first(A)}, `, 'i').test(msg) && /Kalau SERUM UJI sudah hampir habis/.test(msg) && /Salam, \{nama_ba\}\.$/.test(msg),
    'Modal: template sesuai tugas, {nama} / {produk} (barang terakhir) terisi; {nama_ba} dibiarkan (diisi saat dikirim) — ' + msg);
  ok(await ba.isVisible('[data-fu-consent-warning]'), 'Modal: peringatan belum setuju WhatsApp');
  await ba.fill('[data-fu-produk]', '');
  ok(/Kalau \{produk\} sudah/.test(await ba.inputValue('[data-fu-pesan]')), 'Produk dikosongkan → {produk} tetap terlihat di pesan');
  await ba.click('[data-fu-form] button[type=submit]');
  await ba.waitForSelector('[data-fu-form] [data-field-error]');
  ok(/\{produk\}/.test(await text(ba, '[data-fu-form] [data-field-error]')), 'Simpan dengan {produk} tersisa ditolak di kolom pesan');
  await ba.fill('[data-fu-produk]', 'Serum Jerawat');
  await ba.selectOption('[data-fu-template]', { label: 'Tanpa template' });
  await ba.selectOption('[data-fu-template]', { label: 'Kangen belanja' });
  ok(/Kalau Serum Jerawat sudah/.test(await ba.inputValue('[data-fu-pesan]')), 'Ganti template / produk → pesan diisi ulang');
  await clickReload(ba, '[data-fu-form] button[type=submit]');
  const fA = fu(`customer_id = ${A}`);
  ok(fA !== '' && sql(`SELECT CONCAT(sumber, '|', kunci, '|', status, '|', tanggal_rencana) FROM pdc_followups WHERE id = ${fA}`) === `perhatian|${env.today(-70)}|direncanakan|${env.today()}`
    && sql(`SELECT COUNT(*) FROM pdc_followup_log WHERE followup_id = ${fA}`) === '1', 'Follow up tersimpan: sumber & kunci tugas, direncanakan hari ini, jejak 1');
  ok(!(await ids('perhatian')).includes(A) && await ba.locator('[data-task-section="follow_up"] [data-fu-item]').count() === 1,
    'A pindah dari Perlu perhatian ke Follow up jatuh tempo');
  ok(/1/.test(await text(ba, 'nav a[href$="/pdc/tugas"]')), 'Badge menu Tugas Hari Ini = 1');

  // lewati E
  const skipsE = () => sql(`SELECT COUNT(*) FROM pdc_task_skips WHERE customer_id = ${E} AND jenis = 'perhatian' AND kunci = '${env.today(-90)}'`);
  await skip(ba, `[data-task-customer="${E}"] [data-task-skip]`);
  ok(!(await ids('perhatian')).includes(E) && skipsE() === '1' && /^Tugas dilewati\.\s*Urungkan$/.test(await text(ba, '[data-toast-body]')),
    'Lewati: E hilang dari Perlu diajak kembali tanpa memuat ulang (dicatat per tanggal belanja terakhir), toast "Urungkan"');
  await ba.click('[data-toast-body] button');
  await ba.waitForSelector(`[data-task-customer="${E}"]`);
  ok((await ids('perhatian')).includes(E) && skipsE() === '0', 'Urungkan: E kembali ke daftar, catatan lewati dihapus');
  ok(!(await env.api(ba, 'pdc/tugas/urungkan', { customer_id: E, jenis: 'perhatian', kunci: env.today(-90) })).ok, 'Urungkan tanpa lewati ditolak');
  await skip(ba, `[data-task-customer="${E}"] [data-task-skip]`);
  ok(skipsE() === '1', 'Lewati lagi: tercatat');
  let r = await env.api(ba, 'pdc/tugas/lewati', { customer_id: E, jenis: 'perhatian', kunci: env.today(-90) });
  ok(!r.ok, 'Lewati tugas yang sudah tidak tampil ditolak');

  // validasi server
  const base = { sumber: 'manual', kunci: '', template_id: '', produk: '', tanggal_rencana: env.today(), pesan: 'Halo' };
  r = await env.api(ba, 'pdc/follow-up/simpan', { ...base, customer_id: D });
  ok(!r.ok && /tidak dihubungi/.test(r.message) && sql(`SELECT COUNT(*) FROM pdc_followups WHERE customer_id = ${D}`) === '0', 'Pelanggan jangan dihubungi: follow up ditolak');
  r = await env.api(ba, 'pdc/follow-up/simpan', { ...base, customer_id: Bc, tanggal_rencana: env.today(-1) });
  ok(!r.ok && r.errors && r.errors.tanggal_rencana, 'Tanggal kemarin ditolak');
  r = await env.api(ba, 'pdc/follow-up/simpan', { ...base, customer_id: Bc, pesan: 'Halo {nama}' });
  ok(!r.ok && r.errors && /\{nama\}/.test(r.errors.pesan), 'Pesan dengan {nama} tersisa ditolak');

  // ---------------------------------------------------------------- halaman Follow up: WhatsApp & status
  await ba.goto(B + '/pdc/follow-up');
  const wa = await ba.getAttribute(`[data-fu-item="${fA}"] [data-fu-wa]`, 'href');
  const hp = '62' + sql(`SELECT no_hp FROM customers WHERE id = ${A}`).slice(1);
  const stored = sql(`SELECT pesan FROM pdc_followups WHERE id = ${fA}`);
  ok(wa.startsWith(`https://api.whatsapp.com/send?phone=${hp}&text=`) && /Salam, \{nama_ba\}\.$/.test(stored)
    && decodeURIComponent(wa.split('text=')[1]) === stored.replace('{nama_ba}', 'Uji')
    && /Salam, Uji\.$/.test(await raw(ba, `[data-fu-item="${fA}"] [data-fu-message]`))
    && await ba.getAttribute(`[data-fu-item="${fA}"] [data-fu-wa]`, 'target') === '_blank',
    'Buka WhatsApp: api.whatsapp.com/send dengan nomor 62…, pesan tersimpan dengan {nama_ba} = nama BA yang login (Uji), tab baru');
  const item = `[data-fu-item="${fA}"]`;
  ok(!(await ba.isVisible(`${item} [data-fu-message]`)) && !/Direncanakan/.test(await ba.locator(item).innerText())
    && /Lihat pesan/.test(await text(ba, `${item} summary`)), 'Kartu follow up: tanpa label Direncanakan, pesan tersembunyi (Lihat pesan)');
  await ba.click(`${item} summary`);
  ok(await ba.isVisible(`${item} [data-fu-message]`) && /Sembunyikan pesan/.test(await text(ba, `${item} summary`)),
    'Lihat pesan → pesan tampil, tombol menjadi Sembunyikan pesan');
  await ba.click(`${item} summary`);
  ok(!(await ba.isVisible(`${item} [data-fu-message]`)), 'Sembunyikan pesan → tersembunyi lagi');
  await rina.goto(B + '/pdc/follow-up');
  ok(/Salam, Rina\.$/.test(await raw(rina, `[data-fu-item="${fA}"] [data-fu-message]`))
    && decodeURIComponent((await rina.getAttribute(`[data-fu-item="${fA}"] [data-fu-wa]`, 'href')).split('text=')[1]).endsWith('Salam, Rina.'),
    'Akun lain (Rina) membuka follow up yang sama → {nama_ba} berisi namanya sendiri, bukan nama pembuat');
  ok(await ba.locator(`[data-fu-item="${fA}"] [data-fu-no-consent]`).count() === 1, 'Follow up: tanda belum setuju WhatsApp');
  await clickReload(ba, `[data-fu-item="${fA}"] [data-fu-status="terkirim"]`);
  ok(sql(`SELECT status FROM pdc_followups WHERE id = ${fA}`) === 'terkirim' && await ba.locator(`[data-fu-item="${fA}"]`).count() === 0, 'Tandai terkirim → pindah dari Jatuh tempo');
  ok(/Salam, Uji\.$/.test(sql(`SELECT pesan FROM pdc_followups WHERE id = ${fA}`)), 'Tandai terkirim → {nama_ba} dikunci menjadi nama pengirim (Uji)');
  await ba.goto(B + '/pdc/follow-up?tab=menunggu');
  ok(await ba.locator(`[data-fu-item="${fA}"] [data-fu-status]`).evaluateAll(bs => bs.map(b => b.dataset.fuStatus).join()) === 'dibalas,membeli',
    'Menunggu hasil: tombol Dibalas & Membeli');
  await clickReload(ba, `[data-fu-item="${fA}"] [data-fu-status="membeli"]`);
  await ba.goto(B + '/pdc/follow-up?tab=selesai');
  ok(await ba.locator(`[data-fu-item="${fA}"]`).count() === 1 && /Membeli oleh UJI ba\.pdc/.test(await text(ba, `[data-fu-item="${fA}"]`))
    && sql(`SELECT GROUP_CONCAT(status ORDER BY id) FROM pdc_followup_log WHERE followup_id = ${fA}`) === 'direncanakan,terkirim,membeli',
    'Selesai: Membeli, jejak status lengkap (siapa & kapan)');
  r = await env.api(ba, `pdc/follow-up/status/${fA}`, { status: 'batal' });
  ok(!r.ok && sql(`SELECT status FROM pdc_followups WHERE id = ${fA}`) === 'membeli', 'Status yang sudah selesai tidak bisa diubah lagi');
  await ba.goto(B + '/pdc/tugas')
  ok(!(await ids('perhatian')).includes(A), 'A tidak muncul lagi di Perlu perhatian untuk belanja yang sama');

  // ---------------------------------------------------------------- profil, "Milik saya", jangan dihubungi & batal
  await ba.goto(B + '/customer/lihat/' + Bc);
  await ba.click('[data-pdc-profile-head] [data-fu-open]');
  await ba.waitForSelector('#followup-modal:not(.hidden)');
  ok(await ba.$eval('[data-fu-template]', s => s.options[s.selectedIndex].text) === 'Tanya hasil pemakaian', 'Profil: tombol Follow up memakai template Tanya hasil pemakaian');
  await clickReload(ba, '[data-fu-form] button[type=submit]');
  const fB = fu(`customer_id = ${Bc}`);
  ok(sql(`SELECT CONCAT(sumber, '|', kunci) FROM pdc_followups WHERE id = ${fB}`) === 'manual|', 'Follow up manual dari profil');
  const ba2 = await login('ba2.pdc@primaderma.id');
  r = await env.api(ba2, 'pdc/follow-up/simpan', { ...base, customer_id: C, sumber: 'ulang_tahun', kunci: bday.slice(0, 4), pesan: 'Selamat ulang tahun!' });
  ok(r.ok, 'BA PDC lain membuat follow up ulang tahun C');
  await ba.goto(B + '/pdc/follow-up');
  const all = await ba.locator('[data-fu-item]').count();
  await ba.goto(B + '/pdc/follow-up?saya=1');
  ok(all === 2 && await ba.locator('[data-fu-item]').count() === 1 && await ba.locator(`[data-fu-item="${fB}"]`).count() === 1, 'Satu daftar bersama (2); "Milik saya" hanya buatan sendiri (1)');
  await ba.goto(B + '/customer/lihat/' + Bc + '?tab=followup');
  ok(await ba.locator(`[data-pdc-profile-followups] [data-fu-item="${fB}"]`).count() === 1, 'Tab Follow up di profil');
  sql(`INSERT INTO pdc_customer_contact (customer_id, jangan_hubungi_pada, jangan_hubungi_oleh) VALUES (${Bc}, NOW(), ${baId})`);
  await ba.reload();
  ok(await ba.locator(`[data-fu-item="${fB}"] [data-fu-wa]`).count() === 0 && await ba.locator(`[data-fu-item="${fB}"] [data-fu-blocked]`).count() === 1
    && await ba.locator('[data-pdc-profile-head] [data-fu-open]').count() === 0 && await ba.locator('[data-pdc-profile-dnc]').count() === 1,
    'Jangan dihubungi: tanpa tombol WhatsApp & Follow up, ada peringatan');
  r = await env.api(ba, `pdc/follow-up/status/${fB}`, { status: 'terkirim' });
  ok(!r.ok && sql(`SELECT status FROM pdc_followups WHERE id = ${fB}`) === 'direncanakan', 'Jangan dihubungi: tidak bisa ditandai terkirim');
  await confirm(ba, `[data-fu-item="${fB}"] [data-fu-cancel]`);
  ok(sql(`SELECT status FROM pdc_followups WHERE id = ${fB}`) === 'batal', 'Batal lewat dialog konfirmasi');

  // ---------------------------------------------------------------- template (Admin PDC)
  const apdc = await login('admin.pdc@primaderma.id');
  await apdc.goto(B + '/pdc/follow-up');
  await Promise.all([apdc.waitForURL(/\/pdc\/follow-up\/template$/), apdc.click('[data-fu-templates]')]);
  ok(await apdc.locator('[data-template]').count() === 8, 'Admin PDC: Follow up → Template WA, 8 template');
  await apdc.click('[data-template-add]');
  await apdc.fill('[data-template-form] [name="nama"]', 'Promo akhir tahun');
  await apdc.fill('[data-template-form] [name="isi"]', 'Halo Kak {nama}, ada promo akhir tahun di Primaderma Center.');
  await clickReload(apdc, '[data-template-form] button[type=submit]');
  const T = sql("SELECT id FROM pdc_wa_templates WHERE nama = 'Promo akhir tahun'");
  ok(T !== '' && sql(`SELECT CONCAT(jenis, aktif, urutan) FROM pdc_wa_templates WHERE id = ${T}`) === 'umum19', 'Tambah template (umum, aktif, urutan terakhir)');
  await apdc.click(`[data-template="${T}"] [data-template-edit]`);
  await apdc.uncheck('[data-template-form] [name="aktif"]');
  await clickReload(apdc, '[data-template-form] button[type=submit]');
  ok(sql(`SELECT aktif FROM pdc_wa_templates WHERE id = ${T}`) === '0' && /Nonaktif/.test(await text(apdc, `[data-template="${T}"]`)), 'Nonaktifkan template');
  await ba.goto(B + '/customer/lihat/' + C);
  ok(await ba.locator('[data-fu-template] option', { hasText: 'Promo akhir tahun' }).count() === 0, 'Template nonaktif tidak bisa dipilih BA');
  r = await env.api(ba, 'pdc/template/simpan', { nama: 'x', jenis: 'umum', isi: 'x', aktif: 1 });
  ok(!r.ok && sql("SELECT COUNT(*) FROM pdc_wa_templates WHERE nama = 'x'") === '0', 'BA PDC tidak bisa menyimpan template');

  // ---------------------------------------------------------------- HP: aksesibilitas & tanpa geser horizontal
  const phone = await login('ba.pdc@primaderma.id', { width: 390, height: 844 });
  for (const url of ['/pdc/tugas', '/pdc/follow-up?tab=selesai', '/customer/lihat/' + C + '?tab=followup']) {
    await phone.goto(B + url);
    await phone.evaluate(AXE);
    const v = await phone.evaluate(async () => (await axe.run('main', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
    ok(v.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `axe + tanpa geser horizontal (HP) ${url}: ` + (v.join(', ') || '0 pelanggaran'));
  }

  ok(errors.length === 0, 'Tanpa error JavaScript' + (errors.length ? ' — ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

// Follow up WhatsApp Retail tahap 1 (migrasi 094, keputusan 23 Des 2026 — docs/keputusan/2026-12-23-follow-up-retail.md):
// tanggal follow-up LogBook → follow up milik BA yang melayani (template sesuai isi LogBook) · follow up manual dari profil customer ·
// direncanakan → terkirim (pesan dikunci + nama BA) → dibalas → membeli | batal · "jangan dihubungi" bersama PDC · template pribadi
// BA & template bersama Admin · Admin melihat semua (tanpa aksi, tanda "BA nonaktif") · peringatan sudah disapa BA lain.
const { execFileSync } = require('child_process');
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
  const raw = async (p, sel) => ((await p.locator(sel).first().textContent()) || '').replace(/\s+/g, ' ').trim();
  const clickReload = async (p, sel) => Promise.all([p.waitForNavigation(), p.click(sel)]);
  const confirm = async (p, sel) => { await p.click(sel); await Promise.all([p.waitForNavigation(), p.click('[data-confirm-accept]')]); };
  const submitModal = async p => Promise.all([p.waitForNavigation(), p.click('#followup-modal button[type=submit]')]);
  // Panel follow up BA (revisi UI 25 Des 2026): pilih baris → bagian [data-fu-item] tampil; menu ⋯ memuat Ubah rencana / dnc / batal
  const pick = async (p, id) => { await p.click(`[data-fu-open-row][data-fu-open="${id}"]`); await p.waitForSelector(`[data-fu-item="${id}"]:not([hidden])`); };
  const menu = async (p, id) => { await pick(p, id); await p.click(`[data-fu-item="${id}"] [data-fu-more]`); };
  const user = email => sql(`SELECT id FROM users WHERE email = '${email}'`);
  const fu = (where, col = 'id') => sql(`SELECT ${col} FROM retail_followups WHERE ${where} ORDER BY id DESC LIMIT 1`);
  const tpl = nama => sql(`SELECT id FROM retail_wa_templates WHERE nama = '${nama}'`);
  const call = (n) => n.split(/\s+/)[0].charAt(0).toUpperCase() + n.split(/\s+/)[0].slice(1).toLowerCase();   // = Wa_message::panggilan (tanpa gelar)

  // ---------------------------------------------------------------- migrasi 094: izin & template bersama
  const holders = kode => sql(`SELECT GROUP_CONCAT(r.kode ORDER BY r.kode) FROM role_permissions rp JOIN roles r ON r.id = rp.role_id
    JOIN permissions p ON p.id = rp.permission_id WHERE p.kode_fitur = '${kode}'`);
  ok(holders('followup.manage') === 'ba' && holders('followup.view_all') === 'admin,manager_retail,pe,tl' && holders('followup.template') === 'admin',
    'Izin: followup.manage = BA · followup.template = Admin · followup.view_all = Admin, TL & MR (098) + PE pantau (120)');
  ok(sql('SELECT GROUP_CONCAT(jenis ORDER BY urutan) FROM retail_wa_templates WHERE pemilik_id IS NULL AND aktif = 1') === 'sample,pembelian,umum,lama,ultah',
    'Template bersama awal: setelah sample, setelah membeli, umum (094) + lama tidak datang, ulang tahun (096)');
  // Follow up otomatis (096) diuji di follow-up-retail-otomatis.js — dimatikan di sini agar data demo tidak menambah follow up
  sql("UPDATE app_settings SET nilai = '' WHERE kunci IN ('retail_fu_sample', 'retail_fu_pembelian', 'retail_fu_lama', 'retail_fu_ultah')");

  // ---------------------------------------------------------------- akses & menu
  const ayu = await login('ayu.ba@primaderma.id');
  const siti = await login('siti.ba@primaderma.id');
  const rina = await login('rina.admin@primaderma.id');
  const bayu = await login('bayu.tl@primaderma.id');
  const sinta = await login('sinta.mr@primaderma.id');
  const AYU = user('ayu.ba@primaderma.id'), SITI = user('siti.ba@primaderma.id');
  ok(await status(ayu, '/follow-up') === 200 && await status(rina, '/follow-up') === 200 && await status(ayu, '/follow-up/template') === 200,
    'BA & Admin membuka Follow up dan Template WA');
  ok(await status(bayu, '/follow-up') === 200 && await status(sinta, '/follow-up') === 200 && await status(bayu, '/follow-up/template') === 403,
    'TL & MR memantau daftar follow up (098) tanpa Template WA');
  ok(await ayu.locator('a[href$="/follow-up"]').count() > 0 && await rina.locator('a[href$="/follow-up"]').count() === 0
    && await bayu.locator('a[href$="/follow-up"]').count() === 0 && await rina.locator('a[href$="/follow-up/pantau"]').count() > 0
    && await ayu.locator('a[href$="/follow-up/pantau"]').count() === 0,
    'Menu "Follow up WA" hanya untuk BA; Admin memakai menu "Follow up" (pantau, 098)');

  // ---------------------------------------------------------------- LogBook → follow up
  const store = env.lastStore(AYU);
  const w = sql("SELECT CONCAT(k.provinsi_kode, '|', k.kode, '|', kc.kode) FROM wil_kecamatan kc JOIN wil_kabupaten k ON k.kode = kc.kabupaten_kode LIMIT 1").split('|');
  const product = jenis => sql(`SELECT p.id FROM products p JOIN store_stocks s ON s.produk_id = p.id AND s.store_id = ${store}
    WHERE p.jenis = '${jenis}' AND p.status_aktif = 1 AND s.stok > 5 ORDER BY p.id LIMIT 1`);
  const JUAL = product('Jual'), SAMPLE = product('Sample');
  const name = id => sql(`SELECT nama_produk FROM products WHERE id = ${id}`);
  const entry = (hp, nama, jenis, over) => Object.assign({ store_id: store, no_hp: hp, nama_customer: nama, gender: 'Perempuan', provinsi_kode: w[0],
    kabupaten_kode: w[1], kecamatan_kode: w[2], jam_kunjungan: '11:00', topik_edukasi: 'Uji follow up', 'items[0][produk_id]': jenis === 'Sample' ? SAMPLE : JUAL,
    'items[0][jenis_item]': jenis, 'items[0][jumlah]': 1 }, over);
  const logbook = (p, d) => env.api(p, 'logbook/simpan', d);
  let r = await logbook(ayu, entry('081300009001', 'SALSA UJI FOLLOWUP', 'Purchase', { tanggal_follow_up: env.today(3), catatan_follow_up: 'Tanya cocok tidak' }));
  const LB1 = r.id, C1 = sql("SELECT id FROM customers WHERE no_hp = '081300009001'");
  const F1 = fu(`asal_logbook_id = ${LB1}`);
  ok(r.ok && F1 && fu(`id = ${F1}`, "CONCAT_WS('|', ba_id, customer_id, store_id, logbook_id, status, tanggal_rencana, produk, catatan, template_id, pesan IS NULL)")
    === [AYU, C1, store, LB1, 'direncanakan', env.today(3), name(JUAL), 'Tanya cocok tidak', tpl('Terima kasih sudah membeli'), 1].join('|'),
    'LogBook beli + tanggal follow-up → follow up milik BA, template "setelah membeli", {produk} = barang dibeli, catatan ikut');
  r = await logbook(ayu, entry('081300009002', 'DINA UJI KEDUA', 'Purchase', {}));
  const LB2 = r.id, C2 = sql("SELECT id FROM customers WHERE no_hp = '081300009002'");
  ok(r.ok && sql(`SELECT COUNT(*) FROM retail_followups WHERE asal_logbook_id = ${LB2} OR customer_id = ${C2}`) === '0', 'LogBook tanpa tanggal follow-up → tidak ada follow up');
  r = await logbook(ayu, entry('081300009003', 'BUDI UJI KETIGA', 'Sample', { tanggal_follow_up: env.today(5) }));
  const C3 = sql("SELECT id FROM customers WHERE no_hp = '081300009003'"), F3 = fu(`asal_logbook_id = ${r.id}`);
  ok(r.ok && fu(`id = ${F3}`, "CONCAT_WS('|', template_id, produk)") === [tpl('Tanya hasil sample'), name(SAMPLE)].join('|'),
    'LogBook sample saja → template "setelah sample", {produk} = sample');

  // ---------------------------------------------------------------- daftar, lencana & pesan
  sql(`UPDATE retail_followups SET tanggal_rencana = '${env.today(-2)}' WHERE id = ${F1}`);   // waktu berlalu: jatuh tempo, terlambat 2 hari
  await ayu.goto(B + '/follow-up');
  const counts = await ayu.locator('[data-fu-tab-count]').allTextContents();
  ok(counts.join(',') === '1,1,0,0', 'Tab: jatuh tempo 1 · terjadwal 1 · menunggu 0 · selesai 0 — ' + counts.join(','));
  ok(/jumlah menunggu: 1/.test(await raw(ayu, 'a[href$="/follow-up"]')), 'Lencana menu = follow up jatuh tempo milik BA');
  const item1 = `[data-fu-item="${F1}"]`;
  const ayuName = sql(`SELECT nama_lengkap FROM users WHERE id = ${AYU}`), toko = sql(`SELECT nama_toko FROM stores WHERE id = ${store}`);
  const msg = await raw(ayu, item1 + ' [data-fu-message]');
  ok(msg.startsWith('Halo Kak Salsa, terima kasih sudah membeli ' + name(JUAL)) && msg.toLowerCase().includes(toko.toLowerCase())
    && msg.endsWith('Salam, ' + call(ayuName) + '.') && !/\{/.test(msg), 'Pesan dirangkai dari template: {nama}, {produk}, {toko}, {nama_ba} = BA pemilik');
  ok(/Terlambat 2 hari/.test(await raw(ayu, item1)) && /Tanya cocok tidak/.test(await raw(ayu, item1 + ' [data-fu-note]')), 'Terlambat 2 hari & catatan tampil');
  ok((await ayu.getAttribute(item1 + ' [data-fu-wa]', 'href')).startsWith('https://api.whatsapp.com/send?phone=6281300009001&text=Halo%20Kak%20Salsa'),
    'Buka WhatsApp → nomor customer + pesan lengkap');

  // ---------------------------------------------------------------- status & kepemilikan
  r = await env.api(siti, 'follow-up/status/' + F1, { status: 'terkirim' });
  const r2 = await env.api(siti, 'follow-up/simpan', { id: F1, customer_id: C1, tanggal_rencana: env.today(1), pesan: 'Halo' });
  ok(!r.ok && /tidak ditemukan/.test(r.message) && !r2.ok && fu(`id = ${F1}`, 'status') === 'direncanakan', 'BA lain tidak bisa mengubah follow up milik orang lain (404)');
  r = await env.api(rina, 'follow-up/status/' + F1, { status: 'terkirim' });
  ok(!r.ok && fu(`id = ${F1}`, 'status') === 'direncanakan', 'Admin hanya memantau: tidak bisa menandai status (403)');
  ok(await ayu.isVisible(item1) && await ayu.getAttribute(`[data-fu-open-row][data-fu-open="${F1}"]`, 'aria-current') === 'true',
    'Layar lebar: follow up pertama langsung terbuka di panel kanan (baris tersorot)');
  await clickReload(ayu, item1 + ' [data-fu-status="terkirim"]');
  ok(fu(`id = ${F1}`, "CONCAT_WS('|', status, terkirim_oleh, terkirim_pada IS NOT NULL)") === `terkirim|${AYU}|1` && fu(`id = ${F1}`, 'pesan') === msg,
    'Tandai terkirim → pesan dikunci persis seperti yang dikirim, pengirim & waktu tercatat');
  r = await env.api(ayu, 'follow-up/status/' + F1, { status: 'terkirim' });
  ok(!r.ok && /sudah berubah/.test(r.message), 'Langkah status yang tidak sah ditolak (409)');
  await env.api(ayu, 'follow-up/status/' + F1, { status: 'dibalas' });
  await env.api(ayu, 'follow-up/status/' + F1, { status: 'membeli' });
  ok(sql(`SELECT GROUP_CONCAT(status ORDER BY id) FROM retail_followup_log WHERE followup_id = ${F1}`) === 'direncanakan,terkirim,dibalas,membeli',
    'Jejak status: direncanakan → terkirim → dibalas → membeli');

  // ---------------------------------------------------------------- manual dari profil customer
  await ayu.goto(B + '/customer/lihat/' + C2);
  await ayu.click('button:has-text("Follow up WA")');
  await ayu.waitForSelector('#followup-modal:not(.hidden)');
  const draft = await ayu.inputValue('#fu-pesan');
  ok(await ayu.inputValue('#fu-template') === tpl('Sapaan umum') && draft.startsWith('Halo Kak Dina, saya {nama_ba} dari Primaderma di')
    && draft.includes(env.today().slice(0, 4)) && !/\{(toko|tanggal_kunjungan|nama)\}/.test(draft),
    'Profil → modal: template umum, {nama}/{toko}/{tanggal_kunjungan} dari LogBook terakhir, {nama_ba} dibiarkan');
  await ayu.fill('#fu-tanggal', env.today(7));
  await ayu.fill('#fu-catatan', 'Tawarkan serum');
  await submitModal(ayu);
  const M = fu(`customer_id = ${C2}`);
  ok(M && fu(`id = ${M}`, "CONCAT_WS('|', ba_id, logbook_id, store_id, asal_logbook_id IS NULL, tanggal_rencana, catatan, pesan)")
    === [AYU, LB2, store, 1, env.today(7), 'Tawarkan serum', draft].join('|'), 'Follow up manual tersimpan: milik BA, konteks LogBook terakhir, pesan apa adanya');
  r = await env.api(ayu, 'follow-up/simpan', { customer_id: C2, tanggal_rencana: env.today(1), produk: '', pesan: 'Halo {nama}, gimana {produk}? {nama_ba}' });
  ok(!r.ok && /\{nama\}, \{produk\}/.test(JSON.stringify(r)), 'Variabel yang tersisa (kecuali {nama_ba}) harus diisi');
  r = await env.api(ayu, 'follow-up/simpan', { customer_id: C2, tanggal_rencana: env.today(-1), pesan: 'Halo' });
  ok(!r.ok && /hari ini sampai setahun/.test(JSON.stringify(r)), 'Tanggal sebelum hari ini ditolak');

  // ubah: pesan tersimpan tampil apa adanya
  await ayu.goto(B + '/follow-up?tab=terjadwal');
  await menu(ayu, M);
  await ayu.click(`[data-fu-item="${M}"] button:has-text("Ubah rencana")`);
  await ayu.waitForSelector('#followup-modal:not(.hidden)');
  ok(await raw(ayu, '#followup-title') === 'Ubah follow up' && await ayu.inputValue('#fu-pesan') === draft && await ayu.inputValue('#fu-template') === tpl('Sapaan umum'),
    'Ubah → modal berisi pesan tersimpan & template yang sama');
  await ayu.fill('#fu-catatan', 'Tawarkan serum ukuran besar');
  await submitModal(ayu);
  ok(fu(`id = ${M}`, "CONCAT_WS('|', catatan, pesan)") === 'Tawarkan serum ukuran besar|' + draft && sql(`SELECT COUNT(*) FROM retail_followups WHERE customer_id = ${C2}`) === '1',
    'Perubahan tersimpan di follow up yang sama');

  // ---------------------------------------------------------------- template pribadi & bersama
  r = await env.api(ayu, 'follow-up/template/simpan', { nama: 'Gaya Ayu', jenis: 'pembelian', isi: 'Hai {nama}! Gimana {produk}-nya? - {nama_ba}' });
  const T_AYU = tpl('Gaya Ayu');
  ok(r.ok && sql(`SELECT pemilik_id FROM retail_wa_templates WHERE id = ${T_AYU}`) === AYU, 'BA membuat template pribadi');
  r = await env.api(ayu, 'follow-up/template/simpan', { bersama: '1', nama: 'Coba bersama', jenis: 'umum', isi: 'Halo {nama}' });
  ok(!r.ok && !tpl('Coba bersama'), 'BA tidak bisa membuat template bersama');
  await siti.goto(B + '/follow-up/template');
  const sitiSees = (await siti.content()).includes('Gaya Ayu');
  const e1 = await env.api(siti, 'follow-up/template/simpan', { id: T_AYU, nama: 'Diambil', jenis: 'umum', isi: 'x' });
  const e2 = await env.api(siti, 'follow-up/template/hapus/' + T_AYU, {});
  const e3 = await env.api(siti, 'follow-up/simpan', { customer_id: C2, template_id: T_AYU, tanggal_rencana: env.today(1), pesan: 'Halo' });
  ok(!sitiSees && !e1.ok && !e2.ok && !e3.ok && /Template tidak ditemukan/.test(JSON.stringify(e3)) && tpl('Gaya Ayu') === T_AYU,
    'Template pribadi tidak terlihat, tidak bisa diubah, dihapus, maupun dipakai BA lain');
  r = await logbook(ayu, entry('081300009004', 'RANI UJI KEEMPAT', 'Purchase', { tanggal_follow_up: env.today(2) }));
  const C4 = sql("SELECT id FROM customers WHERE no_hp = '081300009004'"), F4 = fu(`asal_logbook_id = ${r.id}`);
  ok(fu(`id = ${F4}`, 'template_id') === T_AYU, 'LogBook beli → template pribadi BA dipilih lebih dulu dari template bersama');
  r = await env.api(ayu, 'follow-up/template/hapus/' + T_AYU, {});
  sql(`UPDATE retail_followups SET tanggal_rencana = CURDATE() WHERE id = ${F4}`);
  await ayu.goto(B + '/follow-up');
  const item4 = `[data-fu-item="${F4}"]`;
  ok(r.ok && fu(`id = ${F4}`, 'template_id IS NULL') === '1' && await ayu.locator(item4 + ' [data-fu-no-message]').count() === 1
    && await ayu.locator(item4 + ' [data-fu-wa][href]').count() === 0 && await ayu.locator(item4 + ' [data-fu-status="terkirim"]:disabled').count() === 1,
    'Template pribadi dihapus → follow up tanpa pesan: WhatsApp & tanda terkirim nonaktif, BA diminta menyiapkan pesan');
  r = await env.api(ayu, 'follow-up/status/' + F4, { status: 'terkirim' });
  ok(!r.ok && /Siapkan dulu/.test(r.message), 'Tanpa pesan tidak bisa ditandai terkirim');
  // Panel: pilih template → pesan dirangkai ({nama_ba} = nama BA), tautan WhatsApp ikut isi kotak; draf bertahan setelah muat ulang
  await pick(ayu, F4);
  await ayu.selectOption(item4 + ' [data-fu-send-template]', tpl('Sapaan umum'));
  const prepared = await ayu.inputValue(item4 + ' [data-fu-send-text]');
  ok(prepared.startsWith('Halo Kak Rani, saya ' + call(ayuName)) && !/\{/.test(prepared)
    && decodeURIComponent((await ayu.getAttribute(item4 + ' [data-fu-wa]', 'href')).split('text=')[1]) === prepared
    && await ayu.locator(item4 + ' [data-fu-status="terkirim"]:disabled').count() === 0, 'Pilih template di panel → pesan lengkap, tombol WhatsApp & terkirim aktif');
  await ayu.fill(item4 + ' [data-fu-send-text]', 'Halo Kak Rani, gimana {produk}-nya?');
  await ayu.click(item4 + ' [data-fu-wa]');
  ok(/\{produk\}/.test(await raw(ayu, item4 + ' [data-fu-send-error]')) && await ayu.isVisible(item4 + ' [data-fu-send-error]') && ayu.context().pages().length === 1,
    'Variabel tersisa → WhatsApp tidak dibuka, BA diminta mengisi {produk}');
  r = await env.api(ayu, 'follow-up/status/' + F4, { status: 'terkirim', pesan: 'Halo {produk}' });
  ok(!r.ok && /\{produk\}/.test(r.message) && fu(`id = ${F4}`, 'status') === 'direncanakan', 'Server menolak pesan terkirim yang masih berisi variabel');
  await ayu.fill(item4 + ' [data-fu-send-text]', 'Halo Kak Rani, ada promo minggu ini ya. ' + call(ayuName));
  await ayu.reload();
  await pick(ayu, F4);
  ok(await ayu.inputValue(item4 + ' [data-fu-send-text]') === 'Halo Kak Rani, ada promo minggu ini ya. ' + call(ayuName)
    && await ayu.inputValue(item4 + ' [data-fu-send-template]') === tpl('Sapaan umum'), 'Draf pesan tidak hilang setelah halaman dimuat ulang (kembali dari WhatsApp)');
  ok(fu(`id = ${F4}`, 'status') === 'direncanakan', 'Draf hanya di perangkat: follow up belum berubah sampai ditandai terkirim');
  r = await env.api(rina, 'follow-up/template/simpan', { bersama: '1', nama: 'Promo Akhir Tahun', jenis: 'umum', isi: 'Halo Kak {nama}, ada promo di {toko}. {nama_ba}', aktif: '1' });
  const T_SAPA = tpl('Sapaan umum');
  const r3 = await env.api(rina, 'follow-up/template/simpan', { bersama: '1', id: T_SAPA, nama: 'Sapaan umum', jenis: 'umum', isi: 'Halo {nama}' });   // aktif kosong = nonaktif
  const r4 = await env.api(rina, 'follow-up/template/hapus/' + T_SAPA, {});
  await ayu.goto(B + '/follow-up');
  const options = await ayu.locator('#fu-template option').allTextContents();
  ok(r.ok && r3.ok && !r4.ok && options.some(o => /Promo Akhir Tahun/.test(o)) && !options.some(o => /Sapaan umum/.test(o))
    && sql(`SELECT aktif FROM retail_wa_templates WHERE id = ${T_SAPA}`) === '0', 'Admin menambah & menonaktifkan template bersama (tidak menghapus) → pilihan BA ikut berubah');

  // ---------------------------------------------------------------- peringatan sudah disapa & jangan dihubungi
  sql(`INSERT INTO retail_followups (customer_id, ba_id, tanggal_rencana, status, pesan, terkirim_oleh, terkirim_pada, dibuat_oleh, dibuat_pada, diubah_pada)
    VALUES (${C3}, ${SITI}, CURDATE(), 'terkirim', 'Halo dari Siti', ${SITI}, NOW(), ${SITI}, NOW(), NOW())`);
  const S3 = fu(`customer_id = ${C3} AND ba_id = ${SITI}`);
  await ayu.goto(B + '/follow-up?tab=terjadwal');
  ok(/sudah disapa BA lain/.test(await raw(ayu, `[data-fu-item="${F3}"] p[data-fu-recent]`)), 'Kartu follow up: peringatan customer sudah disapa BA lain (7 hari)');
  await ayu.goto(B + '/customer/lihat/' + C3);
  await ayu.click('button:has-text("Follow up WA")');
  ok(await ayu.isVisible('[data-fu-recent-warning]') && /BA lain/.test(await raw(ayu, '[data-fu-recent-warning]')), 'Modal profil: peringatan sudah disapa tampil');
  await ayu.goto(B + '/follow-up?tab=terjadwal');
  await menu(ayu, F3);
  await confirm(ayu, `[data-fu-item="${F3}"] [data-fu-dnc]`);
  ok(sql(`SELECT jangan_hubungi_pada IS NOT NULL FROM pdc_customer_contact WHERE customer_id = ${C3}`) === '1' && fu(`id = ${F3}`, 'status') === 'batal'
    && fu(`id = ${S3}`, 'status') === 'terkirim', '"Minta tidak dihubungi" → status kontak bersama PDC, follow up terbuka BA itu dibatalkan (milik BA lain tidak)');
  await ayu.goto(B + '/customer/lihat/' + C3);
  ok(await ayu.locator('[data-retail-dnc]').count() === 1 && await ayu.locator('button:has-text("Follow up WA")').count() === 0, 'Profil: "Jangan dihubungi" menggantikan tombol Follow up');
  r = await env.api(ayu, 'follow-up/simpan', { customer_id: C3, tanggal_rencana: env.today(1), pesan: 'Halo' });
  const lb5 = await logbook(ayu, entry('081300009003', 'BUDI UJI KETIGA', 'Purchase', { tanggal_follow_up: env.today(4) }));
  ok(!r.ok && /tidak dihubungi/.test(r.message) && lb5.ok && sql(`SELECT COUNT(*) FROM retail_followups WHERE asal_logbook_id = ${lb5.id}`) === '0',
    'Customer "jangan dihubungi": tidak bisa dibuat manual & LogBook tidak membuat follow up');

  // ---------------------------------------------------------------- Dashboard BA
  await ayu.goto(B + '/dashboard');
  const card = await raw(ayu, '[data-dash-followup]');
  ok(/Follow up hari ini/.test(card) && card.includes('RANI UJI KEEMPAT') && await ayu.locator('[data-dash-followup] a[href$="/follow-up"]').count() === 1,
    'Dashboard BA: kartu follow up jatuh tempo + tautan ke Follow up');

  // ---------------------------------------------------------------- Admin: semua BA, tanpa aksi, BA nonaktif
  await rina.goto(B + '/follow-up?tab=menunggu');
  const adminItems = await rina.locator('[data-fu-item]').count();
  ok(adminItems === +sql("SELECT COUNT(*) FROM retail_followups WHERE status IN ('terkirim','dibalas')") && await rina.locator('[data-fu-status], [data-fu-wa], [data-fu-dnc], #followup-modal').count() === 0,
    'Admin melihat follow up semua BA tanpa tombol aksi');
  ok((await rina.locator('[data-fu-page-tab]').evaluateAll(els => els.map(e => e.dataset.fuPageTab))).join(',') === 'ringkasan,daftar,template,aturan'
    && await status(rina, '/follow-up/aturan') === 200 && await status(ayu, '/follow-up/aturan') === 403,
    'Admin: tab Ringkasan · Daftar · Template WA · Aturan otomatis; BA tidak bisa membuka Aturan otomatis');
  await rina.goto(B + '/follow-up/template');
  await rina.check('[data-fu-sample-toggle]');
  ok(await rina.isVisible('[data-tpl-sample]') && !await rina.isVisible('[data-tpl-raw]') && (await rina.locator('[data-tpl-sample]').allTextContents()).some(t => /Halo Kak Oline, ada promo/.test(t))
    && await rina.locator('[data-tpl-raw] span').count() > 0, 'Template WA Admin: {variabel} disorot; "Tampilkan contoh isi" menampilkan contoh terisi');
  await rina.goto(B + `/follow-up?tab=terjadwal&ba=${SITI}`);
  ok(await rina.locator('[data-fu-item]').count() === 0 && await rina.inputValue('[data-fu-ba-filter]') === SITI, 'Filter BA');
  sql(`UPDATE users SET status_aktif = 0 WHERE id = ${SITI}`);
  await rina.goto(B + '/follow-up?tab=menunggu');
  ok(await rina.locator(`[data-fu-item="${S3}"] [data-fu-ba-off]`).count() === 1 && /\(nonaktif\)/.test(await raw(rina, `[data-fu-ba-filter] option[value="${SITI}"]`)),
    'BA dinonaktifkan → follow up terbukanya ditandai "BA nonaktif"');
  sql(`UPDATE users SET status_aktif = 1 WHERE id = ${SITI}`);

  // ---------------------------------------------------------------- aksesibilitas (ponsel)
  const phone = await login('ayu.ba@primaderma.id', { width: 390, height: 844 });
  for (const url of ['/follow-up', '/follow-up/template']) {
    await phone.goto(B + url);
    await phone.evaluate(AXE);
    const v = await phone.evaluate(async () => (await axe.run('main', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
    ok(v.length === 0, 'axe ' + url + ' (ponsel) tanpa pelanggaran' + (v.length ? ' — ' + v.join('; ') : ''));
  }

  // ---------------------------------------------------------------- migrasi turun-naik: tanggal follow-up LogBook dipindahkan
  const migrate = v => execFileSync(env.PHP, ['index.php', 'migrate', 'version', String(v)], { cwd: env.ROOT,
    env: { ...process.env, DB_NAME: env.DB, DB_USER: process.env.PF_TEST_DB_USER || 'root', DB_PASS: process.env.PF_TEST_DB_PASS || '', DB_HOST: '127.0.0.1' }, stdio: ['ignore', 'pipe', 'ignore'] }).toString();
  migrate(93);
  const gone = sql("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE 'retail\\_%'") === '0' 
    && sql("SELECT COUNT(*) FROM permissions WHERE kode_fitur LIKE 'followup.%'") === '0';
  migrate(94);
  const expect = sql(`SELECT COUNT(*) FROM logbooks l WHERE l.tanggal_follow_up >= CURDATE() AND l.customer_id IS NOT NULL
    AND NOT EXISTS (SELECT 1 FROM pdc_customer_contact k WHERE k.customer_id = l.customer_id AND k.jangan_hubungi_pada IS NOT NULL)`);
  ok(gone && +expect >= 2 && sql('SELECT COUNT(*) FROM retail_followups') === expect && sql('SELECT COUNT(*) FROM retail_followup_log') === expect
    && holders('followup.manage') === 'ba', `Migrasi 094 turun-naik: ${expect} tanggal follow-up LogBook (≥ hari ini, bukan "jangan dihubungi") jadi follow up + jejak`);
  ok(fu(`asal_logbook_id = ${LB1}`, "CONCAT_WS('|', ba_id, template_id, produk)") === [AYU, tpl('Terima kasih sudah membeli'), name(JUAL)].join('|')
    && sql(`SELECT COUNT(*) FROM retail_followups WHERE customer_id = ${C3}`) === '0', 'Migrasi: template & produk sesuai isi LogBook, customer "jangan dihubungi" dilewati');

  ok(errors.length === 0, 'Tanpa galat JavaScript' + (errors.length ? ' — ' + errors.join(' | ') : ''));
  await browser.close();
  console.log(failures ? `\n${failures} GAGAL` : '\nSEMUA LULUS');
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

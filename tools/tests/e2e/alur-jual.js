// Alur Produk Jual baru (migrasi 045): BA → TL → MR → email otomatis ke distributor (juga lewat link TTD tanpa login);
// halaman Pengaturan (Admin): email distributor bawaan & email pabrik/gudang.
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };
const PIN = '4826';

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, vp) {
    const p = await (await browser.newContext({ viewport: vp || { width: 1280, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForURL(/dashboard/);
    return p;
  }
  const api = env.api;
  const req = id => sql(`SELECT CONCAT(status, '|', IFNULL(tahap, '-')) FROM stock_requests WHERE id = ${id}`);
  const lastMail = id => sql(`SELECT CONCAT(status, '|', penerima) FROM email_log WHERE request_id = ${id} ORDER BY id DESC LIMIT 1`);
  const setting = k => sql(`SELECT IFNULL(nilai, '') FROM app_settings WHERE kunci = '${k}'`);

  // ---------------------------------------------------------------- Pengaturan: akses
  const rina = await login('rina.admin@primaderma.id');
  const ayu = await login('ayu.ba@primaderma.id');
  const bayu = await login('bayu.tl@primaderma.id');
  const sinta = await login('sinta.mr@primaderma.id');
  for (const [who, p] of [['BA', ayu], ['TL', bayu], ['MR', sinta]]) {
    const page403 = (await p.goto(B + '/pengaturan')).status() === 403;
    await p.goto(B + '/dashboard');   // halaman 403 berdiri sendiri (tanpa app.js), api() dipanggil dari halaman aplikasi
    ok(page403 && !(await api(p, 'pengaturan/simpan', { email_distributor_bawaan: 'x@y.id' })).ok, `${who}: halaman & simpan Pengaturan ditolak`);
  }
  await rina.goto(B + '/dashboard');
  ok(await rina.locator('#sidebar a[href$="/pengaturan"]').count() === 1, 'Admin: menu "Pengaturan" di kaki sidebar');
  ok((await rina.goto(B + '/pengaturan/email')).status() === 200 && await rina.inputValue('[name=email_distributor_bawaan]') === 'order@sakajaya.example.com'
    && await rina.inputValue('[name=email_gudang]') === 'gudang@primaderma.example.com', 'Pengaturan: dua kolom email terisi nilai tersimpan');

  // ---------------------------------------------------------------- Pengaturan: validasi & simpan
  let r = await api(rina, 'pengaturan/simpan', { email_distributor_bawaan: 'order@sakajaya.example.com, bukan-email', email_gudang: 'gudang@primaderma.example.com' });
  ok(!r.ok && r.errors && /bukan-email/.test(r.errors.email_distributor_bawaan || '') && setting('email_distributor_bawaan') === 'order@sakajaya.example.com', 'Email tidak sah ditolak per kolom; nilai lama tetap');
  await rina.fill('[name=email_gudang]', 'Gudang@Primaderma.example.com;  pabrik@primaderma.example.com, gudang@primaderma.example.com');
  await Promise.all([rina.waitForResponse(x => /pengaturan\/simpan/.test(x.url())), rina.click('[data-settings-form] button[type=submit]')]);
  await rina.waitForLoadState('networkidle');
  ok(setting('email_gudang') === 'gudang@primaderma.example.com, pabrik@primaderma.example.com'
    && sql("SELECT diperbarui_oleh FROM app_settings WHERE kunci = 'email_gudang'") === '1', 'Simpan lewat form: huruf kecil, dipisah koma, tanpa duplikat; pengubah tercatat');
  await rina.goto(B + '/pengaturan/email');
  ok(/Diubah Rina Kartika/.test(await rina.textContent('main')), 'Pengaturan menampilkan siapa & kapan terakhir mengubah');
  await rina.evaluate(AXE);
  const v = await rina.evaluate(async () => (await axe.run('main', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
  ok(v.length === 0, 'axe Pengaturan: ' + (v.join(', ') || '0 pelanggaran'));

  // ---------------------------------------------------------------- MR menyetujui lewat link TTD → email otomatis
  r = await api(sinta, 'akun/simpan_pin', { pin: PIN, pin2: PIN, password: 'Primaderma123' });
  r = r.ok && await api(ayu, 'permohonan/simpan', { store_id: env.lastStore(10), keperluan: 'Restock produk jual (uji link)', 'items[0][produk_id]': 1, 'items[0][jumlah]': 6, lampiran_surat: '@foto' });
  const jual = sql('SELECT MAX(id) FROM stock_requests');
  await api(bayu, 'permohonan/setujui/' + jual, { lampiran_ok: 1 });
  ok(r && r.ok && req(jual) === 'Menunggu|MR' && !lastMail(jual), 'Data uji: surat Produk Jual menunggu Manager Retail, belum ada email');
  r = await api(ayu, 'permohonan/buat_link/' + jual, { mr_id: sql("SELECT id FROM users WHERE email = 'sinta.mr@primaderma.id'") });
  const pub = await (await browser.newContext({ viewport: { width: 390, height: 844 } })).newPage();
  pub.on('pageerror', e => errors.push('publik: ' + e.message));
  await pub.goto(r.link);
  await pub.fill('#ttd-pin', PIN);
  await Promise.all([pub.waitForNavigation(), pub.click('[data-ttd-form] button[value="Disetujui"]')]);
  ok(req(jual) === 'Disetujui|-' && lastMail(jual) === 'Disimpan|distributor.kediri@example.com'
    && sql(`SELECT dikirim_oleh FROM email_log WHERE request_id = ${jual} ORDER BY id DESC LIMIT 1`) === sql("SELECT id FROM users WHERE email = 'sinta.mr@primaderma.id'"),
    'Disetujui MR lewat link TTD → surat selesai & email otomatis ke distributor (atas nama MR)');

  // ---------------------------------------------------------------- Tester & Sample: tanpa email distributor
  r = await api(ayu, 'permohonan/simpan', { store_id: env.lastStore(10), keperluan: 'Sample event', 'items[0][produk_id]': 36, 'items[0][jumlah]': 5, lampiran_kondisi: '@foto' });
  const std = sql('SELECT MAX(id) FROM stock_requests');
  env.oldFlow(std);
  await api(bayu, 'permohonan/setujui/' + std, { lampiran_ok: 1 });
  r = await api(sinta, 'permohonan/setujui/' + std, { cara_kirim: 'Antar', pengantar: 'TL' });
  ok(r.ok && req(std) === 'Disetujui|-' && lastMail(std) === 'Disimpan|gudang@primaderma.example.com, pabrik@primaderma.example.com',
    'Surat Tester & Sample disetujui MR: dikirim ke email pabrik / gudang di Pengaturan (bukan distributor)');

  // ---------------------------------------------------------------- email distributor bawaan kosong → tercatat gagal, Admin kirim ulang
  sql('UPDATE cities SET email_distributor = NULL WHERE id = 1');
  sql("UPDATE app_settings SET nilai = '' WHERE kunci = 'email_distributor_bawaan'");
  await rina.goto(B + '/pengaturan/email');
  ok(await rina.locator('[data-empty-warning]').count() === 1, 'Pengaturan: peringatan bila email distributor bawaan kosong');
  r = await api(ayu, 'permohonan/simpan', { store_id: env.lastStore(10), keperluan: 'Restock produk jual (tanpa penerima)', 'items[0][produk_id]': 1, 'items[0][jumlah]': 6, lampiran_surat: '@foto' });
  const none = sql('SELECT MAX(id) FROM stock_requests');
  await api(bayu, 'permohonan/setujui/' + none, { lampiran_ok: 1 });
  r = await api(sinta, 'permohonan/setujui/' + none);
  ok(r.ok && req(none) === 'Disetujui|-' && lastMail(none) === 'Gagal|-' && /Pengaturan/.test(r.message), 'Tanpa penerima: surat tetap disetujui, email tercatat Gagal, pesan menyebut Pengaturan');
  r = await api(rina, 'pengaturan/simpan', { email_distributor_bawaan: 'order@sakajaya.example.com', email_gudang: 'gudang@primaderma.example.com' });
  await rina.goto(B + '/permohonan/lihat/' + none);
  await rina.click(`[data-confirm-url$="kirim_email/${none}"]`);
  await rina.waitForTimeout(300);
  if (await rina.locator('[data-confirm-accept]').isVisible()) await Promise.all([rina.waitForResponse(x => /kirim_email/.test(x.url())), rina.click('[data-confirm-accept]')]);
  ok(lastMail(none) === 'Disimpan|order@sakajaya.example.com', 'Setelah email bawaan diisi, Admin mengirim ulang dari halaman surat → terkirim ke distributor bawaan');
  sql("UPDATE cities SET email_distributor = 'distributor.kediri@example.com' WHERE id = 1");

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

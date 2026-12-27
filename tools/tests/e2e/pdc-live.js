// Live selling BA PDC — Tahap 1 laporan harian (migrasi 084, docs/keputusan/2026-12-18-live-selling-pdc.md): Admin PDC mengatur akun
// live (Shopee/TikTok, Primaderma Official atau mitra), BA penanggung jawab & target durasi harian (berlaku sejak tanggal tertentu);
// BA melapor tiap sesi (akun, jam mulai, durasi, foto layar "Live Berakhir", omzet sementara) hanya untuk akun yang dipegangnya;
// durasi per hari dibandingkan target (kurang = peringatan); laporan "mungkin ganda" minta konfirmasi; Supervisor PDC melihat semua BA.
const fs = require('fs');
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };
const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', 'base64');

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
  const count = (where = '1') => +sql(`SELECT COUNT(*) FROM pdc_live_sessions WHERE ${where}`);
  const exists = path => fs.existsSync(env.TTD + path);

  // ---------------------------------------------------------------- migrasi 084
  const grants = kode => sql(`SELECT GROUP_CONCAT(r.kode ORDER BY r.kode) FROM role_permissions rp JOIN roles r ON r.id = rp.role_id
    JOIN permissions p ON p.id = rp.permission_id WHERE p.kode_fitur = '${kode}'`);
  ok(['pdc_live_accounts', 'pdc_live_hosts', 'pdc_live_targets', 'pdc_live_sessions'].every(t => sql(`SHOW TABLES LIKE '${t}'`) === t)
    && grants('pdc.live') === 'admin,admin_pdc,ba_pdc,pe,supervisor_pdc' && grants('pdc.live_verify') === 'admin,admin_pdc,pe,supervisor_pdc'
    && grants('pdc.live_settings') === 'admin,admin_pdc',
    'Migrasi 084: 4 tabel live; pdc.live semua peran PDC, pdc.live_verify + Supervisor, pdc.live_settings Admin & Admin PDC');

  const KOTA = sql('SELECT id FROM cities ORDER BY id LIMIT 1');
  for (const [u, role] of [['ba.pdc', 'ba_pdc'], ['ba2.pdc', 'ba_pdc'], ['spv.pdc', 'supervisor_pdc'], ['adm.pdc', 'admin_pdc']]) {
    sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
      SELECT 'UJI ${u.toUpperCase()}', '${u}@primaderma.id', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), ${KOTA}, 1, 0, NOW()
      FROM users WHERE email = 'rina.admin@primaderma.id'`);
  }
  const uid = u => sql(`SELECT id FROM users WHERE email = '${u}@primaderma.id'`);
  const BA = uid('ba.pdc'), BA2 = uid('ba2.pdc');
  const M = env.month(-1), d = n => `${M}-${String(n).padStart(2, '0')}`;   // bulan lalu: semua tanggal sudah lewat

  // ---------------------------------------------------------------- akses
  const ayu = await login('ayu.ba@primaderma.id');
  ok(await status(ayu, '/pdc/live') === 403 && await ayu.locator('#sidebar a[href$="pdc/live"]').count() === 0, 'BA lapangan: tanpa menu & halaman Live selling (403)');
  const ba = await login('ba.pdc@primaderma.id');
  const spv = await login('spv.pdc@primaderma.id');
  ok(await ba.locator('#sidebar a[href$="pdc/live"]').count() === 1 && await status(ba, '/pdc/live/pengaturan') === 403
    && await status(spv, '/pdc/live/pengaturan') === 403, 'BA PDC: menu Live selling tampil; Pengaturan hanya Admin & Admin PDC (BA/Supervisor 403)');
  await ba.goto(B + '/pdc/live');
  ok(await ba.locator('[data-live-no-account]').count() === 1 && await ba.locator('[data-live-add]').count() === 0,
    'BA tanpa akun live: catatan minta Admin PDC mengatur, tanpa tombol Lapor');

  // ---------------------------------------------------------------- pengaturan (Admin PDC, lewat UI)
  const adm = await login('adm.pdc@primaderma.id');
  await adm.goto(B + '/pdc/live/pengaturan');
  await adm.click('[data-live-account-add]');
  await adm.waitForSelector('#live-account:not(.hidden)');
  await adm.fill('#la-toko', 'TOKO MITRA UJI');
  await adm.selectOption('#la-pemilik', 'mitra');
  await adm.fill('#la-userid', '1058469999');
  await adm.click('[data-live-account-form] button[type=submit]');
  await adm.waitForSelector('[data-live-account-form] [data-field-error]');
  const mitraErr = await text(adm, '[data-live-account-form] [data-field-error]');
  await adm.fill('#la-mitra', 'CV Mitra Uji');
  await clickReload(adm, '[data-live-account-form] button[type=submit]');
  const A1 = sql("SELECT id FROM pdc_live_accounts WHERE nama_toko = 'TOKO MITRA UJI'");
  ok(/wajib/i.test(mitraErr) && sql(`SELECT CONCAT(platform, '|', pemilik, '|', nama_mitra, '|', shopee_user_id, '|', aktif) FROM pdc_live_accounts WHERE id = ${A1}`)
      === 'shopee|mitra|CV Mitra Uji|1058469999|1', 'Tambah akun Shopee milik mitra: nama mitra wajib, User Id & status aktif tersimpan');
  let r = await env.api(adm, 'pdc/live/pengaturan/simpan_akun', { id: 0, platform: 'shopee', nama_toko: 'TOKO MITRA UJI', pemilik: 'primaderma', aktif: 1 });
  const r2 = await env.api(adm, 'pdc/live/pengaturan/simpan_akun', { id: 0, platform: 'tiktok', nama_toko: 'TOKO MITRA UJI', pemilik: 'primaderma', aktif: 1 });
  const A2 = sql("SELECT id FROM pdc_live_accounts WHERE platform = 'tiktok'");
  ok(!r.ok && r.errors.nama_toko && r2.ok && A2 !== '', 'Nama toko unik per platform (Shopee ganda ditolak, TikTok bernama sama boleh)');

  await adm.click(`[data-live-account="${A1}"] [data-live-host-open]`);
  await adm.waitForSelector('#live-host:not(.hidden)');
  await adm.selectOption('#lh-ba', BA);
  await adm.fill('#lh-sejak', d(1));
  await clickReload(adm, '[data-live-host-form] button[type=submit]');
  r = await env.api(adm, 'pdc/live/pengaturan/simpan_ba', { akun_id: A2, user_id: BA, berlaku_sejak: env.today(1) });
  const r3 = await env.api(adm, 'pdc/live/pengaturan/simpan_ba', { akun_id: A2, user_id: uid('spv.pdc'), berlaku_sejak: d(1) });
  await env.api(adm, 'pdc/live/pengaturan/simpan_ba', { akun_id: A2, user_id: BA2, berlaku_sejak: d(1) });
  ok(/UJI BA\.PDC/.test(await text(adm, `[data-live-account="${A1}"] [data-live-account-ba]`)) && !r.ok && r.errors.berlaku_sejak && !r3.ok && r3.errors.user_id,
    'Atur BA: Shopee → BA PDC sejak tanggal 1 bulan lalu; tanggal masa depan & akun bukan BA PDC ditolak');

  await adm.click(`[data-live-target="${BA}"] [data-live-target-open]`);
  await adm.waitForSelector('#live-target:not(.hidden)');
  await adm.fill('[data-live-target-form] [name="jam"]', '2');
  await adm.fill('[data-live-target-form] [name="menit"]', '0');
  await adm.fill('#lt-sejak', d(1));
  await clickReload(adm, '[data-live-target-form] button[type=submit]');
  ok(await text(adm, `[data-live-target="${BA}"] [data-live-target-value]`) === '2j 00m' && /Belum diatur/.test(await text(adm, `[data-live-target="${BA2}"]`)),
    'Target durasi: BA PDC 2 jam per hari; BA lain "Belum diatur"');

  // ---------------------------------------------------------------- lapor (BA, lewat UI)
  await ba.goto(B + '/pdc/live');
  ok(await ba.locator('[data-live-add]').count() === 1 && await ba.locator('[data-live-form] select[name="akun_id"] option').count() === 1,
    'BA dengan akun: tombol Lapor; pilihan akun hanya akun yang dipegang (TikTok milik BA lain tidak muncul)');
  async function report(mulai, j, m, s, omzet) {
    await ba.click('[data-live-add]');
    await ba.waitForSelector('#live-modal:not(.hidden)');
    await ba.fill('#lv-mulai', mulai);
    await ba.fill('[data-live-form] [name="jam"]', String(j));
    await ba.fill('[data-live-form] [name="menit"]', String(m));
    await ba.fill('[data-live-form] [name="detik"]', String(s));
    if (omzet) await ba.fill('#lv-omzet', omzet);
    await ba.setInputFiles('[data-live-form] input[name="foto"]', { name: 'live.png', mimeType: 'image/png', buffer: PNG });
    await ba.waitForFunction(() => /siap dikirim/.test(document.querySelector('[data-live-form] [data-photo-status]').textContent));
  }
  await report(`${d(10)}T10:00`, 1, 7, 43, '113.600');
  await clickReload(ba, '[data-live-form] button[type=submit]');
  const S1 = sql('SELECT MAX(id) FROM pdc_live_sessions'), foto1 = sql(`SELECT foto FROM pdc_live_sessions WHERE id = ${S1}`);
  ok(sql(`SELECT CONCAT(akun_id, '|', user_id, '|', mulai, '|', durasi_detik, '|', omzet_sementara) FROM pdc_live_sessions WHERE id = ${S1}`)
      === `${A1}|${BA}|${d(10)} 10:00:00|4063|113600` && /^live\/[0-9a-f-]{36}\.webp$/.test(foto1) && exists(foto1),
    'Laporan tersimpan: jam mulai, durasi 1:07:43 = 4063 detik, omzet "113.600" → 113600, foto WebP di folder live');

  // ---------------------------------------------------------------- validasi server
  const base = { akun_id: A1, mulai: `${d(12)}T09:00`, jam: 1, menit: 0, detik: 0, foto: '@foto' };
  const tries = [
    [Object.assign({}, base, { foto: '' }), 'foto', 'tanpa foto'],
    [Object.assign({}, base, { jam: 0 }), 'jam', 'durasi 0'],
    [Object.assign({}, base, { mulai: env.today() + 'T23:59', jam: 2 }), 'mulai', 'sesi belum selesai'],
    [Object.assign({}, base, { akun_id: A2 }), 'akun_id', 'akun BA lain'],
    [Object.assign({}, base, { mulai: `${env.month(-2)}-20T09:00` }), 'akun_id', 'sebelum BA memegang akun'],
    [Object.assign({}, base, { mulai: `${d(12)}T25:00` }), 'mulai', 'jam tidak valid'],
  ];
  const bad = [];
  for (const [data, field, label] of tries) {
    r = await env.api(ba, 'pdc/live/simpan', data);
    if (r.ok || !r.errors || !r.errors[field]) bad.push(label + ' ' + JSON.stringify(r));
  }
  ok(bad.length === 0 && count() === 1, 'Ditolak di kolomnya: tanpa foto, durasi 0, belum selesai, akun BA lain, sebelum memegang akun, jam tidak valid' + (bad.length ? ' — ' + bad.join(' | ') : ''));

  // ---------------------------------------------------------------- mungkin ganda (UI)
  await report(`${d(10)}T10:03`, 0, 51, 0);
  await ba.click('[data-live-form] button[type=submit]');
  await ba.waitForSelector('[data-live-dup]:not(.hidden)');
  const dupText = await text(ba, '[data-live-dup]'), tetap = await ba.$eval('[data-live-form]', f => f.tetap.value);
  ok(/pukul 10:00/.test(dupText) && tetap === '1' && count() === 1, 'Jam mulai selisih ≤ 5 menit di akun yang sama: peringatan "mungkin ganda", belum tersimpan');
  await clickReload(ba, '[data-live-form] button[type=submit]');
  const S2 = sql('SELECT MAX(id) FROM pdc_live_sessions');
  ok(count() === 2 && sql(`SELECT durasi_detik FROM pdc_live_sessions WHERE id = ${S2}`) === '3060', 'Simpan sekali lagi → tetap tersimpan (sesi berbeda)');
  r = await env.api(ba, 'pdc/live/simpan', Object.assign({}, base, { mulai: `${d(11)}T14:00`, jam: 2, menit: 5 }));
  ok(r.ok && count() === 3, 'Sesi tanggal lain lewat API');

  // ---------------------------------------------------------------- ringkasan harian
  await ba.goto(B + '/pdc/live?bulan=' + M);
  const day10 = await ba.$eval(`[data-live-day="${d(10)}"] [data-live-day-status]`, e => e.dataset.liveDayStatus + '|' + e.textContent.replace(/\s+/g, ' ').trim());
  ok(day10 === 'kurang|Kurang 2m' && await text(ba, `[data-live-day="${d(10)}"] [data-live-day-total]`) === '1j 58m'
    && await ba.$eval(`[data-live-day="${d(11)}"] [data-live-day-status]`, e => e.dataset.liveDayStatus) === 'tercapai',
    `Tgl 10: dua sesi dijumlahkan 1j 58m < target 2j → "Kurang 2m" (${day10}); tgl 11: 2j 05m → Tercapai`);
  ok(await text(ba, '[data-sum="durasi"]') === '4j 03m' && await text(ba, '[data-sum="hari"]') === '2' && await text(ba, '[data-sum="kurang"]') === '1'
    && await text(ba, '[data-sum="omzet"]') === 'Rp 113.600' && await ba.locator(`[data-live-session="${S1}"] [data-live-late]`).count() === 1,
    'Ringkasan bulan: total 4j 03m, 2 hari live, 1 hari kurang, omzet sementara; laporan jauh setelah live ditandai "Dilaporkan … hari kemudian"');

  // ---------------------------------------------------------------- ubah & hapus
  await ba.click(`[data-live-session="${S1}"] [data-live-edit]`);
  await ba.waitForSelector('#live-modal:not(.hidden)');
  const filled = await ba.$eval('[data-live-form]', f => [f.id.value, f.mulai.value, f.jam.value, f.menit.value, f.detik.value, f.omzet.value].join('|'));
  await ba.fill('[data-live-form] [name="menit"]', '10');
  await clickReload(ba, '[data-live-form] button[type=submit]');
  ok(filled === `${S1}|${d(10)}T10:00|1|7|43|113600` && sql(`SELECT CONCAT(durasi_detik, '|', foto) FROM pdc_live_sessions WHERE id = ${S1}`) === `4243|${foto1}`
    && await text(ba, `[data-live-day="${d(10)}"] [data-live-day-status]`) === 'Tercapai',
    'Ubah: form terisi laporan lama; durasi diganti tanpa foto baru → foto lama tetap; hari itu kini Tercapai');
  r = await env.api(ba, 'pdc/live/simpan', { id: S1, akun_id: A1, mulai: `${d(10)}T10:00`, jam: 1, menit: 10, detik: 43, foto: '@foto' });
  const foto1b = sql(`SELECT foto FROM pdc_live_sessions WHERE id = ${S1}`);
  ok(r.ok && foto1b !== foto1 && exists(foto1b) && !exists(foto1), 'Ubah dengan foto baru: foto lama dihapus dari folder');

  const ba2 = await login('ba2.pdc@primaderma.id');
  const fotoUrl = `/pdc/live/foto/${S1}`;
  r = await env.api(ba2, 'pdc/live/simpan', { id: S1, akun_id: A2, mulai: `${d(10)}T10:00`, jam: 1, menit: 0, detik: 0 });
  const r4 = await env.api(ba2, 'pdc/live/hapus', { id: S1 });
  ok(!r.ok && !r4.ok && count() === 3 && await status(ba2, fotoUrl) === 404 && await status(spv, fotoUrl) === 200 && await status(ba, fotoUrl) === 200,
    'BA lain tidak bisa mengubah, menghapus, atau membuka foto laporan; pelapor & Supervisor bisa membuka foto');

  await ba.goto(B + '/pdc/live?bulan=' + M);
  const foto2 = sql(`SELECT foto FROM pdc_live_sessions WHERE id = ${S2}`);
  await ba.click(`[data-live-session="${S2}"] [data-live-delete]`);
  await ba.waitForSelector('#confirm-modal:not(.hidden)');
  await clickReload(ba, '#confirm-modal [data-confirm-accept]');
  ok(count() === 2 && !exists(foto2) && await ba.locator(`[data-live-session="${S2}"]`).count() === 0, 'Hapus laporan: baris & fotonya hilang');

  // ---------------------------------------------------------------- Supervisor: semua BA
  await spv.goto(B + '/pdc/live?bulan=' + M);
  const team = await spv.$$eval('[data-live-ba]', rs => rs.map(r => r.dataset.liveBa));
  ok(team.includes(BA) && team.includes(BA2) && await text(spv, `[data-live-ba="${BA}"] [data-live-ba-short]`) === '1',
    'Supervisor: ringkasan semua BA PDC (termasuk yang belum melapor), hari kurang target per BA');
  await clickReload(spv, `[data-live-ba="${BA}"] a`);
  ok(/UJI BA\.PDC/.test(await text(spv, 'h1')) && await spv.locator('[data-live-session]').count() === 2 && await spv.locator('[data-live-edit], [data-live-delete], [data-live-add]').count() === 0
    && /Live selling/.test(await text(spv, '[data-breadcrumb]')),
    'Supervisor membuka BA: laporan & foto terlihat, tanpa tombol Lapor/Ubah/Hapus; breadcrumbs ke Live selling');
  await ba.goto(B + `/pdc/live?ba=${BA2}&bulan=${M}`);
  ok(await text(ba, 'h1') === 'Live selling' && await ba.locator('[data-live-session]').count() === 2, 'BA biasa: ?ba= diabaikan, tetap melihat laporannya sendiri');

  // ---------------------------------------------------------------- pindah BA & nonaktif
  await env.api(adm, 'pdc/live/pengaturan/simpan_ba', { akun_id: A1, user_id: BA2, berlaku_sejak: env.today() });
  await ba.goto(B + '/pdc/live?bulan=' + M);
  ok(await ba.locator('[data-live-add]').count() === 0 && await ba.locator('[data-live-session]').count() === 2,
    'Akun dipindah ke BA lain hari ini: BA lama tanpa tombol Lapor, laporan lamanya tetap miliknya');
  r = await env.api(ba, 'pdc/live/simpan', Object.assign({}, base, { mulai: `${d(13)}T09:00` }));
  ok(r.ok, 'BA lama masih bisa melapor sesi tanggal saat ia memegang akun (berlaku sejak = penilaian per tanggal)');
  await env.api(adm, 'pdc/live/pengaturan/simpan_akun', { id: A2, platform: 'tiktok', nama_toko: 'TOKO MITRA UJI', pemilik: 'primaderma', aktif: '' });
  r = await env.api(ba2, 'pdc/live/simpan', Object.assign({}, base, { akun_id: A2 }));
  ok(!r.ok && r.errors.akun_id && sql(`SELECT aktif FROM pdc_live_accounts WHERE id = ${A2}`) === '0', 'Akun nonaktif tidak bisa dilapori');

  // ---------------------------------------------------------------- aksesibilitas
  const pages = [['ba2.pdc', '/pdc/live'], ['ba.pdc', '/pdc/live?bulan=' + M], ['spv.pdc', '/pdc/live?bulan=' + M],
    ['spv.pdc', `/pdc/live?ba=${BA}&bulan=${M}`], ['adm.pdc', '/pdc/live/pengaturan']];
  for (const [u, url] of pages) {
    const phone = await login(u + '@primaderma.id', { width: 390, height: 844 });
    await phone.goto(B + url);
    await phone.evaluate(AXE);
    const v = await phone.evaluate(async () => (await axe.run('main', { runOnly: ['wcag2a', 'wcag2aa'] })).violations.map(x => x.id));
    ok(v.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `axe + tanpa geser horizontal (HP) ${u} ${url}: ` + (v.join(', ') || '0 pelanggaran'));
    await phone.context().close();
  }
  ok(errors.length === 0, 'Tanpa galat JavaScript' + (errors.length ? ': ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

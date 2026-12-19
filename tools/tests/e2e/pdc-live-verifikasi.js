// Live selling BA PDC — Tahap 2b verifikasi bulanan (migrasi 086, docs/keputusan/2026-12-18-live-selling-pdc.md §4.7): BA mengajukan
// bulannya setelah tanggal kunci & semua ekspor akunnya terunggah; selama diajukan / disetujui laporan harian & ekspor bulan itu
// terkunci. Supervisor menyetujui atau mengembalikan (catatan wajib), Admin PDC membuka kunci (catatan wajib). Halaman tim menampilkan
// omzet final per BA + status, rekap Excel, durasi TikTok memakai durasi ekspor, dan notifikasi. Data rekaan — bukan file toko asli.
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
  const clickReload = async (p, sel) => Promise.all([p.waitForNavigation(), p.click(sel)]);
  const call = (p, url, data) => p.evaluate(([u, d]) => api(u, d), [url, data]);
  const up = (p, data, csv) => p.evaluate(async ([d, c]) => {
    d.berkas = new File([c], 'ekspor.csv', { type: 'text/csv' });
    return api('pdc/live/ekspor/unggah', d);
  }, [data, csv]);
  const review = (p, data) => call(p, 'pdc/live/verifikasi/simpan', data);
  const reviews = (where = '1') => +sql(`SELECT COUNT(*) FROM pdc_live_reviews WHERE ${where}`);
  const notif = (p, key) => p.locator(`#notif-menu [data-notif-key="${key}"]`);
  const group = async (p, key) => (await notif(p, key).count()) ? notif(p, key).evaluate(a => a.closest('[data-notif-group]').dataset.notifGroup) : '-';

  // ---------------------------------------------------------------- migrasi 086 & data awal
  ok(sql("SHOW TABLES LIKE 'pdc_live_reviews'") === 'pdc_live_reviews', 'Migrasi 086: tabel riwayat verifikasi');
  const KOTA = sql('SELECT id FROM cities ORDER BY id LIMIT 1');
  for (const [u, role] of [['ba.pdc', 'ba_pdc'], ['ba2.pdc', 'ba_pdc'], ['spv.pdc', 'supervisor_pdc'], ['adm.pdc', 'admin_pdc']]) {
    sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
      SELECT 'UJI ${u.toUpperCase()}', '${u}@primaderma.id', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), ${KOTA}, 1, 0, NOW()
      FROM users WHERE email = 'rina.admin@primaderma.id'`);
  }
  const uid = u => sql(`SELECT id FROM users WHERE email = '${u}@primaderma.id'`);
  const BA = uid('ba.pdc'), BA2 = uid('ba2.pdc'), ADM = uid('adm.pdc');
  const M = env.month(-2), d = n => `${M}-${String(n).padStart(2, '0')}`;   // dua bulan lalu: tanggal kunci pasti sudah lewat
  const last = new Date(Date.UTC(+M.slice(0, 4), +M.slice(5, 7), 0)).getUTCDate();
  const acc = (platform, toko, userId) => {
    sql(`INSERT INTO pdc_live_accounts (platform, nama_toko, pemilik, shopee_user_id, aktif, dibuat_pada)
      VALUES ('${platform}', '${toko}', 'primaderma', ${userId ? `'${userId}'` : 'NULL'}, 1, NOW())`);
    return sql(`SELECT id FROM pdc_live_accounts WHERE platform = '${platform}' AND nama_toko = '${toko}'`);
  };
  const AS = acc('shopee', 'SHOPEE UJI', '9900000001'), AT = acc('tiktok', 'TIKTOK UJI'), AN = acc('tiktok', 'TIKTOK TANPA BA');
  for (const a of [AS, AT]) sql(`INSERT INTO pdc_live_hosts (akun_id, user_id, berlaku_sejak, dibuat_pada) VALUES (${a}, ${BA}, '${d(1)}', NOW())`);
  const report = (a, mulai, secs) => sql(`INSERT INTO pdc_live_sessions (akun_id, user_id, mulai, durasi_detik, foto, dibuat_pada)
    VALUES (${a}, ${BA}, '${mulai}', ${secs}, 'live/00000000-0000-4000-8000-000000000000.webp', NOW())`);
  report(AT, `${d(2)} 10:00:00`, 3300); report(AT, `${d(5)} 20:05:00`, 5400);
  report(AS, `${d(3)} 19:00:00`, 3600); report(AS, `${d(4)} 19:00:00`, 3600);
  const S1 = sql(`SELECT id FROM pdc_live_sessions WHERE akun_id = ${AT} AND mulai = '${d(2)} 10:00:00'`);

  const ttHead = 'Room ID,Room Title,Start Time,End Time,Duration,Attributed GMV,Attributed items sold,Attributed orders,Attributed SKU orders,'
    + 'Customers,AOV,Views,Impressions,New followers,Comments,Shares\n';
  const ttRow = (room, mulai, selesai, gmv) => `${room},Live uji,${mulai},${selesai},1h00m,"${gmv}",2,2,2,2,Rp0.00,100,500,1,3,0\n`;
  const ttFile = rows => `${M}-01 ~ ${M}-${last},,,,\n,,,\n` + ttHead + rows;
  const tiktok = ttFile(ttRow('3000000000000000001', `${d(2)} 10:00:00`, `${d(2)} 11:00:30`, 'Rp75,400.00')
    + ttRow('3000000000000000002', `${d(5)} 20:00:00`, `${d(5)} 21:30:00`, 'Rp1,234,567.50')
    + ttRow('3000000000000000003', `${d(7)} 19:00:00`, `${d(7)} 19:30:00`, 'Rp1,000.00'));
  const dmy = s => s.split('-').reverse().join('-');
  const shopee = ',,Transaksi – Tinjauan,,,\nPeriode Data,User Id,Penjualan(Pesanan Dibuat),Penjualan(Pesanan Siap Dikirim),'
    + 'Pesanan(Pesanan Siap Dikirim),Produk Terjual(Pesanan Siap Dikirim),Jumlah Livestream,Jumlah Durasi Livestream,Penonton,Komentar,'
    + `Tambah ke Keranjang\n${dmy(d(1))} - ${dmy(d(last))},9900000001,Rp2.500.000,Rp2.100.000,18,22,2,2j0m0d,1.250,-,300\n`;

  // ---------------------------------------------------------------- belum bisa diajukan
  const ba = await login('ba.pdc@primaderma.id');
  await ba.goto(B + '/pdc/live');
  ok(await ba.locator('[data-live-review]').count() === 0, 'Bulan berjalan: tanpa kartu verifikasi');
  await ba.goto(B + '/pdc/live?bulan=' + M);
  ok(await ba.$eval('[data-live-review]', e => e.dataset.liveReview) === 'terbuka' && await ba.locator('[data-review-action]').count() === 0
    && /SHOPEE UJI, TIKTOK UJI/.test(await text(ba, '[data-live-review-hint]')),
    'Bulan lalu: "Belum diajukan", tombol Ajukan belum muncul — ekspor akun yang belum diunggah disebut');
  let r = await review(ba, { aksi: 'ajukan', bulan: M });
  const r2 = await review(ba, { aksi: 'ajukan', bulan: env.month(0) });
  ok(!r.ok && /Unggah dulu ekspor .*SHOPEE UJI, TIKTOK UJI/.test(r.message) && !r2.ok && /sudah lewat/.test(r2.message) && reviews() === 0,
    'Ajukan ditolak: ekspor belum lengkap, bulan berjalan');
  r = await up(ba, { akun_id: AT, bulan: M, simpan: 1 }, tiktok);
  const r3 = await up(ba, { akun_id: AS, bulan: M, simpan: 1 }, shopee);
  ok(r.ok && r3.ok, 'Ekspor TikTok & Shopee diunggah');

  // ---------------------------------------------------------------- durasi ekspor TikTok
  await ba.goto(B + '/pdc/live?bulan=' + M);
  ok(await text(ba, `[data-live-day="${d(2)}"] [data-live-day-total]`) === '1j 00m'
    && await text(ba, `[data-live-session="${S1}"] [data-live-export-duration]`) === 'Ekspor: 1j 00m'
    && await ba.locator('[data-live-export-duration]').count() === 1,
    'Sesi TikTok yang cocok: total harian memakai durasi ekspor (55m → 1j 00m), durasi ekspor tampil di bawah durasi laporan');

  // ---------------------------------------------------------------- ajukan → terkunci
  await ba.click('[data-review-action="ajukan"]');
  await ba.waitForSelector('#review-modal:not(.hidden)');
  await ba.fill('#rv-catatan', 'Sudah lengkap');
  await clickReload(ba, '[data-review-form] button[type=submit]');
  const P1 = sql(`SELECT pada FROM pdc_live_reviews WHERE user_id = ${BA} ORDER BY id DESC LIMIT 1`);
  ok(await ba.$eval('[data-live-review]', e => e.dataset.liveReview) === 'diajukan'
    && sql(`SELECT CONCAT(aksi, '|', bulan, '|', catatan, '|', oleh) FROM pdc_live_reviews WHERE user_id = ${BA}`) === `ajukan|${M}|Sudah lengkap|${BA}`
    && await ba.locator('[data-live-review-history] li').count() === 1, 'Ajukan lewat UI: status "Menunggu verifikasi", riwayat tercatat');
  ok(await ba.locator('[data-live-edit], [data-live-delete], [data-live-export-upload], [data-review-action]').count() === 0,
    'Terkunci: tombol Ubah, Hapus, Unggah ekspor & Ajukan hilang');
  const edit = { id: S1, akun_id: AT, mulai: `${d(2)}T10:00`, jam: 1, menit: 0, detik: 0 };
  const lock = [await call(ba, 'pdc/live/simpan', edit), await call(ba, 'pdc/live/hapus', { id: S1 }),
    await call(ba, 'pdc/live/simpan', Object.assign({}, edit, { id: 0, mulai: `${d(9)}T10:00` })),
    await up(ba, { akun_id: AT, bulan: M, simpan: 1 }, tiktok), await review(ba, { aksi: 'ajukan', bulan: M })];
  ok(lock.every(x => !x.ok) && lock.slice(0, 4).every(x => /terkunci/.test(x.message)) && /berstatus/.test(lock[4].message)
    && +sql(`SELECT durasi_detik FROM pdc_live_sessions WHERE id = ${S1}`) === 3300,
    'Server menolak ubah, hapus, tambah laporan & unggah ekspor di bulan terkunci; ajukan dua kali ditolak');
  r = await review(ba, { aksi: 'setujui', ba: BA, bulan: M });
  ok(!r.ok && /izin/.test(r.message), 'BA tidak bisa menyetujui (izin pdc.live_verify)');

  // ---------------------------------------------------------------- Supervisor: notifikasi, kembalikan
  const spv = await login('spv.pdc@primaderma.id');
  const kWait = `live-ajukan:${BA}:${M}:${P1}`;
  ok(await group(spv, kWait) === 'aksi' && /UJI BA\.PDC .*menunggu verifikasi/.test(await notif(spv, kWait).textContent()),
    'Notifikasi Supervisor: bulan BA menunggu verifikasi (Perlu tindakan)');
  await spv.goto(B + `/pdc/live?ba=${BA}&bulan=${M}`);
  ok(await spv.locator('[data-review-action="setujui"]').count() === 1 && await spv.locator('[data-review-action="kembalikan"]').count() === 1
    && await spv.locator('[data-review-action="buka"]').count() === 0, 'Supervisor di halaman BA: tombol Setujui & Kembalikan');
  r = await review(spv, { aksi: 'kembalikan', ba: BA, bulan: M });
  ok(!r.ok && r.errors && r.errors.catatan, 'Kembalikan tanpa catatan ditolak');
  await spv.click('[data-review-action="kembalikan"]');
  await spv.waitForSelector('#review-modal:not(.hidden)');
  await spv.fill('#rv-catatan', 'Sesi tanggal 7 belum dilaporkan');
  await clickReload(spv, '[data-review-form] button[type=submit]');
  ok(await spv.$eval('[data-live-review]', e => e.dataset.liveReview) === 'dikembalikan' && await notif(spv, kWait).count() === 0,
    'Dikembalikan lewat UI; notifikasi Supervisor hilang');
  const R2 = sql(`SELECT id FROM pdc_live_reviews WHERE aksi = 'kembalikan'`);
  await ba.goto(B + '/pdc/live?bulan=' + M);
  ok(await group(ba, `live-review:${R2}`) === 'aksi' && /dikembalikan oleh UJI SPV\.PDC: Sesi tanggal 7/.test(await notif(ba, `live-review:${R2}`).textContent())
    && await ba.locator('[data-live-edit]').count() === 4 && await ba.locator('[data-review-action="ajukan"]').count() === 1,
    'BA: notifikasi "dikembalikan" + catatan; laporan bisa diubah lagi & bisa diajukan ulang');

  // ---------------------------------------------------------------- ajukan lagi → setujui → buka kunci
  r = await review(ba, { aksi: 'ajukan', bulan: M });
  const r4 = await review(spv, { aksi: 'setujui', ba: BA, bulan: M });
  const R3 = sql(`SELECT id FROM pdc_live_reviews WHERE aksi = 'setujui'`);
  await ba.goto(B + '/pdc/live?bulan=' + M);
  ok(r.ok && r4.ok && await ba.$eval('[data-live-review]', e => e.dataset.liveReview) === 'disetujui' && await group(ba, `live-review:${R3}`) === 'info'
    && await ba.locator('[data-live-review-history] li').count() === 4, 'Ajukan ulang lalu disetujui; BA mendapat notifikasi Informasi; riwayat 4 aksi');
  r = await review(spv, { aksi: 'buka', ba: BA, bulan: M });
  ok(!r.ok && /izin/.test(r.message), 'Supervisor tidak bisa membuka kunci (khusus pdc.live_settings)');
  const adm = await login('adm.pdc@primaderma.id');
  r = await review(adm, { aksi: 'setujui', ba: ADM, bulan: M });
  const r5 = await review(adm, { aksi: 'buka', ba: BA, bulan: M });
  ok(!r.ok && /sendiri/.test(r.message) && !r5.ok && r5.errors.catatan, 'Tidak bisa memverifikasi bulan sendiri; buka kunci wajib catatan');
  await adm.goto(B + `/pdc/live?ba=${BA}&bulan=${M}`);
  await adm.click('[data-review-action="buka"]');
  await adm.waitForSelector('#review-modal:not(.hidden)');
  await adm.fill('#rv-catatan', 'Koreksi omzet');
  await clickReload(adm, '[data-review-form] button[type=submit]');
  ok(await adm.$eval('[data-live-review]', e => e.dataset.liveReview) === 'terbuka' && await adm.locator('[data-live-export-upload]').count() === 2,
    'Admin PDC membuka kunci lewat UI: status kembali "Belum diajukan", unggah ekspor terbuka lagi');
  r = await review(adm, { aksi: 'setujui', ba: BA, bulan: M });
  ok(!r.ok && /berstatus/.test(r.message) && reviews(`user_id = ${BA}`) === 5, 'Setujui bulan yang belum diajukan ditolak (status tidak sesuai)');

  // ---------------------------------------------------------------- halaman tim & rekap Excel
  r = await up(adm, { akun_id: AN, bulan: M, simpan: 1 }, ttFile(ttRow('3000000000000000009', `${d(10)} 10:00:00`, `${d(10)} 11:00:00`, 'Rp5,000.00')));
  await review(ba, { aksi: 'ajukan', bulan: M });
  await spv.goto(B + '/pdc/live?bulan=' + M);
  ok(r.ok && await text(spv, `[data-live-ba="${BA}"] [data-live-ba-final]`) === 'Rp 3.410.968'
    && await spv.$eval(`[data-live-ba="${BA}"] [data-live-ba-status]`, e => e.dataset.liveBaStatus) === 'diajukan'
    && await text(spv, `[data-live-ba="${BA2}"] [data-live-ba-final]`) === '—'
    && await spv.$eval(`[data-live-ba="${BA2}"] [data-live-ba-status]`, e => e.dataset.liveBaStatus) === 'terbuka',
    'Tim bulan lalu: omzet final per BA (TikTok GMV + Shopee Siap Dikirim) & status verifikasi');
  ok(/Rp 5\.000 \(TIKTOK TANPA BA\)/.test(await text(spv, '[data-live-no-ba]')), 'Omzet final tanpa BA penanggung jawab diberi peringatan');
  await spv.goto(B + '/pdc/live');
  ok(await spv.locator('[data-live-ba-final]').count() === 0 && await spv.locator('[data-live-recap]').count() === 1,
    'Bulan berjalan: tanpa kolom omzet final & status; tombol Unduh Excel tetap ada');
  const xl = await spv.request.get(B + '/pdc/live/rekap?bulan=' + M);
  const xlBa = await ba.request.get(B + '/pdc/live/rekap?bulan=' + M);
  ok(xl.status() === 200 && /spreadsheetml/.test(xl.headers()['content-type']) && new RegExp(`rekap-live-${M}`).test(xl.headers()['content-disposition'])
    && xlBa.status() === 403, 'Rekap Excel per BA untuk Supervisor; BA ditolak');

  // ---------------------------------------------------------------- aksesibilitas
  const pages = [['ba.pdc', '/pdc/live?bulan=' + M], ['spv.pdc', `/pdc/live?ba=${BA}&bulan=${M}`], ['spv.pdc', '/pdc/live?bulan=' + M]];
  for (const [u, url] of pages) {
    const phone = await login(u + '@primaderma.id', { width: 390, height: 844 });
    await phone.goto(B + url);
    await phone.evaluate(AXE);
    const v = await phone.evaluate(async () => (await axe.run('main', { runOnly: ['wcag2a', 'wcag2aa'] })).violations.map(x => x.id));
    ok(v.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
      `axe + tanpa geser horizontal (HP) ${u} ${url}: ` + (v.join(', ') || '0 pelanggaran'));
    await phone.context().close();
  }
  ok(errors.length === 0, 'Tanpa galat JavaScript' + (errors.length ? ': ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

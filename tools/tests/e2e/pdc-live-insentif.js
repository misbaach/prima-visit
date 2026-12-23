// Live selling BA PDC — Tahap 3 insentif (migrasi 097, docs/keputusan/2026-12-18-live-selling-pdc.md §13): Admin PDC mengatur rumus
// insentif yang berlaku sejak bulan tertentu (persen omzet final per platform, rupiah per jam live, bonus bertingkat). Sebelum
// disetujui insentif tampil sebagai perkiraan; saat disetujui angka & rumusnya dibekukan, perubahan rumus tidak mengubahnya; buka
// kunci menghitung ulang. Kolom insentif di halaman tim, kartu di halaman BA, dan rekap Excel. Data rekaan — bukan file toko asli.
const fs = require('fs');
const { execSync } = require('child_process');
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
  const saveRule = (p, data) => call(p, 'pdc/live/pengaturan/simpan_rumus', data);
  const status = async (p, ba) => p.$eval(`[data-live-ba="${ba}"] [data-live-ba-incentive]`, e => e.dataset.liveBaIncentive);

  // ---------------------------------------------------------------- migrasi 097 & data awal
  ok(sql("SHOW TABLES LIKE 'pdc_live_incentive%'").split('\n').length === 2, 'Migrasi 097: tabel rumus & insentif beku');
  const KOTA = sql('SELECT id FROM cities ORDER BY id LIMIT 1');
  for (const [u, role] of [['ba.pdc', 'ba_pdc'], ['ba2.pdc', 'ba_pdc'], ['spv.pdc', 'supervisor_pdc'], ['adm.pdc', 'admin_pdc']]) {
    sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
      SELECT 'UJI ${u.toUpperCase()}', '${u}@primaderma.id', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), ${KOTA}, 1, 0, NOW()
      FROM users WHERE email = 'rina.admin@primaderma.id'`);
  }
  const uid = u => sql(`SELECT id FROM users WHERE email = '${u}@primaderma.id'`);
  const BA = uid('ba.pdc'), BA2 = uid('ba2.pdc');
  const M = env.month(-2), PREV = env.month(-3), d = n => `${M}-${String(n).padStart(2, '0')}`;
  const last = new Date(Date.UTC(+M.slice(0, 4), +M.slice(5, 7), 0)).getUTCDate();
  const acc = (platform, toko, userId) => {
    sql(`INSERT INTO pdc_live_accounts (platform, nama_toko, pemilik, shopee_user_id, aktif, dibuat_pada)
      VALUES ('${platform}', '${toko}', 'primaderma', ${userId ? `'${userId}'` : 'NULL'}, 1, NOW())`);
    return sql(`SELECT id FROM pdc_live_accounts WHERE platform = '${platform}' AND nama_toko = '${toko}'`);
  };
  const AS = acc('shopee', 'SHOPEE UJI', '9900000001'), AT = acc('tiktok', 'TIKTOK UJI');
  for (const a of [AS, AT]) sql(`INSERT INTO pdc_live_hosts (akun_id, user_id, berlaku_sejak, dibuat_pada) VALUES (${a}, ${BA}, '${d(1)}', NOW())`);
  const report = (a, mulai, secs) => sql(`INSERT INTO pdc_live_sessions (akun_id, user_id, mulai, durasi_detik, foto, dibuat_pada)
    VALUES (${a}, ${BA}, '${mulai}', ${secs}, 'live/00000000-0000-4000-8000-000000000000.webp', NOW())`);
  report(AT, `${d(2)} 10:00:00`, 3600); report(AT, `${d(5)} 20:00:00`, 5400);
  report(AS, `${d(3)} 19:00:00`, 3600); report(AS, `${d(4)} 19:00:00`, 1800);   // total 4 jam

  const ttHead = 'Room ID,Room Title,Start Time,End Time,Duration,Attributed GMV,Attributed items sold,Attributed orders,Attributed SKU orders,'
    + 'Customers,AOV,Views,Impressions,New followers,Comments,Shares\n';
  const ttRow = (room, mulai, selesai, gmv) => `${room},Live uji,${mulai},${selesai},1h00m,"${gmv}",2,2,2,2,Rp0.00,100,500,1,3,0\n`;
  const tiktok = `${M}-01 ~ ${M}-${last},,,,\n,,,\n` + ttHead
    + ttRow('3000000000000000001', `${d(2)} 10:00:00`, `${d(2)} 11:00:00`, 'Rp1,000,000.00')
    + ttRow('3000000000000000002', `${d(5)} 20:00:00`, `${d(5)} 21:30:00`, 'Rp500,000.00');
  const dmy = s => s.split('-').reverse().join('-');
  const shopee = ',,Transaksi – Tinjauan,,,\nPeriode Data,User Id,Penjualan(Pesanan Dibuat),Penjualan(Pesanan Siap Dikirim),'
    + 'Pesanan(Pesanan Siap Dikirim),Produk Terjual(Pesanan Siap Dikirim),Jumlah Livestream,Jumlah Durasi Livestream,Penonton,Komentar,'
    + `Tambah ke Keranjang\n${dmy(d(1))} - ${dmy(d(last))},9900000001,Rp2.300.000,Rp2.000.000,18,22,2,1j30m0d,1.250,-,300\n`;
  const ba = await login('ba.pdc@primaderma.id');
  const r0 = [await up(ba, { akun_id: AT, bulan: M, simpan: 1 }, tiktok), await up(ba, { akun_id: AS, bulan: M, simpan: 1 }, shopee)];
  ok(r0.every(x => x.ok), 'Ekspor rekaan TikTok (Rp 1,5 jt) & Shopee (Rp 2 jt) diunggah');

  // ---------------------------------------------------------------- belum ada rumus
  const spv = await login('spv.pdc@primaderma.id');
  await spv.goto(B + '/pdc/live?bulan=' + M);
  ok(await status(spv, BA) === 'tanpa' && /Belum ada rumus/.test(await text(spv, `[data-live-ba="${BA}"] [data-live-ba-incentive]`)),
    'Tim bulan lalu tanpa rumus: kolom Insentif "Belum ada rumus"');
  await ba.goto(B + '/pdc/live?bulan=' + M);
  ok(await ba.$eval('[data-live-incentive]', e => e.dataset.liveIncentive) === 'tanpa' && await ba.locator('[data-live-incentive-lines]').count() === 0,
    'Kartu insentif BA: "Belum ada rumus", tanpa rincian');
  await ba.goto(B + '/pdc/live');
  ok(await ba.locator('[data-live-incentive]').count() === 0, 'Bulan berjalan: tanpa kartu insentif');
  let r = await saveRule(spv, { berlaku_sejak: PREV, persen_shopee: 1, persen_tiktok: 1 });
  ok(!r.ok && /izin/.test(r.message), 'Supervisor tidak bisa mengatur rumus (pdc.live_settings)');

  // ---------------------------------------------------------------- Admin PDC: tambah rumus lewat UI
  const adm = await login('adm.pdc@primaderma.id');
  await adm.goto(B + '/pdc/live/pengaturan');
  ok(/Belum ada rumus insentif/.test(await text(adm, '[aria-labelledby="live-rules-title"]')), 'Pengaturan: bagian Rumus insentif masih kosong');
  await adm.click('[data-live-rule-add]');
  await adm.waitForSelector('#live-rule:not(.hidden)');
  ok(await adm.inputValue('#lr-sejak') === env.month(0), 'Modal tambah rumus: berlaku sejak terisi bulan ini');
  await adm.fill('#lr-sejak', PREV);
  await adm.fill('[name="persen_shopee"]', '2'); await adm.fill('[name="persen_tiktok"]', '3');
  await adm.fill('[name="rp_per_jam"]', '10.000');
  await adm.fill('[name="tingkat[0][min]"]', '5.000.000'); await adm.fill('[name="tingkat[0][persen]"]', '2');
  await adm.fill('[name="tingkat[1][min]"]', '3000000'); await adm.fill('[name="tingkat[1][persen]"]', '1');
  await adm.fill('#lr-catatan', 'Rumus uji');
  await clickReload(adm, '[data-live-rule-form] button[type=submit]');
  const RULE = sql(`SELECT id FROM pdc_live_incentive_rules WHERE berlaku_sejak = '${PREV}'`);
  ok(sql(`SELECT CONCAT(persen_shopee, '|', persen_tiktok, '|', rp_per_jam, '|', tingkat, '|', catatan) FROM pdc_live_incentive_rules`)
    === '2.00|3.00|10000|[{"min":3000000,"persen":1},{"min":5000000,"persen":2}]|Rumus uji',
    'Rumus tersimpan: titik ribuan dibuang, tingkat diurutkan menurut batas omzet');
  ok(await adm.locator(`[data-live-rule="${RULE}"] [data-live-rule-current]`).count() === 1
    && /Shopee 2% · TikTok 3%/.test(await text(adm, `[data-live-rule="${RULE}"]`)) && /≥ Rp 3\.000\.000 → \+1%/.test(await text(adm, `[data-live-rule="${RULE}"]`)),
    'Daftar rumus: "Berlaku sekarang", persen & tingkat tampil');

  // ---------------------------------------------------------------- validasi
  const bad = [await saveRule(adm, { berlaku_sejak: M, persen_shopee: '101', persen_tiktok: '1' }),
    await saveRule(adm, { berlaku_sejak: M, persen_shopee: '1', persen_tiktok: '1', 'tingkat[0][min]': '1000' }),
    await saveRule(adm, { berlaku_sejak: M, persen_shopee: '1', persen_tiktok: '1', 'tingkat[0][min]': '1000', 'tingkat[0][persen]': '1',
      'tingkat[1][min]': '1.000', 'tingkat[1][persen]': '2' }),
    await saveRule(adm, { berlaku_sejak: PREV, persen_shopee: '1', persen_tiktok: '1' }),
    await saveRule(adm, { berlaku_sejak: '2026-13', persen_shopee: '1', persen_tiktok: '1' })];
  ok(bad.every(x => !x.ok) && bad[0].errors.persen_shopee && bad[1].errors['tingkat[0][persen]'] && bad[2].errors['tingkat[1][min]']
    && bad[3].errors.berlaku_sejak && bad[4].errors.berlaku_sejak && +sql('SELECT COUNT(*) FROM pdc_live_incentive_rules') === 1,
    'Ditolak: persen > 100, tingkat tanpa persen, batas tingkat ganda, bulan yang sudah punya rumus, bulan tidak sah');

  // ---------------------------------------------------------------- perkiraan
  // Shopee 2 jt × 2% = 40.000; TikTok 1,5 jt × 3% = 45.000; total 3,5 jt ≥ 3 jt → +1% = 35.000; 4 jam × 10.000 = 40.000
  await ba.goto(B + '/pdc/live?bulan=' + M);
  const lines = async (p) => Promise.all(['omzet', 'tingkat', 'jam', 'total'].map(k => text(p, `[data-incentive="${k}"]`)));
  ok(await ba.$eval('[data-live-incentive]', e => e.dataset.liveIncentive) === 'perkiraan'
    && (await lines(ba)).join('|') === 'Rp 85.000|Rp 35.000|Rp 40.000|Rp 160.000',
    'Kartu insentif BA (perkiraan): persen omzet 85.000 + bonus tingkat 35.000 + jam live 40.000 = Rp 160.000');
  ok(/≥ Rp 3\.000\.000 → tambahan 1%/.test(await text(ba, '[data-live-incentive-lines]')) && /tidak memotong insentif/.test(await text(ba, '[data-live-incentive]')),
    'Rincian: tingkat yang tercapai disebut; durasi kurang tidak memotong insentif');
  await spv.goto(B + '/pdc/live?bulan=' + M);
  ok(await status(spv, BA) === 'perkiraan' && /Rp 160\.000 Perkiraan/.test(await text(spv, `[data-live-ba="${BA}"] [data-live-ba-incentive]`))
    && /Rp 0/.test(await text(spv, `[data-live-ba="${BA2}"] [data-live-ba-incentive]`)), 'Tim: insentif perkiraan per BA');

  // ---------------------------------------------------------------- setujui → beku
  r = await review(ba, { aksi: 'ajukan', bulan: M });
  const r2 = await review(spv, { aksi: 'setujui', ba: BA, bulan: M });
  ok(r.ok && r2.ok && sql(`SELECT CONCAT(aturan_id, '|', insentif_omzet, '|', insentif_tingkat, '|', insentif_jam, '|', insentif_total, '|', detik)
    FROM pdc_live_incentives WHERE user_id = ${BA} AND bulan = '${M}'`) === `${RULE}|85000|35000|40000|160000|14400`,
    'Disetujui: insentif dibekukan bersama rumusnya (160.000, 4 jam)');
  r = await saveRule(adm, { id: RULE, berlaku_sejak: PREV, persen_shopee: '2,5', persen_tiktok: '3', rp_per_jam: '20000' });
  const r3 = await saveRule(adm, { berlaku_sejak: M, persen_shopee: '10', persen_tiktok: '10' });
  await ba.goto(B + '/pdc/live?bulan=' + M);
  ok(r.ok && r3.ok && sql(`SELECT persen_shopee FROM pdc_live_incentive_rules WHERE id = ${RULE}`) === '2.50'
    && await ba.$eval('[data-live-incentive]', e => e.dataset.liveIncentive) === 'final' && (await lines(ba))[3] === 'Rp 160.000',
    'Rumus diubah (koma diterima) & rumus baru untuk bulan itu ditambah: bulan yang disetujui tetap Rp 160.000 (Final)');
  await spv.goto(B + '/pdc/live?bulan=' + M);
  ok(await status(spv, BA) === 'final' && await text(spv, `[data-live-ba="${BA}"] [data-live-ba-incentive]`) === 'Rp 160.000',
    'Tim: insentif BA yang disetujui tanpa label Perkiraan');

  // ---------------------------------------------------------------- rekap Excel
  const res = await spv.request.get(B + '/pdc/live/rekap?bulan=' + M);
  const f = env.out('rekap_live_' + Date.now() + '.xlsx');
  fs.writeFileSync(f, await res.body());
  const x = JSON.parse(execSync(JSON.stringify(env.PHP) + ' ' + JSON.stringify(env.XLSX_DUMP) + ' ' + JSON.stringify(f)).toString());
  fs.unlinkSync(f);
  const row = x.rows.find(c => c[1] === 'UJI BA.PDC') || [];
  ok(res.status() === 200 && x.header.slice(12).join('|') === 'Status insentif|Rumus berlaku sejak|Insentif omzet|Bonus tingkat|Insentif jam live|Insentif total'
    && row[12] === 'Final' && +row[14] === 85000 && +row[15] === 35000 && +row[16] === 40000 && +row[17] === 160000,
    'Rekap Excel: 6 kolom insentif, baris BA berisi angka beku — ' + JSON.stringify(row.slice(12)));

  // ---------------------------------------------------------------- buka kunci → dihitung ulang
  r = await review(adm, { aksi: 'buka', ba: BA, bulan: M, catatan: 'Koreksi rumus' });
  await ba.goto(B + '/pdc/live?bulan=' + M);
  // rumus terbaru untuk bulan itu: 10% × 3,5 jt = 350.000, tanpa tingkat & tanpa per jam
  ok(r.ok && +sql(`SELECT COUNT(*) FROM pdc_live_incentives WHERE user_id = ${BA}`) === 0
    && await ba.$eval('[data-live-incentive]', e => e.dataset.liveIncentive) === 'perkiraan'
    && await text(ba, '[data-incentive="total"]') === 'Rp 350.000' && await ba.locator('[data-incentive="jam"]').count() === 0, 'Buka kunci: insentif beku dihapus, perkiraan memakai rumus terbaru (Rp 350.000)');

  // ---------------------------------------------------------------- hapus rumus
  const NEW = sql(`SELECT id FROM pdc_live_incentive_rules WHERE berlaku_sejak = '${M}'`);
  await adm.goto(B + '/pdc/live/pengaturan');
  await adm.click(`[data-live-rule="${NEW}"] [data-live-rule-delete]`);
  await adm.waitForSelector('#confirm-modal:not(.hidden)');
  await clickReload(adm, '[data-confirm-accept]');
  await ba.goto(B + '/pdc/live?bulan=' + M);
  // rumus yang diubah lewat API tanpa tingkat: 2 jt × 2,5% + 1,5 jt × 3% = 95.000; 4 jam × 20.000 = 80.000
  ok(+sql('SELECT COUNT(*) FROM pdc_live_incentive_rules') === 1 && await text(ba, '[data-incentive="total"]') === 'Rp 175.000'
    && await ba.locator('[data-incentive="tingkat"]').count() === 0,
    'Hapus rumus bulan itu: kembali ke rumus sebelumnya (2,5% · 3% · Rp 20.000/jam, tingkat dihapus → Rp 175.000)');

  // ---------------------------------------------------------------- aksesibilitas
  const pages = [['ba.pdc', '/pdc/live?bulan=' + M], ['spv.pdc', '/pdc/live?bulan=' + M], ['adm.pdc', '/pdc/live/pengaturan']];
  for (const [u, url] of pages) {
    const phone = await login(u + '@primaderma.id', { width: 390, height: 844 });
    await phone.goto(B + url);
    if (u === 'adm.pdc') { await phone.click('[data-live-rule-add]'); await phone.waitForSelector('#live-rule:not(.hidden)'); }
    await phone.evaluate(AXE);
    const ctx = u === 'adm.pdc' ? { include: [['main'], ['#live-rule']] } : 'main';
    const v = await phone.evaluate(async c => (await axe.run(c, { runOnly: ['wcag2a', 'wcag2aa'] })).violations.map(x => x.id), ctx);
    ok(v.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
      `axe + tanpa geser horizontal (HP) ${u} ${url}: ` + (v.join(', ') || '0 pelanggaran'));
    await phone.context().close();
  }
  ok(errors.length === 0, 'Tanpa galat JavaScript' + (errors.length ? ': ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

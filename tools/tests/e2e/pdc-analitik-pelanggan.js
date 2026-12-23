// Analitik Primaderma Center — tab Pelanggan / retensi (/pdc/analitik/pelanggan, tanpa migrasi, keputusan 23 Des 2026 —
// docs/keputusan/2026-12-23-kampanye-retensi-pdc.md): pelanggan baru & kembali di periode, kohort bulan belanja pertama
// (kembali ≤ 30/60/90 hari hanya dari yang jendelanya sudah lewat), nilai menurut frekuensi, perpindahan segmen awal → akhir
// periode. Izin pdc.sales. Tanggal relatif terhadap hari ini; order & nomor fiktif (DB uji).
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

const DARI = env.today(-15);
const U = `/pdc/analitik/pelanggan?periode=pilih&dari=${DARI}&sampai=${env.today()}`;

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

  // ---------------------------------------------------------------- toko PDC, akun PDC & riwayat belanja fiktif
  const rina = await login('rina.admin@primaderma.id');
  const KOTA = sql('SELECT id FROM cities ORDER BY id LIMIT 1');
  await env.api(rina, 'pdc/simpan_toko', { nama_toko: 'Primaderma Center', kode: 'PDC', kota_id: KOTA,
    retailer_id: sql('SELECT id FROM retailers ORDER BY id LIMIT 1') });
  const PDC = sql("SELECT id FROM stores WHERE unit = 'pdc'");
  for (const [email, role] of [['ba.pdc@primaderma.id', 'ba_pdc'], ['spv.pdc@primaderma.id', 'supervisor_pdc']]) {
    sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
      SELECT 'UJI ${role}', '${email}', kata_sandi, (SELECT id FROM roles WHERE kode = '${role}'), ${KOTA}, 1, 0, NOW() FROM users WHERE email = 'rina.admin@primaderma.id'`);
  }
  const [CA, CB, CC, CD, CE, CF] = sql('SELECT id FROM customers WHERE kode IS NOT NULL ORDER BY id LIMIT 6').split(/\r?\n/);
  let id = 85000;
  const buy = (customer, daysAgo, total = 100000, hour = '10:00:00') => {
    id++;
    sql(`INSERT INTO jubelio_orders (salesorder_id, salesorder_no, nama_pembeli, customer_id, store_id, tanggal, grand_total, penjual_dibaca,
      disinkron_pada) VALUES (${id}, 'SO-${id}', 'UJI', ${customer || 'NULL'}, ${PDC}, '${env.today(-daysAgo)} ${hour}', ${total}, 1, NOW())`);
  };
  // awal periode = 16 hari lalu (segmen awal), akhir = hari ini
  buy(CA, 100, 200000); buy(CA, 80, 200000); buy(CA, 2, 100000); buy(CA, 2, 100000, '15:00:00');   // kembali 20 hari; Perlu perhatian → Setia
  buy(CB, 100);                                    // tidak kembali; Perlu perhatian tetap
  buy(CC, 70, 100000); buy(CC, 20, 100000);        // kembali 50 hari (belum lewat 90); Potensial tetap
  buy(CD, 10);                                     // baru di periode, belum lewat 30 hari
  buy(CE, 300, 100000); buy(CE, 250, 100000);      // awal data; Hampir hilang → Tidak aktif
  buy(CF, 40, 100000); buy(CF, 5, 100000);         // kembali 35 hari (lewat 30 saja); Baru → Potensial
  buy(null, 3, 900000);                            // pembeli umum: bukan pelanggan

  // ---------------------------------------------------------------- akses & tab
  const spv = await login('spv.pdc@primaderma.id');
  const baPdc = await login('ba.pdc@primaderma.id');
  ok(await status(spv, U) === 200 && await status(rina, U) === 200 && await status(baPdc, U) === 403,
    'Tab Pelanggan: Supervisor PDC & Admin; BA PDC (tanpa pdc.sales) tidak');
  await spv.goto(B + U);
  ok(await spv.locator('[data-pdc-an-tab="pelanggan"][aria-current="page"]').count() === 1
    && /periode=pilih/.test(await spv.locator('[data-pdc-an-tab="kampanye"]').getAttribute('href')), 'Tab Pelanggan aktif; periode ikut pindah tab');

  // ---------------------------------------------------------------- ringkasan
  const kpi = async k => text(spv, `[data-pdc-rt-kpi="${k}"]`);
  ok(/^Pelanggan baru 1 /.test(await kpi('baru')), 'Pelanggan baru di periode: 1 (D)');
  ok(/^Pelanggan kembali 2 .*67% dari 3 pelanggan yang belanja/.test(await kpi('kembali')),
    'Pelanggan kembali: 2 (A, F) = 67% dari 3 pelanggan; pembeli umum tidak dihitung');
  ok(/^Kembali ≤ 60 hari 75% dari 4 pelanggan baru/.test(await kpi('rate')), 'Kembali ≤ 60 hari: 3 dari 4 yang sudah lewat 60 hari (75%)');
  ok(/Rp 233 rb/.test(await kpi('ltv')) && /67% belanja lebih dari sekali/.test(await kpi('ltv')),
    'Belanja seumur hidup rata-rata Rp 233 rb; 67% belanja lebih dari sekali');

  // ---------------------------------------------------------------- kohort
  const total = '[data-pdc-rt-cohort-total]';
  const rate = async n => text(spv, `${total} [data-pdc-rt-rate="${n}"]`);
  ok(await rate(30) === '20%' && await rate(60) === '75%' && await rate(90) === '67%',
    'Total kohort: ≤ 30 hari 1/5 = 20%, ≤ 60 hari 3/4 = 75%, ≤ 90 hari 2/3 = 67%');
  ok(/^12 bulan 6 .* 4$/.test(await text(spv, total)), 'Total kohort: 6 pelanggan baru, 4 pernah kembali');
  const ym = d => d.slice(0, 7);
  ok(await spv.locator(`[data-pdc-rt-cohort="${ym(env.today(-300))}"] [data-pdc-rt-start]`).count() === 1,
    'Bulan order paling awal ditandai "awal data — ada pelanggan lama"');
  if (ym(env.today(-10)) === ym(env.today())) {
    ok(await text(spv, `[data-pdc-rt-cohort="${ym(env.today())}"] [data-pdc-rt-rate="90"]`) === '—', 'Kohort bulan ini: ≤ 90 hari "—" (belum waktunya)');
  }

  // ---------------------------------------------------------------- frekuensi & perpindahan segmen
  const freq = async i => text(spv, `[data-pdc-rt-freq="${i}"]`);
  ok(/1 kali · 2 pelanggan Rp 100 rb/.test(await freq(0)) && /14% omzet/.test(await freq(0)) && /2 kali · 3 pelanggan Rp 200 rb/.test(await freq(1))
    && /3–5 kali · 1 pelanggan Rp 600 rb/.test(await freq(2)) && /43% omzet/.test(await freq(2)) && /0 pelanggan/.test(await freq(3)),
    'Frekuensi: 1 kali 2 (Rp 100 rb, 14% omzet), 2 kali 3, 3–5 kali 1 (Rp 600 rb, 43%), 6+ 0 — hari sama dihitung sekali');
  const move = async k => text(spv, `[data-pdc-rt-move="${k}"] [data-pdc-rt-move-n]`);
  ok(await move('baru') === '1' && await move('naik') === '1' && await move('kembali') === '1' && await move('turun') === '1',
    'Perpindahan: baru 1 (D), naik kelas 1 (F), kembali aktif 1 (A), menjauh 1 (E)');
  const cell = async k => (await spv.locator(`[data-pdc-rt-cell="${k}"]`).count()) ? text(spv, `[data-pdc-rt-cell="${k}"]`) : '';
  ok(await cell('perhatian-setia') === '1' && await cell('perhatian-perhatian') === '1' && await cell('potensial-potensial') === '1'
    && await cell('hampir_hilang-tidak_aktif') === '1' && await cell('baru-potensial') === '1' && await cell('belum-baru') === '1',
    'Matriks segmen awal × akhir sesuai riwayat');

  // ---------------------------------------------------------------- aksesibilitas (HP)
  const phone = await login('spv.pdc@primaderma.id', { width: 390, height: 844 });
  await phone.goto(B + U);
  await phone.evaluate(AXE);
  const v = await phone.evaluate(async () => (await axe.run('main', { runOnly: ['wcag2a', 'wcag2aa'] })).violations.map(x => x.id));
  ok(v.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
    'axe + tanpa geser horizontal (HP): ' + (v.join(', ') || '0 pelanggaran'));
  ok(errors.length === 0, 'Tanpa galat JavaScript' + (errors.length ? ': ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });

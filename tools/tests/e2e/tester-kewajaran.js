// Kewajaran pengajuan tester (migrasi 041): alasan + foto wadah tester lama per item, klaim "belum pernah ada" dicek server,
// tester/sample diterima → tester tercatat baru + riwayat kondisi, panel "Riwayat tester di toko ini" untuk penyetuju
// (halaman surat & link TTD Manager Retail) — tidak untuk BA — dan pembanding median antartoko.
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email) {
    const p = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await env.afterLogin(p);
    return p;
  }
  const api = env.api;
  const ayu = await login('ayu.ba@primaderma.id');
  const bayu = await login('bayu.tl@primaderma.id');
  const sinta = await login('sinta.mr@primaderma.id');
  const STORE = env.lastStore(10);
  const iso = d => new Date(Date.now() - d * 86400000).toISOString().slice(0, 10);
  // P: tester dengan riwayat di toko Ayu; Q: tester tanpa surat disetujui setahun terakhir (untuk pembanding buatan)
  const P = +sql('SELECT id FROM products WHERE jenis = "Tester" AND status_aktif = 1 ORDER BY id LIMIT 1');
  const Q = +sql(`SELECT p.id FROM products p WHERE p.jenis = 'Tester' AND p.status_aktif = 1 AND p.id <> ${P} AND NOT EXISTS (SELECT 1 FROM stock_request_items i JOIN stock_requests r ON r.id = i.request_id
    WHERE i.produk_id = p.id AND r.status = 'Disetujui') ORDER BY p.id LIMIT 1`);
  ok(P && Q, `Data uji: tester P=${P} & Q=${Q}, toko Ayu ${STORE}`);
  const base = { store_id: STORE, keperluan: 'Tester habis dipakai customer, perlu pengganti.' };

  // ---------------------------------------------------------------- validasi form
  sql(`REPLACE INTO tester_conditions (store_id, produk_id, isi, wadah, kualitas, dicatat_oleh, dicatat_pada) VALUES (${STORE}, ${P}, 'Setengah', 'Baik', 'Baik', 10, NOW() - INTERVAL 40 DAY)`);
  let x = await api(ayu, 'permohonan/simpan', { ...base, 'items[0][produk_id]': P, 'items[0][jumlah]': 1 });
  ok(!x.ok && /Pilih alasan/.test(x.message), 'Tester tanpa alasan ditolak');
  x = await api(ayu, 'permohonan/simpan', { ...base, 'items[3][produk_id]': P, 'items[3][jumlah]': 1, 'items[3][alasan]': 'Habis' });
  ok(!x.ok && x.errors && /wadah tester lama|tester lama/i.test(x.errors.foto_item_3 || ''), 'Alasan Habis tanpa foto wadah lama → field foto_item_3 ditandai wajib');
  x = await api(ayu, 'permohonan/simpan', { ...base, 'items[0][produk_id]': P, 'items[0][jumlah]': 1, 'items[0][alasan]': 'Baru' });
  ok(!x.ok && /sudah pernah punya tester/.test(x.message), 'Klaim "Belum pernah ada" ditolak bila toko sudah punya catatan tester itu');

  // Penerimaan (migrasi 046): semua produk surat ditandai "Sesuai"
  const allOk = id => Object.fromEntries(sql(`SELECT id FROM stock_request_items WHERE request_id = ${id}`).split(/\s+/).filter(Boolean).map(i => [`items[${i}][kondisi]`, 'Sesuai']));

  // ---------------------------------------------------------------- surat A → disetujui → tester diterima
  x = await api(ayu, 'permohonan/simpan', { ...base, 'items[0][produk_id]': P, 'items[0][jumlah]': 1, 'items[0][alasan]': 'Habis', foto_item_0: '@foto' });
  const A = +sql('SELECT MAX(id) FROM stock_requests');
  ok(x.ok && /^Habis\|permohonan\/[0-9a-f-]{36}\.webp$/.test(sql(`SELECT CONCAT(alasan, '|', foto) FROM stock_request_items WHERE request_id = ${A}`)) && sql(`SELECT IFNULL(lampiran_kondisi, '-') FROM stock_requests WHERE id = ${A}`) === '-',
    'Surat tester: alasan & foto wadah lama tersimpan per item, tanpa foto kondisi umum');
  x = await api(bayu, 'permohonan/setujui/' + A, {});
  ok(!x.ok && /Lampiran sudah saya periksa/.test(x.message), 'TL wajib mencentang "lampiran sudah diperiksa" (foto tester termasuk lampiran)');
  await api(bayu, 'permohonan/setujui/' + A, { lampiran_ok: 1 });
  await api(sinta, 'permohonan/setujui/' + A, { cara_kirim: 'Antar', pengantar: 'TL' });
  await ayu.goto(B + '/permohonan/lihat/' + A);
  ok(sql(`SELECT status FROM stock_requests WHERE id = ${A}`) === 'Disetujui' && await ayu.isVisible('[data-receive]') && (await ayu.textContent('[data-timeline]')).includes('Tester/sample diterima di toko'),
    'Surat disetujui → BA melihat kartu "Tester/sample sudah sampai?" + langkah linimasa');
  x = await api(ayu, 'permohonan/terima/' + A, allOk(A));
  ok(x.ok && /1 tester baru/.test(x.message) && sql(`SELECT CONCAT(isi, '|', IFNULL(diterima_oleh, 0)) FROM tester_conditions tc, stock_requests r WHERE tc.store_id = ${STORE} AND tc.produk_id = ${P} AND r.id = ${A}`) === 'Masih banyak|10'
    && sql(`SELECT COUNT(*) FROM tester_condition_logs WHERE request_id = ${A} AND sumber = 'Tester baru' AND produk_id = ${P}`) === '1', 'Tester diterima → kondisi "Masih banyak" + riwayat "Tester baru"');
  x = await api(ayu, 'permohonan/terima/' + A, allOk(A));
  ok(!x.ok, 'Tidak bisa dicatat diterima dua kali');
  const r = await api(ayu, 'stok/kondisi_tester', { toko: STORE, store_id: STORE, produk_id: P, isi: 'Hampir habis', wadah: 'Baik', kualitas: 'Baik', catatan: '' });
  ok(r.ok && sql(`SELECT GROUP_CONCAT(CONCAT(sumber, ':', isi) ORDER BY id) FROM tester_condition_logs WHERE store_id = ${STORE} AND produk_id = ${P} AND dicatat_pada >= CURDATE()`) === 'Tester baru:Masih banyak,Cek:Hampir habis',
    'Cek kondisi di Stok Toko menambah riwayat (kondisi lama tidak ditimpa)');

  // ---------------------------------------------------------------- riwayat & pembanding
  sql(`UPDATE stock_requests SET diterima_pada = NOW() - INTERVAL 20 DAY WHERE id = ${A}`);
  // Q: 3 umur tester buatan di dua toko lain (40, 40, 60 hari)
  const others = sql(`SELECT id FROM stores WHERE id <> ${STORE} AND status_aktif = 1 ORDER BY id LIMIT 2`).split('\n').map(Number);
  const starts = { [others[0]]: [100, 60, 20], [others[1]]: [90, 30] };
  for (const [s, days] of Object.entries(starts)) for (const d of days) {
    sql(`INSERT INTO stock_requests (ba_id, store_id, keperluan, jalur, tanpa_tl, status, tahap, dibuat_pada, diputuskan_pada, diterima_pada) VALUES
      (10, ${s}, 'Uji pembanding', 'standar', 0, 'Disetujui', NULL, NOW() - INTERVAL ${d + 2} DAY, NOW() - INTERVAL ${d + 1} DAY, NOW() - INTERVAL ${d} DAY)`);
    sql(`INSERT INTO stock_request_items (request_id, produk_id, jumlah, alasan) VALUES ((SELECT MAX(id) FROM stock_requests), ${Q}, 1, 'Habis')`);
  }
  const tries = (s, from, to) => +sql(`SELECT COUNT(*) FROM logbook_items li JOIN logbooks l ON l.id = li.logbook_id JOIN visits v ON v.id = l.visit_id
    WHERE v.store_id = ${s} AND li.produk_id = ${Q} AND li.jenis_item = 'Tester' AND l.tanggal >= '${from}' AND l.tanggal < '${to}'`);
  const cyc = [[others[0], 100, 60], [others[0], 60, 20], [others[1], 90, 30]].map(([s, a, b]) => tries(s, iso(a), iso(b))).sort((a, b) => a - b);

  x = await api(ayu, 'permohonan/simpan', { ...base, 'items[0][produk_id]': P, 'items[0][jumlah]': 1, 'items[0][alasan]': 'Habis', foto_item_0: '@foto',
    'items[1][produk_id]': Q, 'items[1][jumlah]': 1, 'items[1][alasan]': 'Rusak', foto_item_1: '@foto' });
  const Bq = +sql('SELECT MAX(id) FROM stock_requests');
  const triesP = +sql(`SELECT COUNT(*) FROM logbook_items li JOIN logbooks l ON l.id = li.logbook_id JOIN visits v ON v.id = l.visit_id
    WHERE v.store_id = ${STORE} AND li.produk_id = ${P} AND li.jenis_item = 'Tester' AND l.tanggal >= '${iso(20)}' AND l.tanggal <= CURDATE()`);
  const reqsP = sql(`SELECT COUNT(DISTINCT r.id) FROM stock_requests r JOIN stock_request_items i ON i.request_id = r.id WHERE r.store_id = ${STORE} AND i.produk_id = ${P}
    AND r.status <> 'Ditolak' AND r.dibuat_pada > NOW() - INTERVAL 90 DAY`);
  await bayu.goto(B + '/permohonan/lihat/' + Bq);
  const items = await bayu.$$eval('[data-tester-audit-item]', els => els.map(e => ({
    hari: e.querySelector('[data-audit-hari]').textContent.trim(), dicoba: e.querySelector('[data-audit-dicoba]').textContent.trim(),
    pengajuan: e.querySelector('[data-audit-pengajuan]').textContent.trim(), kondisi: e.querySelector('[data-audit-kondisi]').textContent.replace(/\s+/g, ' '),
    banding: e.querySelector('[data-audit-pembanding]').textContent.replace(/\s+/g, ' ').trim(), alasan: (e.querySelector('[data-audit-alasan]') || {}).textContent })));
  const [ip, iq] = items;
  ok(items.length === 2, 'TL: panel "Riwayat tester di toko ini" berisi 2 tester');
  ok(ip && ip.hari === '20 hari lalu' && ip.dicoba === triesP + ' customer' && ip.pengajuan === reqsP + '×' && /Hampir habis/.test(ip.kondisi) && ip.alasan === 'Tester lama habis',
    `Tester P: sebelumnya 20 hari lalu, dicoba ${triesP} customer (LogBook), diajukan ${reqsP}× dalam 90 hari, kondisi terakhir Hampir habis — ` + JSON.stringify(ip));
  ok(iq && iq.hari === 'Belum ada' && iq.banding.includes('40 hari') && iq.banding.includes(`${cyc[1]} customer`) && iq.banding.includes('dari 3 tester'),
    `Tester Q: belum ada riwayat di toko ini; pembanding median 40 hari & ${cyc[1]} customer dari 3 tester — ` + (iq && iq.banding));
  ok(/belum cukup|median/.test(ip.banding), 'Pembanding P tampil (atau "belum cukup" bila < 3 umur tester)');
  ok(await bayu.locator('[data-lampiran-card] [data-lampiran-item^="tester"]').count() === 2, 'Kartu lampiran memuat 2 foto wadah tester lama');
  const itemId = sql(`SELECT MIN(id) FROM stock_request_items WHERE request_id = ${Bq}`);
  const ph = await bayu.request.get(B + `/permohonan/lampiran/${Bq}/tester${itemId}`);
  const wrong = await bayu.request.get(B + `/permohonan/lampiran/${A}/tester${itemId}`);
  ok(ph.status() === 200 && ph.headers()['content-type'] === 'image/webp' && wrong.status() === 404, 'Foto tester dibuka lewat surat pemiliknya saja (item surat lain → 404)');
  await ayu.goto(B + '/permohonan/lihat/' + Bq);
  ok(await ayu.locator('[data-tester-audit]').count() === 0 && await ayu.locator('[data-lampiran-item^="tester"]').count() === 2, 'BA tidak melihat panel riwayat (hanya penyetuju), tetapi melihat lampirannya');

  // ---------------------------------------------------------------- link TTD Manager Retail
  await api(bayu, 'permohonan/setujui/' + Bq, { lampiran_ok: 1 });
  await api(sinta, 'akun/simpan_pin', { pin: '4826', pin2: '4826', password: 'Primaderma123' });   // link TTD butuh PIN MR
  const link = await api(bayu, 'permohonan/buat_link/' + Bq, { mr_id: sql("SELECT id FROM users WHERE email = 'sinta.mr@primaderma.id'") });
  const anon = await (await browser.newContext()).newPage();
  await anon.goto(link.link);
  const token = link.link.split('/ttd/')[1];
  const lp = await anon.request.get(B + `/ttd/${token}/lampiran/tester${itemId}`);
  ok(link.ok && await anon.locator('[data-tester-audit-item]').count() === 2 && lp.status() === 200, 'Link TTD MR: panel riwayat tester + foto wadah tester lama bisa dibuka');

  // ---------------------------------------------------------------- surat Produk Jual berisi tester: dicatat diterima → tester baru
  const J = sql("SELECT r.id FROM stock_requests r WHERE r.status = 'Disetujui' AND r.jalur = 'jual' AND r.diterima_pada IS NULL ORDER BY r.id LIMIT 1");
  if (J) {
    const js = sql(`SELECT store_id FROM stock_requests WHERE id = ${J}`);
    const jp = sql(`SELECT i.produk_id FROM stock_request_items i JOIN products p ON p.id = i.produk_id WHERE i.request_id = ${J} AND p.jenis = 'Jual' LIMIT 1`);
    sql(`INSERT INTO stock_request_items (request_id, produk_id, jumlah, alasan) VALUES (${J}, ${Q}, 1, 'Habis')`);
    const aw = await login('rina.admin@primaderma.id');
    x = await api(aw, 'permohonan/terima/' + J, allOk(J));   // Admin mewakili BA pemohon
    const nTester = sql(`SELECT COUNT(*) FROM stock_request_items i JOIN products p ON p.id = i.produk_id WHERE i.request_id = ${J} AND p.jenis = 'Tester'`);
    ok(x.ok && sql(`SELECT CONCAT(tc.isi, '|', (SELECT COUNT(*) FROM tester_condition_logs l WHERE l.request_id = ${J} AND l.sumber = 'Tester baru')) FROM tester_conditions tc WHERE tc.store_id = ${js} AND tc.produk_id = ${Q}`) === 'Masih banyak|' + nTester,
      `Surat Produk Jual berisi tester: dicatat diterima (sesuai) → ${nTester} tester ikut tercatat baru`);
  } else ok(true, 'Tidak ada surat Produk Jual menunggu diterima di data demo — dilewati');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

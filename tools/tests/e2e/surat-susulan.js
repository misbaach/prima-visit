// Surat susulan otomatis (migrasi 054): penerimaan dengan produk Kurang / Rusak langsung membuat surat baru berisi kekurangannya
// (pemohon, toko, jalur sama; alasan & foto tester lama disalin) yang mengikuti alur TL → MR (kota tanpa TL: langsung MR);
// lampirannya foto kiriman surat asal; tautan dua arah di halaman surat, penanda di daftar, ekspor.
const env = require('../lib/env');
const fs = require('fs');
const { execSync } = require('child_process');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
const D = env.FIXTURES + '/';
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
  const STORE = env.lastStore(10);
  const [s1, s2] = sql("SELECT GROUP_CONCAT(id ORDER BY id) FROM products WHERE jenis = 'Sample' AND status_aktif = 1").split(',');
  const [j1, j2] = sql("SELECT GROUP_CONCAT(id ORDER BY id) FROM products WHERE jenis = 'Jual' AND status_aktif = 1").split(',');
  const T = sql("SELECT id FROM products WHERE jenis = 'Tester' AND status_aktif = 1 ORDER BY id DESC LIMIT 1");
  const ayu = await login('ayu.ba@primaderma.id', { width: 390, height: 844 });
  const bayu = await login('bayu.tl@primaderma.id');
  const sinta = await login('sinta.mr@primaderma.id');
  const item = (rid, pid) => sql(`SELECT id FROM stock_request_items WHERE request_id = ${rid} AND produk_id = ${pid}`);
  const followup = rid => sql(`SELECT IFNULL((SELECT id FROM stock_requests WHERE surat_asal_id = ${rid}), '-')`);
  const req = id => sql(`SELECT CONCAT(status, '|', IFNULL(tahap, '-'), '|', tanpa_tl) FROM stock_requests WHERE id = ${id}`);

  // ---------------------------------------------------------------- data uji: surat Tester & Sample disetujui (2 sample + 1 tester)
  let x = await api(ayu, 'permohonan/simpan', { store_id: STORE, keperluan: 'Sample event akhir bulan (uji surat susulan)', lampiran_kondisi: '@foto',
    'items[0][produk_id]': s1, 'items[0][jumlah]': 10, 'items[1][produk_id]': s2, 'items[1][jumlah]': 5, 'items[2][produk_id]': T, 'items[2][jumlah]': 2, 'items[2][alasan]': 'Habis', foto_item_2: '@foto' });
  const a = sql('SELECT MAX(id) FROM stock_requests');
  env.oldFlow(a);
  await api(bayu, 'permohonan/setujui/' + a, { lampiran_ok: 1 });
  await api(sinta, 'permohonan/setujui/' + a, { cara_kirim: 'Ekspedisi', ekspedisi: 'JNE' });
  ok(x.ok && req(a) === 'Disetujui|-|0', 'Data uji: surat Tester & Sample disetujui TL & MR');
  const nomorA = sql(`SELECT nomor FROM stock_requests WHERE id = ${a}`);

  // ---------------------------------------------------------------- form penerimaan: info surat susulan saat ada kurang / rusak
  await ayu.goto(B + '/permohonan/lihat/' + a);
  await ayu.click('[data-receive] [data-modal-open]');
  await ayu.waitForSelector('#receive-modal.flex');
  ok(await ayu.isHidden('[data-receive-followup]'), 'Form penerimaan: info surat susulan tersembunyi selama belum ada yang kurang / rusak');
  await ayu.click(`#receive-modal input[name="items[${item(a, s1)}][kondisi]"][value="Kurang"] + span`);
  ok(await ayu.isVisible('[data-receive-followup]') && /surat susulan/i.test(await ayu.textContent('[data-receive-followup]')), 'Pilih Kurang → info "diajukan ulang lewat surat susulan" muncul');
  await ayu.click('[data-receive-all]');
  ok(await ayu.isHidden('[data-receive-followup]'), '"Semua sesuai" → info surat susulan hilang lagi');
  await ayu.click(`#receive-modal input[name="items[${item(a, s1)}][kondisi]"][value="Kurang"] + span`);
  await ayu.fill(`#receive-modal input[name="items[${item(a, s1)}][jumlah]"]`, '7');
  await ayu.click(`#receive-modal input[name="items[${item(a, T)}][kondisi]"][value="Rusak"] + span`);
  await ayu.fill(`#receive-modal input[name="items[${item(a, T)}][alasan]"]`, 'Botol pecah di kardus');
  await ayu.setInputFiles('#receive-modal input[name=foto_terima]', D + 'ttd_uji.jpg');
  await ayu.evaluate(AXE);
  const v = await ayu.evaluate(async () => (await axe.run('#receive-modal', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
  ok(v.length === 0, 'axe modal penerimaan + info susulan (HP): ' + (v.join(', ') || '0 pelanggaran'));
  let msg = '';   // halaman dimuat ulang setelah sukses → tangkap isi respons lewat route
  await ayu.route('**/permohonan/terima/**', async route => { const r = await route.fetch(); msg = (JSON.parse(await r.text()).message || ''); await route.fulfill({ response: r }); });
  await Promise.all([ayu.waitForResponse(r => /permohonan\/terima/.test(r.url())), ayu.waitForNavigation({ waitUntil: 'load' }), ayu.click('#receive-modal button[type=submit]')]);   // sukses → halaman dimuat ulang
  await ayu.unroute('**/permohonan/terima/**');
  const f = followup(a);
  const nomorF = sql(`SELECT IFNULL((SELECT nomor FROM stock_requests WHERE id = ${+f || 0}), '-')`);
  ok(f !== '-' && msg.includes('Surat susulan ' + nomorF) && /2 produk yang kurang \/ rusak — menunggu Team Leader/.test(msg), 'Penerimaan tercatat; pesan menyebut surat susulan ' + nomorF + ' (2 produk, menunggu Team Leader)');

  // ---------------------------------------------------------------- isi surat susulan
  ok(sql(`SELECT CONCAT(r.ba_id = a.ba_id, r.store_id = a.store_id, r.jalur, '|', r.status, '|', r.tahap, '|', r.ttd_pemohon_file = a.ttd_pemohon_file, '|', r.nomor LIKE 'PMH/%')
    FROM stock_requests r JOIN stock_requests a ON a.id = r.surat_asal_id WHERE r.id = ${f}`) === '11standar|Menunggu|TL|1|1', 'Surat susulan: pemohon, toko, jalur, tanda tangan pemohon sama; menunggu Team Leader; bernomor PMH');
  ok(sql(`SELECT GROUP_CONCAT(CONCAT(produk_id, ':', jumlah, ':', IFNULL(alasan, '-'), ':', foto IS NOT NULL) ORDER BY produk_id) FROM stock_request_items WHERE request_id = ${f}`)
    === [`${s1}:3:-:0`, `${T}:2:Habis:1`].sort((p, q) => +p.split(':')[0] - +q.split(':')[0]).join(','), 'Item susulan: sample kurang 3 (10 − 7), tester rusak 2 (alasan & foto wadah lama disalin); yang sesuai tidak ikut');
  ok(sql(`SELECT catatan FROM stock_request_items WHERE request_id = ${f} AND produk_id = ${s1}`) === `Kurang: diterima 7 dari 10 (surat ${nomorA})`
    && sql(`SELECT catatan FROM stock_request_items WHERE request_id = ${f} AND produk_id = ${T}`) === `Rusak / ditolak: Botol pecah di kardus (surat ${nomorA})`
    && sql(`SELECT keperluan FROM stock_requests WHERE id = ${f}`).includes('kiriman surat ' + nomorA), 'Catatan per produk & keperluan menyebut surat asal');

  // ---------------------------------------------------------------- tautan dua arah, lampiran, daftar
  await ayu.goto(B + '/permohonan/lihat/' + a);
  ok((await ayu.getAttribute('[data-susulan-link="susulan"]', 'href')).endsWith('/permohonan/lihat/' + f) && /Menunggu Team Leader/.test(await ayu.textContent('[data-susulan-card]')),
    'Surat asal: kartu "Kekurangan diajukan ulang" menaut ke surat susulan + statusnya');
  await ayu.goto(B + '/permohonan/lihat/' + f);
  ok((await ayu.getAttribute('[data-susulan-link="asal"]', 'href')).endsWith('/permohonan/lihat/' + a) && (await ayu.textContent('[data-susulan-card]')).includes(nomorA), 'Surat susulan: kartu menaut balik ke surat asal');
  const photo = await ayu.getAttribute('[data-lampiran-item="asal"] img', 'src');
  ok(photo && (await ayu.request.get(photo)).status() === 200, 'Lampiran surat susulan: foto kiriman surat asal bisa dibuka');
  await ayu.goto(B + '/permohonan');
  ok(await ayu.locator(`tr:has(a[href$="lihat/${f}"]) [data-susulan-dari="${nomorA}"]`).count() === 1, 'Daftar surat: baris surat susulan ditandai "Susulan"');
  x = await api(ayu, 'permohonan/terima/' + a, { [`items[${item(a, s1)}][kondisi]`]: 'Sesuai' });
  ok(!x.ok && followup(a) === f, 'Penerimaan surat asal tidak bisa diulang — susulan tidak dobel');

  // ---------------------------------------------------------------- alur persetujuan susulan: TL wajib periksa lampiran → MR
  x = await api(bayu, 'permohonan/setujui/' + f);
  ok(!x.ok && req(f) === 'Menunggu|TL|0', 'TL menyetujui tanpa mencentang "lampiran sudah diperiksa" → ditolak');
  await bayu.goto(B + '/permohonan/lihat/' + f);
  ok(await bayu.isVisible('[data-periksa]') && /foto kiriman surat asal/.test(await bayu.textContent('[data-periksa]')), 'Kartu validasi TL: wajib memeriksa foto kiriman surat asal');
  x = await api(bayu, 'permohonan/setujui/' + f, { lampiran_ok: 1 });
  ok(x.ok && req(f) === 'Menunggu|MR|0', 'TL menyetujui → lanjut Manager Retail');
  x = await api(sinta, 'permohonan/setujui/' + f, { cara_kirim: 'Antar', pengantar: 'TL' });
  ok(x.ok && req(f) === 'Disetujui|-|0' && sql(`SELECT status FROM email_log WHERE request_id = ${f} ORDER BY id DESC LIMIT 1`) === 'Disimpan', 'MR menyetujui susulan → email gudang seperti surat biasa');

  // ---------------------------------------------------------------- semua sesuai → tidak ada susulan
  x = await api(ayu, 'permohonan/terima/' + f, { [`items[${item(f, s1)}][kondisi]`]: 'Sesuai', [`items[${item(f, T)}][kondisi]`]: 'Sesuai' });
  ok(x.ok && followup(f) === '-' && !/susulan/i.test(x.message), 'Susulan diterima lengkap → tidak ada susulan baru');

  // ---------------------------------------------------------------- Produk Jual, kota tanpa Team Leader aktif → susulan langsung ke MR; link TTD
  x = await api(ayu, 'permohonan/simpan', { store_id: STORE, keperluan: 'Restock produk jual (uji susulan tanpa TL)', lampiran_surat: '@foto',
    'items[0][produk_id]': j1, 'items[0][jumlah]': 4, 'items[1][produk_id]': j2, 'items[1][jumlah]': 3 });
  const b = sql('SELECT MAX(id) FROM stock_requests');
  await api(bayu, 'permohonan/setujui/' + b, { lampiran_ok: 1 });
  await api(sinta, 'permohonan/setujui/' + b);
  const kota = sql(`SELECT kota_id FROM stores WHERE id = ${STORE}`);
  const tls = sql(`SELECT IFNULL(GROUP_CONCAT(u.id), 0) FROM users u JOIN roles ro ON ro.id = u.role_id JOIN user_cities uc ON uc.user_id = u.id WHERE ro.kode = 'tl' AND u.status_aktif = 1 AND uc.kota_id = ${kota}`);
  sql(`UPDATE users SET status_aktif = 0 WHERE id IN (${tls})`);
  x = await api(ayu, 'permohonan/terima/' + b, { [`items[${item(b, j1)}][kondisi]`]: 'Rusak', [`items[${item(b, j1)}][alasan]`]: 'Segel rusak', [`items[${item(b, j2)}][kondisi]`]: 'Sesuai', foto_terima: '@foto' });
  sql(`UPDATE users SET status_aktif = 1 WHERE id IN (${tls})`);
  const g = followup(b);
  ok(x.ok && g !== '-' && req(g) === 'Menunggu|MR|1' && sql(`SELECT jalur FROM stock_requests WHERE id = ${g}`) === 'jual' && /menunggu Manager Retail/.test(x.message), 'Kota tanpa TL aktif: susulan Produk Jual langsung menunggu Manager Retail');
  await api(sinta, 'akun/simpan_pin', { pin: PIN, pin2: PIN, password: 'Primaderma123' });
  const link = await api(ayu, 'permohonan/buat_link/' + g, { mr_id: sql("SELECT id FROM users WHERE email = 'sinta.mr@primaderma.id'") });
  const pub = await (await browser.newContext({ viewport: { width: 390, height: 844 } })).newPage();
  pub.on('pageerror', e => errors.push('publik: ' + e.message));
  await pub.goto(link.link);
  const pubPhoto = await pub.getAttribute('[data-ttd-lampiran] a[href$="/lampiran/asal"]', 'href').catch(() => null);
  ok(pubPhoto && (await pub.request.get(pubPhoto)).status() === 200 && await pub.isVisible('[data-ttd-periksa]'), 'Link TTD susulan: foto kiriman surat asal tampil & wajib diperiksa');

  // ---------------------------------------------------------------- ekspor: kolom surat asal & susulan
  const rina = await login('rina.admin@primaderma.id');
  const xr = await rina.request.get(B + '/permohonan/export');
  const file = env.out('susulan_' + Date.now() + '.xlsx');
  fs.writeFileSync(file, await xr.body());
  const xl = JSON.parse(execSync(JSON.stringify(env.PHP) + ' ' + JSON.stringify(env.XLSX_DUMP) + ' ' + JSON.stringify(file), { maxBuffer: 64 * 1024 * 1024 }).toString());
  fs.unlinkSync(file);
  const [iNo, iAsal, iSus] = ['Nomor', 'Surat asal', 'Surat susulan'].map(h => xl.header.indexOf(h));
  ok(iAsal > 0 && iSus > 0 && xl.rows.some(r => r[iNo] === nomorF && r[iAsal] === nomorA) && xl.rows.some(r => r[iNo] === nomorA && r[iSus] === nomorF), 'Ekspor surat: kolom Surat asal & Surat susulan terisi');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

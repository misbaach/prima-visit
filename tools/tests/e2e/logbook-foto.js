// LogBook — foto BA bersama customer (opsional, migrasi 036): dikompres di browser (≤ 1600 px), divalidasi & di-encode ulang server
// (Photo_upload, folder logbook), terkirim dari form, dibuang lagi bila LogBook gagal, tampil di detail LogBook,
// dan hanya bisa dibuka sesuai aturan daftar LogBook: BA pembuat, TL di kotanya, MR di kota tanpa TL, Admin semua; BA lain,
// TL wilayah lain, MR di kota ber-TL, peran PDC, akun nonaktif dan tamu ditolak. Foto tidak disimpan lama di browser (no-cache + ETag) dan cache dihapus saat logout.
const fs = require('fs');
const { execFileSync } = require('child_process');
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
const DIR = env.TTD + 'logbook/';
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, vp) {
    const p = await (await browser.newContext({ viewport: vp || { width: 1280, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForURL(/dashboard|toko-hari-ini|\/pdc$/);
    return p;
  }
  const api = env.api;
  const files = () => (fs.existsSync(DIR) ? fs.readdirSync(DIR).filter(f => f.endsWith('.webp')).length : 0);
  const axe = async p => { await p.evaluate(AXE); return p.evaluate(async () => (await axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' '))); };

  const ayu = await login('ayu.ba@primaderma.id', { width: 390, height: 844 });
  const store = env.lastStore('ayu.ba@primaderma.id');
  const c = sql(`SELECT c.no_hp, c.nama_customer, c.id FROM customers c JOIN logbooks l ON l.customer_id = c.id JOIN visits v ON v.id = l.visit_id WHERE v.ba_id = 10 AND LENGTH(c.no_hp) BETWEEN 10 AND 15 GROUP BY c.id ORDER BY COUNT(*) DESC LIMIT 1`)   /* demo sengaja punya no HP lama yang tidak sah */.split('\t');
  const w = sql(`SELECT CONCAT(k.provinsi_kode, '|', k.kode, '|', cu.kecamatan_kode) FROM customers cu JOIN wil_kecamatan kc ON kc.kode = cu.kecamatan_kode JOIN wil_kabupaten k ON k.kode = kc.kabupaten_kode WHERE cu.id = ${c[2]}`).split('|');
  const sample = sql("SELECT id FROM products WHERE jenis = 'Sample' AND status_aktif = 1 LIMIT 1");
  const base = { store_id: store, no_hp: c[0], nama_customer: c[1], gender: 'Perempuan', provinsi_kode: w[0], kabupaten_kode: w[1], kecamatan_kode: w[2], jam_kunjungan: '10:00',
    topik_edukasi: 'Uji foto bersama customer', 'items[0][produk_id]': sample, 'items[0][jenis_item]': 'Sample', 'items[0][jumlah]': 1 };
  await ayu.goto(B + '/logbook/tambah');

  // ---------------------------------------------------------------- server
  let r = await api(ayu, 'logbook/simpan', base);
  ok(r.ok && sql(`SELECT IFNULL(foto, 'NULL') FROM logbooks WHERE id = ${r.id}`) === 'NULL', 'Tanpa foto: LogBook tetap tersimpan (opsional)' + (r.ok ? '' : ' — ' + JSON.stringify(r)));
  const before = files();
  r = await api(ayu, 'logbook/simpan', Object.assign({}, base, { foto: '@foto' }));
  const withPhoto = r.id, path = sql(`SELECT foto FROM logbooks WHERE id = ${r.id}`);
  ok(r.ok && /^logbook\/[0-9a-f-]{36}\.webp$/.test(path) && fs.existsSync(env.TTD + path) && files() === before + 1, 'Dengan foto: tersimpan sebagai WebP di folder unggahan logbook');
  r = await ayu.evaluate(d => api('logbook/simpan', Object.assign(d, { foto: new File(['<?php echo 1;'], 'foto.jpg', { type: 'image/jpeg' }) })), base);
  ok(!r.ok && r.errors && /harus berupa foto/.test(r.errors.foto || '') && files() === before + 1, 'File bukan foto ditolak (pesan di kolom foto), tidak ada file tertinggal');
  const jual = sql(`SELECT p.id FROM products p JOIN store_stocks s ON s.produk_id = p.id AND s.store_id = ${store} WHERE p.jenis = 'Jual' AND p.status_aktif = 1 AND s.stok > 0 LIMIT 1`);
  r = await api(ayu, 'logbook/simpan', Object.assign({}, base, { foto: '@foto', 'items[0][produk_id]': jual, 'items[0][jenis_item]': 'Purchase', 'items[0][jumlah]': 99999 }));
  ok(!r.ok && files() === before + 1, 'LogBook gagal (stok tidak cukup) → foto yang sempat tersimpan dihapus lagi');

  // ---------------------------------------------------------------- endpoint foto
  const url = B + '/logbook/foto/' + withPhoto;
  const res = await ayu.request.get(url);
  const cc = res.headers()['cache-control'] || '', etag = res.headers()['etag'];
  ok(res.status() === 200 && res.headers()['content-type'] === 'image/webp' && /private/.test(cc) && /no-cache/.test(cc) && !/immutable|max-age/.test(cc) && etag,
    'BA pembuat membuka foto (image/webp, private no-cache + ETag — tidak disimpan lama di browser): ' + cc);
  ok((await ayu.request.get(url, { headers: { 'If-None-Match': etag } })).status() === 304, 'Tanya ulang dengan ETag → 304 (ringan, tanpa kirim ulang foto)');
  const tl = await login('bayu.tl@primaderma.id');
  ok((await tl.request.get(url)).status() === 200, 'TL wilayah toko tsb bisa membuka');
  const city = sql(`SELECT s.kota_id FROM logbooks l JOIN visits v ON v.id = l.visit_id JOIN stores s ON s.id = v.store_id WHERE l.id = ${withPhoto}`);
  ok(sql(`SELECT COUNT(*) FROM user_cities uc JOIN users u ON u.id = uc.user_id WHERE u.email = 'hendra.tl@primaderma.id' AND uc.kota_id = ${city}`) === '0', 'Prasyarat: TL Hendra tidak memegang kota toko tsb');
  const silvy = await login('silvy.ba@primaderma.id');
  const hendra = await login('hendra.tl@primaderma.id');
  sql(`INSERT INTO users (nama_lengkap, email, kata_sandi, role_id, kota_id, status_aktif, wajib_ganti_sandi, dibuat_pada)
    SELECT 'UJI SPV PDC', 'spv.foto@primaderma.id', kata_sandi, (SELECT id FROM roles WHERE kode = 'supervisor_pdc'), ${city}, 1, 0, NOW()
    FROM users WHERE email = 'rina.admin@primaderma.id'`);   // kota sama dengan toko LogBook: ditolak karena perannya, bukan wilayahnya
  const pdc = await login('spv.foto@primaderma.id');
  ok((await silvy.request.get(url)).status() === 404, 'BA lain (bukan pembuat) → 404, walau punya hak Data Customer');
  ok((await silvy.request.get(url, { headers: { 'If-None-Match': etag } })).status() === 404, 'BA lain + ETag dari cache → tetap 404 (izin dicek sebelum 304)');
  ok((await hendra.request.get(url)).status() === 404, 'TL wilayah lain → 404');
  ok((await pdc.request.get(url, { maxRedirects: 0 })).status() === 403, 'Peran PDC (tanpa hak lihat LogBook) → 403');

  // Manager Retail hanya memantau BA di kota TANPA TL aktif; Admin melihat semua (ATURAN-AKSES, keputusan 19 Des 2026)
  const admin = await login('rina.admin@primaderma.id');
  ok((await admin.request.get(url)).status() === 200, 'Admin membuka foto LogBook mana pun');
  const mr = await login('sinta.mr@primaderma.id');
  ok((await mr.request.get(url)).status() === 404, 'Manager Retail: kota toko masih punya TL aktif → 404 (dipantau TL, bukan MR)');
  const tls = sql(`SELECT GROUP_CONCAT(user_id) FROM user_cities WHERE kota_id = ${city}`);
  sql(`DELETE FROM user_cities WHERE kota_id = ${city}`);   // kota toko menjadi kota tanpa TL
  ok((await mr.request.get(url)).status() === 200, 'Manager Retail: kota toko tanpa TL → bisa membuka');
  sql(`INSERT INTO user_cities (user_id, kota_id) SELECT id, ${city} FROM users WHERE FIND_IN_SET(id, '${tls}')`);
  ok((await mr.request.get(url)).status() === 404, 'Manager Retail: TL kembali memegang kota itu → 404 lagi (dicek ulang tiap permintaan)');
  await Promise.all([admin, mr].map(p => p.context().close()));

  // Pencabutan berlaku seketika: akun dinonaktifkan Admin → sesi yang masih terbuka tidak bisa membuka foto lagi
  const ayu2 = await login('ayu.ba@primaderma.id');
  sql(`UPDATE users SET status_aktif = 0 WHERE email = 'ayu.ba@primaderma.id'`);
  const off = await ayu2.request.get(url, { headers: { 'Sec-Fetch-Dest': 'image' }, maxRedirects: 0 });
  sql(`UPDATE users SET status_aktif = 1 WHERE email = 'ayu.ba@primaderma.id'`);
  ok(off.status() === 401, 'BA pembuat yang dinonaktifkan → 401 di sesi yang masih terbuka');
  await ayu2.context().close();
  const anon = await browser.newContext();
  ok((await anon.request.get(url, { headers: { 'Sec-Fetch-Dest': 'image' }, maxRedirects: 0 })).status() === 401, 'Tanpa login, permintaan gambar (<img>) → 401 polos');
  const nav = await anon.request.get(url, { maxRedirects: 0 });
  ok([302, 303, 307].includes(nav.status()) && /\/login$/.test(nav.headers()['location'] || ''), 'Tanpa login, dibuka langsung di browser → dialihkan ke halaman login');
  await anon.close();
  ok((await ayu.request.get(B + '/logbook/foto/' + (+withPhoto - 1))).status() === 404 && (await ayu.request.get(B + '/logbook/foto/999999')).status() === 404, 'LogBook tanpa foto / tidak ada → 404');
  const out = await silvy.request.get(B + '/logout', { maxRedirects: 0 });
  ok(out.headers()['clear-site-data'] === '"cache"', 'Logout: browser diminta mengosongkan cache situs (Clear-Site-Data)');
  ok((await silvy.request.get(url, { headers: { 'Sec-Fetch-Dest': 'image' }, maxRedirects: 0 })).status() === 401, 'Setelah logout: foto tidak bisa dibuka lagi');
  await Promise.all([hendra, pdc, silvy].map(p => p.context().close()));

  // ---------------------------------------------------------------- tampilan
  await tl.goto(B + '/logbook?q=' + withPhoto);
  ok(await tl.locator(`[data-lb-row="${withPhoto}"] [data-lb-has-photo]`).count() === 1, 'Riwayat LogBook: penanda kamera pada LogBook berfoto');
  await tl.click(`[data-lb-row="${withPhoto}"] [data-lb-open]`);
  await tl.waitForFunction(() => { const i = document.querySelector('[data-lb-foto]'); return i && i.complete && i.naturalWidth > 0; }, null, { timeout: 10000 });
  ok(await tl.isVisible('[data-lb-section="foto"]') && (await tl.getAttribute('[data-lb-foto-link]', 'href')).endsWith('/logbook/foto/' + withPhoto), 'Detail LogBook: foto tampil & bisa dibuka ukuran penuh');
  await tl.click('#lb-drawer [data-modal-close]');
  await tl.goto(B + '/logbook?q=' + (+withPhoto - 1));
  await tl.click(`[data-lb-row="${+withPhoto - 1}"] [data-lb-open]`);
  await tl.waitForTimeout(300);
  ok(await tl.isHidden('[data-lb-section="foto"]'), 'Detail LogBook tanpa foto: bagian foto disembunyikan');
  // Data Customer tidak lagi menampilkan kunjungan per toko (revisi UI 17 Des 2026) — foto cukup di detail LogBook

  // ---------------------------------------------------------------- form
  const big = env.out('foto_besar.jpg');
  execFileSync(env.PHP, ['-r', `$i = imagecreatetruecolor(3000, 2000); imagefilledrectangle($i, 0, 0, 3000, 2000, imagecolorallocate($i, 200, 120, 140)); imagejpeg($i, ${JSON.stringify(big)}, 90);`]);
  await ayu.goto(B + '/logbook/tambah');
  ok(/\(opsional\)/.test(await ayu.textContent('[data-logbook-photo]')) && await ayu.locator('[data-logbook-photo] .text-red-600[aria-hidden]').count() === 0, 'Form: langkah 5 "Foto Bersama Customer" bertanda opsional (bukan wajib)');
  await ayu.fill('#no_hp', c[0]);
  await ayu.waitForSelector('[data-cust-history]:not(.hidden)', { timeout: 10000 });
  await ayu.waitForTimeout(700);
  await ayu.click('[data-topic]');
  await ayu.click('[data-add-item=Sample]');
  await ayu.selectOption('[data-group=Sample] [data-item-product]', { index: 1 });
  await ayu.setInputFiles('input[name=foto]', big);
  await ayu.waitForFunction(() => !document.querySelector('[data-photo-busy]') && document.querySelector('[data-logbook-photo] [data-photo-preview].flex'));
  const dim = await ayu.evaluate(async () => { const f = document.querySelector('input[name=foto]').files[0]; const b = await createImageBitmap(f); return [b.width, b.height, f.type, f.size]; });
  ok(dim[0] === 1600 && dim[1] === 1067 && /^image\/(webp|jpeg)$/.test(dim[2]), `Foto 3000×2000 dikompres di browser → ${dim[0]}×${dim[1]} ${dim[2]} (${Math.round(dim[3] / 1024)} KB)`);
  const v = await axe(ayu);
  ok(v.length === 0, 'axe form LogBook + foto: ' + (v.join(', ') || '0 pelanggaran'));
  const nBefore = +sql('SELECT MAX(id) FROM logbooks');
  await ayu.click('[data-logbook-form] button[type=submit]');
  await ayu.waitForSelector('[data-success]:not(.hidden)', { timeout: 10000 });
  const saved = sql(`SELECT CONCAT(id, '|', IFNULL(foto, 'NULL')) FROM logbooks WHERE id > ${nBefore} ORDER BY id DESC LIMIT 1`).split('|');
  const size = execFileSync(env.PHP, ['-r', `$i = getimagesize(${JSON.stringify(env.TTD + saved[1])}); echo $i[0], 'x', $i[1], ' ', $i['mime'];`]).toString();
  ok(/^logbook\//.test(saved[1]) && size === '1600x1067 image/webp', 'Kirim dari form: foto ikut tersimpan (' + size + ')');
  await ayu.click('[data-next]');
  ok(await ayu.locator('[data-logbook-photo] [data-photo-preview].flex').count() === 0 && await ayu.$eval('input[name=foto]', i => i.files.length) === 0, '"Catat customer berikutnya": foto direset');
  fs.unlinkSync(big);

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

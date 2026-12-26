// Kirim ganda (Prioritas 2, 26 Des 2026): dua permintaan simpan yang sama dikirim bersamaan (BA mengetuk ulang saat sinyal
// lambat) hanya boleh menghasilkan satu data — LogBook, surat permohonan, stok opname.
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const p = await (await browser.newContext()).newPage();
  await p.goto(B + '/login'); await p.fill('#email', 'ayu.ba@primaderma.id'); await p.fill('#password', 'Primaderma123');
  await p.click('button[type=submit]'); await p.waitForLoadState('load');
  const twice = (url, d) => p.evaluate(async ([u, d]) => {
    if (d.lampiran_surat) {
      const c = Object.assign(document.createElement('canvas'), { width: 32, height: 32 });
      d.lampiran_surat = new File([await new Promise(r => c.toBlob(r, 'image/jpeg'))], 'foto.jpg', { type: 'image/jpeg' });
    }
    return Promise.all([api(u, d), api(u, d)]).then(r => r.map(x => x.ok ? 'ok' : x.message));
  }, [url, d]);
  const store = env.lastStore('ayu.ba@primaderma.id');
  await p.goto(B + '/logbook/tambah');
  const w = sql("SELECT CONCAT(k.provinsi_kode, '|', k.kode, '|', kc.kode) FROM wil_kecamatan kc JOIN wil_kabupaten k ON k.kode = kc.kabupaten_kode LIMIT 1").split('|');
  const jual = sql(`SELECT p.id FROM products p JOIN store_stocks s ON s.produk_id = p.id AND s.store_id = ${store} WHERE p.jenis = 'Jual' AND p.status_aktif = 1 AND s.stok > 5 LIMIT 1`);
  const lb = () => +sql("SELECT COUNT(*) FROM logbooks l JOIN customers c ON c.id = l.customer_id WHERE c.no_hp = '081300009901'");
  let r = await twice('logbook/simpan', { store_id: store, no_hp: '081300009901', nama_customer: 'Uji Kirim Ganda', gender: 'Perempuan', provinsi_kode: w[0],
    kabupaten_kode: w[1], kecamatan_kode: w[2], jam_kunjungan: '11:00', topik_edukasi: 'Uji', 'items[0][produk_id]': jual, 'items[0][jenis_item]': 'Purchase', 'items[0][jumlah]': 1 });
  ok(lb() === 1 && r.includes('Data yang sama baru saja tersimpan.'), 'LogBook dikirim dua kali bersamaan → 1 LogBook (hasil: ' + r.join(',') + ', tersimpan ' + lb() + ')');

  const req = () => +sql("SELECT COUNT(*) FROM stock_requests WHERE keperluan = 'Uji kirim ganda'");
  r = await twice('permohonan/simpan', { store_id: store, keperluan: 'Uji kirim ganda', 'items[0][produk_id]': jual, 'items[0][jumlah]': 2, lampiran_surat: 1 });
  ok(req() === 1 && r.includes('Data yang sama baru saja tersimpan.'), 'Surat permohonan dikirim dua kali bersamaan → 1 surat (hasil: ' + r.join(',') + ', tersimpan ' + req() + ')');

  const mv = () => +sql(`SELECT COUNT(*) FROM stock_movements WHERE store_id = ${store} AND produk_id = ${jual}`);
  const before = mv();
  const stok = +sql(`SELECT stok FROM store_stocks WHERE store_id = ${store} AND produk_id = ${jual}`);
  r = await twice('stok/simpan_opname', { store_id: store, [`jumlah[${jual}]`]: stok - 1, [`alasan[${jual}]`]: 'hilang' });
  const op = mv() - before;
  ok(op === 1, 'Stok opname dikirim dua kali bersamaan → 1 mutasi stok (hasil: ' + r.join(',') + ', tersimpan ' + op + ')');

  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

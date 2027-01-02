const fs = require('fs');
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, password) {
    const p = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', password || 'Primaderma123');
    await p.click('button[type=submit]'); await env.afterLogin(p);   // BA/TL baru: pilih toko hari ini dulu
    return p;
  }
  const api = env.api;
  const req = id => sql(`SELECT CONCAT(status,'|',IFNULL(tahap,'-'),'|',tanpa_tl) FROM stock_requests WHERE id=${id}`);

  const admin = await login('rina.admin@primaderma.id');
  let x = await api(admin, 'master/simpan/kota', { nama_kota: 'Malang', kode_kota: 'MLG', provinsi_kode: '35' });
  const kota = sql("SELECT id FROM cities WHERE kode_kota='MLG'");
  x = await api(admin, 'master/simpan/toko', { nama_toko: 'Raya Kosmetik', kode: 'Raya', retailer_id: 1, kota_id: kota, alamat: 'Jl. Ijen, Malang', status_aktif: '1' });
  const toko = sql("SELECT id FROM stores WHERE kode='Raya'");
  x = await api(admin, 'master/simpan/ba', { nama_lengkap: 'Deca Sari', email: 'deca.ba@primaderma.id', no_hp: '081233334444', 'kota_ids[0]': kota, password: 'AwalSandi123', status_aktif: '1' });
  sql("UPDATE users SET wajib_ganti_sandi=0, tanda_tangan_url=(SELECT f FROM (SELECT tanda_tangan_url f FROM users WHERE id=10) t) WHERE email='deca.ba@primaderma.id'");
  await api(admin, 'penugasan-ba/simpan', { store_id: toko, 'ba_ids[0]': sql("SELECT id FROM users WHERE email='deca.ba@primaderma.id'") });   // toko aktif = ada BA (066)
  ok(kota && toko && sql(`SELECT COUNT(*) FROM users u JOIN roles r ON r.id=u.role_id WHERE r.kode='tl' AND u.kota_id=${kota}`) === '0', 'Data uji: kota Malang + toko + BA, tanpa Team Leader');

  const deca = await login('deca.ba@primaderma.id', 'AwalSandi123');
  await deca.goto(B + '/permohonan/buat');
  ok(/Kota toko ini belum punya Team Leader/.test(await deca.textContent('main')), 'Form surat: BA diberi tahu suratnya langsung ke Manager Retail');
  x = await api(deca, 'permohonan/simpan', { store_id: toko, keperluan: 'Tester habis di toko Malang.', 'items[0][produk_id]': 23, 'items[0][jumlah]': 2, 'items[0][alasan]': 'Baru', 'items[1][produk_id]': 35, 'items[1][jumlah]': 20, lampiran_kondisi: '@foto' });
  const std = sql('SELECT MAX(id) FROM stock_requests');
  ok(x.ok && req(std) === 'Menunggu|MR|1', `Surat tester/sample #${std}: tahap pertama Manager Retail, tanpa_tl = 1`);
  await deca.goto(B + '/permohonan/lihat/' + std);
  let main = await deca.textContent('main'), surat = await deca.textContent('[data-surat]');
  ok(/1 tahap persetujuan · tanpa Team Leader/.test(main) && /Menunggu Manager Retail/.test(main), 'Detail: 1 tahap persetujuan, label "tanpa Team Leader", status Menunggu Manager Retail');
  ok(/belum memiliki Team Leader/.test(surat) && !/Team Leader Wilayah/.test(surat) && /Manager Retail/.test(surat), 'Surat: catatan tanpa Team Leader, "Kepada" tanpa Team Leader');
  const bayu = await login('bayu.tl@primaderma.id');
  x = await api(bayu, 'permohonan/setujui/' + std);
  ok(!x.ok && req(std) === 'Menunggu|MR|1', 'Team Leader kota lain tidak bisa memutuskan surat Malang');
  const sinta = await login('sinta.mr@primaderma.id');
  ok(await sinta.locator(`[data-mr-queue] a[href$="/permohonan/lihat/${std}"]`).count() === 1, 'Dashboard Manager Retail: surat Malang langsung masuk antrean');
  x = await api(sinta, 'permohonan/setujui/' + std, { lampiran_ok: 1, cara_kirim: 'Ekspedisi' });
  ok(x.ok && req(std).startsWith('Disetujui|-|'), 'Manager Retail menyetujui → surat tester/sample selesai');
  await deca.goto(B + '/permohonan/lihat/' + std);
  ok(await deca.locator('[data-surat] img[alt^="Tanda tangan"]').count() === 2, 'Surat selesai: 2 tanda tangan (pemohon & Manager Retail)');

  const outboxBefore = fs.existsSync(env.OUTBOX) ? fs.readdirSync(env.OUTBOX) : [];
  x = await api(deca, 'permohonan/simpan', { store_id: toko, keperluan: 'Restock produk jual.', 'items[0][produk_id]': 1, 'items[0][jumlah]': 6, lampiran_surat: '@foto' });
  const jual = sql('SELECT MAX(id) FROM stock_requests');
  ok(x.ok && req(jual) === 'Menunggu|MR|1', `Surat produk jual #${jual}: mulai di Manager Retail`);
  x = await api(sinta, 'permohonan/setujui/' + jual, { lampiran_ok: 1 });
  ok(x.ok && req(jual).startsWith('Disetujui|-|1') && /email/i.test(x.message), 'Manager Retail menyetujui → surat produk jual selesai & langsung dikirim ke distributor');
  await deca.goto(B + '/permohonan/lihat/' + jual);
  ok(await deca.locator('[data-store-sign]').count() === 0 && await deca.locator('[data-surat] img[alt^="Tanda tangan"]').count() === 2, 'Tanpa panel tanda tangan toko; surat: pemohon & Manager Retail');
  const outbox = fs.readdirSync(env.OUTBOX).filter(f => !outboxBefore.includes(f));
  const eml = outbox.length ? fs.readFileSync(env.OUTBOX + '/' + outbox[0], 'latin1') : '';
  const html = Buffer.from((eml.match(/Content-Type: text\/html[^\r\n]*\r?\n(?:[^\r\n]+\r?\n)*\r?\n([A-Za-z0-9+\/=\r\n]+)/) || ['', ''])[1].replace(/\s/g, ''), 'base64').toString('utf8');
  ok(outbox.length === 1 && /disetujui Manager Retail\./.test(html) && !/Team Leader|Admin Wilayah/.test(html), 'Email distributor: "disetujui Manager Retail." (tanpa Team Leader / Admin Wilayah)');

  // Manager Retail memantau semua BA (nasional, keputusan 24 Des 2026); ringkasan BA di Dashboard tetap kota tanpa TL
  const ba = sql("SELECT id FROM users WHERE email='deca.ba@primaderma.id'");
  const pages = {};
  for (const u of ['target', 'performa', 'logbook']) pages[u] = (await sinta.goto(B + '/' + u)).status();
  ok(Object.values(pages).every(s => s === 200), 'Hak bawaan Manager Retail: Target, Performa, LogBook terbuka — ' + JSON.stringify(pages));
  await sinta.goto(B + '/logbook');
  const baOptions = await sinta.$$eval('select[name=ba] option', os => os.map(o => o.textContent.trim()));
  ok(baOptions.includes('DECA SARI') && baOptions.includes('Ayu Pratiwi'), 'Pantauan BA nasional: Deca (Malang, tanpa TL) & Ayu (Kediri, ada TL) — ' + baOptions.join(', '));
  ok(!/kota tanpa TL/.test(await sinta.textContent('header')), 'Header halaman pemantauan BA tanpa label "Wilayah kota tanpa TL"');
  ok((await sinta.goto(B + '/performa/ba/10')).status() === 200 && (await sinta.goto(B + '/performa/ba/' + ba)).status() === 200, 'Performa: BA kota ber-TL & BA Malang terbuka');
  await sinta.goto(B + '/dashboard');
  main = await sinta.textContent('main');
  ok(/LogBook hari ini/.test(main) && /Menunggu Validasi Anda/.test(main) && /belum punya Team Leader: Malang\./.test(main), 'Dashboard Manager Retail: ringkasan BA kota tanpa TL (Malang) + antrean surat');

  x = await api(admin, 'pengguna/simpan', { nama_lengkap: 'April Arza', email: 'april.tl@primaderma.id', role: 'tl', 'kota_ids[0]': kota, password: 'AwalSandi123', status_aktif: 1 });
  sql("INSERT INTO tl_stocks (user_id, produk_id, on_hand, reserved, diperbarui_pada) SELECT id, 36, 50, 0, NOW() FROM users WHERE email = 'april.tl@primaderma.id'");
  x = await api(deca, 'permohonan/simpan', { store_id: toko, keperluan: 'Sample untuk event.', 'items[0][produk_id]': 36, 'items[0][jumlah]': 10, lampiran_kondisi: '@foto' });
  const after = sql('SELECT MAX(id) FROM stock_requests');
  ok(x.ok && req(after) === 'Menunggu|TL|0' && sql(`SELECT jalur FROM stock_requests WHERE id = ${after}`) === 'tl',
    'Setelah ada Team Leader Malang: surat baru mulai di Team Leader (tanpa_tl = 0), dipesan dari stok TL');
  ok(req(std).endsWith('|1'), 'Surat lama tetap tercatat tanpa Team Leader');
  await deca.goto(B + '/permohonan/buat');
  ok(!/belum punya Team Leader/.test(await deca.textContent('main')), 'Form surat tidak lagi menampilkan pemberitahuan tanpa Team Leader');

  // Kota Malang kini punya TL → pemantauan BA-nya otomatis pindah ke TL (tanpa mencabut hak Manager Retail)
  await sinta.goto(B + '/dashboard');
  ok(/Semua kota sudah punya Team Leader aktif/.test(await sinta.textContent('main')), 'Dashboard Manager Retail: pemberitahuan semua kota sudah ber-TL');
  ok((await sinta.goto(B + '/performa/ba/' + ba)).status() === 200, 'Setelah Malang punya TL: BA Malang tetap terlihat Manager Retail (nasional)');
  ok((await sinta.goto(B + '/permohonan')).status() === 200 && (await sinta.goto(B + '/master/toko')).status() === 403,
    'Surat permohonan tetap terbuka (cakupan penuh); Data Master Toko tertutup bagi MR (migrasi 111)');

  console.log('\nJS errors: ' + (errors.length ? errors.join('\n') : 'none'));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

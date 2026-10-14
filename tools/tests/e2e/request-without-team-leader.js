const { chromium } = require('playwright-core');
const fs = require('fs');
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await chromium.launch(env.browserOptions());
  const errors = [];
  async function login(email, password) {
    const p = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', password || 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForURL(/dashboard/);
    return p;
  }
  const api = (p, url, data) => p.evaluate(([u, d]) => api(u, d), [url, data || {}]);
  const req = id => sql(`SELECT CONCAT(status,'|',IFNULL(tahap,'-'),'|',tanpa_tl) FROM stock_requests WHERE id=${id}`);

  const admin = await login('rina.admin@primaderma.id');
  let x = await api(admin, 'master/simpan/kota', { nama_kota: 'Malang', kode_kota: 'MLG', provinsi_kode: '35' });
  const kota = sql("SELECT id FROM cities WHERE kode_kota='MLG'");
  x = await api(admin, 'master/simpan/toko', { nama_toko: 'Raya Kosmetik', kode: 'Raya', retailer_id: 1, kota_id: kota, alamat: 'Jl. Ijen, Malang', status_aktif: '1' });
  const toko = sql("SELECT id FROM stores WHERE kode='Raya'");
  x = await api(admin, 'master/simpan/ba', { nama_lengkap: 'Deca Sari', email: 'deca.ba@primaderma.id', no_hp: '081233334444', kota_id: kota, password: 'AwalSandi123', status_aktif: '1' });
  sql("UPDATE users SET wajib_ganti_sandi=0, tanda_tangan_url=(SELECT f FROM (SELECT tanda_tangan_url f FROM users WHERE id=10) t) WHERE email='deca.ba@primaderma.id'");
  ok(kota && toko && sql(`SELECT COUNT(*) FROM users u JOIN roles r ON r.id=u.role_id WHERE r.kode='tl' AND u.kota_id=${kota}`) === '0', 'Data uji: kota Malang + toko + BA, tanpa Team Leader');

  const deca = await login('deca.ba@primaderma.id', 'AwalSandi123');
  await deca.goto(B + '/permohonan/buat');
  ok(/Kota Anda belum punya Team Leader/.test(await deca.textContent('main')), 'Form surat: BA diberi tahu suratnya langsung ke Manager Retail');
  x = await api(deca, 'permohonan/simpan', { store_id: toko, keperluan: 'Tester habis di toko Malang.', 'items[0][produk_id]': 23, 'items[0][jumlah]': 2, 'items[1][produk_id]': 35, 'items[1][jumlah]': 20 });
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
  x = await api(sinta, 'permohonan/setujui/' + std);
  ok(x.ok && req(std).startsWith('Disetujui|-|'), 'Manager Retail menyetujui → surat tester/sample selesai');
  await deca.goto(B + '/permohonan/lihat/' + std);
  ok(await deca.locator('[data-surat] img[alt^="Tanda tangan"]').count() === 2, 'Surat selesai: 2 tanda tangan (pemohon & Manager Retail)');

  const outboxBefore = fs.existsSync(env.OUTBOX) ? fs.readdirSync(env.OUTBOX) : [];
  x = await api(deca, 'permohonan/simpan', { store_id: toko, keperluan: 'Restock produk jual.', 'items[0][produk_id]': 1, 'items[0][jumlah]': 6 });
  const jual = sql('SELECT MAX(id) FROM stock_requests');
  ok(x.ok && req(jual) === 'Menunggu|MR|1', `Surat produk jual #${jual}: mulai di Manager Retail`);
  x = await api(sinta, 'permohonan/setujui/' + jual);
  ok(x.ok && req(jual) === 'Menunggu|AW|1', 'Manager Retail → lanjut Admin Wilayah');
  const fajar = await login('fajar.aw@primaderma.id');
  x = await api(fajar, 'permohonan/setujui/' + jual);
  ok(x.ok && req(jual) === 'Menunggu|TOKO|1', 'Admin Wilayah Jawa Timur → lanjut tanda tangan toko');
  await deca.goto(B + '/permohonan/lihat/' + jual);
  ok(/disetujui Manager Retail, dan Admin Wilayah/.test(await deca.textContent('[data-store-sign]')) && !/Team Leader/.test(await deca.textContent('[data-store-sign]')), 'Panel tanda tangan toko tanpa menyebut Team Leader');
  await deca.click('[data-modal-open="#store-sign-modal"]'); await deca.waitForTimeout(300);
  await deca.fill('#st-nama', 'Ibu Raya');
  const box = await deca.locator('[data-sign-canvas]').boundingBox();
  await deca.mouse.move(box.x + 30, box.y + 110); await deca.mouse.down();
  for (let i = 0; i <= 40; i++) await deca.mouse.move(box.x + 30 + i * 6, box.y + 95 + Math.sin(i / 3) * 35);
  await deca.mouse.up();
  await Promise.all([deca.waitForResponse(r => /ttd_toko/.test(r.url())), deca.click('#store-sign-modal button[type=submit]')]);
  await deca.waitForTimeout(800);
  ok(req(jual).startsWith('Disetujui|-|1'), 'Tanda tangan toko → surat produk jual selesai');
  const outbox = fs.readdirSync(env.OUTBOX).filter(f => !outboxBefore.includes(f));
  const eml = outbox.length ? fs.readFileSync(env.OUTBOX + '/' + outbox[0], 'latin1') : '';
  const html = Buffer.from((eml.match(/Content-Type: text\/html[^\r\n]*\r?\n(?:[^\r\n]+\r?\n)*\r?\n([A-Za-z0-9+\/=\r\n]+)/) || ['', ''])[1].replace(/\s/g, ''), 'base64').toString('utf8');
  ok(/disetujui Manager Retail, dan Admin Wilayah/.test(html) && !/Team Leader/.test(html), 'Email distributor: "disetujui Manager Retail, dan Admin Wilayah" (tanpa Team Leader)');

  // Manager Retail memantau BA langsung — hanya di kota yang belum punya Team Leader (hak bawaan, cakupan otomatis)
  const ba = sql("SELECT id FROM users WHERE email='deca.ba@primaderma.id'");
  const d = new Date(Date.now() + 2 * 864e5); while ([0, 6].includes(d.getDay())) d.setDate(d.getDate() + 1);   // hari kerja (Minggu = libur demo)
  const tanggal = d.toISOString().slice(0, 10);
  const pages = {};
  for (const u of ['jadwal', 'target', 'performa', 'logbook', 'riwayat/kunjungan']) pages[u] = (await sinta.goto(B + '/' + u)).status();
  ok(Object.values(pages).every(s => s === 200), 'Hak bawaan Manager Retail: Jadwal, Target, Performa, LogBook, Riwayat kunjungan terbuka — ' + JSON.stringify(pages));
  await sinta.goto(B + '/riwayat/kunjungan');
  const baOptions = await sinta.$$eval('select[name=ba] option', os => os.map(o => o.textContent.trim()));
  ok(baOptions.includes('Deca Sari') && !baOptions.includes('Ayu Pratiwi'), 'Pantauan BA hanya kota tanpa TL: Deca (Malang) ada, Ayu (Kediri, ada TL) tidak — ' + baOptions.join(', '));
  ok(/kota tanpa TL/.test(await sinta.textContent('header')), 'Header halaman pemantauan BA: "Wilayah kota tanpa TL"');
  ok((await sinta.goto(B + '/performa/ba/10')).status() === 404 && (await sinta.goto(B + '/performa/ba/' + ba)).status() === 200, 'Performa: BA kota ber-TL → 404, BA Malang terbuka');
  await sinta.goto(B + '/dashboard');
  main = await sinta.textContent('main');
  ok(/Kunjungan hari ini/.test(main) && /Menunggu Validasi Anda/.test(main) && /belum punya Team Leader: Malang\./.test(main), 'Dashboard Manager Retail: ringkasan BA kota tanpa TL (Malang) + antrean surat');
  x = await api(sinta, 'jadwal/simpan', { ba_id: 10, store_id: 1, tanggal });
  ok(!x.ok && sql(`SELECT COUNT(*) FROM schedules WHERE ba_id=10 AND tanggal='${tanggal}' AND dibuat_oleh=7`) === '0', 'Manager Retail tidak bisa menjadwalkan BA kota yang sudah punya TL — ' + x.message);
  x = await api(sinta, 'jadwal/simpan', { ba_id: ba, store_id: toko, tanggal });
  ok(x.ok && sql(`SELECT COUNT(*) FROM schedules WHERE ba_id=${ba} AND store_id=${toko} AND tanggal='${tanggal}'`) === '1', `Manager Retail membuat jadwal manual BA Malang (${tanggal}) — ${x.message}`);

  x = await api(admin, 'pengguna/simpan', { nama_lengkap: 'April Arza', email: 'april.tl@primaderma.id', role: 'tl', kota_id: kota, password: 'AwalSandi123', status_aktif: 1 });
  x = await api(deca, 'permohonan/simpan', { store_id: toko, keperluan: 'Sample untuk event.', 'items[0][produk_id]': 36, 'items[0][jumlah]': 10 });
  const after = sql('SELECT MAX(id) FROM stock_requests');
  ok(x.ok && req(after) === 'Menunggu|TL|0', 'Setelah ada Team Leader Malang: surat baru mulai di Team Leader (tanpa_tl = 0)');
  ok(req(std).endsWith('|1'), 'Surat lama tetap tercatat tanpa Team Leader');
  await deca.goto(B + '/permohonan/buat');
  ok(!/belum punya Team Leader/.test(await deca.textContent('main')), 'Form surat tidak lagi menampilkan pemberitahuan tanpa Team Leader');

  // Kota Malang kini punya TL → pemantauan BA-nya otomatis pindah ke TL (tanpa mencabut hak Manager Retail)
  await sinta.goto(B + '/dashboard');
  x = await api(sinta, 'jadwal/simpan', { ba_id: ba, store_id: toko, tanggal });
  ok(!x.ok, 'Manager Retail tidak bisa lagi mengubah jadwal BA Malang — ' + x.message);
  ok(/Semua kota sudah punya Team Leader aktif/.test(await sinta.textContent('main')), 'Dashboard Manager Retail: pemberitahuan semua kota sudah ber-TL');
  ok((await sinta.goto(B + '/performa/ba/' + ba)).status() === 404, 'Setelah Malang punya TL: BA Malang keluar dari pantauan Manager Retail');
  ok((await sinta.goto(B + '/permohonan')).status() === 200 && (await sinta.goto(B + '/master/toko')).status() === 200, 'Surat permohonan & Data Master tetap terbuka (cakupan penuh)');

  console.log('\nJS errors: ' + (errors.length ? errors.join('\n') : 'none'));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

// Alur Tester & Sample baru (fitur 3, migrasi 047 & 053): BA → TL → MR; MR memilih cara kirim saat menyetujui (jasa ekspedisi + nama ekspedisi &
// resi opsional / diantar Team Leader, Manager Retail, driver pabrik) — juga lewat link TTD; surat dikirim ke email pabrik / gudang;
// ekspedisi & resi bisa diisi belakangan. Juga: sidebar tanpa menu akun bawah (sudah ada di menu Akun).
const env = require('../lib/env');
const fs = require('fs');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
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
  const req = id => sql(`SELECT CONCAT(status, '|', IFNULL(tahap, '-'), '|', IFNULL(cara_kirim, '-'), '|', IFNULL(pengantar, '-'), '|', IFNULL(ekspedisi, '-'), '|', IFNULL(no_resi, '-')) FROM stock_requests WHERE id = ${id}`);
  const lastMail = id => sql(`SELECT CONCAT(status, '|', penerima, '|', subjek) FROM email_log WHERE request_id = ${id} ORDER BY id DESC LIMIT 1`);
  const ayu = await login('ayu.ba@primaderma.id');
  const bayu = await login('bayu.tl@primaderma.id');
  const sinta = await login('sinta.mr@primaderma.id', { width: 390, height: 844 });
  const atMr = async note => {
    await api(ayu, 'permohonan/simpan', { store_id: env.lastStore(10), keperluan: 'Sample untuk event ' + note, 'items[0][produk_id]': 36, 'items[0][jumlah]': 10, lampiran_kondisi: '@foto' });
    const id = sql('SELECT MAX(id) FROM stock_requests');
    await api(bayu, 'permohonan/setujui/' + id, { lampiran_ok: 1 });   // tahap TL: tanpa cara kirim
    return id;
  };
  const outboxBefore = fs.existsSync(env.OUTBOX) ? fs.readdirSync(env.OUTBOX) : [];

  // ---------------------------------------------------------------- sidebar: menu akun bawah dibuang (ada di menu Akun)
  ok(await bayu.locator('#sidebar a[href$="/logout"], #sidebar a[href$="akun/password"]').count() === 0 && await bayu.locator('#user-menu a[href$="/logout"]').count() === 1
    && await bayu.locator('#user-menu a[href$="akun/password"]').count() === 1, 'Sidebar tanpa Ganti Password / Keluar; tetap ada di menu Akun');

  // ---------------------------------------------------------------- MR menyetujui di aplikasi (HP): jasa ekspedisi + nama + resi
  const a = await atMr('A');
  ok(req(a) === 'Menunggu|MR|-|-|-|-', 'Data uji: surat sample lolos TL tanpa cara kirim, menunggu MR');
  await sinta.goto(B + '/permohonan/lihat/' + a);
  ok(await sinta.isVisible('[data-decide] [data-ship]') && await sinta.isDisabled('[data-approve]') && await sinta.isHidden('[name=pengantar]') && await sinta.isHidden('[name=no_resi]') && await sinta.isHidden('[name=ekspedisi]'),
    'Kartu validasi MR: pilihan cara kirim tampil, Setujui nonaktif sampai dipilih');
  await sinta.click('input[name=cara_kirim][value=Antar] + span');
  ok(await sinta.isVisible('[name=pengantar]') && await sinta.isHidden('[name=no_resi]') && await sinta.isHidden('[name=ekspedisi]') && await sinta.isDisabled('[data-approve]'), 'Diantar sendiri → pilih pengantar dulu (Setujui masih nonaktif)');
  await sinta.click('input[name=cara_kirim][value=Ekspedisi] + span');
  ok(!/Pandu/.test(await sinta.textContent('[data-decide] [data-ship]')), 'Pilihan cara kirim tidak menyebut nama Pandu ("Jasa ekspedisi")');
  await sinta.fill('[name=ekspedisi]', '  Pandu   Logistik ');
  await sinta.fill('[name=no_resi]', 'pnd 123456');
  ok(await sinta.isVisible('[name=no_resi]') && await sinta.isVisible('[name=ekspedisi]') && await sinta.isHidden('[name=pengantar]') && await sinta.isEnabled('[data-approve]'), 'Jasa ekspedisi → isian nama ekspedisi & resi (opsional) muncul, Setujui aktif');
  await sinta.evaluate(AXE);
  const v = await sinta.evaluate(async () => (await axe.run('[data-decide]', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
  ok(v.length === 0, 'axe kartu validasi + cara kirim (HP): ' + (v.join(', ') || '0 pelanggaran'));
  await sinta.click('[data-approve]'); await sinta.click('[data-confirm-accept]');
  await sinta.waitForSelector('[data-shipping]', { timeout: 10000 }).catch(() => {});
  ok(req(a) === 'Disetujui|-|Ekspedisi|-|Pandu Logistik|PND 123456', 'Tersimpan: jasa ekspedisi, nama dirapikan, no. resi huruf besar');
  ok(lastMail(a) === 'Disimpan|gudang@primaderma.example.com|Surat Permohonan Tester & Sample ' + sql(`SELECT nomor FROM stock_requests WHERE id = ${a}`) + ' — ' + sql(`SELECT s.nama_toko FROM stock_requests r JOIN stores s ON s.id = r.store_id WHERE r.id = ${a}`) + ', Kediri',
    'Email otomatis ke pabrik / gudang (subjek "Tester & Sample")');
  const eml = fs.readdirSync(env.OUTBOX).filter(f => !outboxBefore.includes(f)).map(f => fs.readFileSync(env.OUTBOX + '/' + f, 'latin1')).join('\n');
  const html = Buffer.from((eml.match(/Content-Type: text\/html[^\r\n]*\r?\n(?:[^\r\n]+\r?\n)*\r?\n([A-Za-z0-9+\/=\r\n]+)/) || ['', ''])[1].replace(/\s/g, ''), 'base64').toString('utf8');
  ok(/Pabrik \/ Gudang/.test(html) && /Jasa ekspedisi Pandu Logistik · resi PND 123456/.test(html), 'Isi email gudang: sapaan Pabrik / Gudang + cara kirim & resi');
  ok(/Jasa ekspedisi Pandu Logistik · resi PND 123456/.test(await sinta.textContent('[data-timeline]')) && /Dikirim ke pabrik \/ gudang/.test(await sinta.textContent('[data-timeline]')), 'Linimasa: "Dikirim ke pabrik / gudang" + cara kirim');
  ok((await sinta.textContent('[data-shipping]')).includes('PND 123456') && (await sinta.textContent('[data-shipping]')).includes('Pandu Logistik')
    && (await sinta.textContent('[data-surat]')).includes('Cara kirim:') && (await sinta.textContent('[data-surat]')).includes('Pandu Logistik'), 'Kartu Pengiriman & isi surat menampilkan cara kirim');

  // ---------------------------------------------------------------- ekspedisi & no. resi diubah belakangan
  await sinta.fill('#ekspedisi-input', 'JNE');
  await sinta.fill('#resi-input', 'jne-998877');
  await Promise.all([sinta.waitForResponse(r => /permohonan\/resi/.test(r.url())), sinta.click('[data-resi-form] button[type=submit]')]);
  await sinta.waitForLoadState('networkidle'); await sinta.waitForTimeout(500);   // halaman dimuat ulang
  ok(req(a).endsWith('|JNE|JNE-998877'), 'MR mengubah nama ekspedisi & no. resi dari kartu Pengiriman');
  const x0 = await api(sinta, 'permohonan/resi/' + a, { ekspedisi: 'x'.repeat(61), no_resi: 'JNE-998877' });
  ok(!x0.ok && x0.errors && x0.errors.ekspedisi && req(a).endsWith('|JNE|JNE-998877'), 'Nama ekspedisi > 60 karakter ditolak');
  let x = await api(ayu, 'permohonan/resi/' + a, { no_resi: 'XYZ1234' });
  const y = await api(sinta, 'permohonan/resi/' + a, { no_resi: '!!' });
  ok(!x.ok && !y.ok && req(a).endsWith('|JNE|JNE-998877'), 'BA tidak bisa mengubah resi; resi tidak sah ditolak');
  await api(ayu, 'permohonan/terima/' + a, { [`items[${sql(`SELECT id FROM stock_request_items WHERE request_id = ${a}`)}][kondisi]`]: 'Sesuai' });
  x = await api(sinta, 'permohonan/resi/' + a, { no_resi: 'JNE-111' });
  ok(!x.ok, 'Setelah kiriman dicatat diterima, resi tidak bisa diubah lagi');

  // ---------------------------------------------------------------- validasi server
  const b = await atMr('B');
  x = await api(sinta, 'permohonan/setujui/' + b);
  ok(!x.ok && x.errors && x.errors.cara_kirim && req(b) === 'Menunggu|MR|-|-|-|-', 'Tanpa cara kirim → ditolak, surat tetap menunggu MR');
  x = await api(sinta, 'permohonan/setujui/' + b, { cara_kirim: 'Antar' });
  ok(!x.ok && x.errors && x.errors.pengantar, 'Diantar sendiri tanpa pengantar → ditolak');
  x = await api(sinta, 'permohonan/setujui/' + b, { cara_kirim: 'Ekspedisi', no_resi: '<b>' });
  ok(!x.ok && x.errors && x.errors.no_resi, 'No. resi tidak sah → ditolak');
  x = await api(sinta, 'permohonan/setujui/' + b, { cara_kirim: 'Pandu' });
  ok(!x.ok && x.errors && x.errors.cara_kirim && req(b) === 'Menunggu|MR|-|-|-|-', 'Nilai lama "Pandu" sebagai cara kirim tidak diterima lagi');
  x = await api(sinta, 'permohonan/setujui/' + b, { cara_kirim: 'Antar', pengantar: 'MR', ekspedisi: 'ABAIKAN', no_resi: 'ABAIKAN1' });
  await sinta.goto(B + '/permohonan/lihat/' + b);
  ok(x.ok && req(b) === 'Disetujui|-|Antar|MR|-|-' && /Diantar sendiri oleh Manager Retail/.test(await sinta.textContent('[data-shipping]')) && await sinta.locator('[data-resi-form]').count() === 0,
    'Diantar Manager Retail: tersimpan tanpa resi; kartu Pengiriman tanpa form resi');

  // ---------------------------------------------------------------- lewat link TTD (tanpa login)
  await api(sinta, 'akun/simpan_pin', { pin: PIN, pin2: PIN, password: 'Primaderma123' });
  const c = await atMr('C');
  const link = await api(ayu, 'permohonan/buat_link/' + c, { mr_id: sql("SELECT id FROM users WHERE email = 'sinta.mr@primaderma.id'") });
  const pub = await (await browser.newContext({ viewport: { width: 390, height: 844 } })).newPage();
  pub.on('pageerror', e => errors.push('publik: ' + e.message));
  await pub.goto(link.link);
  ok(await pub.isVisible('[data-ttd-form] [data-ship]') && await pub.isHidden('[name=pengantar]') && await pub.isHidden('[name=ekspedisi]'), 'Halaman link TTD: pilihan cara kirim tampil, isian lanjutan tersembunyi sampai dipilih');
  await pub.click('input[name=cara_kirim][value=Ekspedisi] + span');
  ok(await pub.isVisible('[name=ekspedisi]') && await pub.isVisible('[name=no_resi]') && await pub.isHidden('[name=pengantar]'), 'Link TTD: Jasa ekspedisi → nama ekspedisi & resi, "Diantar oleh" tersembunyi');
  await pub.click('input[name=cara_kirim][value=Antar] + span');
  ok(await pub.isVisible('[name=pengantar]') && await pub.isHidden('[name=ekspedisi]'), 'Link TTD: "Diantar oleh" hanya aktif untuk Diantar sendiri');
  await pub.evaluate(() => document.querySelectorAll('input[name=cara_kirim]').forEach(r => { r.checked = false; }));
  await pub.fill('#ttd-pin', PIN);
  await Promise.all([pub.waitForNavigation(), pub.click('[data-ttd-form] button[value="Disetujui"]')]);
  ok(/cara kirim/i.test(await pub.textContent('[data-ttd-error]')) && req(c) === 'Menunggu|MR|-|-|-|-' && sql(`SELECT IFNULL(dipakai_pada, '-') FROM approval_links WHERE request_id = ${c}`) === '-',
    'Link TTD tanpa cara kirim: ditolak dengan pesan, link belum terpakai');
  await pub.fill('#ttd-pin', PIN);
  await pub.click('input[name=cara_kirim][value=Antar] + span');
  await pub.selectOption('[name=pengantar]', 'Driver');
  await Promise.all([pub.waitForNavigation(), pub.click('[data-ttd-form] button[value="Disetujui"]')]);
  ok(req(c) === 'Disetujui|-|Antar|Driver|-|-' && lastMail(c).startsWith('Disimpan|gudang@primaderma.example.com'), 'Link TTD: disetujui, diantar driver pabrik, email ke gudang');

  // ---------------------------------------------------------------- email gudang kosong → gagal, Admin kirim ulang
  const rina = await login('rina.admin@primaderma.id');
  sql("UPDATE app_settings SET nilai = '' WHERE kunci = 'email_gudang'");
  const d = await atMr('D');
  x = await api(sinta, 'permohonan/setujui/' + d, { cara_kirim: 'Ekspedisi' });
  ok(x.ok && req(d) === 'Disetujui|-|Ekspedisi|-|-|-' && lastMail(d).startsWith('Gagal|-') && /email pabrik \/ gudang di Pengaturan/.test(x.message), 'Email gudang kosong: surat tetap disetujui, email Gagal, pesan menyebut Pengaturan');
  sql("UPDATE app_settings SET nilai = 'gudang@primaderma.example.com' WHERE kunci = 'email_gudang'");
  x = await api(rina, 'permohonan/kirim_email/' + d);
  ok(x.ok && lastMail(d).startsWith('Disimpan|gudang@primaderma.example.com'), 'Admin mengirim ulang email surat Tester & Sample');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

// Pengiriman email lewat SMTP (akun email cPanel): pengaturan dari email.local.php (tidak masuk git; di uji: PF_EMAIL_LOCAL di folder uji),
// halaman Pengaturan menampilkan status SMTP + "Kirim email uji". Uji memakai server SMTP palsu lokal (127.0.0.1:2525, tanpa TLS)
// untuk menangkap email yang benar-benar dikirim aplikasi (uji, surat Produk Jual + PDF), lalu memastikan kegagalan tercatat jelas.
const env = require('../lib/env');
const fs = require('fs');
const net = require('net');
const path = require('path');
const B = env.BASE + '/index.php';
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };
const LOCAL = process.env.PF_EMAIL_LOCAL;   // run.sh: tools/tests/.storage/email.local.php — bukan file milik laptop
const PORT = 2525;

/** Server SMTP minimal: menyimpan tiap pesan (from, to[], data) */
function fakeSmtp() {
  const inbox = [];
  const server = net.createServer(sock => {
    let buf = '', inData = false, msg = { from: '', to: [], data: '' };
    sock.write('220 uji ESMTP\r\n');
    sock.on('data', chunk => {
      buf += chunk.toString('latin1');
      let i;
      while ((i = buf.indexOf('\r\n')) !== -1) {
        const line = buf.slice(0, i); buf = buf.slice(i + 2);
        if (inData) {
          if (line === '.') { inData = false; inbox.push(msg); msg = { from: '', to: [], data: '' }; sock.write('250 OK diterima\r\n'); }
          else msg.data += line + '\n';
          continue;
        }
        const cmd = line.slice(0, 4).toUpperCase();
        if (cmd === 'EHLO' || cmd === 'HELO') sock.write('250 uji\r\n');
        else if (cmd === 'MAIL') { msg.from = line; sock.write('250 OK\r\n'); }
        else if (cmd === 'RCPT') { msg.to.push(line); sock.write('250 OK\r\n'); }
        else if (cmd === 'DATA') { inData = true; sock.write('354 lanjut\r\n'); }
        else if (cmd === 'QUIT') { sock.write('221 bye\r\n'); sock.end(); }
        else sock.write('250 OK\r\n');
      }
    });
    sock.on('error', () => {});
  });
  return new Promise(res => server.listen(PORT, '127.0.0.1', () => res({ inbox, close: () => new Promise(r => server.close(r)) })));
}
const writeLocal = () => fs.writeFileSync(LOCAL, `<?php defined('BASEPATH') OR exit('No direct script access allowed');
$email_local = array('smtp_host' => '127.0.0.1', 'smtp_port' => ${PORT}, 'smtp_crypto' => '', 'smtp_user' => '', 'smtp_pass' => '',
  'mail_from' => 'produk@ufienterprise.com', 'mail_from_name' => 'Primaderma · Produk');
`);
const removeLocal = () => { try { fs.unlinkSync(LOCAL); } catch (e) {} };
process.on('exit', removeLocal);   // jangan tinggalkan pengaturan SMTP uji

(async () => {
  if (!LOCAL || path.resolve(LOCAL) === path.resolve(env.ROOT, 'application/config/email.local.php')) { console.log('FAIL PF_EMAIL_LOCAL harus menunjuk file di folder uji (jalankan lewat run.sh)'); process.exit(1); }
  fs.mkdirSync(path.dirname(LOCAL), { recursive: true });
  removeLocal();   // sisa uji sebelumnya (folder uji, aman dihapus)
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
  const rina = await login('rina.admin@primaderma.id');
  let smtp = null;
  try {
    // ---------------------------------------------------------------- tanpa SMTP: email disimpan di outbox
    await rina.goto(B + '/pengaturan/email');
    ok(await rina.locator('[data-smtp-status="belum"]').count() === 1 && /belum benar-benar terkirim/.test(await rina.textContent('[data-smtp]')), 'Pengaturan: SMTP "Belum diatur" + peringatan email belum terkirim');
    let x = await api(rina, 'pengaturan/tes_email', { email_uji: 'cek@contoh.com' });
    ok(x.ok && /disimpan di outbox/.test(x.message), 'Email uji tanpa SMTP: disimpan di outbox (pesan jelas)');
    x = await api(rina, 'pengaturan/tes_email', { email_uji: 'bukan-email' });
    ok(!x.ok && x.errors && x.errors.email_uji, 'Alamat tujuan tidak sah ditolak');
    const ayu = await login('ayu.ba@primaderma.id');
    ok(!(await api(ayu, 'pengaturan/tes_email', { email_uji: 'cek@contoh.com' })).ok, 'BA tidak bisa mengirim email uji');

    // ---------------------------------------------------------------- dengan email.local.php → SMTP
    smtp = await fakeSmtp();
    writeLocal();
    await rina.goto(B + '/pengaturan/email');
    const info = (await rina.textContent('[data-smtp]')).replace(/\s+/g, ' ');
    ok(await rina.locator('[data-smtp-status="aktif"]').count() === 1 && info.includes('127.0.0.1:2525') && info.includes('produk@ufienterprise.com') && !/kata sandi\b(?! kosong)/.test(info),
      'Pengaturan: SMTP "Aktif" dari email.local.php (server, pengirim; tanpa menampilkan kata sandi)');
    await rina.fill('#email-uji', 'admin.uji@contoh.com');
    await Promise.all([rina.waitForResponse(r => /tes_email/.test(r.url())), rina.click('[data-smtp-test] button[type=submit]')]);
    await rina.waitForTimeout(300);
    const t = smtp.inbox[0];
    ok(t && /produk@ufienterprise\.com/.test(t.from) && /admin\.uji@contoh\.com/.test(t.to.join()) && /Subject: =\?UTF-8\?/i.test(t.data) && /Email uji Prima Field|RW1haWwgdWpp/.test(t.data),
      'Kirim email uji (form): diterima server SMTP — dari produk@ufienterprise.com ke alamat uji');

    // surat Produk Jual disetujui MR → email ke distributor lewat SMTP, PDF terlampir, status "Terkirim"
    const bayu = await login('bayu.tl@primaderma.id');
    const sinta = await login('sinta.mr@primaderma.id');
    x = await api(ayu, 'permohonan/simpan', { store_id: env.lastStore(10), keperluan: 'Restock produk jual (uji SMTP)', 'items[0][produk_id]': 1, 'items[0][jumlah]': 6, lampiran_surat: '@foto' });
    const id = sql('SELECT MAX(id) FROM stock_requests');
    await api(bayu, 'permohonan/setujui/' + id, { lampiran_ok: 1 });
    x = await api(sinta, 'permohonan/setujui/' + id);
    const m = smtp.inbox[1];
    ok(x.ok && /Email terkirim ke distributor\.kediri@example\.com/.test(x.message) && sql(`SELECT status FROM email_log WHERE request_id = ${id} ORDER BY id DESC LIMIT 1`) === 'Terkirim',
      'Surat Produk Jual disetujui MR → email "Terkirim" (bukan outbox) — ' + x.message);
    ok(m && /distributor\.kediri@example\.com/.test(m.to.join()) && /application\/pdf/i.test(m.data) && /Surat-Permohonan-PMH-/.test(m.data), 'Email surat sampai di server SMTP: ke distributor, PDF surat terlampir');

    // server SMTP mati → gagal tercatat jelas
    await smtp.close(); smtp = null;
    x = await api(rina, 'pengaturan/tes_email', { email_uji: 'admin.uji@contoh.com' });
    ok(!x.ok && /Email gagal dikirim/.test(x.message), 'Server SMTP tidak bisa dihubungi: email uji ditolak dengan pesan "Email gagal dikirim…"');
    x = await api(rina, 'permohonan/kirim_email/' + id);
    ok(!x.ok && sql(`SELECT status FROM email_log WHERE request_id = ${id} ORDER BY id DESC LIMIT 1`) === 'Gagal', 'Kirim ulang surat saat SMTP mati: tercatat "Gagal" di riwayat email');
  } finally {
    removeLocal();
    if (smtp) await smtp.close();
  }

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { removeLocal(); console.error(e); process.exit(2); });

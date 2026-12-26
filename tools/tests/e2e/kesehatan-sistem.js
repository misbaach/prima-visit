// Kesehatan sistem (26 Des 2026, docs/keputusan/2026-12-26-kesehatan-sistem.md): halaman Pengaturan → Kesehatan sistem & kartunya,
// email peringatan harian ke Admin aktif (sekali sehari untuk masalah yang sama, tanpa isi log), rotasi log (Cron::rapikan_log).
// Berkas backup & log tiruan di <storage>/backups & <storage>/logs (config/kesehatan.php memakai folder itu saat PF_STORAGE_DIR diisi).
const fs = require('fs');
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, viewport = { width: 1280, height: 900 }) {
    const p = await (await browser.newContext({ viewport })).newPage();
    p.on('pageerror', e => errors.push(email + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForLoadState('load');
    return p;
  }
  const BAK = env.STORAGE + 'backups', LOGS = env.STORAGE + 'logs';
  const pad = n => String(n).padStart(2, '0');
  const ymd = (d, sep = '-') => [d.getFullYear(), pad(d.getMonth() + 1), pad(d.getDate())].join(sep);
  const put = (file, bytes, hoursAgo = 1) => {
    fs.writeFileSync(file, 'x'.repeat(bytes));
    const t = Date.now() / 1000 - hoursAgo * 3600;
    fs.utimesSync(file, t, t);
  };
  const outbox = () => (fs.existsSync(env.OUTBOX) ? fs.readdirSync(env.OUTBOX) : []).filter(f => /kesehatan/.test(f));
  const status = async (p, key) => p.getAttribute(`[data-health-check="${key}"]`, 'data-health-status');
  const now = new Date();

  // ---------------------------------------------------------------- semua normal
  [BAK, LOGS].forEach(d => { fs.rmSync(d, { recursive: true, force: true }); fs.mkdirSync(d, { recursive: true }); });
  put(BAK + '/db-lama.sql.gz', 5000, 26);
  put(BAK + '/db-baru.sql.gz', 6000, 2);
  put(BAK + '/foto-baru.tar.gz', 9000, 2);
  fs.writeFileSync(BAK + '/rclone.log', `${ymd(now, '/')} 00:00:01 NOTICE: selesai\n`);
  sql("REPLACE INTO app_settings (kunci, nilai) VALUES ('cron_harian_terakhir', DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:%s'))");
  sql("DELETE FROM app_settings WHERE kunci = 'kesehatan_email_terakhir'");
  for (const j of ['toko', 'karyawan', 'absensi', 'jadwal']) sql(`INSERT INTO ufi_sync_runs (jenis, mulai, selesai, status) VALUES ('${j}', NOW(), NOW(), 'berhasil')`);
  const rina = await login('rina.admin@primaderma.id');
  await rina.goto(B + '/pengaturan');
  ok(/Semua normal/.test(await rina.textContent('[data-settings-card="kesehatan"]')) && await rina.locator('[data-settings-card="kesehatan"] [data-settings-flag]').count() === 0,
    'Kartu Pengaturan "Kesehatan sistem": Semua normal');
  await rina.goto(B + '/pengaturan/kesehatan');
  const keys = await rina.$$eval('[data-health-check]', a => a.map(x => x.dataset.healthCheck).join('|'));
  ok(keys === 'harian|pabrik|jubelio|backup_db|backup_foto|salinan|galat' && await rina.getAttribute('[data-health]', 'data-health-problems') === '0',
    'Halaman: 7 baris cek, 0 perlu dicek — ' + keys);
  ok(await status(rina, 'jubelio') === 'off' && await status(rina, 'backup_db') === 'ok'
    && /terakhir 2 jam lalu · 6 KB/.test(await rina.textContent('[data-health-check="backup_db"] [data-health-text]')),
    'Jubelio belum dipakai = Tidak dipantau; backup terbaru (2 jam lalu, 6 KB) = Normal');
  let out = env.cron('cek_kesehatan');
  ok(/semua normal/.test(out) && outbox().length === 0, 'Cron cek_kesehatan: semua normal, tanpa email');

  // ---------------------------------------------------------------- masalah → email sekali sehari
  put(BAK + '/db-gagal.sql.gz', 20, 1);
  fs.writeFileSync(`${LOGS}/log-${ymd(now)}.php`, "<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>\n"
    + `ERROR - ${ymd(now)} 01:00:00 --> Severity: Warning --> Undefined array key "RAHASIA_UJI" x.php 1\n`
    + `ERROR - ${ymd(now)} 01:00:00 --> 404 Page Not Found: wp-login.php\n`);
  out = env.cron('cek_kesehatan');
  const eml = outbox();
  ok(/2 perlu dicek \(Backup database, Galat aplikasi/.test(out) && eml.length === 1, 'Masalah: keluaran Cron menyebut 2 hal + 1 email di outbox — ' + out.trim());
  const raw = eml.length ? fs.readFileSync(env.OUTBOX + '/' + eml[0], 'latin1') : '';
  const admins = sql("SELECT GROUP_CONCAT(LOWER(u.email) ORDER BY u.id SEPARATOR ', ') FROM users u JOIN roles r ON r.id = u.role_id WHERE r.kode = 'admin' AND u.status_aktif = 1");
  const html = (raw.match(/Content-Type: text\/html[^\r\n]*\r?\nContent-Transfer-Encoding: base64\r?\n\r?\n([A-Za-z0-9+/=\r\n]+)/) || [])[1] || '';
  const body = Buffer.from(html.replace(/\s/g, ''), 'base64').toString('utf8');
  ok(raw.includes('To: ' + admins) && /Subject:/.test(raw) && /2 hal yang perlu dicek/.test(body) && /Backup terakhir gagal \(berkas kosong\)/.test(body),
    'Email ke semua Admin aktif (' + admins + '): judul & keterangan masalah');
  ok(!/RAHASIA_UJI|Undefined array key/.test(body) && /1 galat tercatat/.test(body), 'Email hanya jumlah galat — pesan log tidak ikut terkirim');
  out = env.cron('cek_kesehatan');
  ok(/sudah dilaporkan hari ini/.test(out) && outbox().length === 1, 'Masalah sama di hari yang sama: tidak dikirim ulang');

  await rina.goto(B + '/pengaturan');
  ok(/2 perlu dicek/.test(await rina.textContent('[data-settings-card="kesehatan"]')) && await rina.locator('[data-settings-card="kesehatan"] [data-settings-flag]').count() === 1,
    'Kartu Pengaturan: "2 perlu dicek" + lencana');
  await rina.goto(B + '/pengaturan/kesehatan');
  ok(await status(rina, 'backup_db') === 'warn' && await status(rina, 'galat') === 'warn' && await rina.getAttribute('[data-health]', 'data-health-problems') === '2',
    'Halaman: Backup database & Galat aplikasi "Perlu dicek"');
  ok(!/RAHASIA_UJI/.test(await rina.textContent('main')), 'Halaman tidak menampilkan isi log');

  // ---------------------------------------------------------------- akses
  await rina.goto(B + '/pengaturan/harian');
  ok(/\/pengaturan\/kesehatan$/.test(rina.url()), 'Alamat lama /pengaturan/harian dialihkan ke Kesehatan sistem');
  for (const email of ['bayu.tl@primaderma.id', 'sinta.mr@primaderma.id']) {
    const p = await login(email);
    ok((await p.goto(B + '/pengaturan/kesehatan')).status() === 403, email + ': Kesehatan sistem ditolak (403)');
    await p.context().close();
  }
  ok((await rina.request.get(B + '/cron/cek_kesehatan')).status() === 404, 'cron/cek_kesehatan tidak bisa dipanggil dari web (404)');

  // ---------------------------------------------------------------- rotasi log
  const old = new Date(Date.now() - 40 * 86400000), keep = new Date(Date.now() - 10 * 86400000);
  fs.writeFileSync(`${LOGS}/log-${ymd(old)}.php`, 'x');
  fs.writeFileSync(`${LOGS}/log-${ymd(keep)}.php`, 'x');
  fs.writeFileSync(LOGS + '/ufi.log', ('[waktu] Sinkron toko: berhasil\n').repeat(60000));
  out = env.cron('rapikan_log');
  ok(/1 log lama dihapus, 1 log cron dipangkas/.test(out) && !fs.existsSync(`${LOGS}/log-${ymd(old)}.php`) && fs.existsSync(`${LOGS}/log-${ymd(keep)}.php`)
    && fs.statSync(LOGS + '/ufi.log').size < 300000, 'rapikan_log: log 40 hari dihapus, 10 hari tetap; ufi.log > 1 MB dipangkas ke ±256 KB');
  out = env.cron('harian');
  ok(/Log dirapikan/.test(out) && /Kesehatan sistem:/.test(out) && /Tugas harian selesai\.$/m.test(out), 'Cron harian menjalankan rapikan_log & cek_kesehatan');

  // ---------------------------------------------------------------- HP
  const phone = await login('rina.admin@primaderma.id', { width: 390, height: 844 });
  await phone.goto(B + '/pengaturan/kesehatan');
  await phone.evaluate(AXE);
  const v = await phone.evaluate(async () => (await axe.run('main', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
  ok(v.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'HP: axe + tanpa geser horizontal — ' + (v.join(', ') || '0 pelanggaran'));

  [BAK, LOGS].forEach(d => fs.rmSync(d, { recursive: true, force: true }));
  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

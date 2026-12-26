// Tugas harian (Cron::harian, keputusan D3 → opsi B): satu-satunya penutup kunjungan TL yang lupa check-out, mencatat waktu
// berjalan; Admin diberi tahu bila belum pernah / terlambat ≥ 2 hari; status di Pengaturan → Kesehatan sistem; tugas lain tetap jalan bila satu gagal.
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
    p.on('pageerror', e => errors.push(email + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForLoadState('load');
    return p;
  }
  const last = () => sql("SELECT IFNULL((SELECT nilai FROM app_settings WHERE kunci = 'cron_harian_terakhir'), '-')");
  const notif = p => p.locator('#notif-menu [data-notif-key^="cron:"]');
  const DAILY = '[data-health-check="harian"]';
  sql("DELETE FROM app_settings WHERE kunci = 'cron_harian_terakhir'");

  // ---------------------------------------------------------------- belum pernah berjalan → Admin diberi tahu
  const rina = await login('rina.admin@primaderma.id');
  ok(await notif(rina).count() === 1 && /belum pernah berjalan/.test(await notif(rina).textContent())
    && await notif(rina).evaluate(a => a.closest('[data-notif-group]').dataset.notifGroup) === 'aksi', 'Admin: "Tugas harian belum pernah berjalan" di Perlu tindakan');
  await rina.goto(B + '/pengaturan/kesehatan');
  ok(await rina.getAttribute(DAILY, 'data-health-status') === 'warn' && /belum pernah/i.test(await rina.textContent(DAILY + ' [data-health-text]')), 'Kesehatan sistem: baris Tugas harian "Perlu dicek" — belum pernah berjalan');
  const bayu = await login('bayu.tl@primaderma.id');
  ok(await notif(bayu).count() === 0, 'Team Leader tidak mendapat notifikasi tugas harian');

  // ---------------------------------------------------------------- berjalan → tercatat, notifikasi hilang
  const out = env.cron('harian');
  ok(/kunjungan Team Leader ditutup otomatis/.test(out) && /Tugas harian selesai\.$/m.test(out) && last() !== '-', 'Cron harian menjalankan semua tugas & mencatat waktu selesai');
  await rina.goto(B + '/pengaturan/kesehatan');
  ok(await notif(rina).count() === 0 && await rina.getAttribute(DAILY, 'data-health-status') === 'ok' && /baru saja|menit lalu/.test(await rina.textContent(DAILY + ' [data-health-text]')),
    'Setelah berjalan: notifikasi hilang, Kesehatan sistem "Normal" + waktu terakhir');

  // ---------------------------------------------------------------- terlambat ≥ 2 hari → muncul lagi
  sql("UPDATE app_settings SET nilai = DATE_FORMAT(NOW() - INTERVAL 3 DAY, '%Y-%m-%d %H:%i:%s') WHERE kunci = 'cron_harian_terakhir'");
  await rina.goto(B + '/dashboard');
  ok(await notif(rina).count() === 1 && /terakhir berjalan/.test(await notif(rina).textContent()), 'Cron terlambat 3 hari: Admin diberi tahu "terakhir berjalan …"');

  // ---------------------------------------------------------------- hanya CLI
  ok((await rina.request.get(B + '/cron/harian')).status() === 404, 'cron/harian tidak bisa dipanggil dari web (404)');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

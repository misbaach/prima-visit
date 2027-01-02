// Konfigurasi bersama uji otomatis Prima Field. Semua nilai bisa ditimpa lewat environment variable
// (lihat tools/tests/README.md). Uji hanya boleh menyentuh database berakhiran _test.
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');

const ROOT = path.resolve(__dirname, '../../..').replace(/\\/g, '/');
const TESTS = ROOT + '/tools/tests';
const LARAGON = (process.env.LARAGON_DIR || 'C:/laragon').replace(/\\/g, '/');

/** Biner pertama yang ada: environment variable, lalu pola folder Laragon */
function findBinary(envName, dir, pattern, exe) {
  if (process.env[envName]) return process.env[envName];
  const base = LARAGON + '/bin/' + dir;
  const found = fs.existsSync(base) ? fs.readdirSync(base).filter(d => pattern.test(d)).sort().reverse() : [];
  for (const d of found) if (fs.existsSync(`${base}/${d}/${exe}`)) return `${base}/${d}/${exe}`;
  throw new Error(`${exe} tidak ditemukan — atur ${envName}`);
}

const DB = process.env.PF_TEST_DB || 'offline_primaderma_test';
const DB_USER = process.env.PF_TEST_DB_USER || 'root';
const DB_PASS = process.env.PF_TEST_DB_PASS || '';
if (!/_test$/.test(DB)) throw new Error(`PF_TEST_DB harus berakhiran _test (sekarang: ${DB}) — uji menghapus & mengisi ulang database`);

const STORAGE = (process.env.PF_STORAGE_DIR || TESTS + '/.storage').replace(/\\/g, '/').replace(/\/?$/, '/');
const OUT = TESTS + '/.out';

const env = {
  ROOT,
  DB,
  STORAGE,
  OUT,
  /** Server uji utama: mode production lewat tools/router.php (+ PF_IZINKAN_SANDI_DEMO) */
  BASE: process.env.PF_TEST_URL || 'http://127.0.0.1:8099',
  /** Server uji tanpa router, seperti Laragon (dipakai uji keamanan) */
  BASE_PLAIN: process.env.PF_TEST_URL_PLAIN || 'http://127.0.0.1:8098',
  CHROME: process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe',
  PHP: findBinary('PHP_BIN', 'php', /^php-8\.1/, 'php.exe'),
  MYSQL: findBinary('MYSQL_BIN', 'mysql', /^mysql-8/, 'bin/mysql.exe'),
  /** Folder tanda tangan & outbox milik server uji (bukan milik aplikasi yang dipakai) */
  TTD: STORAGE + 'uploads/',   // + nilai kolom ("signatures/<uuid>.png") = path file
  OUTBOX: STORAGE + 'cache/outbox',
  /** Pembaca sheet .xlsx → JSON (dipakai uji ekspor) */
  XLSX_DUMP: TESTS + '/lib/xlsx_dump.php',
  FIXTURES: TESTS + '/fixtures',
};

/**
 * Jalankan SQL di database uji; hasil kolom-kolom dipisah tab, baris dipisah newline.
 * --unbuffered wajib: tanpa itu mysql.exe di Windows sesekali (±0,25% panggilan) keluar dengan status 0 tanpa menulis apa pun
 * ke stdout, sehingga SELECT tampak kosong padahal barisnya ada — penyebab kegagalan acak suite (uji tekan 16 Des 2026:
 * 10 kosong dari 4.000 tanpa opsi ini, 0 dari 3.000 dengan opsi ini).
 */
env.sql = q => execFileSync(env.MYSQL, ['-u' + DB_USER, '-h127.0.0.1', DB, '-N', '--unbuffered', '-e', q],
  { stdio: ['ignore', 'pipe', 'ignore'], env: { ...process.env, MYSQL_PWD: DB_PASS } }).toString().replace(/\r\n/g, '\n').trim();

/**
 * Izin per akun (user_permissions, sama dengan centang di halaman Permission) — mis. membuka lagi fitur yang disembunyikan dari TL
 * (migrasi 108) untuk suite yang menguji fitur itu lewat akun TL. env.grant(email, perms) memberi, env.ungrant(email, perms) mencabut
 * kembali (hapus baris → kembali ke bawaan peran).
 */
env.grant = (email, perms) => env.sql(`INSERT INTO user_permissions (user_id, permission_id, boleh_akses) SELECT u.id, p.id, 1 FROM users u
  JOIN permissions p ON p.kode_fitur IN (${perms.map(x => `'${x}'`).join(', ')}) WHERE u.email = '${email}' ON DUPLICATE KEY UPDATE boleh_akses = 1`);
env.ungrant = (email, perms) => env.sql(`DELETE up FROM user_permissions up JOIN users u ON u.id = up.user_id JOIN permissions p ON p.id = up.permission_id
  WHERE u.email = '${email}' AND p.kode_fitur IN (${perms.map(x => `'${x}'`).join(', ')})`);

/**
 * Tanggal WIB (Y-m-d) `days` hari dari hari ini — sama dengan date() PHP server & CURDATE() (Asia/Jakarta), apa pun zona waktu
 * komputer. Jangan pakai new Date().toISOString() (UTC): pukul 00.00–07.00 WIB tanggalnya masih kemarin.
 */
env.today = (days = 0) => new Date(Date.now() + 7 * 3600e3 + days * 86400e3).toISOString().slice(0, 10);

/** Bulan WIB (Y-m) `months` bulan dari bulan ini (negatif = mundur) */
env.month = (months = 0) => {
  const [y, m] = env.today().split('-').map(Number);
  return new Date(Date.UTC(y, m - 1 + months, 1)).toISOString().slice(0, 7);
};

/** Toko terakhir tempat BA mencatat LogBook = toko bawaan form BA (Visit_model::store_choice); email atau id BA */
env.lastStore = ba => +env.sql(`SELECT v.store_id FROM visits v JOIN users u ON u.id = v.ba_id WHERE ${/@/.test(ba) ? `u.email = '${ba}'` : `u.id = ${+ba}`}
  ORDER BY v.tanggal DESC, v.id DESC LIMIT 1`);

/** Surat Sample & Tester baru lewat stok TL (migrasi 126); uji alur lama menjadikannya surat lama (jalur standar, tanpa TL stok) */
env.oldFlow = id => env.sql(`UPDATE stock_requests SET jalur = 'standar', tl_id = NULL WHERE id = ${+id}`);

/** window.api di halaman p (sesi pengguna itu); nilai '@foto' diganti foto JPEG kecil buatan kanvas (mis. lampiran permohonan) */
env.api = (p, url, data) => p.evaluate(async ([u, d]) => {
  for (const k of Object.keys(d)) {
    if (d[k] !== '@foto') continue;
    const c = Object.assign(document.createElement('canvas'), { width: 320, height: 240 });
    const g = c.getContext('2d');
    g.fillStyle = '#cc3344'; g.fillRect(0, 0, 320, 240);
    d[k] = new File([await new Promise(r => c.toBlob(r, 'image/jpeg', 0.8))], 'foto.jpg', { type: 'image/jpeg' });
  }
  return api(u, d);
}, [url, data || {}]);

/** Butir bagian wajib bertipe penilaian di checklist kunjungan TL (= Tl_checklist_model::SECTIONS) */
env.CHECKLIST = {
  display: ['planogram', 'harga', 'posm', 'unggulan'], stok: ['laris', 'tester', 'sample', 'kedaluwarsa', 'wadah'],
  ba: ['hadir', 'grooming', 'pengetahuan', 'logbook'], pelayanan: ['menyapa', 'tester', 'analisis', 'target'], kebersihan: ['counter', 'cermin', 'penyimpanan'],
};
/** Isi semua bagian wajib kunjungan TL yang sedang berjalan lewat API (display + foto, lalu kesimpulan); hasil simpan bagian terakhir */
env.fillChecklist = async (p, catatanBa, rating) => {
  for (const [bagian, butir] of Object.entries(env.CHECKLIST)) {
    const d = { bagian };
    butir.forEach(b => { d[`jawaban[${b}]`] = rating || 'Sesuai'; });
    if (bagian === 'display') d.foto = '@foto';
    const r = await env.api(p, 'kunjungan-tl/simpan_bagian', d);
    if (!r.ok) return r;
  }
  return env.api(p, 'kunjungan-tl/simpan_bagian', { bagian: 'kesimpulan', 'jawaban[nilai]': 'Baik', 'jawaban[catatan_ba]': catatanBa });
};

/** Tunggu halaman setelah login; BA/TL yang belum memilih toko hari ini (migrasi 040) memilih saran / toko pertama lalu ke dashboard */
// Beranda setelah login: /dashboard (Retail), /pdc (unit Primaderma Center — peran PDC & Admin yang terakhir di PDC, Work_unit),
// /analitik/laporan (tanpa halaman kerja Retail: Direktur, Manager PE, PE — migrasi 119)
env.afterLogin = async p => {
  await p.waitForURL(/dashboard|toko-hari-ini|\/pdc$|\/analitik\/laporan$/);
  if (!/toko-hari-ini/.test(p.url())) return;
  const pick = p.locator('[data-today-option] input:checked');
  if (!await pick.count()) await p.locator('[data-today-option] input').first().check();
  await Promise.all([p.waitForURL(/dashboard/), p.click('[data-today-form] button[type=submit]')]);
};

/** Path berkas contoh di tools/tests/fixtures */
env.fixture = name => env.FIXTURES + '/' + name;

/** `php index.php cron <tugas>` ke database uji (sama dengan server uji); hasil = keluaran teks */
env.cron = (task = 'harian', extra = {}) => require('child_process').execSync(JSON.stringify(env.PHP) + ' index.php cron ' + task, { cwd: ROOT,
  env: Object.assign({}, process.env, { DB_NAME: process.env.PF_TEST_DB, DB_USER: process.env.PF_TEST_DB_USER || 'root', DB_PASS: process.env.PF_TEST_DB_PASS || '', DB_HOST: '127.0.0.1' }, extra) }).toString();

/** Folder data tiruan API pabrik (tools/tests/fixtures/<nama>) sebagai PF_UFI_API_BASE, mis. env.cron('ufi', env.ufiFixture('ufi-kosong')) */
env.ufiFixture = name => ({ PF_UFI_API_BASE: 'file://' + path.join(__dirname, '..', 'fixtures', name).split(path.sep).join('/') + '/' });

/** Path berkas hasil uji di tools/tests/.out (folder dibuat bila belum ada) */
env.out = name => { fs.mkdirSync(OUT, { recursive: true }); return OUT + '/' + name; };

/** Skrip axe-core untuk audit aksesibilitas (disuntik lewat page.evaluate — CSP aplikasi memblokir skrip inline) */
env.axe = () => fs.readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8');

/** Browser uji: PF_BROWSER = chrome (bawaan) | edge | firefox | webkit (mesin Safari) */
env.BROWSER = (process.env.PF_BROWSER || 'chrome').toLowerCase();
const EDGE = process.env.EDGE_PATH || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';

/** Opsi peluncuran Chrome/Edge untuk playwright-core (Firefox & WebKit memakai build Playwright: npx playwright-core install) */
env.browserOptions = () => (env.BROWSER === 'edge' ? { executablePath: EDGE } : ['firefox', 'webkit'].includes(env.BROWSER) ? {} : { executablePath: env.CHROME });

/** Luncurkan browser uji sesuai PF_BROWSER */
env.launch = () => require('playwright-core')[['firefox', 'webkit'].includes(env.BROWSER) ? env.BROWSER : 'chromium'].launch(env.browserOptions());

module.exports = env;

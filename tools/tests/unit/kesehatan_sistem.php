<?php
/**
 * Unit test Kesehatan sistem (Health_files) & rotasi log (Log_cleaner) — 26 Des 2026, tanpa database; berkas tiruan di folder
 * sementara yang dihapus di akhir:
 *   php tools/tests/unit/kesehatan_sistem.php      (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
require_once APPPATH.'libraries/Health_files.php';
require_once APPPATH.'libraries/Log_cleaner.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

$root = str_replace('\\', '/', sys_get_temp_dir()).'/pf-kesehatan-'.getmypid();
$bak  = $root.'/backups';
$logs = $root.'/logs';
mkdir($bak, 0777, TRUE);
mkdir($logs, 0777, TRUE);
$now   = strtotime('2026-12-26 08:00:00');
$limit = array('telat_jam' => 30, 'min_bytes' => 1024);
$put   = function ($path, $bytes, $when) { file_put_contents($path, str_repeat('x', $bytes)); touch($path, $when); };
$H = 'Health_files';

// ---------------------------------------------------------------- folder & berkas terbaru
check('Folder pertama yang ada dipakai', $H::dir(array($root.'/tidak-ada', $bak)) === $bak);
check('Tidak ada folder → NULL', $H::dir(array($root.'/tidak-ada')) === NULL);
check('Tanpa folder backup → tidak dipantau', $H::backup(NULL, array('db-*.sql.gz'), $now, $limit)['status'] === 'off');
check('Folder ada tapi belum ada backup (wajib) → perlu dicek', $H::backup($bak, array('db-*.sql.gz'), $now, $limit)['sebab'] === 'belum_ada'
	&& $H::backup($bak, array('db-*.sql.gz'), $now, $limit)['status'] === 'warn');
check('Belum ada arsip foto (tidak wajib) → tidak dipantau', $H::backup($bak, array('foto-*.tar.gz'), $now, $limit, FALSE)['status'] === 'off');

$put($bak.'/db-2026-12-24.sql.gz', 5000, strtotime('2026-12-24 02:00:00'));
$put($bak.'/db-2026-12-25.sql.gz', 6000, strtotime('2026-12-25 02:00:00'));
$r = $H::backup($bak, array('db-*.sql.gz'), $now, $limit);
check('Backup terbaru 30 jam terakhir → normal + waktu & ukuran', $r['status'] === 'ok' && $r['waktu'] === '2026-12-25 02:00:00' && $r['ukuran'] === 6000);
check('Pola laptop ikut dicari (offline_primaderma_*.sql.gz)', $H::newest($bak, array('db-*.sql.gz', 'offline_primaderma_*.sql.gz'))['nama'] === 'db-2026-12-25.sql.gz');
$r = $H::backup($bak, array('db-*.sql.gz'), strtotime('2026-12-26 09:00:01'), $limit);
check('Lebih dari 30 jam → terlambat', $r['status'] === 'warn' && $r['sebab'] === 'telat');
$put($bak.'/db-2026-12-26.sql.gz', 20, strtotime('2026-12-26 02:00:00'));
check('Backup terbaru ±20 byte (dump gagal) → perlu dicek', $H::backup($bak, array('db-*.sql.gz'), $now, $limit)['sebab'] === 'kosong');

// ---------------------------------------------------------------- rclone
check('Tanpa rclone.log → tidak dipantau', $H::rclone($bak, 'rclone.log', $now, 30)['status'] === 'off');
file_put_contents($bak.'/rclone.log', "2026/12/24 03:00:05 ERROR : db-2026-12-24.sql.gz: Failed to copy\n2026/12/25 03:00:02 NOTICE: selesai\n");
touch($bak.'/rclone.log', strtotime('2026/12/25 03:00:10'));
check('Galat hari sebelumnya tidak dihitung; jalan terakhir bersih → normal', $H::rclone($bak, 'rclone.log', $now, 30)['status'] === 'ok');
file_put_contents($bak.'/rclone.log', "2026/12/25 03:00:05 ERROR : gdrive: couldn't connect\n", FILE_APPEND);
touch($bak.'/rclone.log', strtotime('2026/12/25 03:00:10'));
check('ERROR pada jalan terakhir → perlu dicek', $H::rclone($bak, 'rclone.log', $now, 30)['sebab'] === 'galat');
check('rclone.log basi → terlambat', $H::rclone($bak, 'rclone.log', strtotime('2026-12-27 12:00:00'), 30)['sebab'] === 'telat');

// ---------------------------------------------------------------- galat aplikasi (hanya jumlah)
file_put_contents($logs.'/log-2026-12-26.php', "<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>\n"
	."ERROR - 2026-12-26 01:00:00 --> 404 Page Not Found: wp-login.php\n"
	."ERROR - 2026-12-26 01:00:00 --> [cek_stok] Stok menipis (sample): X di Y tersisa 1\n"
	."ERROR - 2026-12-26 02:00:00 --> Severity: Warning --> Undefined array key \"x\" Foo.php 12\n"
	."ERROR - 2026-12-26 03:00:00 --> Query error: Duplicate entry - Invalid query: INSERT ...\n"
	."ERROR - 2026-12-26 04:00:00 --> Unable to connect to the database\n"
	."INFO - 2026-12-26 05:00:00 --> Severity: Warning dalam pesan info tidak dihitung\n");
check('Galat aplikasi: PHP + query + koneksi DB (tanpa 404 & stok menipis) = 3', $H::app_errors($logs, '2026-12-26') === 3);
check('Log tanggal lain tidak ada → 0', $H::app_errors($logs, '2026-12-25') === 0);

// ---------------------------------------------------------------- rotasi log
foreach (array('2026-11-25', '2026-11-26', '2026-11-27', '2026-12-25') as $d) file_put_contents($logs.'/log-'.$d.'.php', 'x');
file_put_contents($logs.'/index.html', 'x');
$big = '';
for ($i = 1; $i <= 3000; $i++) $big .= '[2026-12-26 00:'.sprintf('%04d', $i).'] baris ke-'.$i.PHP_EOL;
file_put_contents($logs.'/ufi.log', $big);
file_put_contents($logs.'/cron.log', "kecil\n");
$n = Log_cleaner::clean($logs, $now, 30, 50000, 10000);
$left = array_map('basename', glob($logs.'/log-*.php'));
check('Log aplikasi > 30 hari dihapus (25 Nov), 26 Nov ke atas tetap', $n['dihapus'] === 1 && $left === array('log-2026-11-26.php', 'log-2026-11-27.php', 'log-2026-12-25.php', 'log-2026-12-26.php'));
$ufi = file_get_contents($logs.'/ufi.log');
check('Log cron > batas dipangkas: catatan + baris utuh terbaru', $n['dipangkas'] === 1 && strlen($ufi) < 11000
	&& strpos($ufi, 'dipangkas otomatis') !== FALSE && substr($ufi, -strlen('baris ke-3000'.PHP_EOL)) === 'baris ke-3000'.PHP_EOL
	&& preg_match('/\R\[2026-12-26 00:\d{4}\] baris ke-\d+\R/', $ufi) === 1);
check('Log cron kecil & berkas lain tidak disentuh', file_get_contents($logs.'/cron.log') === "kecil\n" && is_file($logs.'/index.html'));
check('Folder tidak ada → 0 tanpa galat', Log_cleaner::clean($root.'/tidak-ada', $now, 30, 1, 1) === array('dihapus' => 0, 'dipangkas' => 0));

array_map('unlink', array_merge(glob($bak.'/*'), glob($logs.'/*')));
rmdir($bak); rmdir($logs); rmdir($root);
echo $failures ? $failures.' FAILED'.PHP_EOL : 'ALL PASSED'.PHP_EOL;
exit($failures ? 1 : 0);

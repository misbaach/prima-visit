<?php
/**
 * Unit test cek koneksi Mark-Vu tanpa jaringan (Analisis Kulit Retail Tahap 0) — Markvu_probe dengan pengirim pengganti:
 *   php tools/tests/unit/markvu_cek.php      (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
require_once APPPATH.'libraries/Markvu_probe.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

$secret = 'Nama Rahasia 0812';
$all_ok = function ($url) use ($secret) {
	return strpos($url, ':8871/') ? array(200, json_encode(array('api_code' => '1', 'api_data' => $secret)))
		: array(403, '<Error>'.$secret.'</Error>');
};
$lines = (new Markvu_probe)->run($all_ok);
check('Satu baris per alamat + kesimpulan', count($lines) === count(Markvu_probe::TARGETS) + 1);
check('Jawaban HTTP apa pun (403 server foto) = terhubung', strpos($lines[2], 'Server foto (port 443): OK — HTTP 403') === 0);
check('API data: bentuk JSON & jumlah kunci', strpos($lines[1], 'JSON 2 kunci') !== FALSE);
check('Isi jawaban tidak pernah dicetak', strpos(implode("\n", $lines), 'Rahasia') === FALSE);
check('Kesimpulan semua terhubung', strpos(end($lines), 'server bisa terhubung') !== FALSE);

$blocked = function ($url) use ($all_ok) {
	if (strpos($url, ':8871/')) throw new RuntimeException('Mark-Vu tidak bisa dihubungi (koneksi ditolak): Connection refused');
	return $all_ok($url);
};
$lines = (new Markvu_probe)->run($blocked);
check('Port 8871 ditutup → GAGAL beserta penyebab', $lines[1] === 'API data (port 8871): GAGAL — Mark-Vu tidak bisa dihubungi (koneksi ditolak): Connection refused');
check('Kesimpulan menyebut bagian yang gagal saja', end($lines)
	=== 'Kesimpulan: server TIDAK bisa terhubung ke API data (port 8871) — bagian itu perlu diambil lewat tablet BA.');
check('Bukan JSON → ukuran saja', Markvu_probe::shape('abc') === '3 bita bukan JSON' && Markvu_probe::shape('[]') === 'JSON 0 kunci');
check('Semua alamat HTTPS ke host Mark-Vu/server fotonya', count(array_filter(Markvu_probe::TARGETS, function ($u) {
	return preg_match('#^https://(aisiausa\.umersoft\.com:88[67]1|android-o1-images-usa\.oss-accelerate\.aliyuncs\.com)/#', $u);
})) === count(Markvu_probe::TARGETS));

echo $failures ? "\n$failures GAGAL".PHP_EOL : "\nSemua lulus".PHP_EOL;
exit($failures ? 1 : 0);

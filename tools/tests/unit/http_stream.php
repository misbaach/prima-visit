<?php
/**
 * Unit test Http_stream (stream HTTPS cadangan tanpa curl), tanpa database & tanpa internet:
 *   php tools/tests/unit/http_stream.php      (atau: bash tools/tests/run.sh unit)
 * Galat koneksi ditiru dengan berkas yang tidak ada (file://), jadi tidak ada permintaan jaringan.
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
require_once dirname(__DIR__, 3).'/application/libraries/Http_stream.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

check('Status: 200 dibaca dari header', Http_stream::status_of(array('HTTP/1.1 200 OK', 'Content-Type: application/json')) === 200);
check('Status: setelah pengalihan dipakai status terakhir', Http_stream::status_of(array('HTTP/1.1 301 Moved', 'Location: x', 'HTTP/2 500')) === 500);
check('Status: tanpa baris status = 0 (dianggap tidak terhubung)', Http_stream::status_of(array()) === 0);

// Pesan asli dari server cPanel 14 Des 2026 (DNS hosting mati)
$dns = Http_stream::reason('file_get_contents(https://api2.jubelio.com/login?x=1): Failed to open stream: '
	.'php_network_getaddresses: getaddrinfo for api2.jubelio.com failed: Name or service not known');
check('DNS: diberi keterangan "DNS gagal"', strpos($dns, ' (DNS gagal): ') === 0);
check('DNS: penyebab asli tetap ada', strpos($dns, 'getaddrinfo for api2.jubelio.com failed: Name or service not known') !== FALSE);
check('DNS: URL (bisa berisi parameter) tidak ikut di pesan', strpos($dns, 'login?x=1') === FALSE && strpos($dns, 'Failed to open') === FALSE);
check('Waktu habis: keterangan "waktu habis"',
	strpos(Http_stream::reason('file_get_contents(https://a/): Failed to open stream: Connection timed out'), '(waktu habis)') !== FALSE);
check('Sertifikat: keterangan "sertifikat HTTPS"', strpos(Http_stream::reason('file_get_contents(): SSL operation failed with code 1. '
	.'OpenSSL Error messages: error:0A000086:SSL routines::certificate verify failed'), '(sertifikat HTTPS)') !== FALSE);
check('Pesan lain: diteruskan apa adanya', Http_stream::reason('Something else') === ': Something else');
check('Tanpa pesan PHP: "tanpa jawaban"', Http_stream::reason(NULL) === ': tanpa jawaban');
check('Pesan sangat panjang dipotong', strlen(Http_stream::reason(str_repeat('x', 1000))) <= 302);

// Penangan galat aplikasi (CodeIgniter) tidak boleh menelan penyebab, dan harus aktif lagi sesudahnya
$app_errors = 0;
set_error_handler(function () use (&$app_errors) { $app_errors++; return TRUE; });
try{
	Http_stream::send('Uji', 'file://'.sys_get_temp_dir().'/pf-tidak-ada-'.getmypid().'.json', array('timeout' => 5));
	$message = NULL;
}
catch (RuntimeException $e){
	$message = $e->getMessage();
}
check('Gagal terhubung → RuntimeException "<label> tidak bisa dihubungi: <penyebab>"',
	strpos((string) $message, 'Uji tidak bisa dihubungi: ') === 0 && stripos((string) $message, 'No such file') !== FALSE);
check('Penangan galat aplikasi tidak dipanggil selama permintaan', $app_errors === 0);
trigger_error('uji', E_USER_NOTICE);
check('Penangan galat aplikasi dipulihkan sesudahnya', $app_errors === 1);
restore_error_handler();

exit($failures ? 1 : 0);

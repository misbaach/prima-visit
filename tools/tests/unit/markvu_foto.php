<?php
/**
 * Unit test salinan foto Mark-Vu (Tahap 2A, Markvu_photo) tanpa jaringan: gambar tiruan dibaca lewat PF_MARKVU_FOTO_BASE
 * (tools/tests/fixtures/markvu/foto/). Diperiksa: alamat di luar server foto ditolak sebelum diunduh, berkas bukan gambar
 * ditolak, foto di-encode ulang ke WebP di folder skin/ & diperkecil ke 1200 px.
 * Jalankan: php tools/tests/unit/markvu_foto.php
 */
define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
define('PF_UPLOAD_DIR', rtrim(sys_get_temp_dir(), '/\\').'/pf-markvu-foto-'.getmypid().'/');
require_once APPPATH.'helpers/format_helper.php';
require_once APPPATH.'libraries/Markvu_photo.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}
function error_of(callable $fn)
{
	try{ $fn(); return NULL; }
	catch (RuntimeException $e){ return $e->getMessage(); }
}

putenv('PF_MARKVU_FOTO_BASE=file://'.str_replace('\\', '/', realpath(dirname(__DIR__).'/fixtures/markvu/foto')).'/');
$photo = new Markvu_photo();
$host  = 'https://'.Markvu_report::PHOTO_HOST.'/uji/uji/result/';

$path = $photo->fetch($host.'putih.jpg');
$file = PF_UPLOAD_DIR.$path;
$info = is_file($file) ? getimagesize($file) : NULL;
check('Foto tersimpan sebagai skin/<uuid>.webp', (bool) preg_match('#^skin/[0-9a-f-]{36}\.webp$#', $path) && $info && $info[2] === IMAGETYPE_WEBP);
check('Foto 1600×2000 diperkecil ke sisi terpanjang 1200 px', $info && $info[0] === 960 && $info[1] === 1200);
check('Path cocok pola Skin_photo (bisa disajikan & dihapus seperti foto LineVu)', $photo->path($path) === $file);

$small = $photo->fetch($host.'warna.jpg');
check('Foto kecil tidak diperbesar', getimagesize(PF_UPLOAD_DIR.$small)[0] === 300);

check('Alamat host lain ditolak sebelum diunduh', (bool) preg_match('/bukan dari server foto/', (string) error_of(function () use ($photo) {
	$photo->fetch('https://evil.example/uji/uji/result/putih.jpg');
})));
check('Alamat http (bukan https) ditolak', error_of(function () use ($photo) { $photo->fetch('http://'.Markvu_report::PHOTO_HOST.'/putih.jpg'); }) !== NULL);
check('Berkas bukan gambar ditolak', (bool) preg_match('/bukan foto/', (string) error_of(function () use ($photo, $host) {
	$photo->fetch($host.'bukan-gambar.jpg');
})));
check('Berkas tidak ada → galat (dicoba lagi nanti)', error_of(function () use ($photo, $host) { $photo->fetch($host.'tidak-ada.jpg'); }) !== NULL);
check('Pesan galat tanpa alamat foto', strpos((string) error_of(function () use ($photo, $host) { $photo->fetch($host.'tidak-ada.jpg'); }),
	'aliyuncs') === FALSE);

array_map('unlink', glob(PF_UPLOAD_DIR.'skin/*'));
@rmdir(PF_UPLOAD_DIR.'skin');
@rmdir(PF_UPLOAD_DIR);
echo $failures ? $failures.' FAILED'.PHP_EOL : 'ALL PASSED'.PHP_EOL;
exit($failures ? 1 : 0);

<?php

$_SERVER['CI_ENV'] = 'production';

$root = dirname(__DIR__);
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

// Data bahasa OCR (Tesseract) di assets/vendor/tesseract/lang/*.traineddata.gz ikut disajikan sebagai aset
if (preg_match('#^/assets/[A-Za-z0-9._/-]+\.(css|js|woff2|png|jpg|svg|ico|traineddata\.gz)$#', $path, $m) && strpos($path, '..') === FALSE && is_file($root.$path)){
	if ( ! getenv('PF_TEST_COMPRESS')) return FALSE;
	// Uji kecepatan: kirim aset seperti .htaccess di server live (cache browser + kompresi CSS/JS)
	$types = array('css' => 'text/css', 'js' => 'application/javascript', 'woff2' => 'font/woff2', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'svg' => 'image/svg+xml', 'ico' => 'image/x-icon', 'traineddata.gz' => 'application/gzip');
	header('Content-Type: '.$types[$m[1]]);
	header('Cache-Control: '.(in_array($m[1], array('css', 'js'), TRUE) ? 'public, max-age=31536000, immutable' : 'public, max-age=2592000'));
	if (in_array($m[1], array('css', 'js', 'svg'), TRUE)) ob_start('ob_gzhandler');
	readfile($root.$path);
	return TRUE;
}

$_SERVER['SCRIPT_NAME']     = '/index.php';
$_SERVER['PHP_SELF']        = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $root.'/index.php';
chdir($root);
// Uji kecepatan: kompres HTML seperti server live (LiteSpeed) agar angka HP-4G sebanding
if (getenv('PF_TEST_COMPRESS')) ob_start('ob_gzhandler');
require $root.'/index.php';

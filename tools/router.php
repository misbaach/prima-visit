<?php
/**
 * Router server bawaan PHP untuk membagikan aplikasi dari laptop (jaringan lokal / tunnel ngrok).
 * Dipakai oleh tools/bagikan.bat:  php -S 127.0.0.1:8080 -t . tools/router.php
 *
 * - Selalu mode production: tombol "masuk cepat" & pemilih Dev di topbar mati, error PHP tidak ditampilkan.
 * - Server bawaan PHP tidak membaca .htaccess, jadi di sini hanya assets/ yang disajikan langsung;
 *   application/ (termasuk file tanda tangan), system/, vendor/, dan berkas lain tidak bisa diunduh.
 */
$_SERVER['CI_ENV'] = 'production';

$root = dirname(__DIR__);
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

if (preg_match('#^/assets/[A-Za-z0-9._/-]+\.(css|js|woff2|png|jpg|svg|ico)$#', $path) && strpos($path, '..') === FALSE && is_file($root.$path))
{
	return FALSE; // file statis disajikan apa adanya oleh server bawaan
}

// Semua permintaan lain lewat front controller CodeIgniter
$_SERVER['SCRIPT_NAME']     = '/index.php';
$_SERVER['PHP_SELF']        = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $root.'/index.php';
chdir($root);
require $root.'/index.php';

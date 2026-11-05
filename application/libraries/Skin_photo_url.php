<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * URL foto analisis kulit BERTANDA TANGAN (HMAC-SHA256 + kedaluwarsa), seperti presigned URL S3.
 * - Dibuat hanya saat halaman yang sudah memeriksa izin dirender (helper skin_photo_src()).
 * - Disajikan oleh index.php TANPA memuat CodeIgniter/DB/session (serve()) — biaya per foto ±2 ms, bukan ±50 ms.
 * - Kedaluwarsa dibulatkan per hari (berlaku 1–2 hari) agar URL stabil seharian → cache browser tetap terpakai.
 * - Foto dihapus = file hilang = 404 seketika. Endpoint lama analisis-kulit/foto/<id>/<metrik> (cek izin penuh) tetap ada.
 */
class Skin_photo_url {

	const PATTERN  = '#/analisis-kulit/f/([0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12})\.webp$#';
	const DAY      = 86400;
	const MAX_LIFE = 259200;   // tanda tangan dengan kedaluwarsa > 3 hari ke depan ditolak

	/** @param string $path path relatif foto (skin/<uuid>.webp) → URL bertanda tangan, NULL bila path tidak sah */
	public static function url($path)
	{
		if ( ! preg_match('#^skin/([0-9a-f-]{36})\.webp$#', (string) $path, $m)) return NULL;
		$exp = (intdiv(time(), self::DAY) + 2) * self::DAY;
		return site_url('analisis-kulit/f/'.$m[1].'.webp').'?e='.$exp.'&s='.self::sign($m[1], $exp);
	}

	public static function sign($uuid, $exp)
	{
		return substr(hash_hmac('sha256', 'skin|'.$uuid.'|'.$exp, self::key()), 0, 32);
	}

	/** Kunci acak 32 byte (64 heksadesimal), dibuat sekali di folder cache aplikasi (tidak bisa diakses dari web); juga dipakai link TTD MR */
	public static function key()
	{
		static $cached = NULL;   // dibaca sekali per permintaan (halaman perbandingan menandatangani 22 URL)
		if ( ! $cached && ! is_dir(PF_STORAGE_DIR.'cache')) @mkdir(PF_STORAGE_DIR.'cache', 0700, TRUE);   // folder storage baru (mis. uji otomatis)
		return $cached = $cached ?: self::_load_key();
	}

	protected static function _load_key()
	{
		$file = PF_STORAGE_DIR.'cache/skin-photo.key';
		$key  = is_file($file) ? trim((string) file_get_contents($file)) : '';
		if (strlen($key) === 64) return $key;
		$fh = @fopen($file, 'x');   // 'x': gagal bila proses lain baru saja membuatnya → baca milik proses itu
		if ($fh){
			fwrite($fh, bin2hex(random_bytes(32)));
			fclose($fh);
			@chmod($file, 0600);
		}
		return trim((string) file_get_contents($file));
	}

	/** Dipanggil index.php untuk URL yang cocok PATTERN; selalu mengakhiri permintaan */
	public static function serve($uuid)
	{
		$exp = isset($_GET['e']) ? (int) $_GET['e'] : 0;
		$sig = isset($_GET['s']) ? (string) $_GET['s'] : '';
		$ok  = $exp > time() && $exp <= time() + self::MAX_LIFE && hash_equals(self::sign($uuid, $exp), $sig);
		$file = PF_UPLOAD_DIR.'skin/'.$uuid.'.webp';
		if ( ! $ok || ! is_file($file)) self::_finish(404);
		$etag = self::_headers($exp, $uuid);
		if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && $_SERVER['HTTP_IF_NONE_MATCH'] === $etag) self::_finish(304);
		header('Content-Length: '.filesize($file));
		readfile($file);
		exit;
	}

	/** @return string ETag yang dikirim */
	protected static function _headers($exp, $uuid)
	{
		$etag = '"'.substr(sha1($uuid), 0, 16).'"';
		header('Content-Type: image/webp');
		header('Cache-Control: private, max-age='.max(0, $exp - time()).', immutable');
		header('ETag: '.$etag);
		header('X-Content-Type-Options: nosniff');
		header('Cross-Origin-Resource-Policy: same-origin');   // tidak bisa ditempel di situs lain
		header("Content-Security-Policy: default-src 'none'");
		header('X-Robots-Tag: noindex, nofollow');
		header('Referrer-Policy: same-origin');
		return $etag;
	}

	protected static function _finish($status)
	{
		http_response_code($status);
		header('X-Content-Type-Options: nosniff');
		exit;
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Skin_photo.php';
require_once APPPATH.'libraries/Http_stream.php';
require_once APPPATH.'libraries/Markvu_report.php';

/**
 * Salinan foto laporan Mark-Vu (Tahap 2A): server mengunduh dari server foto Mark-Vu (bukan dari kiriman tablet), lalu
 * meng-encode ulang dengan GD ke WebP di folder privat yang sama dengan foto LineVu (skin/<uuid>.webp) — metadata & isi asing
 * terbuang, disajikan hanya lewat URL bertanda tangan (Skin_photo_url).
 * Pengaman: alamat dicek ulang (https, host server foto, tanpa port), pengalihan tidak diikuti, ukuran & dimensi dibatasi.
 * Uji otomatis: PF_MARKVU_FOTO_BASE (file://…/) — foto dibaca dari berkas tiruan menurut nama berkasnya, tanpa jaringan.
 */
class Markvu_photo extends Skin_photo {

	const MAX_DOWNLOAD = 5242880;    // 5 MB
	const MAX_PIXELS   = 25000000;   // cegah gambar raksasa (bom dekompresi)
	const MAX_SIDE     = 1200;
	const TIMEOUT      = 15;
	const TYPES        = array(IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP);

	/**
	 * @param int $max_side sisi terpanjang salinan (gambar indikator laporan lengkap lebih kecil — Tahap 3A)
	 * @return string path relatif (skin/<uuid>.webp); RuntimeException bila gagal (pesan tanpa alamat foto)
	 */
	public function fetch($url, $max_side = self::MAX_SIDE)
	{
		if ( ! Markvu_report::photo_url($url)) throw new RuntimeException('alamat foto bukan dari server foto Mark-Vu');
		$img = $this->_decode($this->_get($url), min(self::MAX_SIDE, max(200, (int) $max_side)));
		$path = self::DIR.uuid().'.webp';
		$ok = imagewebp($img, $this->dir().basename($path), self::QUALITY);
		imagedestroy($img);
		if ( ! $ok) throw new RuntimeException('foto gagal disimpan');
		return $path;
	}

	/** @return string isi berkas */
	protected function _get($url)
	{
		$base = getenv('PF_MARKVU_FOTO_BASE');
		if ($base) return (string) @file_get_contents($base.basename(parse_url($url, PHP_URL_PATH)));
		list($status, $raw) = Http_stream::send('Server foto Mark-Vu', $url, array('method' => 'GET', 'timeout' => self::TIMEOUT,
			'follow_location' => 0, 'header' => "User-Agent: PrimaField/1\r\n"));
		if ($status !== 200) throw new RuntimeException('server foto menjawab HTTP '.$status);
		return $raw;
	}

	/** @return resource|GdImage gambar sah, diperkecil ke $max_side */
	protected function _decode($raw, $max_side)
	{
		if ($raw === '' || strlen($raw) > self::MAX_DOWNLOAD) throw new RuntimeException('berkas foto kosong atau terlalu besar');
		$info = @getimagesizefromstring($raw);
		if ( ! $info || ! in_array($info[2], self::TYPES, TRUE)) throw new RuntimeException('berkas bukan foto JPEG/PNG/WebP');
		if ($info[0] * $info[1] > self::MAX_PIXELS) throw new RuntimeException('dimensi foto terlalu besar');
		$img = @imagecreatefromstring($raw);
		if ( ! $img) throw new RuntimeException('foto tidak bisa dibaca');
		imagepalettetotruecolor($img);   // WebP tidak menerima gambar berpalet (PNG 8-bit)
		$scale = min(1, $max_side / max($info[0], $info[1]));
		if ($scale >= 1) return $img;
		$small = imagescale($img, (int) round($info[0] * $scale), (int) round($info[1] * $scale));
		imagedestroy($img);
		return $small;
	}
}

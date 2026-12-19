<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Induk penyimpanan gambar unggahan di <PF_UPLOAD_DIR> (REFACTOR_PLAN 8.2): tanda tangan (Signature), foto analisis kulit
 * (Skin_photo), foto unggahan umum (Photo_upload). Nama berkas selalu <uuid v4>.<ext>; path relatif dicek dengan pola sebelum
 * dipakai, sehingga path kiriman pengguna tidak bisa keluar dari folder unggahan. Folder tidak bisa dibuka langsung dari web.
 * Turunan cukup menetapkan DIR (satu folder) dan PATH_PATTERN, atau menimpa _pattern() bila punya beberapa folder.
 */
abstract class Image_store {

	const UUID         = '[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}';
	const DIR          = '';   // mis. 'skin/' (diakhiri garis miring)
	const PATH_PATTERN = '';

	/** Folder penyimpanan (dibuat bila belum ada) untuk turunan satu folder */
	public function dir()
	{
		if (static::DIR === '') throw new LogicException(static::class.' tidak punya satu folder tetap.');
		return $this->_ensure_dir(PF_UPLOAD_DIR.static::DIR);
	}

	/** @return string|NULL path absolut bila path relatif cocok pola & berkasnya ada */
	public function path($path)
	{
		$file = is_string($path) && preg_match($this->_pattern(), $path) ? PF_UPLOAD_DIR.$path : NULL;
		return $file && is_file($file) ? $file : NULL;
	}

	public function delete($path)
	{
		$file = $this->path($path);
		if ($file) @unlink($file);
	}

	/**
	 * Kirim foto WebP yang sudah lolos cek izin. Bawaan: browser boleh menyimpan, tetapi wajib bertanya ke server tiap kali
	 * (no-cache + ETag → 304 tanpa isi), sehingga foto tidak bisa dibuka lagi dari cache setelah logout / hak dicabut.
	 * $long_cache = TRUE hanya untuk gambar tidak sensitif yang URL-nya berganti saat isinya berganti (foto produk).
	 */
	public function send($file, $long_cache = FALSE)
	{
		$CI   =& get_instance();
		$etag = '"'.substr(sha1($file), 0, 16).'"';
		array_map('header_remove', array('Pragma', 'Expires'));   // bawaan session/hook keamanan; diganti Cache-Control di bawah
		$cache = $long_cache ? 'private, max-age=2592000, immutable' : 'private, no-cache';
		$CI->output->set_header('Cache-Control: '.$cache)->set_header('ETag: '.$etag);
		if ($CI->input->server('HTTP_IF_NONE_MATCH') === $etag) return $CI->output->set_status_header(304);
		$CI->output->set_header('Content-Type: image/webp')->set_output(file_get_contents($file));
	}

	protected function _pattern()
	{
		return static::PATH_PATTERN;
	}

	/** Buat folder (dengan index.html penolak) bila belum ada */
	protected function _ensure_dir($dir)
	{
		if ( ! is_dir($dir)){
			mkdir($dir, 0775, TRUE);
			file_put_contents($dir.'index.html', '<!DOCTYPE html><title>403</title>');
		}
		return $dir;
	}
}

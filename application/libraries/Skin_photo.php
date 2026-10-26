<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Foto wajah hasil analisis kulit (dipotong & dikompres di browser) → <PF_UPLOAD_DIR>/skin/<uuid>.webp.
 * Server tidak memercayai file kiriman: dicek tipe/ukurannya lalu di-encode ulang dengan GD (metadata & isi asing terbuang).
 * Disajikan hanya lewat controller (Analisis_kulit::foto) yang memeriksa izin; folder unggahan tidak bisa dibuka langsung.
 */
class Skin_photo {

	const DIR          = 'skin/';
	const PATH_PATTERN = '#^skin/[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\.webp$#';
	const MAX_BYTES    = 512000;
	const MAX_SIDE     = 1000;
	const QUALITY      = 75;

	public function __construct()
	{
		get_instance()->load->library('signature'); // Signature::uuid()
	}

	public function dir()
	{
		$dir = PF_UPLOAD_DIR.self::DIR;
		if ( ! is_dir($dir)){
			mkdir($dir, 0775, TRUE);
			file_put_contents($dir.'index.html', '<!DOCTYPE html><title>403</title>');
		}
		return $dir;
	}

	/**
	 * @param array $file entri $_FILES (satu file)
	 * @return string path relatif, mis. skin/<uuid>.webp
	 */
	public function save_upload(array $file)
	{
		$error = $this->_upload_error($file) ?: $this->_image_error($file['tmp_name']);
		if ($error) throw new Domain_exception($error);
		$img = @imagecreatefromwebp($file['tmp_name']);
		if ( ! $img) throw new Domain_exception('Foto analisis tidak dapat dibaca.');
		$path = self::DIR.Signature::uuid().'.webp';
		if ( ! imagewebp($img, $this->dir().basename($path), self::QUALITY)) throw new Domain_exception('Foto analisis gagal disimpan.', array(), array(), 500);
		return $path;
	}

	public function path($path)
	{
		$file = is_string($path) && preg_match(self::PATH_PATTERN, $path) ? PF_UPLOAD_DIR.$path : NULL;
		return $file && is_file($file) ? $file : NULL;
	}

	public function delete($path)
	{
		$file = $this->path($path);
		if ($file) @unlink($file);
	}

	protected function _upload_error(array $file)
	{
		if ( ! isset($file['error'], $file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK || ! is_uploaded_file($file['tmp_name'])) return 'Unggahan foto analisis gagal, coba lagi.';
		return $file['size'] > self::MAX_BYTES ? 'Foto analisis terlalu besar (maksimal '.round(self::MAX_BYTES / 1024).' KB).' : NULL;
	}

	protected function _image_error($tmp)
	{
		$info = @getimagesize($tmp);
		$mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
		if ( ! $info || $info[2] !== IMAGETYPE_WEBP || $mime !== 'image/webp') return 'Foto analisis harus berformat WebP.';
		return $info[0] > self::MAX_SIDE || $info[1] > self::MAX_SIDE ? 'Ukuran foto analisis maksimal '.self::MAX_SIDE.' piksel.' : NULL;
	}
}

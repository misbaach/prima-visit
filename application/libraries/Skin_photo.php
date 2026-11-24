<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Image_store.php';

/**
 * Foto wajah hasil analisis kulit (dipotong & dikompres di browser) → <PF_UPLOAD_DIR>/skin/<uuid>.webp.
 * Server tidak memercayai file kiriman: dicek tipe/ukurannya lalu di-encode ulang dengan GD (metadata & isi asing terbuang).
 * Disajikan hanya lewat controller (Analisis_kulit::foto) yang memeriksa izin; folder unggahan tidak bisa dibuka langsung.
 */
class Skin_photo extends Image_store {

	const DIR          = 'skin/';
	const PATH_PATTERN = '#^skin/'.parent::UUID.'\.webp$#';
	const MAX_BYTES    = 512000;
	const MAX_SIDE     = 1000;
	const QUALITY      = 75;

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
		$path = self::DIR.uuid().'.webp';
		if ( ! imagewebp($img, $this->dir().basename($path), self::QUALITY)) throw new Domain_exception('Foto analisis gagal disimpan.', array(), array(), 500);
		return $path;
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

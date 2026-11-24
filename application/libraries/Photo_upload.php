<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Foto unggahan umum (lampiran permohonan, foto LogBook, foto checklist kunjungan TL, foto produk; nanti dokumen toko) → <PF_UPLOAD_DIR>/<folder>/<uuid>.webp.
 * Browser sudah memperkecil & meng-encode foto (assets/js/photo-input.js: WebP, atau JPEG bila browser tak bisa WebP).
 * Server tidak memercayai kiriman: tipe & ukurannya dicek, lalu di-encode ulang dengan GD ke WebP (metadata & isi asing terbuang).
 * Folder unggahan tidak bisa dibuka langsung dari web; foto disajikan controller yang memeriksa izin (MY_Controller::send_photo).
 */
class Photo_upload {

	const FOLDERS   = array('permohonan', 'logbook', 'kunjungan', 'produk');
	const MAX_BYTES = 1572864;   // 1,5 MB — foto dari browser umumnya 200–600 KB
	const MAX_SIDE  = 2400;      // surat yang difoto harus tetap terbaca
	const QUALITY   = 80;
	const TYPES     = array(IMAGETYPE_WEBP => 'image/webp', IMAGETYPE_JPEG => 'image/jpeg');

	public function __construct()
	{
		get_instance()->load->library('signature'); // Signature::uuid()
	}

	/** Entri $_FILES untuk satu field, NULL bila tidak ada file yang dipilih */
	public function posted($field)
	{
		$f = isset($_FILES[$field]['error']) && ! is_array($_FILES[$field]['error']) ? $_FILES[$field] : NULL;
		return $f && $f['error'] !== UPLOAD_ERR_NO_FILE ? $f : NULL;
	}

	/**
	 * @param array  $file   entri $_FILES (satu file)
	 * @param string $folder salah satu FOLDERS
	 * @param string $label  nama foto untuk pesan galat, mis. "Foto surat permohonan manual"
	 * @return string path relatif, mis. permohonan/<uuid>.webp
	 */
	public function save(array $file, $folder, $label)
	{
		$error = $this->_upload_error($file, $label) ?: $this->_image_error($file['tmp_name'], $label);
		if ($error) throw new Domain_exception($error);
		$img = $this->_decode($file['tmp_name']);
		if ( ! $img) throw new Domain_exception($label.' tidak dapat dibaca. Coba foto ulang.');
		$path = $folder.'/'.Signature::uuid().'.webp';
		if ( ! imagewebp($img, $this->_dir($folder).basename($path), self::QUALITY)) throw new Domain_exception($label.' gagal disimpan.', array(), array(), 500);
		return $path;
	}

	public function path($path)
	{
		$folders = implode('|', self::FOLDERS);
		$file = is_string($path) && preg_match('#^('.$folders.')/[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\.webp$#', $path) ? PF_UPLOAD_DIR.$path : NULL;
		return $file && is_file($file) ? $file : NULL;
	}

	public function delete($path)
	{
		$file = $this->path($path);
		if ($file) @unlink($file);
	}

	/**
	 * Jalankan $work; bila melempar, semua foto di $paths (NULL diabaikan) dihapus lalu galatnya dilempar ulang.
	 * @return mixed hasil $work()
	 */
	public function rollback_on_failure(array $paths, callable $work)
	{
		try{
			return $work();
		}
		catch (Throwable $e){
			array_map(array($this, 'delete'), array_filter($paths));
			throw $e;
		}
	}

	protected function _dir($folder)
	{
		if ( ! in_array($folder, self::FOLDERS, TRUE)) throw new InvalidArgumentException('Folder foto tidak dikenal: '.$folder);
		$dir = PF_UPLOAD_DIR.$folder.'/';
		if ( ! is_dir($dir)){
			mkdir($dir, 0775, TRUE);
			file_put_contents($dir.'index.html', '<!DOCTYPE html><title>403</title>');
		}
		return $dir;
	}

	protected function _decode($tmp)
	{
		$info = getimagesize($tmp);   // tipe sudah dicek _image_error()
		return $info[2] === IMAGETYPE_WEBP ? @imagecreatefromwebp($tmp) : @imagecreatefromjpeg($tmp);
	}

	protected function _upload_error(array $file, $label)
	{
		if ( ! isset($file['error'], $file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK || ! is_uploaded_file($file['tmp_name'])) return 'Unggahan '.lcfirst($label).' gagal, coba lagi.';
		return $file['size'] > self::MAX_BYTES ? $label.' terlalu besar (maksimal '.round(self::MAX_BYTES / 1048576, 1).' MB).' : NULL;
	}

	protected function _image_error($tmp, $label)
	{
		$info = @getimagesize($tmp);
		$mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
		if ( ! $info || ! isset(self::TYPES[$info[2]]) || self::TYPES[$info[2]] !== $mime) return $label.' harus berupa foto (JPG atau WebP).';
		return $info[0] > self::MAX_SIDE || $info[1] > self::MAX_SIDE ? 'Ukuran '.lcfirst($label).' maksimal '.self::MAX_SIDE.' piksel.' : NULL;
	}
}

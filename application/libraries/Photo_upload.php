<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Image_store.php';

/**
 * Foto unggahan umum (lampiran permohonan, foto LogBook, foto checklist kunjungan TL, foto produk; nanti dokumen toko) → <PF_UPLOAD_DIR>/<folder>/<uuid>.webp.
 * Browser sudah memperkecil & meng-encode foto (assets/js/photo-input.js: WebP, atau JPEG bila browser tak bisa WebP).
 * Server tidak memercayai kiriman: tipe & ukurannya dicek, lalu di-encode ulang dengan GD ke WebP (metadata & isi asing terbuang).
 * Folder unggahan tidak bisa dibuka langsung dari web; foto disajikan controller yang memeriksa izin (Image_store::send).
 */
class Photo_upload extends Image_store {

	// stok: bukti selisih stok opname (067); live: foto layar sesi live PDC (084)
	const FOLDERS   = array('permohonan', 'logbook', 'kunjungan', 'produk', 'stok', 'live');
	const MAX_BYTES = 1572864;   // 1,5 MB — foto dari browser umumnya 200–600 KB
	const MAX_SIDE  = 2400;      // surat yang difoto harus tetap terbaca
	const QUALITY   = 80;
	const TYPES     = array(IMAGETYPE_WEBP => 'image/webp', IMAGETYPE_JPEG => 'image/jpeg');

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
		$path = $folder.'/'.uuid().'.webp';
		if ( ! imagewebp($img, $this->_dir($folder).basename($path), self::QUALITY)) throw new Domain_exception($label.' gagal disimpan.', array(), array(), 500);
		return $path;
	}

	/** Beberapa folder (FOLDERS), jadi pola disusun dari daftar itu */
	protected function _pattern()
	{
		return '#^('.implode('|', self::FOLDERS).')/'.self::UUID.'\.webp$#';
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
		return $this->_ensure_dir(PF_UPLOAD_DIR.$folder.'/');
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

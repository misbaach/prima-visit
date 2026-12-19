<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Image_store.php';

/**
 * File CSV asli ekspor live selling (migrasi 085) → <PF_UPLOAD_DIR>/live-ekspor/<uuid>.csv, sebagai bukti angka final.
 * Memakai path/delete milik Image_store (pola nama dicek, folder tidak bisa dibuka dari web); diunduh lewat controller
 * yang memeriksa izin.
 */
class Live_export_file extends Image_store {

	const DIR          = 'live-ekspor/';
	const PATH_PATTERN = '#^live-ekspor/'.self::UUID.'\.csv$#';
	const MAX_BYTES    = 1048576;   // ekspor sebulan umumnya < 50 KB
	const MIME         = '#^(text/|application/(csv|vnd\.ms-excel)$)#';

	/** @return string|NULL pesan galat bila $file (entri $_FILES) bukan CSV yang wajar */
	public function error(array $file)
	{
		if ($file['error'] !== UPLOAD_ERR_OK || ! is_uploaded_file($file['tmp_name'])) return 'Unggahan file gagal, coba lagi.';
		if ($file['size'] > self::MAX_BYTES) return 'File terlalu besar (maksimal 1 MB).';
		$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
		$csv  = preg_match('/\.csv$/i', (string) $file['name']);
		return $csv && preg_match(self::MIME, (string) $mime) ? NULL : 'Pilih file CSV ekspor dari Seller Center.';
	}

	/** Salin file unggahan ke folder privat; @return string path relatif live-ekspor/<uuid>.csv */
	public function store($tmp)
	{
		$path = self::DIR.uuid().'.csv';
		if ( ! copy($tmp, $this->dir().basename($path))) throw new Domain_exception('File ekspor gagal disimpan.', array(), array(), 500);
		return $path;
	}

	/** Kirim file sebagai unduhan dengan nama aslinya */
	public function download($file, $name)
	{
		$name = preg_replace('/[^\w.\- ]/u', '_', (string) $name) ?: 'ekspor.csv';
		get_instance()->output->set_header('Content-Type: text/csv; charset=utf-8')
			->set_header('Content-Disposition: attachment; filename="'.$name.'"')
			->set_header('Cache-Control: private, no-store')->set_output(file_get_contents($file));
	}
}

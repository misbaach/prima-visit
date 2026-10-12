<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__.'/Master_entity.php';

/**
 * Data master yang terikat kota (toko, BA): TL / Admin Wilayah hanya boleh mengelola data di wilayahnya.
 */
abstract class Regional_master_entity extends Master_entity {

	/** Data dengan id ini terlihat dalam wilayah pengguna? */
	abstract protected function _visible($id);

	/** Ubah: data harus terlihat; kota tujuan harus di wilayah pengguna */
	protected function _ensure_in_region($id, $kota_id)
	{
		if (self::$wilayah === NULL) return;
		if (($id && ! $this->_visible($id)) || ! in_array((int) $kota_id, self::$wilayah, TRUE))
		{
			throw new Domain_exception('Anda hanya bisa mengelola data di wilayah Anda sendiri.', array('kota_id' => 'Pilih kota di wilayah Anda.'), array(), 403);
		}
	}

	/** Data di luar wilayah diperlakukan seperti tidak ada */
	protected function _ensure_visible($id)
	{
		if (self::$wilayah !== NULL && ! $this->_visible($id)) throw new Domain_exception('Data tidak ditemukan.', array(), array(), 404);
	}

	public function delete($id)
	{
		$this->_ensure_visible($id);
		return parent::delete($id);
	}
}

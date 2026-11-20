<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Foto produk (migrasi 056): satu foto per produk di <PF_UPLOAD_DIR>/produk/, diunggah Admin (izin produk.foto).
 *
 * @property Photo_upload $photo_upload
 */
class Product_photo_model extends MY_Model {

	/** Sisi terpanjang foto produk; browser memperkecil sebelum mengirim (photo-input.js data-max-side) */
	const MAX_SIDE = 800;

	/** @return string|NULL path relatif foto produk */
	public function path_of($id)
	{
		return $this->db->select('foto')->where('id', (int) $id)->get('products')->row('foto');
	}

	/** @return array id, nama_produk, foto — 404 bila produk tidak ada (dicek sebelum foto baru disimpan ke disk) */
	public function find_or_fail($id)
	{
		$p = $this->db->select('id, nama_produk, foto')->where('id', (int) $id)->get('products')->row_array();
		if ( ! $p) throw new Domain_exception('Produk tidak ditemukan.', array(), array(), 404);
		return $p;
	}

	/**
	 * Ganti (path) atau hapus (NULL) foto; berkas lama ikut dihapus.
	 * @param array       $product find_or_fail()
	 * @param string|NULL $path
	 */
	public function replace(array $product, $path)
	{
		$this->db->where('id', (int) $product['id'])->update('products', array('foto' => $path));
		$this->load->library('photo_upload');
		if ($product['foto']) $this->photo_upload->delete($product['foto']);
	}
}

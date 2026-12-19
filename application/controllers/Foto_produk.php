<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Foto produk (migrasi 056): dilihat semua pengguna yang login (thumbnail di Data Master Produk, Stok Toko, Input LogBook),
 * diunggah / diganti / dihapus Admin (izin produk.foto) dari Data Master → Produk.
 *
 * @property Photo_upload        $photo_upload
 * @property Product_photo_model $product_photo_model
 */
class Foto_produk extends MY_Controller {

	public function __construct()
	{
		parent::__construct();
		$this->load->library('photo_upload');
		$this->load->model('product_photo_model');
	}

	/** GET foto-produk/lihat/<id>?v=… — di-cache browser (URL berganti saat foto diganti) */
	public function lihat($id = 0)
	{
		$file = $this->photo_upload->path($this->product_photo_model->path_of($id));
		if ( ! $file) return $this->_not_found();
		$this->photo_upload->send($file, TRUE);
	}

	/** POST foto-produk/simpan/<id> — field foto */
	public function simpan($id = 0)
	{
		$this->require_post();
		$this->require_perm('produk.foto');
		$product = $this->product_photo_model->find_or_fail($id);
		$file    = $this->photo_upload->posted('foto');
		if ( ! $file) return $this->json_error('Pilih foto produk dulu.', array('foto' => 'Pilih foto produk.'));
		$this->product_photo_model->replace($product, $this->photo_upload->save($file, 'produk', 'Foto produk'));
		$this->json_ok('Foto '.nama_ringkas($product['nama_produk']).' disimpan.', array('reload' => TRUE));
	}

	/** POST foto-produk/hapus/<id> */
	public function hapus($id = 0)
	{
		$this->require_post();
		$this->require_perm('produk.foto');
		$product = $this->product_photo_model->find_or_fail($id);
		$this->product_photo_model->replace($product, NULL);
		$this->json_ok('Foto '.nama_ringkas($product['nama_produk']).' dihapus.', array('reload' => TRUE));
	}
}

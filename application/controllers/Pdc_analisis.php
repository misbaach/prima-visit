<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'controllers/Analisis_kulit.php';

/**
 * Analisis Kulit (LineVu) Primaderma Center — Tahap 6 RANCANGAN-PDC, keputusan 16 Des 2026 (docs/keputusan/2026-12-16-linevu-pdc.md).
 * Memakai mesin impor Analisis_kulit (PDF dibaca di browser, 11 foto WebP, perbandingan pemeriksaan); bedanya:
 *  - izin pdc.linevu (impor & lihat) dan pdc.linevu_delete (hapus), URL pdc/analisis-kulit; impor lapangan tetap diarsipkan;
 *  - hasil selalu dicatat untuk toko Primaderma Center (customer baru mendapat kode SDA-PDC-…);
 *  - tanpa langkah "produk yang dipakai": halaman hasil menampilkan barang PDC yang dibeli (riwayat POS Jubelio);
 *  - customer lama: nama, gender, tanggal lahir tidak ditimpa, hanya kolom kosong yang diisi (ubah identitas tetap Admin);
 *  - lihat & foto: semua pemeriksaan customer (hasil analisis = data bersama); daftar hanya yang diimpor di PDC.
 *
 * @property Jubelio_order_model $jubelio_order_model
 */
class Pdc_analisis extends Analisis_kulit {

	const IMPORT_OPEN   = TRUE;
	const IMPORT_PERM   = 'pdc.linevu';
	const VIEW_PERMS    = array('pdc.linevu');
	const DELETE_PERM   = 'pdc.linevu_delete';
	const KEEP_IDENTITY = TRUE;
	const BASE          = 'pdc/analisis-kulit';
	const PAGE          = array('title' => 'Analisis Kulit', 'active' => 'pdc_analisis');

	public function __construct()
	{
		parent::__construct();
		$this->load->model('jubelio_order_model');
	}

	protected function _scope()
	{
		return NULL;
	}

	protected function _list_scope()
	{
		return array('unit' => MY_Model::UNIT_PDC);
	}

	protected function _store_choice()
	{
		return array('stores' => array(), 'store' => NULL, 'pdc_store' => $this->jubelio_order_model->pdc_store());
	}

	protected function _chosen_store()
	{
		$store = $this->jubelio_order_model->pdc_store();
		if ( ! $store) throw new Domain_exception('Toko Primaderma Center belum dibuat. Minta Admin menambahkannya di Data Master Toko.');
		return $store;
	}

	/** NULL = langkah "produk yang dipakai" tidak ditampilkan */
	protected function _product_options()
	{
		return NULL;
	}

	protected function _products()
	{
		return array();
	}
}

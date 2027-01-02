<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Selisih Stok Opname (URL tetap stok/selisih, stok/verifikasi_selisih, stok/foto_selisih/<id> lewat routes) — dipisah dari
 * controller Stok (refactor Tahap 2, 8 Des 2026). Selisih kurang stok opname BA dicek fisiknya oleh TL wilayahnya (kota tanpa TL:
 * MR; Admin semua) — migrasi 067. Rekap per bulan: Rekap_selisih.
 *
 * @property Stock_discrepancy_model $stock_discrepancy_model
 * @property Photo_upload            $photo_upload
 */
class Selisih_stok extends MY_Controller {

	const PERM = 'stok.verifikasi_selisih';

	public function __construct()
	{
		parent::__construct();
		$this->load->model('stock_discrepancy_model');
	}

	public function index()
	{
		$this->require_perm(self::PERM);
		$m      = $this->stock_discrepancy_model;
		$f      = $this->_filter();
		$total  = $m->filtered_total($f);
		$paging = $this->paginate($total, Stock_discrepancy_model::PER_PAGE);
		$data   = array('rows' => $m->search($f, $paging['offset']), 'f' => $f, 'total' => $total, 'pending' => $m->count_pending(),
			'tl_gaps' => $this->_tl_gaps());
		$this->render('stok/selisih', $data + $paging, array('title' => 'Selisih Stok Opname', 'active' => 'selisih'));
	}

	public function verifikasi()
	{
		$this->require_perm(self::PERM);
		$this->require_post();
		$input = $this->input->post(array('hasil', 'catatan'));
		$row   = $this->stock_discrepancy_model->verify((int) $this->input->post('id'), $input, $this->user['id']);
		$this->json_ok('Selisih '.nama_ringkas($row['nama_produk']).' di '.$row['nama_toko'].' ditandai '.$row['status'].'.');
	}

	public function foto($id = 0)
	{
		$this->require_perm(self::PERM);
		$this->load->library('photo_upload');
		$file = $this->photo_upload->path($this->stock_discrepancy_model->photo_of($id));
		if ( ! $file) return $this->_not_found();
		$this->photo_upload->send($file);
	}

	/** Kiriman PE → TL dengan selisih menunggu keputusan (Admin, migrasi 125) */
	protected function _tl_gaps()
	{
		if ( ! $this->can('stok_tl.manage')) return 0;
		$this->load->model('tl_shipment_model');
		return $this->tl_shipment_model->counts(0)['selisih'];
	}

	/** @return array status (bawaan: menunggu; 'semua' = ''), toko */
	protected function _filter()
	{
		$status = (string) $this->input->get('status');
		$known  = in_array($status, Stock_discrepancy_model::VERDICTS, TRUE) ? $status : Stock_discrepancy_model::PENDING;
		return array('status' => $status === 'semua' ? '' : $known, 'toko' => (int) $this->input->get('toko'));
	}
}

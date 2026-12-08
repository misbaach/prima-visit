<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Rekap Selisih Stok (stok/rekap-selisih): barang kurang dari stok opname BA per bulan, per toko atau per BA — berapa kali,
 * berapa pcs, nilai rupiah, rincian alasan & hasil verifikasi TL, supaya pola berulang terlihat (8 Des 2026, lanjutan migrasi 067).
 * Izin stok.verifikasi_selisih (TL: kotanya; MR & Admin: semua). Data mulai tercatat sejak fitur selisih stok opname dipasang.
 *
 * @property Stock_discrepancy_model $stock_discrepancy_model
 * @property Master_model            $master_model
 */
class Rekap_selisih extends MY_Controller {

	const PERM   = 'stok.verifikasi_selisih';
	const MONTHS = 24;

	public function index()
	{
		$this->require_perm(self::PERM);
		$this->load->model(array('stock_discrepancy_model', 'master_model'));
		$f = $this->_filter();
		$data = $this->stock_discrepancy_model->recap($f) + array('f' => $f) + $this->_options();
		$this->render('stok/rekap_selisih', $data, array('title' => 'Rekap Selisih Stok', 'active' => 'selisih',
			'breadcrumbs' => array('Selisih Stok' => 'stok/selisih', 'Rekap per bulan' => NULL)));
	}

	public function ekspor()
	{
		$this->require_perm(self::PERM);
		$this->load->model('stock_discrepancy_model');
		$f    = $this->_filter();
		$data = $this->stock_discrepancy_model->recap($f);
		$rows = array_map(array($this, '_row'), $data['rows']);
		$rows[] = $this->_row(array('label' => 'Total', 'sub' => '') + $data['total']);
		$first  = $f['per'] === 'ba' ? array('BA', 'Kota tugas') : array('Toko', 'Kota');
		$this->xlsx('rekap_selisih_'.$f['per'].'_'.$f['bulan'], array_merge($first, self::_fields()), $rows, 'Rekap Selisih Stok');
	}

	/** Judul kolom angka; alasan & hasil verifikasi dari Stock_discrepancy_model (urutan sama dengan _row) */
	protected static function _fields()
	{
		$verdicts = array(Stock_discrepancy_model::PENDING, Stock_discrepancy_model::OK, Stock_discrepancy_model::NOT_OK);
		$reasons = array_values(Stock_discrepancy_model::reason_labels(TRUE));
		return array_merge(array('Kejadian', 'Barang kurang (pcs)', 'Nilai (Rp)'), $reasons, $verdicts);
	}

	protected function _row(array $r)
	{
		$counts = array($r['kejadian'], $r['pcs'], $r['nilai'], $r['hilang'], $r['rusak'], $r['kedaluwarsa'], $r['salah_catat'],
			$r['menunggu'], $r['sesuai'], $r['tidak_sesuai']);
		return array_merge(array($r['label'], $r['sub']), array_map('intval', $counts));
	}

	/** @return array bulan (Y-m, 24 bulan terakhir), per (toko | ba), kota (0 = semua) */
	protected function _filter()
	{
		$per = input_str($this->input->get('per'));
		return array('bulan' => $this->month_param('bulan', self::MONTHS),
			'per' => isset(Stock_discrepancy_model::RECAP_GROUPS[$per]) ? $per : 'toko',
			'kota' => (int) $this->input->get('kota'));
	}

	protected function _options()
	{
		$cities = array_column($this->master_model->cities(), 'nama_kota', 'id');
		return array('months_opt' => self::month_options(self::MONTHS), 'cities' => $cities);
	}
}

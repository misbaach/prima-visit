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
	const FIELDS = array('Kejadian', 'Barang kurang (pcs)', 'Nilai (Rp)', 'Hilang', 'Rusak', 'Kedaluwarsa', 'Salah catat', 'Menunggu',
		'Sesuai', 'Tidak sesuai');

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
		$this->xlsx('rekap_selisih_'.$f['per'].'_'.$f['bulan'], array_merge($first, self::FIELDS), $rows, 'Rekap Selisih Stok');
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
		$bulan = input_str($this->input->get('bulan'));
		$per   = input_str($this->input->get('per'));
		$valid = preg_match('/^\d{4}-\d{2}$/', $bulan) && $bulan <= date('Y-m')
			&& $bulan >= date('Y-m', strtotime('first day of -'.(self::MONTHS - 1).' months'));
		return array('bulan' => $valid ? $bulan : date('Y-m'), 'per' => isset(Stock_discrepancy_model::RECAP_GROUPS[$per]) ? $per : 'toko',
			'kota' => (int) $this->input->get('kota'));
	}

	protected function _options()
	{
		$months = array();
		for ($i = 0; $i < self::MONTHS; $i++) $months[] = date('Y-m', strtotime('first day of -'.$i.' months'));
		return array('months_opt' => $months, 'cities' => array_column($this->master_model->cities(), 'nama_kota', 'id'));
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Laporan Kiriman (laporan/kiriman): lama proses surat per tahap, kiriman belum diterima, kualitas penerimaan per pengirim + ekspor Excel.
 * Untuk Manager Retail & Admin (izin permohonan.approve_mr), dalam wilayah pemakai.
 *
 * @property Shipment_report_model $shipment_report_model
 * @property Master_model          $master_model
 */
class Kiriman extends MY_Controller {

	const JALUR = array('' => 'Semua jalur', 'jual' => 'Produk Jual', 'standar' => 'Tester & Sample');
	const EXPORT_HEADER = array('Nomor', 'Jalur', 'Status', 'Toko', 'Kota', 'BA', 'Dibuat', 'Disetujui TL', 'Disetujui MR', 'Diterima', 'Diajukan → TL (jam)', 'Sampai MR → disetujui (jam)',
		'Disetujui → diterima (jam)', 'Pengirim', 'No. resi', 'Jumlah produk', 'Jumlah unit', 'Sesuai', 'Kurang', 'Rusak', 'Surat susulan');

	public function __construct()
	{
		parent::__construct();
		$this->require_perm('permohonan.approve_mr');
		$this->load->model(array('shipment_report_model', 'master_model'));
	}

	public function index()
	{
		$f = $this->_filters();
		$this->render('laporan/kiriman', $this->shipment_report_model->report($f) + array('f' => $f, 'months' => Shipment_report_model::months(), 'cities' => $this->master_model->cities()),
			array('title' => 'Laporan Kiriman', 'active' => 'kiriman'));
	}

	public function export()
	{
		$f    = $this->_filters();
		$rows = array_map(array($this, '_export_row'), $this->shipment_report_model->report($f)['rows']);
		$this->xlsx('laporan_kiriman_'.$f['bulan'], self::EXPORT_HEADER, $rows, 'Laporan Kiriman');
	}

	protected function _export_row(array $r)
	{
		$h = function ($v) { return $v === NULL ? '' : round($v, 1); };
		return array($r['nomor'], self::JALUR[$r['jalur']], $r['status'], $r['nama_toko'], $r['nama_kota'], $r['ba'], $r['dibuat_pada'], (string) $r['tl_at'], (string) $r['mr_at'], (string) $r['diterima_pada'],
			$h($r['ke_tl']), $h($r['ke_mr']), $h($r['kirim']), $r['status'] === Stock_request_model::APPROVED ? $r['pengirim'] : '', (string) $r['no_resi'], (int) $r['item'], (int) $r['unit'],
			(int) $r['sesuai'], (int) $r['kurang'], (int) $r['rusak'], (string) $r['susulan']);
	}

	protected function _filters()
	{
		$bulan = input_str($this->input->get('bulan'));
		$jalur = input_str($this->input->get('jalur'));
		return array('bulan' => in_array($bulan, Shipment_report_model::months(), TRUE) ? $bulan : date('Y-m'),
			'jalur' => isset(self::JALUR[$jalur]) ? $jalur : '', 'kota' => (int) $this->input->get('kota'));
	}
}

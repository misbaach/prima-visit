<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * @property Report_model $report_model
 * @property Master_model $master_model
 */
class Laporan extends MY_Controller {

	const PERIODS = array(7, 14, 30, 90);
	const EXPORT_HEADER = array('Kategori', 'Kode Barang', 'Nama', 'Jumlah', 'Nilai Penjualan (Rp)', 'Keterangan');

	public function __construct()
	{
		parent::__construct();
		$this->require_perm('laporan.penjualan');
		$this->load->model(array('report_model', 'master_model'));
	}

	public function penjualan()
	{
		$filter = $this->_filters();
		$this->render('laporan/penjualan', array_merge($this->report_model->sales($filter), array(
			'periode'    => $filter['periode'],
			'kota'       => $filter['kota'],
			'toko'       => $filter['toko'],
			'cities'     => $this->master_model->cities(),
			'stores'     => $this->master_model->stores(),
			'can_export' => $this->can('laporan.export'),
			'analytics'  => $this->can('performa.view') ? $this->_analytics_query($filter) : NULL,
		)), array('title' => 'Laporan Penjualan', 'active' => 'penjualan'));
	}

	public function export()
	{
		$this->require_perm('laporan.export');
		$filter = $this->_filters();
		$this->xlsx('laporan_penjualan_'.$filter['dari'].'_'.$filter['sampai'], self::EXPORT_HEADER, $this->_export_rows($this->report_model->sales($filter)), 'Laporan Penjualan');
	}

	protected function _export_rows(array $sales)
	{
		$kpi  = $sales['kpi'];
		$rows = array(array('Total', '', 'Semua produk jual', $kpi['terjual'], (int) $kpi['penjualan'], $kpi['beli'].' transaksi dari '.$kpi['logbook'].' LogBook'));
		foreach ($sales['product_rows'] as $r) $rows[] = array('Produk terjual', $r['kode'], $r['nama'], $r['qty'], (int) $r['nilai'], '');
		foreach ($sales['sample_rows'] as $r) $rows[] = array('Sample dibagikan', $r['kode'], $r['nama'], $r['qty'], '', '');
		foreach ($sales['per_ba'] as $r) $rows[] = array('Per BA', '', $r['nama'].' ('.$r['kota'].')', $r['terjual'], (int) $r['penjualan'], $r['logbook'].' LogBook, '.$r['sample'].' sample');
		return $rows;
	}

	/** @return array query Analitik produk (/analitik/produk/<id>) dengan rentang tanggal, kota & toko yang sama */
	protected function _analytics_query(array $f)
	{
		return array('periode' => 'pilih', 'dari' => $f['dari'], 'sampai' => $f['sampai'])
			+ array_filter(array('kota' => $f['kota'], 'toko' => $f['toko']));
	}

	protected function _filters()
	{
		$periode = (int) $this->input->get('periode');
		$periode = in_array($periode, self::PERIODS, TRUE) ? $periode : self::PERIODS[0];
		return array(
			'periode' => $periode,
			'dari'    => date('Y-m-d', strtotime('-'.($periode - 1).' days')),
			'sampai'  => date('Y-m-d'),
			'kota'    => (int) $this->input->get('kota'),
			'toko'    => (int) $this->input->get('toko'),
		);
	}
}

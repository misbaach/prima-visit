<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Laporan Penjualan Retail (revisi UI 25 Des 2026): ringkasan + pembanding periode sebelumnya, tab Harian · Per produk · Transaksi,
 * saringan rentang tanggal (partials/date_range.php — Sales_presenter::period), kota, toko aktif & BA.
 * Ekspor Excel mengikuti tab aktif.
 * @property Report_model $report_model
 * @property Master_model $master_model
 * @property User_model $user_model
 */
class Laporan extends MY_Controller {

	const TRX_LIMIT = 200;   // transaksi yang ditampilkan di tab Transaksi; selebihnya lewat Ekspor Excel

	public function __construct()
	{
		parent::__construct();
		$this->require_perm('laporan.penjualan');
		$this->load->model(array('report_model', 'master_model', 'user_model'));
	}

	public function penjualan()
	{
		$f   = $this->_filters();
		$tab = Sales_presenter::tab($this->input->get('tab'));
		$this->render('laporan/penjualan', $this->_sales($f, $tab) + array(
			'f'           => $f,
			'tab'         => $tab,
			'cities'      => $this->master_model->cities(),
			'stores'      => $this->master_model->stores(TRUE, $f['kota'] ?: NULL),   // toko aktif saja (28 Des 2026)
			'bas'         => $this->user_model->bas(FALSE, $f['kota'] ?: NULL),
			'can_export'  => $this->can('laporan.export'),
			'can_logbook' => $this->can('logbook.view_all'),
			'analytics'   => $this->can('performa.view') ? $this->_analytics_query($f) : NULL,
		), array('title' => 'Laporan Penjualan', 'active' => 'penjualan'));
	}

	public function export()
	{
		$this->require_perm('laporan.export');
		$f     = $this->_filters();
		$tab   = Sales_presenter::tab($this->input->get('tab'));
		$sheet = $this->_sheet($f, $tab);
		$file  = 'laporan_penjualan_'.$tab.'_'.$f['dari'].'_'.$f['sampai'];
		$this->xlsx($file, $sheet['header'], $sheet['rows'], Sales_presenter::SHEETS[$tab]);
	}

	/** Data halaman: ringkasan & pembanding + daftar produk (jumlahnya tampil di tab) + isi tab aktif saja */
	protected function _sales(array $f, $tab)
	{
		$prev     = Sales_presenter::previous($f);
		$products = $this->report_model->sales_products($f);
		$data = array('kpi' => $this->report_model->sales_summary($f), 'kpi_prev' => $this->report_model->sales_summary($prev),
			'prev' => $prev, 'products' => $products);
		if ($tab === 'harian') $data['daily'] = Sales_presenter::cumulative($this->report_model->sales_daily($f));
		if ($tab === 'produk') $data['unsold'] = $this->report_model->unsold_products(array_column($products, 'id'));
		if ($tab === 'transaksi') $data['trx'] = $this->report_model->sales_transactions($f, self::TRX_LIMIT);
		return $data;
	}

	protected function _sheet(array $f, $tab)
	{
		if ($tab === 'produk') return Sales_presenter::product_sheet($this->report_model->sales_products($f));
		if ($tab === 'transaksi') return Sales_presenter::transaction_sheet($this->report_model->sales_lines($f));
		return Sales_presenter::daily_sheet(Sales_presenter::cumulative($this->report_model->sales_daily($f)));
	}

	/** @return array query Analitik produk (/analitik/produk/<id>) dengan rentang tanggal, kota & toko yang sama */
	protected function _analytics_query(array $f)
	{
		return array('periode' => 'pilih', 'dari' => $f['dari'], 'sampai' => $f['sampai'])
			+ array_filter(array('kota' => $f['kota'], 'toko' => $f['toko']));
	}

	/** @return array periode (jumlah hari), custom (Pilih tanggal?), dari, sampai, kota, toko, ba */
	protected function _filters()
	{
		return Sales_presenter::period(input_str($this->input->get('periode')), input_str($this->input->get('dari')),
			input_str($this->input->get('sampai')), date('Y-m-d')) + array(
			'kota'    => (int) $this->input->get('kota'),
			'toko'    => (int) $this->input->get('toko'),
			'ba'      => (int) $this->input->get('ba'),
		);
	}
}

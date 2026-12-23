<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Sales_period.php';

/**
 * Analitik Primaderma Center (/pdc/analitik, keputusan 23 Des 2026 — docs/keputusan/2026-12-23-analitik-pdc.md), izin pdc.sales
 * (Admin, Admin & Supervisor PDC). Tahap A: analitik barang — semua barang (urut nominal / qty keluar), barang melambat, sering
 * dibeli bersama, detail per barang (/pdc/analitik/barang?b=<kunci>). Periode sama dengan Penjualan (Sales_period).
 *
 * @property Pdc_item_analytics_model $pdc_item_analytics_model
 */
class Pdc_analitik extends MY_Controller {

	const PERM = 'pdc.sales';

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(self::PERM);
		$this->load->model('pdc_item_analytics_model');
	}

	public function index()
	{
		$p    = $this->_period();
		$sort = input_str($this->input->get('urut'));
		$sort = isset(Pdc_item_analytics_model::SORTS[$sort]) ? $sort : 'nilai';
		$m    = $this->pdc_item_analytics_model;
		$this->render('pdc/analitik_barang', array('period' => $p, 'query' => Sales_period::query($p), 'sort' => $sort,
			'pairs' => $m->pairs($p['dari'], $p['sampai'])) + $m->board($p, $sort),
			array('title' => 'Analitik', 'active' => 'pdc_analitik', 'breadcrumbs' => array('Analitik' => NULL)));
	}

	/** Detail satu barang: ?b=<kode Jubelio | #nama> */
	public function barang()
	{
		$p   = $this->_period();
		$key = input_str($this->input->get('b'));
		$d   = $key === '' ? NULL : $this->pdc_item_analytics_model->detail($key, $p);
		if ( ! $d) show_404();
		$this->load->helper('chart');
		$query = Sales_period::query($p);
		$this->render('pdc/analitik_barang_detail', array('period' => $p, 'query' => $query, 'key' => $key) + $d,
			array('title' => nama_ringkas($d['item']['nama']), 'active' => 'pdc_analitik', 'breadcrumbs' => array(
				'Analitik' => 'pdc/analitik?'.http_build_query($query), nama_ringkas($d['item']['nama']) => NULL)));
	}

	protected function _period()
	{
		$get = function ($k) { return input_str($this->input->get($k)); };
		return Sales_period::resolve($get('periode'), $get('dari'), $get('sampai'), date('Y-m-d'));
	}
}

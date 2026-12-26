<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Sales_period.php';
require_once APPPATH.'libraries/Online_buyer_filter.php';

/**
 * Analitik PDC tab Online (/pdc/analitik/online, docs/keputusan/2026-12-25-pembeli-online-pdc.md §7), izin pdc.online (Admin,
 * Admin & Supervisor PDC). Periode sama dengan tab lain; ?kanal=shopee|tokopedia; ?banding=toko menampilkan peta jam kasir PDC
 * (POS) di sampingnya; peta area ?provinsi=32[&kota=32.73] (kode wil_*, sama dengan saringan /pdc/online) & ?area=<urut>.
 *
 * @property Online_analytics_model    $online_analytics_model
 * @property Online_buyer_model        $online_buyer_model
 * @property Pdc_order_analytics_model $pdc_order_analytics_model
 */
class Pdc_analitik_online extends MY_Controller {

	const PERM = 'pdc.online';

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(self::PERM);
		$this->load->model(array('online_analytics_model', 'online_buyer_model'));
	}

	public function index()
	{
		$p = $this->_period();
		$f = $this->_filter();
		$this->load->helper('chart');
		$this->render('pdc/analitik_online', array('period' => $p, 'query' => Sales_period::query($p), 'f' => $f) + $this->_data($p, $f),
			array('title' => 'Analitik online', 'active' => 'pdc_analitik', 'breadcrumbs' => array('Analitik' => NULL)));
	}

	/** @return array sum & prev (ringkasan periode ini & lalu), heat, pos, areas, crumbs, trend, items */
	protected function _data(array $p, array $f)
	{
		$m    = $this->online_analytics_model;
		$kf   = Online_buyer_filter::parse(array('kanal' => $f['kanal']));
		$area = input_str($this->input->get('area'));
		return array('sum' => $this->online_buyer_model->summary($p['dari'], $p['sampai'], $kf),
			'prev' => $this->online_buyer_model->summary($p['prev_dari'], $p['prev_sampai'], $kf),
			'heat' => $m->heatmap($p['dari'], $p['sampai'], $f['kanal']), 'pos' => $f['banding'] ? $this->_pos_heat($p) : NULL,
			'areas' => $m->areas($p['dari'], $p['sampai'], $f['kanal'], $f['provinsi'], $f['kota'], $area),
			'crumbs' => $m->area_names($f['provinsi'], $f['kota']), 'trend' => $m->trend($p['sampai'], $f['kanal']),
			'items' => $m->top_items($p['dari'], $p['sampai'], $f['kanal']));
	}

	/** @return array kanal, provinsi, kota (Online_buyer_filter) + banding (toko | '') */
	protected function _filter()
	{
		$in = $this->input->get() ?: array();
		$r  = Online_buyer_filter::region($in);
		return array('kanal' => Online_buyer_filter::parse($in)['kanal'], 'provinsi' => $r['provinsi'], 'kota' => $r['kota'],
			'banding' => $this->input->get('banding') === 'toko' ? 'toko' : '');
	}

	/** @return array peta jam kasir PDC (semua transaksi POS periode ini) untuk pilihan Bandingkan dengan toko fisik */
	protected function _pos_heat(array $p)
	{
		$this->load->model('pdc_order_analytics_model');
		$grid = $this->pdc_order_analytics_model->heatmap($p['dari'], $p['sampai'], Pdc_order_filter::parse(array()));
		return array('hours' => range(0, 23)) + $grid;
	}

	protected function _period()
	{
		$get = function ($k) { return input_str($this->input->get($k)); };
		return Sales_period::resolve($get('periode'), $get('dari'), $get('sampai'), date('Y-m-d'));
	}
}

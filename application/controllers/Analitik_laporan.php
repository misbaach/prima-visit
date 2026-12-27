<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Sales_period.php';
require_once APPPATH.'libraries/Sales_channel.php';

/**
 * Laporan Analitik gabungan (keputusan 27 Des 2026, docs/keputusan/2026-12-27-analitik-gabungan.md, PR 1): tab pertama Analitik,
 * Retail + Primaderma Center + Online menurut izin analitik.retail / .pdc / .online (migrasi 117). Satu halaman dua alamat agar
 * sidebar & tab ikut unit: /analitik/laporan (Retail, tab Analitik Retail) dan /pdc/analitik/laporan (tab Analitik PDC); akun yang
 * tidak punya tab unit itu dialihkan ke alamat unit lainnya. Periode = Sales_period, kanal = ?kanal= (Sales_channel).
 *
 * @property Sales_channel_model $sales_channel_model
 */
class Analitik_laporan extends MY_Controller {

	/** unit => [alamat, kunci menu, izin tab Analitik unit itu] */
	const UNITS = array(
		'retail' => array('analitik/laporan', 'analitik', 'performa.view'),
		'pdc'    => array('pdc/analitik/laporan', 'pdc_analitik', 'pdc.sales'),
	);

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(array_unique(array_column(Sales_channel::CHANNELS, 2)));
		$this->load->model('sales_channel_model');
	}

	public function index($unit = 'retail')
	{
		$unit = isset(self::UNITS[$unit]) ? $unit : 'retail';
		$this->_follow_unit($unit);
		$get     = function ($k) { return input_str($this->input->get($k)); };
		$period  = Sales_period::resolve($get('periode'), $get('dari'), $get('sampai'), date('Y-m-d'));
		$allowed = Sales_channel::allowed($this->perms);
		$kanal   = Sales_channel::resolve($get('kanal'), $allowed);
		$this->render('analitik/laporan', array('unit' => $unit, 'base' => self::UNITS[$unit][0], 'period' => $period,
			'query' => Sales_period::query($period), 'kanal' => $kanal, 'options' => Sales_channel::options($kanal['pick'], $allowed))
			+ $this->_numbers($period, $kanal['channels']), array('title' => 'Analitik', 'active' => self::UNITS[$unit][1]));
	}

	/** Akun tanpa tab Analitik unit ini (mis. Admin PDC di /analitik/laporan) dialihkan ke alamat unit lainnya, query ikut */
	protected function _follow_unit($unit)
	{
		$other = $unit === 'retail' ? 'pdc' : 'retail';
		if ($this->can(self::UNITS[$unit][2]) || ! $this->can(self::UNITS[$other][2])) return;
		redirect(self::UNITS[$other][0].($_SERVER['QUERY_STRING'] ? '?'.$_SERVER['QUERY_STRING'] : ''));
	}

	/** @return array now & prev (Sales_channel_model::totals periode ini & pembanding), monthly, scope */
	protected function _numbers(array $p, array $channels)
	{
		$m = $this->sales_channel_model;
		return array('now' => $m->totals($p['dari'], $p['sampai'], $channels),
			'prev' => $m->totals($p['prev_dari'], $p['prev_sampai'], $channels),
			'monthly' => $m->monthly($p['sampai'], $channels), 'scope' => $this->_scope_label($channels));
	}

	/** Cakupan di bawah judul: kota wilayah akun bila Retail dibatasi; PDC & Online selalu nasional */
	protected function _scope_label(array $channels)
	{
		$ids = MY_Model::wilayah();
		if ($ids === NULL || ! in_array('retail', $channels, TRUE)) return 'Nasional';
		return count($ids) === 1 ? 'Kota '.$this->region['nama'] : count($ids).' kota';
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * @property Performance_model $performance_model
 * @property Target_model      $target_model
 * @property Master_model      $master_model
 */
class Performa extends MY_Controller {

	protected $ba_monitoring = TRUE;

	const EXPORT_HEADER = array('Beauty Advisor', 'Kota',
		'Data Konsumen', 'Konsumen Baru', 'Konsumen Loyal', 'Customer Dilayani (sepanjang waktu)', 'Customer Pernah Membeli (sepanjang waktu)', 'Kunjungan (LogBook)', 'Unit Terjual', 'Nilai Penjualan (Rp)', 'Sample', 'Tester Dicobakan',
		'Konversi Data Konsumen %', 'Konversi Customer Dilayani %', 'Pencapaian Target %', 'Perlu Perhatian');

	public function __construct()
	{
		parent::__construct();
		$this->require_perm('performa.view');
		$this->load->model(array('performance_model', 'target_model', 'master_model'));
	}

	public function index()
	{
		$period = $this->_period();
		$kota   = (int) $this->input->get('kota');
		$rows   = $this->performance_model->board($period, $kota ?: NULL);
		uasort($rows, function ($a, $b) { return $b['konsumen'] - $a['konsumen'] ?: $b['dilayani'] - $a['dilayani']; }); // data konsumen terbanyak dulu
		$this->render('performa/index', array(
			'periode' => $period['periode'], 'kota' => $kota, 'rows' => $rows, 'team' => $this->performance_model->team($rows, $period['sampai']), 'time' => $period['progress'],
			'prev' => $this->_previous_team($period, $kota),
			'cities' => $this->master_model->cities(), 'can_export' => $this->can('laporan.export'),
		), array('title' => 'Performa BA', 'active' => 'performa'));
	}

	public function ba($id = 0)
	{
		$ba     = $this->_ba_in_region($id);
		$period = $this->_period();
		$this->render('performa/ba', array_merge(array('ba' => $ba, 'periode' => $period['periode'], 'from' => $period['dari'], 'to' => $period['sampai'], 'time' => $period['progress']),
			$this->_ba_detail($ba['id'], $period)), array(
			'title'       => 'Performa '.$ba['nama_lengkap'],
			'active'      => 'performa',
			'breadcrumbs' => array('Performa BA' => 'performa?periode='.substr($period['periode'], 0, 7), $ba['nama_lengkap'] => NULL),
		));
	}

	public function export()
	{
		$this->require_perm('laporan.export');
		$period = $this->_period();
		$rows   = $this->performance_model->board($period, (int) $this->input->get('kota') ?: NULL);
		$this->xlsx('performa_ba_'.substr($period['periode'], 0, 7), self::EXPORT_HEADER, array_values(array_map(array($this, '_export_row'), $rows)), 'Performa BA');
	}

	/** Ringkasan tim bulan sebelumnya — pembanding naik/turunnya kedua konversi */
	protected function _previous_team(array $period, $kota)
	{
		$prev = Target_model::period(Target_model::previous_month($period['periode']));
		return $this->performance_model->team($this->performance_model->board($prev, $kota ?: NULL), $prev['sampai']) + array('periode' => $prev['periode']);
	}

	protected function _period()
	{
		return Target_model::period(Target_model::periode_date($this->input->get('periode')) ?: date('Y-m-01'));
	}

	protected function _ba_in_region($id)
	{
		$ba = $this->user_model->find($id);
		if ( ! $ba || $ba['role'] !== Role::BA) show_404();
		if ($this->region && ! array_intersect(Region_scope::cities_of($ba), $this->region['kota_ids'])) show_404();   // BA multi-kota
		return $ba;
	}

	protected function _ba_detail($ba_id, array $period)
	{
		$summary = $this->performance_model->summary($ba_id, $period);
		return array(
			'm'          => $this->performance_model->evaluate($summary, $this->target_model->for_ba($ba_id, $period['periode']), $period['progress']),
			'daily'      => $this->performance_model->daily($ba_id, $period),
			'stores'     => $this->performance_model->per_store($ba_id, $period),
			'top_sold'   => $this->performance_model->top_items($ba_id, $period, 'Purchase'),
			'top_sample' => $this->performance_model->top_items($ba_id, $period, 'Sample'),
			'prev'       => $this->performance_model->summary($ba_id, Target_model::period(Target_model::previous_month($period['periode']))),
		);
	}

	protected function _export_row(array $r)
	{
		return array(
			$r['ba']['nama_lengkap'], $r['ba']['kota'],
			$r['konsumen'], $r['konsumen_baru'], $r['konsumen_loyal'], $r['dilayani'], $r['pembeli'], $r['logbook'], $r['terjual'], (int) round($r['penjualan']), $r['sample'], $r['tester'],
			$r['konversi'], $r['konversi_dilayani'], $r['target_score'] === NULL ? '' : $r['target_score'], implode('; ', $r['issues']),
		);
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * @property Performance_model $performance_model
 * @property Target_model      $target_model
 * @property Master_model      $master_model
 */
class Performa extends MY_Controller {

	const EXPORT_HEADER = array('Beauty Advisor', 'Kota',
		'Data Konsumen', 'Konsumen Baru', 'Konsumen Loyal', 'Customer Dilayani (sepanjang waktu)', 'Customer Pernah Membeli (sepanjang waktu)', 'Kunjungan (LogBook)', 'Unit Terjual', 'Nilai Penjualan (Rp)', 'Sample', 'Tester Dicobakan',
		'Konversi Data Konsumen %', 'Konversi Customer Dilayani %', 'Pencapaian Target %', 'Perlu Perhatian');

	public function __construct()
	{
		parent::__construct();
		$this->require_perm('performa.view');
		$this->load->model(array('performance_model', 'target_model', 'master_model'));
	}

	/** Pilihan bulan di Performa BA */
	const MONTHS = 24;

	/**
	 * Peringkat BA per tab (?urut=target|penjualan|konsumen|konversi) — podium 3 teratas + daftar, rapor BA terpilih (?ba=, bawaan
	 * peringkat 1) menempel di kanan pada desktop / lembar bawah di HP (revisi UI 25 Des 2026).
	 */
	public function index()
	{
		$period = $this->_period();
		$f      = $this->_filters();
		$rows   = $this->_ranked($period, $f);
		$pick   = isset($rows[(int) $this->input->get('ba')]) ? (int) $this->input->get('ba') : key($rows);
		$this->render('performa/index', array(
			'periode' => $period['periode'], 'f' => $f, 'rows' => $rows, 'time' => $period['progress'],
			'team' => $this->performance_model->team($rows, $period['sampai']), 'months' => self::month_options(self::MONTHS),
			'cities' => $this->master_model->cities(), 'can_export' => $this->can('laporan.export'),
			'rapor' => $pick ? $this->_rapor($rows, $pick, $period) : NULL, 'open' => $pick && (int) $this->input->get('ba') === $pick,
		), array('title' => 'Performa BA', 'active' => 'performa'));
	}

	/** Isi panel rapor satu BA (JSON html) — dibuka dari podium / daftar tanpa memuat ulang halaman */
	public function rapor($id = 0)
	{
		$period = $this->_period();
		$rows   = $this->_ranked($period, $this->_filters());
		if ( ! isset($rows[(int) $id])) show_404();
		$this->json_ok('', array('html' => $this->load->view('performa/_rapor', $this->_rapor($rows, (int) $id, $period), TRUE)));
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

	protected function _filters()
	{
		return array('kota' => (int) $this->input->get('kota'), 'urut' => Performance_presenter::tab(input_str($this->input->get('urut'))));
	}

	protected function _ranked(array $period, array $f)
	{
		return Performance_presenter::rank($this->performance_model->board($period, $f['kota'] ?: NULL), $f['urut']);
	}

	protected function _rapor(array $rows, $id, array $period)
	{
		$to = min($period['sampai'], date('Y-m-d'));
		return array('r' => $rows[$id], 'id' => $id, 'rank' => array_search($id, array_keys($rows)) + 1, 'of' => count($rows),
			'weeks' => $this->performance_model->weekly_consumers($id, $period),
			'time' => $period['progress'], 'periode' => $period['periode'],
			'logbook' => site_url('logbook').'?'.http_build_query(array('ba' => $id, 'dari' => $period['dari'], 'sampai' => $to)),
			'follow_up' => $this->can('followup.view_all') ? site_url('follow-up').'?ba='.$id : NULL);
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

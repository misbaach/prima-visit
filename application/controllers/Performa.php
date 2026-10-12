<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Performa BA per bulan (performa.view): papan tim, detail per BA, dan ekspor Excel.
 *
 * @property Performance_model $performance_model
 * @property Target_model      $target_model
 * @property Master_model      $master_model
 * @property Visit_model       $visit_model
 */
class Performa extends MY_Controller {

	const EXPORT_HEADER = array('Beauty Advisor', 'Kota', 'Jadwal', 'Hadir', 'Kehadiran %', 'Lupa Check-out', 'Rata2 Check-in', 'Rata2 Durasi (menit)',
		'Customer (LogBook)', 'Customer / Kunjungan', 'Customer Baru', 'Unit Terjual', 'Nilai Penjualan (Rp)', 'Sample', 'Tester Dicobakan',
		'Konversi %', 'Pencapaian Target %', 'Perlu Perhatian');

	public function __construct()
	{
		parent::__construct();
		$this->require_perm('performa.view');
		$this->load->model(array('performance_model', 'target_model', 'master_model', 'visit_model'));
	}

	public function index()
	{
		$period = $this->_period();
		$kota   = (int) $this->input->get('kota');
		$rows   = $this->performance_model->board($period, $kota ?: NULL);
		uasort($rows, function ($a, $b) { return $b['logbook'] - $a['logbook']; }); // customer terbanyak dulu
		$this->render('performa/index', array(
			'periode' => $period['periode'], 'kota' => $kota, 'rows' => $rows, 'team' => $this->performance_model->team($rows), 'time' => $period['progress'],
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

	/** Periode dari ?periode=Y-m (bawaan bulan ini) — lihat Target_model::period() */
	protected function _period()
	{
		return Target_model::period(Target_model::periode_date($this->input->get('periode')) ?: date('Y-m-01'));
	}

	/** BA aktif/nonaktif di wilayah pengguna; selain itu 404 */
	protected function _ba_in_region($id)
	{
		$ba = $this->user_model->find($id);
		if ( ! $ba || $ba['role'] !== 'ba' || ($this->region && ! in_array($ba['kota_id'], $this->region['kota_ids'], TRUE))) show_404();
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
			'visits'     => $this->visit_model->history(array('dari' => $period['dari'], 'sampai' => $period['sampai'], 'ba' => $ba_id, 'toko' => 0, 'status' => ''), 31),
		);
	}

	/** Satu baris Excel sesuai EXPORT_HEADER */
	protected function _export_row(array $r)
	{
		return array(
			$r['ba']['nama_lengkap'], $r['ba']['kota'], $r['jadwal'], $r['hadir'], $r['kehadiran'] === NULL ? '' : $r['kehadiran'], $r['lupa_out'],
			$r['avg_in_label'], $r['avg_durasi'], $r['logbook'], $r['per_kunjungan'], $r['cust_baru'], $r['terjual'], (int) round($r['penjualan']), $r['sample'], $r['tester'],
			$r['konversi'], $r['target_score'] === NULL ? '' : $r['target_score'], implode('; ', $r['issues']),
		);
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Target_presenter.php';

/**
 * Target & KPI bulanan per BA (target per toko ditiadakan — migrasi 057; tautan lama ?tab=toko / ?tab=ba diabaikan).
 * Revisi UI 26 Des 2026 (docs/keputusan/2026-12-26-revisi-ui-target.md): halaman capaian (atau realisasi bila bulan belum punya
 * target) dan halaman Atur target (target/atur) dengan pilihan KPI yang dipakai bulan ini.
 *
 * @property Target_model      $target_model
 * @property Master_model      $master_model
 * @property Performance_model $performance_model
 */
class Target extends MY_Controller {

	public function __construct()
	{
		parent::__construct();
		$this->require_perm('target.manage');
		$this->load->model(array('target_model', 'master_model', 'performance_model'));   // performance_model: aturan status laju
	}

	public function index()
	{
		$filter = $this->_filter();
		$this->render('target/index', array_merge($filter, array('cities' => $this->master_model->cities()),
			$this->_board($filter), $this->_previous($filter['periode'])), array('title' => 'Target & KPI', 'active' => 'target'));
	}

	/** Atur target sebulan: KPI yang dipakai + target per BA (kosong = tanpa target untuk KPI itu) */
	public function atur()
	{
		$filter  = $this->_filter();
		$targets = $this->_targets($filter['periode'], $filter['entities']);
		$prev    = $this->_targets(Target_model::previous_month($filter['periode']), $filter['entities']);
		$real    = $this->target_model->realization($filter['periode'], array_keys($filter['entities']));
		$data    = array('targets' => $targets, 'real' => $real, 'kpis' => Target_presenter::preset($targets, $prev),
			'late' => Target_presenter::late($filter['time']), 'last' => $this->_last_change($targets));
		$this->render('target/atur', array_merge($filter, $data, $this->_previous($filter['periode'])),
			array('title' => 'Atur target', 'active' => 'target'));
	}

	public function simpan()
	{
		$this->require_post();
		$batch   = array('periode' => Target_model::periode_date($this->input->post('periode')), 'rows' => $this->input->post('rows'));
		$result  = $this->target_model->save_bulk($batch, $this->user['id']);
		$cleared = $result['deleted'] ? ', '.$result['deleted'].' dikosongkan' : '';
		$back    = site_url('target').'?'.http_build_query(array('periode' => substr($batch['periode'], 0, 7),
			'kota' => (int) $this->input->post('kota') ?: NULL));
		$message = sprintf('Target %s disimpan: %d diperbarui%s.', tanggal_indo($batch['periode'], 'bulan'), $result['saved'], $cleared);
		$this->json_ok($message, array('redirect' => $back));
	}

	public function salin()
	{
		$this->require_post();
		$periode = Target_model::periode_date($this->input->post('periode'));
		if ( ! $periode) return $this->json_error('Periode tidak valid.');
		$copied  = $this->target_model->copy_previous($periode, $this->user['id']);
		$message = $copied ? $copied.' target disalin dari '.tanggal_indo(Target_model::previous_month($periode), 'bulan').'.'
			: 'Tidak ada target yang perlu disalin (semua sudah terisi atau bulan lalu kosong).';
		$this->json_ok($message, array('reload' => (bool) $copied));
	}

	/** @return array periode (Y-m-01), kota, entities (BA aktif di wilayah), time (Target_model::progress), metrics */
	protected function _filter()
	{
		$periode = Target_model::periode_date(input_str($this->input->get('periode'))) ?: date('Y-m-01');
		$kota    = (int) $this->input->get('kota');
		return array('periode' => $periode, 'kota' => $kota, 'entities' => $this->target_model->entities($kota),
			'time' => Target_model::progress($periode), 'metrics' => Target_model::METRICS);
	}

	protected function _targets($periode, array $entities)
	{
		return array_intersect_key($this->target_model->for_period($periode), $entities);
	}

	/** Capaian per BA (KPI dipakai) + total tim per KPI; tanpa KPI dipakai = bulan belum punya target */
	protected function _board(array $f)
	{
		$targets = $this->_targets($f['periode'], $f['entities']);
		$real    = $this->target_model->realization($f['periode'], array_keys($f['entities']));
		$kpis    = Target_presenter::active($targets);
		$reals   = $rows = $team = array();
		foreach (array_keys($f['entities']) as $id){
			$reals[$id] = Target_presenter::real($real, $id);
			$rows[$id]  = Target_presenter::row($reals[$id], isset($targets[$id]) ? $targets[$id] : NULL, $kpis, $f['time']);
		}
		foreach ($kpis as $m) $team[$m] = Target_presenter::team($m, $reals, $targets, $f['time']);
		return array('targets' => $targets, 'kpis' => $kpis, 'reals' => $reals, 'rows' => $rows, 'team' => $team);
	}

	protected function _previous($periode)
	{
		$prev = Target_model::previous_month($periode);
		return array('prev' => $prev, 'prev_count' => $this->target_model->count_in($prev));
	}

	/** @return array|null diperbarui_nama, diperbarui_pada — perubahan target terakhir bulan ini */
	protected function _last_change(array $targets)
	{
		if ( ! $targets) return NULL;
		usort($targets, function ($a, $b) { return strcmp($b['diperbarui_pada'], $a['diperbarui_pada']); });
		return $targets[0];
	}
}

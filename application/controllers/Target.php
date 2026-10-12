<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Target & KPI bulanan per toko / per BA (target.manage).
 *
 * @property Target_model $target_model
 * @property Master_model $master_model
 */
class Target extends MY_Controller {

	public function __construct()
	{
		parent::__construct();
		$this->require_perm('target.manage');
		$this->load->model(array('target_model', 'master_model'));
	}

	public function index()
	{
		$periode  = Target_model::periode_date((string) $this->input->get('periode')) ?: date('Y-m-01');
		$type     = $this->_tab($this->input->get('tab'));
		$kota     = (int) $this->input->get('kota');
		$entities = $this->target_model->entities($type, $kota);
		$this->render('target/index', array_merge(array('periode' => $periode, 'type' => $type, 'kota' => $kota, 'cities' => $this->master_model->cities()),
			$this->_target_data($periode, $type, $entities), $this->_period_data($periode, $type)), array('title' => 'Target & KPI', 'active' => 'target'));
	}

	/** POST periode (Y-m), tab, rows[entity_id][metrik] */
	public function simpan()
	{
		$this->require_post();
		$batch  = array('periode' => Target_model::periode_date($this->input->post('periode')), 'type' => $this->_tab($this->input->post('tab')), 'rows' => $this->input->post('rows'));
		$result = $this->target_model->save_bulk($batch, $this->user['id']);
		$cleared = $result['deleted'] ? ', '.$result['deleted'].' dikosongkan' : '';
		$this->json_ok(sprintf('Target %s disimpan: %d diperbarui%s.', tanggal_indo($batch['periode'], 'bulan'), $result['saved'], $cleared), array('reload' => TRUE));
	}

	/** Salin target bulan lalu ke entitas yang belum bertarget */
	public function salin()
	{
		$this->require_post();
		$periode = Target_model::periode_date($this->input->post('periode'));
		if ( ! $periode) return $this->json_error('Periode tidak valid.');
		$copied = $this->target_model->copy_previous($periode, $this->_tab($this->input->post('tab')), $this->user['id']);
		$message = $copied ? $copied.' target disalin dari '.tanggal_indo(Target_model::previous_month($periode), 'bulan').'.' : 'Tidak ada target yang perlu disalin (semua sudah terisi atau bulan lalu kosong).';
		$this->json_ok($message, array('reload' => (bool) $copied));
	}

	/** Tab target: "ba" atau (selain itu) "toko" */
	protected function _tab($tab)
	{
		return $tab === 'ba' ? 'ba' : 'toko';
	}

	protected function _target_data($periode, $type, array $entities)
	{
		$targets = $this->target_model->for_period($periode, $type);
		$real    = $this->target_model->realization($periode, $type, array_keys($entities));
		return array('entities' => $entities, 'targets' => $targets, 'real' => $real, 'metrics' => Target_model::METRICS,
			'summary' => $this->target_model->summary($entities, $targets, $real));
	}

	/** Kemajuan waktu, bulan lalu (untuk salin), dan jumlah target per tab */
	protected function _period_data($periode, $type)
	{
		$progress = Target_model::progress($periode);
		$previous = Target_model::previous_month($periode);
		return array('elapsed' => $progress['elapsed'], 'days_in' => $progress['days'], 'prev' => $previous, 'prev_count' => $this->target_model->count_in($previous, $type),
			'counts' => array('toko' => $this->target_model->count_in($periode, 'toko'), 'ba' => $this->target_model->count_in($periode, 'ba')));
	}
}

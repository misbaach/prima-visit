<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Target & KPI bulanan per BA (target per toko ditiadakan — migrasi 057; tautan lama ?tab=toko / ?tab=ba diabaikan).
 *
 * @property Target_model $target_model
 * @property Master_model $master_model
 */
class Target extends MY_Controller {

	protected $ba_monitoring = TRUE;

	public function __construct()
	{
		parent::__construct();
		$this->require_perm('target.manage');
		$this->load->model(array('target_model', 'master_model'));
	}

	public function index()
	{
		$periode  = Target_model::periode_date(input_str($this->input->get('periode'))) ?: date('Y-m-01');
		$kota     = (int) $this->input->get('kota');
		$entities = $this->target_model->entities($kota);
		$this->render('target/index', array_merge(array('periode' => $periode, 'kota' => $kota, 'cities' => $this->master_model->cities()),
			$this->_target_data($periode, $entities), $this->_period_data($periode)), array('title' => 'Target & KPI', 'active' => 'target'));
	}

	public function simpan()
	{
		$this->require_post();
		$batch  = array('periode' => Target_model::periode_date($this->input->post('periode')), 'rows' => $this->input->post('rows'));
		$result = $this->target_model->save_bulk($batch, $this->user['id']);
		$cleared = $result['deleted'] ? ', '.$result['deleted'].' dikosongkan' : '';
		$this->json_ok(sprintf('Target %s disimpan: %d diperbarui%s.', tanggal_indo($batch['periode'], 'bulan'), $result['saved'], $cleared), array('reload' => TRUE));
	}

	public function salin()
	{
		$this->require_post();
		$periode = Target_model::periode_date($this->input->post('periode'));
		if ( ! $periode) return $this->json_error('Periode tidak valid.');
		$copied = $this->target_model->copy_previous($periode, $this->user['id']);
		$message = $copied ? $copied.' target disalin dari '.tanggal_indo(Target_model::previous_month($periode), 'bulan').'.' : 'Tidak ada target yang perlu disalin (semua sudah terisi atau bulan lalu kosong).';
		$this->json_ok($message, array('reload' => (bool) $copied));
	}

	protected function _target_data($periode, array $entities)
	{
		$targets = $this->target_model->for_period($periode);
		$real    = $this->target_model->realization($periode, array_keys($entities));
		return array('entities' => $entities, 'targets' => $targets, 'real' => $real, 'metrics' => Target_model::METRICS,
			'summary' => $this->target_model->summary($entities, $targets, $real));
	}

	protected function _period_data($periode)
	{
		$progress = Target_model::progress($periode);
		$previous = Target_model::previous_month($periode);
		return array('elapsed' => $progress['elapsed'], 'days_in' => $progress['days'], 'prev' => $previous, 'prev_count' => $this->target_model->count_in($previous));
	}
}

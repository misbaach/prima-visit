<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Jadwal & Kehadiran (jadwal-pabrik): jadwal dari sistem pabrik dicocokkan dengan absensinya (Ufi_jadwal_model).
 * Semua peran (izin jadwal_pabrik.view), cakupan per peran: BA jadwalnya sendiri; TL jadwalnya sendiri + BA di kota yang
 * dipegang; Admin & Manager Retail semua. Admin & MR juga melihat tab Log absensi (Absensi_pabrik).
 *
 * @property Ufi_jadwal_model $ufi_jadwal_model
 * @property Ufi_sync_model   $ufi_sync_model
 */
class Jadwal_pabrik extends MY_Controller {

	const PERM = 'jadwal_pabrik.view';

	public function index()
	{
		$this->require_perm(self::PERM);
		$this->load->model(array('ufi_jadwal_model', 'ufi_sync_model'));
		list($f, $scope) = array($this->_filters(), $this->_scope());
		$total  = $this->ufi_jadwal_model->filtered_total($f, $scope);
		$paging = $this->paginate($total, Ufi_jadwal_model::PER_PAGE);
		$runs   = $this->ufi_sync_model->last_runs();
		$this->render('jadwal_pabrik/index', array(
			'rows'   => $this->ufi_jadwal_model->search($f, $scope, $paging['offset']),
			'counts' => $this->ufi_jadwal_model->counts($f, $scope), 'ada_jadwal' => $this->ufi_jadwal_model->has_any(),
			'f'      => $f, 'total' => $total, 'sync' => isset($runs['jadwal']) ? $runs['jadwal'] : NULL,
			'log_tab' => $this->can('absensi_pabrik.view') && $this->can('wilayah.nasional'), 'is_ba' => $this->is_role(Role::BA),
			'can_link' => $this->can('akses.users'),
		) + $paging, array('title' => 'Jadwal & Kehadiran', 'active' => 'jadwal_pabrik'));
	}

	protected function _scope()
	{
		return array('role' => $this->user['role'], 'user_id' => (int) $this->user['id'], 'kota_ids' => $this->region_ids);
	}

	protected function _filters()
	{
		$status = input_str($this->input->get('status'));
		return array(
			'dari'   => $this->date_param('dari', date('Y-m-d', strtotime('-6 days'))),
			'sampai' => $this->date_param('sampai', date('Y-m-d', strtotime('+7 days'))),
			'status' => array_key_exists($status, Ufi_jadwal_model::STATUS) ? $status : '',
		);
	}
}

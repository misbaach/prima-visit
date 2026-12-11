<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * @property Dashboard_model $dashboard_model
 * @property Pdc_model       $pdc_model
 */
class Dashboard extends MY_Controller {

	const CHART_PERIODS = array(7, 30, 90);

	const TEAM_PERMISSION = 'logbook.view_all';

	public function index()
	{
		if (Role::is_pdc($this->user)) return $this->_pdc_home();
		$this->load->model(array('dashboard_model', 'request_approval_model'));
		$page    = array('title' => 'Dashboard', 'active' => 'dashboard');
		$actions = Request_approval_model::steps_for($this->perms);
		if ($this->is_role(Role::MANAGER_RETAIL) && ! $this->can(self::TEAM_PERMISSION)){
			return $this->render('dashboard/mr', $this->dashboard_model->retail_manager($actions), $page);
		}
		$is_ba = $this->is_role(Role::BA);
		$data  = $is_ba ? $this->dashboard_model->ba($this->user, $this->can('target.view_own'), $this->input->get('toko')) : $this->_team_data($actions);
		$this->render($is_ba ? 'dashboard/ba' : 'dashboard/manager', $data + array('can' => $this->_shortcuts()), $page);
	}

	/** Akun Primaderma Center (migrasi 068): beranda = toko & tim PDC, tanpa data lapangan */
	protected function _pdc_home()
	{
		$this->load->model('pdc_model');
		$page = array('title' => 'Primaderma Center', 'active' => 'dashboard');
		$data = $this->pdc_model->overview() + array('can_manage' => FALSE, 'can_sync' => $this->can('pdc.sync'));
		$this->render('pdc/index', $data, $page);
	}

	protected function _team_data(array $actions)
	{
		$data = $this->is_role(Role::MANAGER_RETAIL) ? $this->_retail_team_data($actions)
			: $this->dashboard_model->manager($this->_chart_period());
		return $data + array('tl_today' => $this->can('kunjungan_tl.view') ? $this->dashboard_model->team_leaders_today() : NULL);
	}

	protected function _retail_team_data(array $actions)
	{
		$team = $this->_within_ba_scope(function () {
			return $this->dashboard_model->manager($this->_chart_period()) + array('kota_tanpa_tl' => $this->dashboard_model->scope_city_names());
		});
		return $team + array('antrean' => $this->dashboard_model->request_queue($actions));
	}

	protected function _chart_period()
	{
		$days = (int) $this->input->get('periode');
		return in_array($days, self::CHART_PERIODS, TRUE) ? $days : self::CHART_PERIODS[0];
	}

	protected function _shortcuts()
	{
		return array(
			'export' => $this->can('laporan.export'),
			'stok'   => $this->can('stok.manage'),
			'stok_view' => $this->can('stok.view'),
			'master' => $this->can_any(array('master.kota', 'master.toko', 'master.produk', 'master.ba')),
			'akses'  => $this->can('akses.permission'),
		);
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * @property Dashboard_model $dashboard_model
 */
class Dashboard extends MY_Controller {

	const CHART_PERIODS = array(7, 30, 90);

	const TEAM_PERMISSION = 'logbook.view_all';

	public function index()
	{
		$this->load->model(array('dashboard_model', 'request_approval_model'));
		$page    = array('title' => 'Dashboard', 'active' => 'dashboard');
		$actions = Request_approval_model::steps_for($this->perms);
		if ($this->is_role('manager_retail') && ! $this->can(self::TEAM_PERMISSION)){
			return $this->render('dashboard/mr', $this->dashboard_model->retail_manager($actions), $page);
		}
		if ($this->is_role('admin_wilayah')) return $this->render('dashboard/aw', $this->dashboard_model->regional_admin($actions) + array('can' => $this->_shortcuts()), $page);
		$is_ba = $this->is_role('ba');
		$data  = $is_ba ? $this->dashboard_model->ba($this->user, $this->can('target.view_own')) : $this->_team_data($actions);
		$this->render($is_ba ? 'dashboard/ba' : 'dashboard/manager', $data + array('can' => $this->_shortcuts()), $page);
	}

	protected function _team_data(array $actions)
	{
		$data = $this->is_role('manager_retail') ? $this->_retail_team_data($actions) : $this->dashboard_model->manager($this->_chart_period());
		return $data + array('tl_today' => $this->can('kunjungan_tl.view') ? $this->dashboard_model->team_leaders_today() : NULL);
	}

	/** Manager Retail: ringkasan BA hanya kota tanpa TL; antrean surat tetap seluruh wilayahnya */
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
			'jadwal' => $this->can('jadwal.manage'),
			'export' => $this->can('laporan.export'),
			'stok'   => $this->can('stok.manage'),
			'stok_view' => $this->can('stok.view'),
			'master' => $this->can_any(array('master.kota', 'master.toko', 'master.produk', 'master.ba')),
			'akses'  => $this->can('akses.permission'),
		);
	}
}

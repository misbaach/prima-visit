<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Beranda Retail. Akun yang sedang di unit Primaderma Center (peran PDC; Admin yang terakhir membuka PDC) diarahkan ke
 * beranda PDC (/pdc) — Work_unit. Pemilih unit di header: dashboard/unit/<retail|pdc>. Akun tanpa halaman kerja Retail (LogBook)
 * yang memegang Analitik (Direktur, Manager PE, PE — migrasi 119) langsung ke Laporan Analitik.
 *
 * @property Dashboard_model $dashboard_model
 */
class Dashboard extends MY_Controller {

	const CHART_PERIODS = array(7, 30, 90);

	const TEAM_PERMISSION = 'logbook.view_all';
	const WORK_PERMISSIONS = array('logbook.create', 'logbook.view_own', 'logbook.view_all');

	public function index()
	{
		$unit = Work_unit::active($this->units(), NULL, $this->user['unit_terakhir']);
		if ($unit !== Work_unit::RETAIL) redirect(Work_unit::HOME[$unit]);
		if ( ! $this->can_any(self::WORK_PERMISSIONS) && $this->can('analitik.retail')) redirect('analitik/laporan');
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

	/** Pemilih unit kerja (header): unit diingat (users.unit_terakhir), lalu buka berandanya */
	public function unit($kode = '')
	{
		if ( ! in_array($kode, $this->units(), TRUE)) show_404();
		$this->user_model->remember_unit($this->user['id'], $kode);
		redirect(Work_unit::HOME[$kode]);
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

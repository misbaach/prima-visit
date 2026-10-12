<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Dashboard sesuai peran: BA, Manager Retail (antrean surat), atau tim (TL / Admin / Admin Wilayah).
 *
 * @property Dashboard_model $dashboard_model
 */
class Dashboard extends MY_Controller {

	/** Pilihan panjang grafik LogBook (hari) */
	const CHART_PERIODS = array(7, 30, 90);

	public function index()
	{
		$this->load->model(array('dashboard_model', 'request_approval_model'));
		$page = array('title' => 'Dashboard', 'active' => 'dashboard');
		if ($this->is_role('manager_retail'))
		{
			return $this->render('dashboard/mr', $this->dashboard_model->retail_manager(Request_approval_model::steps_for($this->perms)), $page);
		}
		$is_ba = $this->is_role('ba');
		$data  = $is_ba ? $this->dashboard_model->ba($this->user, $this->can('target.view_own')) : $this->dashboard_model->manager($this->_chart_period());
		$this->render($is_ba ? 'dashboard/ba' : 'dashboard/manager', $data + array('can' => $this->_shortcuts()), $page);
	}

	protected function _chart_period()
	{
		$days = (int) $this->input->get('periode');
		return in_array($days, self::CHART_PERIODS, TRUE) ? $days : self::CHART_PERIODS[0];
	}

	/** Tombol pintas sesuai permission */
	protected function _shortcuts()
	{
		return array(
			'jadwal' => $this->can('jadwal.manage'),
			'export' => $this->can('laporan.export'),
			'stok'   => $this->can('stok.manage'),
			'master' => $this->can_any(array('master.kota', 'master.toko', 'master.produk', 'master.ba')),
			'akses'  => $this->can('akses.permission'),
		);
	}
}

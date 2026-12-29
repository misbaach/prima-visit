<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Absensi Pabrik (absensi-pabrik): absensi/kunjungan dari sistem pabrik yang disinkron setiap jam (Ufi_absensi_model).
 * Hanya Admin & Manager Retail (izin absensi_pabrik.view + wilayah.nasional): catatan yang belum tertaut ke akun/toko
 * belum bisa dibatasi per kota.
 *
 * @property Ufi_absensi_model $ufi_absensi_model
 * @property Ufi_sync_model    $ufi_sync_model
 */
class Absensi_pabrik extends MY_Controller {

	const PERM = 'absensi_pabrik.view';

	public function index()
	{
		$this->require_perm(self::PERM);
		$this->require_perm('wilayah.nasional');
		$this->load->model(array('ufi_absensi_model', 'ufi_sync_model'));
		$f      = $this->_filters();
		$total  = $this->ufi_absensi_model->filtered_total($f);
		$paging = $this->paginate($total, Ufi_absensi_model::PER_PAGE);
		$runs   = $this->ufi_sync_model->last_runs();
		$this->render('absensi_pabrik/index', array(
			'rows'   => $this->ufi_absensi_model->search($f, $paging['offset']),
			'counts' => $this->ufi_absensi_model->counts($f),
			'f'      => $f, 'total' => $total, 'sync' => isset($runs['absensi']) ? $runs['absensi'] : NULL,
			'log_tab' => TRUE, 'can_link' => $this->can('akses.users'),
		) + $paging, array('title' => 'Log Absensi Pabrik', 'active' => 'jadwal_pabrik'));
	}

	protected function _filters()
	{
		$validasi = input_str($this->input->get('validasi'));
		$tautan   = input_str($this->input->get('tautan'));
		return array(
			'dari'     => $this->date_param('dari', date('Y-m-d', strtotime('-29 days'))),
			'sampai'   => $this->date_param('sampai', date('Y-m-d')),
			'validasi' => in_array($validasi, Ufi_absensi_model::VALIDASI, TRUE) ? $validasi : '',
			'tautan'   => in_array($tautan, array('tertaut', 'belum'), TRUE) ? $tautan : '',
		);
	}
}

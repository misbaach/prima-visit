<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Riwayat kunjungan (BA: miliknya sendiri; TL/Admin: wilayahnya) + ekspor Excel.
 *
 * @property Visit_model  $visit_model
 * @property Master_model $master_model
 */
class Riwayat extends MY_Controller {

	const PER_PAGE = 20;

	const STATUSES = array('Selesai', 'Ditutup Otomatis', 'Berjalan');

	const EXPORT_HEADER = array('Tanggal', 'Beauty Advisor', 'Toko', 'Kota', 'Check-in', 'Check-out', 'Absen Eksternal', 'Durasi', 'LogBook', 'Status');

	public function __construct()
	{
		parent::__construct();
		$this->require_perm('laporan.kunjungan');
		$this->load->model(array('visit_model', 'master_model'));
	}

	public function kunjungan()
	{
		$filter = $this->_filters();
		$stats  = $this->visit_model->history_stats($filter);
		$paging = $this->paginate($stats['total'], self::PER_PAGE);
		$this->render('riwayat/kunjungan', array(
			'rows' => $this->visit_model->history($filter, self::PER_PAGE, $paging['offset']), 'stats' => $stats, 'total' => $stats['total'], 'f' => $filter,
			'own' => $this->is_role('ba'), 'stores' => $this->master_model->stores(), 'bas' => $this->user_model->bas(), 'can_export' => $this->can('laporan.export'),
		) + $paging, array('title' => 'Riwayat Kunjungan', 'active' => 'r_kunjungan'));
	}

	public function kunjungan_export()
	{
		$this->require_perm('laporan.export');
		$filter = $this->_filters();
		$rows   = array_map(function ($v) {
			return array($v['tanggal'], $v['ba'], $v['toko'], $v['kota'], $v['waktu_check_in'], $v['waktu_check_out'], $v['jam_absen_eksternal'], $v['durasi'], $v['logbook_count'], $v['status']);
		}, $this->visit_model->history($filter));
		$this->xlsx('kunjungan_'.$filter['dari'].'_'.$filter['sampai'], self::EXPORT_HEADER, $rows);
	}

	/** BA hanya melihat kunjungannya sendiri */
	protected function _filters()
	{
		$status = (string) $this->input->get('status');
		return array(
			'dari'   => $this->date_param('dari', date('Y-m-d', strtotime('-13 days'))),
			'sampai' => $this->date_param('sampai', date('Y-m-d')),
			'toko'   => (int) $this->input->get('toko'),
			'ba'     => $this->is_role('ba') ? $this->user['id'] : (int) $this->input->get('ba'),
			'status' => in_array($status, self::STATUSES, TRUE) ? $status : '',
		);
	}
}

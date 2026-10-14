<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Kunjungan Team Leader ke toko: TL check-in/check-out (+ catatan), Manager Retail/Admin memantau.
 *
 * @property Tl_visit_model $tl_visit_model
 * @property Master_model   $master_model
 */
class Kunjungan_tl extends MY_Controller {

	const PER_PAGE    = 20;
	const NOTE_RULES  = array('catatan' => array('Catatan kunjungan', 'trim|required|min_length[5]|max_length[1000]'));
	const EXPORT_HEADER = array('Tanggal', 'Team Leader', 'Toko', 'Retailer', 'Kota', 'Check-in', 'Check-out', 'Durasi', 'Status', 'Catatan');

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('tl_visit_model', 'master_model'));
	}

	public function index()
	{
		$this->require_perm('kunjungan_tl.record');
		$recent = $this->tl_visit_model->history(array('dari' => date('Y-m-d', strtotime('-30 days')), 'sampai' => date('Y-m-d'), 'tl' => $this->user['id']), 8);
		$this->render('kunjungan_tl/index', array(
			'active' => $this->tl_visit_model->active($this->user['id']), 'stores' => $this->master_model->stores(TRUE),
			'recent' => array_values(array_filter($recent, function ($v) { return $v['status'] !== 'Berjalan'; })),
		), array('title' => 'Kunjungan Toko', 'active' => 'kunjungan_tl'));
	}

	public function check_in()
	{
		$this->require_perm('kunjungan_tl.record');
		$this->require_post();
		$visit = $this->tl_visit_model->check_in($this->user['id'], (int) $this->input->post('store_id'));
		$this->json_ok('Check-in di '.$visit['toko'].' tercatat pukul '.$visit['check_in'].'.', array('reload' => TRUE));
	}

	public function check_out()
	{
		$this->require_perm('kunjungan_tl.record');
		$this->require_post();
		if ( ! $this->validate(self::NOTE_RULES)) return;
		$visit = $this->tl_visit_model->check_out($this->user['id'], trim((string) $this->input->post('catatan')));
		$this->json_ok('Kunjungan di '.$visit['toko'].' selesai pukul '.$visit['check_out'].'.', array('reload' => TRUE));
	}

	public function pantau()
	{
		$this->require_perm('kunjungan_tl.view');
		$filter = $this->_filters();
		$stats  = $this->tl_visit_model->history_stats($filter);
		$paging = $this->paginate($stats['total'], self::PER_PAGE);
		$this->render('kunjungan_tl/pantau', array(
			'rows' => $this->tl_visit_model->history($filter, self::PER_PAGE, $paging['offset']), 'stats' => $stats, 'total' => $stats['total'], 'f' => $filter,
			'rekap' => $this->tl_visit_model->summary_per_tl($filter), 'today_tl' => $this->tl_visit_model->today_overview(),
			'tls' => $this->tl_visit_model->team_leaders(), 'stores' => $this->master_model->stores(), 'can_export' => $this->can('laporan.export'),
		) + $paging, array('title' => 'Kunjungan Team Leader', 'active' => 'pantau_tl'));
	}

	public function export()
	{
		$this->require_perm('kunjungan_tl.view');
		$this->require_perm('laporan.export');
		$filter = $this->_filters();
		$rows   = array_map(function ($v) {
			return array($v['tanggal'], $v['tl'], $v['toko'], $v['retailer'], $v['kota'], $v['check_in'], $v['check_out'], $v['durasi'], $v['status'], (string) $v['catatan']);
		}, $this->tl_visit_model->history($filter));
		$this->xlsx('kunjungan_tl_'.$filter['dari'].'_'.$filter['sampai'], self::EXPORT_HEADER, $rows);
	}

	protected function _filters()
	{
		$status = (string) $this->input->get('status');
		return array(
			'dari'   => $this->date_param('dari', date('Y-m-d', strtotime('-13 days'))),
			'sampai' => $this->date_param('sampai', date('Y-m-d')),
			'tl'     => (int) $this->input->get('tl'),
			'toko'   => (int) $this->input->get('toko'),
			'status' => in_array($status, Tl_visit_model::STATUSES, TRUE) ? $status : '',
		);
	}
}

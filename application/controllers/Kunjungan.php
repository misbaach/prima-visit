<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Kunjungan hari ini (BA): check-in, jam absen mesin toko, check-out, dan LogBook hari ini.
 *
 * @property Visit_model   $visit_model
 * @property Logbook_model $logbook_model
 */
class Kunjungan extends MY_Controller {

	public function __construct()
	{
		parent::__construct();
		$this->require_perm('kunjungan.today');
		$this->load->model(array('visit_model', 'logbook_model'));
	}

	public function index()
	{
		$ba_id  = $this->user['id'];
		$recent = $this->visit_model->history(array('dari' => date('Y-m-d', strtotime('-30 days')), 'sampai' => date('Y-m-d', strtotime('-1 day')), 'ba' => $ba_id), 6);
		$this->render('kunjungan/index', array(
			'visit'    => $this->visit_model->today_card($ba_id),
			'logbooks' => array_reverse($this->logbook_model->for_ba_on($ba_id, date('Y-m-d'))),
			'recent'   => $recent,
		), array('title' => 'Kunjungan Hari Ini', 'active' => 'kunjungan'));
	}

	public function checkin()
	{
		$this->require_post();
		$card = $this->visit_model->check_in($this->user['id'], $this->_attendance_time());
		$this->json_ok('Check-in tercatat pukul '.$card['check_in'].'. Selamat bertugas!', array('visit' => $card));
	}

	public function checkout()
	{
		$this->require_post();
		$card = $this->visit_model->check_out($this->user['id']);
		$this->json_ok('Check-out tercatat pukul '.$card['check_out'].'.', array('visit' => $card));
	}

	public function absen()
	{
		$this->require_post();
		$time = $this->_attendance_time();
		$this->visit_model->set_attendance_time($this->user['id'], $time);
		$this->json_ok($time ? 'Jam absen eksternal disimpan.' : 'Jam absen eksternal dihapus.');
	}

	/** Jam absen mesin toko (opsional, JJ:MM); NULL bila kosong */
	protected function _attendance_time()
	{
		$time = trim((string) $this->input->post('jam_absen'));
		if ($time !== '' && ! preg_match(Visit_model::TIME_PATTERN, $time))
		{
			throw new Domain_exception('Format jam absen tidak valid (JJ:MM).', array('jam_absen' => 'Format jam tidak valid.'));
		}
		return $time === '' ? NULL : $time;
	}
}

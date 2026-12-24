<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Ringkasan mingguan Primaderma Center (/pdc/ringkasan, Analitik tahap H, tanpa migrasi — keputusan 23–24 Des 2026,
 * docs/keputusan/2026-12-23-progres-siklus-ringkasan-pdc.md): Senin–Minggu vs minggu sebelumnya, GET minggu (tanggal mana pun
 * di minggu itu; bawaan minggu lalu, paling jauh minggu berjalan). Izin pdc.sales — Admin, Admin PDC, Supervisor PDC.
 * Dibuka dari tombol di Beranda PDC & notifikasi lonceng tiap Senin (Notification_model::_weekly_items).
 *
 * @property Pdc_weekly_summary_model $pdc_weekly_summary_model
 */
class Pdc_ringkasan extends MY_Controller {

	const PERM = 'pdc.sales';

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(self::PERM);
		$this->load->model('pdc_weekly_summary_model');
	}

	public function index()
	{
		$today  = date('Y-m-d');
		$monday = Pdc_weekly_summary_model::pick($this->input->get('minggu'), $today);
		$data   = $this->pdc_weekly_summary_model->build($monday) + array('current' => Pdc_weekly_summary_model::monday($today),
			'serve' => $this->can('pdc.serve'));
		$this->render('pdc/ringkasan', $data, array('title' => 'Ringkasan mingguan', 'active' => 'pdc'));   // jejak: Beranda › Ringkasan
	}
}

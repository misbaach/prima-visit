<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Menu "Follow up" — rekap follow up WhatsApp Retail per toko & BA (tahap 2B, migrasi 098,
 * docs/keputusan/2026-12-23-follow-up-retail-pantau.md). TL: toko di kotanya; Manager Retail: semua toko
 * (nasional sejak docs/keputusan/2026-12-24-mr-pantau-nasional.md);
 * Admin: semua toko + pintu ke "Pindahkan follow up" BA nonaktif. Baca saja: hanya BA pemilik yang mengirim follow up.
 * Revisi UI 25 Des 2026: tab "Ringkasan" halaman Follow up — kartu angka + tabel Per BA (paling tertinggal di atas).
 *
 * @property Retail_followup_model          $retail_followup_model
 * @property Retail_followup_report_model   $retail_followup_report_model
 * @property Retail_followup_handover_model $retail_followup_handover_model
 */
class Follow_up_pantau extends MY_Controller {

	const MONTHS = 13;

	public function __construct()
	{
		parent::__construct();
		$this->require_perm('followup.view_all');
		$this->load->model(array('retail_followup_report_model', 'retail_followup_handover_model', 'retail_followup_model'));
	}

	public function index()
	{
		$month  = $this->month_param('bulan', self::MONTHS);
		$store  = (int) $this->input->get('toko');
		$stores = $this->retail_followup_report_model->stores($month, $store);
		$handover = $this->can('followup.handover');
		$this->render('follow_up/pantau', array('bulan' => $month, 'months' => self::month_options(self::MONTHS), 'toko' => $store,
			'store_options' => $this->retail_followup_report_model->store_options($month),
			'rows' => Retail_followup_report_model::ba_rows($stores), 'totals' => Retail_followup_report_model::totals($stores),
			'can_handover' => $handover, 'due' => $this->retail_followup_model->due_all(),
			'waiting' => $handover ? $this->retail_followup_handover_model->waiting_count() : 0,
			'can_template' => $this->can('followup.template')), array('title' => 'Follow up', 'active' => 'follow_up_pantau'));
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Sales_period.php';

/**
 * Tab Analitik › Kampanye (/pdc/analitik/kampanye, migrasi 100, keputusan 23 Des 2026 —
 * docs/keputusan/2026-12-23-kampanye-retensi-pdc.md), izin pdc.sales seperti tab Analitik lain. Daftar kampanye follow up yang
 * dibuat dalam periode (Sales_period) + pembanding follow up biasa; detail /pdc/analitik/kampanye/<id>: corong kirim → balas →
 * membeli, per pengirim, dan daftar pelanggan dengan belanja yang tertaut. Atribusi belanja dijalankan dulu agar angka terbaru.
 *
 * @property Pdc_campaign_report_model $pdc_campaign_report_model
 * @property Pdc_followup_model        $pdc_followup_model
 */
class Pdc_analitik_kampanye extends MY_Controller {

	public function __construct()
	{
		parent::__construct();
		$this->require_perm('pdc.sales');
		$this->load->model(array('pdc_campaign_report_model', 'pdc_followup_model'));
		$this->pdc_followup_model->attribute();
	}

	public function index()
	{
		$get   = function ($k) { return input_str($this->input->get($k)); };
		$p     = Sales_period::resolve($get('periode'), $get('dari'), $get('sampai'), date('Y-m-d'));
		$m     = $this->pdc_campaign_report_model;
		$rows  = $m->campaigns($p['dari'], $p['sampai']);
		$this->render('pdc/analitik_kampanye', array('period' => $p, 'query' => Sales_period::query($p), 'rows' => $rows,
			'total' => Pdc_campaign_report_model::totals($rows), 'base' => $m->baseline($p['dari'], $p['sampai']),
			'can_create' => $this->can('pdc.serve')),
			array('title' => 'Hasil kampanye', 'active' => 'pdc_analitik', 'breadcrumbs' => array('Analitik' => NULL)));
	}

	/** Detail satu kampanye; ?status= menyaring daftar pelanggan */
	public function lihat($id = 0)
	{
		$m = $this->pdc_campaign_report_model;
		$c = $m->campaign($id);
		if ( ! $c) show_404();
		$status = input_str($this->input->get('status'));
		$status = isset(Pdc_followup_model::LABELS[$status]) ? $status : '';
		$count  = $m->followups_count($c['id'], $status);
		$paging = $this->paginate($count, Pdc_campaign_report_model::PER_PAGE) + array('total_rows' => $count);
		$this->render('pdc/analitik_kampanye_detail', array('c' => $c, 'status' => $status, 'senders' => $m->senders($c['id']),
			'rows' => $m->followups($c['id'], $status, $paging['offset'])) + $paging,
			array('title' => $c['nama'], 'active' => 'pdc_analitik', 'breadcrumbs' => array('Analitik' => 'pdc/analitik',
				'Kampanye' => 'pdc/analitik/kampanye', $c['nama'] => NULL)));
	}
}

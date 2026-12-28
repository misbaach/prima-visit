<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Detail kampanye follow up Primaderma Center (/pdc/analitik/kampanye/<id>, migrasi 100, keputusan 23 Des 2026 —
 * docs/keputusan/2026-12-23-kampanye-retensi-pdc.md), izin pdc.sales: corong kirim → balas → membeli, per pengirim, dan daftar
 * pelanggan dengan belanja yang tertaut. Daftarnya di tab Follow up & kampanye (Analitik_laporan::follow_up, PR 8B). Atribusi
 * belanja dijalankan dulu agar angka terbaru.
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

	/** ?status= menyaring daftar pelanggan */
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
			array('title' => $c['nama'], 'active' => 'pdc_analitik', 'breadcrumbs' => array('Analitik' => 'pdc/analitik/laporan',
				'Follow up & kampanye' => 'pdc/analitik/laporan/follow-up', $c['nama'] => NULL)));
	}
}

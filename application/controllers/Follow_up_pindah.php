<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Pindahkan follow up WhatsApp BA nonaktif ke BA lain — per toko (tahap 2B, Admin: followup.handover, migrasi 098,
 * docs/keputusan/2026-12-23-follow-up-retail-pantau.md). Tanpa ?ba=: daftar BA nonaktif; dengan ?ba=: rencana per toko.
 *
 * @property Retail_followup_handover_model $retail_followup_handover_model
 */
class Follow_up_pindah extends MY_Controller {

	public function __construct()
	{
		parent::__construct();
		$this->require_perm('followup.handover');
		$this->load->model('retail_followup_handover_model');
	}

	public function index()
	{
		$m   = $this->retail_followup_handover_model;
		$bas = array_column($m->inactive_bas(), NULL, 'id');
		$id  = (int) $this->input->get('ba');
		if ( ! $id) return $this->render('follow_up/pindah', array('bas' => $bas, 'ba' => NULL),
			array('title' => 'Pindahkan follow up', 'active' => 'follow_up_pantau'));
		if ( ! isset($bas[$id])) show_404();
		$this->render('follow_up/pindah', array('ba' => $bas[$id], 'plan' => $m->plan($id), 'targets' => $this->user_model->bas(TRUE)),
			array('title' => $bas[$id]['nama_lengkap'], 'active' => 'follow_up_pantau', 'breadcrumbs' => array(
				'Follow up' => 'follow-up/pantau', 'Pindahkan follow up' => 'follow-up/pindah', $bas[$id]['nama_lengkap'] => NULL)));
	}

	/** POST ba (BA nonaktif), ke[store_id] = BA pengganti (kosong = toko itu dilewati; 0 = tanpa toko) */
	public function simpan()
	{
		$this->require_post();
		$from = (int) $this->input->post('ba');
		if ( ! in_array($from, array_map('intval', array_column($this->retail_followup_handover_model->inactive_bas(), 'id')), TRUE)) {
			return $this->json_error('BA nonaktif tidak ditemukan.', array(), 404);
		}
		$targets = array_filter(array_map('intval', (array) $this->input->post('ke')));
		if ( ! $targets) return $this->json_error('Pilih BA pengganti minimal untuk satu toko.');
		$n = $this->retail_followup_handover_model->move($from, $targets, $this->user['id']);
		$this->json_ok($n ? angka($n).' follow up dipindahkan.' : 'BA pengganti disimpan. Tidak ada follow up terbuka yang dipindahkan.',
			array('redirect' => site_url('follow-up/pindah?ba='.$from)));
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Wa_message.php';

/**
 * Follow up WhatsApp Primaderma Center (/pdc/follow-up, migrasi 075, keputusan 15 Des 2026 —
 * docs/keputusan/2026-12-15-follow-up-wa-pdc.md). Satu daftar bersama tim PDC (filter "Milik saya"); izin pdc.serve.
 * BA membuka WhatsApp (api.whatsapp.com, pesan terisi), menekan kirim sendiri, lalu menandai status. Persetujuan WA tidak wajib
 * (hanya peringatan); "jangan dihubungi" memblokir pembuatan & tanda terkirim. Bagian 2 (migrasi 076): saat halaman dibuka,
 * belanja PDC ≤ 14 hari setelah terkirim ditautkan (status membeli otomatis) dan rekap 30 hari ditampilkan. Migrasi 088: follow up
 * otomatis dari penjualan dibuat dulu (Pdc_followup_auto_model) — juga setiap selesai sinkron Jubelio.
 *
 * @property Pdc_task_model     $pdc_task_model
 * @property Pdc_followup_model $pdc_followup_model
 * @property Pdc_followup_auto_model $pdc_followup_auto_model
 * @property Customer_model     $customer_model
 * @property Pdc_customer_model $pdc_customer_model
 */
class Pdc_follow_up extends MY_Controller {

	const PERM = 'pdc.serve';

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(self::PERM);
		$this->load->model(array('pdc_followup_model', 'pdc_followup_auto_model', 'pdc_customer_model', 'pdc_task_model'));
		$this->load->helper('pdc');
	}

	public function index()
	{
		$tab  = input_str($this->input->get('tab'));
		$mine = $this->input->get('saya') === '1' ? (int) $this->user['id'] : 0;
		$f    = array('tab' => isset(Pdc_followup_model::TABS[$tab]) ? $tab : 'jatuh_tempo', 'saya' => $mine);
		$m    = $this->pdc_followup_model;
		$this->pdc_followup_auto_model->generate();
		$m->attribute();
		$total  = $m->search_count($f);
		$paging = $this->paginate($total, Pdc_followup_model::PER_PAGE);
		$rows   = $m->search($f + array('offset' => $paging['offset']));
		$this->render('pdc/follow_up', array('f' => $f, 'total' => $total, 'counts' => $m->tab_counts($mine), 'recap' => $m->recap(),
			'rows' => $rows, 'fu_ba' => Wa_message::panggilan($this->user['nama_lengkap']),
			'can_settings' => $this->can('pdc.settings')) + $paging,
			array('title' => 'Follow up WhatsApp', 'active' => 'pdc_follow_up'));
	}

	/** POST customer_id, sumber, aturan_id (sumber aturan), kunci, template_id, produk, tanggal_rencana, pesan */
	public function simpan()
	{
		$this->require_post();
		if ( ! $this->validate($this->_rules())) return;
		$c = $this->customer_model->find($this->input->post('customer_id'));
		if ( ! $c) return $this->json_error('Pelanggan tidak ditemukan.', array(), 404);
		if ($this->pdc_customer_model->contact($c['id'])['jangan_hubungi_pada']) {
			return $this->json_error('Pelanggan ini meminta tidak dihubungi — follow up tidak bisa dibuat.');
		}
		$post = $this->input->post(array('sumber', 'kunci', 'produk', 'pesan', 'tanggal_rencana'));
		$template = (int) $this->input->post('template_id');
		$rule = $post['sumber'] === 'aturan' ? (int) $this->input->post('aturan_id') : 0;
		$this->pdc_followup_model->create(array('customer_id' => (int) $c['id'], 'template_id' => $template ?: NULL,
			'aturan_id' => $rule ?: NULL,
			'kunci' => $post['sumber'] === 'manual' ? '' : (string) $post['kunci'], 'produk' => trim((string) $post['produk']) ?: NULL,
			'pesan' => trim($post['pesan'])) + $post, $this->user['id']);
		$this->json_ok('Follow up direncanakan.', array('reload' => TRUE));
	}

	protected function _rules()
	{
		return array(
			'customer_id'     => array('Pelanggan', 'required|is_natural_no_zero'),
			'sumber'          => array('Sumber', 'required|in_list['.implode(',', array_keys(Pdc_followup_model::SOURCES)).']'),
			'aturan_id'       => array('Aturan', 'callback__valid_rule'),
			'kunci'           => array('Kunci tugas', 'regex_match[/^(\d{4}|\d{4}-\d{2}-\d{2}|\d{1,10}:\d{4}-\d{2}-\d{2})?$/]'),
			'template_id'     => array('Template', 'callback__valid_template'),
			'produk'          => array('Produk', 'trim|max_length[150]'),
			'tanggal_rencana' => array('Tanggal follow up', 'required|callback__plan_date'),
			'pesan'           => array('Pesan', 'trim|required|max_length['.Wa_message::MAX_LENGTH.']|callback__filled_message'),
		);
	}

	public function _valid_template($id)
	{
		if ((string) $id === '' || $this->pdc_followup_model->template($id)) return TRUE;
		$this->form_validation->set_message('_valid_template', 'Template tidak ditemukan.');
		return FALSE;
	}

	/** Sumber "aturan" wajib menunjuk aturan yang ada (boleh sudah dinonaktifkan setelah modal dibuka) */
	public function _valid_rule($id)
	{
		if ($this->input->post('sumber') !== 'aturan' || $this->pdc_task_model->rule($id)) return TRUE;
		$this->form_validation->set_message('_valid_rule', 'Aturan follow up tidak ditemukan. Muat ulang halaman.');
		return FALSE;
	}

	/** Hari ini sampai setahun ke depan */
	public function _plan_date($date)
	{
		$ok = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
			&& checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
		if ($ok && $date >= date('Y-m-d') && $date <= date('Y-m-d', strtotime('+1 year'))) return TRUE;
		$this->form_validation->set_message('_plan_date', 'Pilih tanggal dari hari ini sampai setahun ke depan.');
		return FALSE;
	}

	public function _filled_message($pesan)
	{
		$left = Wa_message::leftover($pesan);
		if ( ! $left) return TRUE;
		$this->form_validation->set_message('_filled_message', 'Isi atau hapus dulu {'.implode('}, {', $left).'} di pesan.');
		return FALSE;
	}

	/** POST status — hanya langkah berikutnya yang sah (Pdc_followup_model::NEXT) */
	public function status($id = 0)
	{
		$this->require_post();
		$fu = $this->pdc_followup_model->find($id);
		if ( ! $fu) return $this->json_error('Follow up tidak ditemukan.', array(), 404);
		$to = (string) $this->input->post('status');
		if ( ! in_array($to, Pdc_followup_model::NEXT[$fu['status']], TRUE)) {
			return $this->json_error('Status follow up sudah berubah. Muat ulang halaman.', array(), 409);
		}
		if ($to === 'terkirim' && $fu['jangan_hubungi_pada']) return $this->json_error('Pelanggan ini meminta tidak dihubungi.');
		$this->pdc_followup_model->set_status($fu['id'], $to, $this->user['id']);
		$this->json_ok('Follow up ditandai '.strtolower(Pdc_followup_model::LABELS[$to]).'.', array('reload' => TRUE));
	}
}

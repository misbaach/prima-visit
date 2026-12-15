<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Wa_message.php';

/**
 * Template pesan WhatsApp Primaderma Center (/pdc/template, migrasi 075): Admin & Admin PDC (izin pdc.settings).
 * Template tidak dihapus — dinonaktifkan supaya follow up lama tetap menunjuk ke templatenya. Di halaman yang sama: aturan
 * otomatis "N hari setelah belanja" (migrasi 076) — grup tugas di Tugas Hari Ini dengan template terpilih; juga dinonaktifkan,
 * bukan dihapus.
 *
 * @property Pdc_followup_model $pdc_followup_model
 * @property Pdc_task_model     $pdc_task_model
 */
class Pdc_template extends MY_Controller {

	const PERM  = 'pdc.settings';
	const MAX_DAYS = 365;
	const JENIS = array('umum' => 'Umum', 'pemakaian' => 'Tanya hasil pemakaian', 'ulang_tahun' => 'Ulang tahun',
		'baru' => 'Sapa pelanggan baru', 'perhatian' => 'Perlu perhatian');

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(self::PERM);
		$this->load->model(array('pdc_followup_model', 'pdc_task_model'));
	}

	public function index()
	{
		$this->render('pdc/template', array('rows' => $this->pdc_followup_model->templates(FALSE),
			'rules' => $this->pdc_task_model->rules()),
			array('title' => 'Template pesan WhatsApp', 'active' => 'pdc_template'));
	}

	/** POST id (kosong = baru), nama, jenis, isi, aktif */
	public function simpan()
	{
		$this->require_post();
		$id = (int) $this->input->post('id');
		if ($id && ! $this->pdc_followup_model->template($id)) return $this->json_error('Template tidak ditemukan.', array(), 404);
		$rules = array(
			'nama'  => array('Nama template', 'trim|required|max_length[80]'),
			'jenis' => array('Dipakai untuk', 'required|in_list['.implode(',', array_keys(self::JENIS)).']'),
			'isi'   => array('Isi pesan', 'trim|required|max_length['.Wa_message::MAX_LENGTH.']'),
		);
		if ( ! $this->validate($rules)) return;
		$t = array_map('trim', $this->input->post(array('nama', 'jenis', 'isi'))) + array('aktif' => $this->input->post('aktif') ? 1 : 0);
		$this->pdc_followup_model->save_template($id, $t, $this->user['id']);
		$this->json_ok($id ? 'Template diperbarui.' : 'Template ditambahkan.', array('reload' => TRUE));
	}

	/** POST id (kosong = baru), nama, hari (1–365), template_id, aktif */
	public function aturan()
	{
		$this->require_post();
		$id = (int) $this->input->post('id');
		if ($id && ! $this->pdc_task_model->rule($id)) return $this->json_error('Aturan tidak ditemukan.', array(), 404);
		$rules = array(
			'nama'        => array('Nama aturan', 'trim|required|max_length[80]'),
			'hari'        => array('Hari setelah belanja', 'required|is_natural_no_zero|less_than_equal_to['.self::MAX_DAYS.']'),
			'template_id' => array('Template', 'required|callback__active_template'),
		);
		if ( ! $this->validate($rules)) return;
		$r = array('nama' => trim($this->input->post('nama')), 'hari' => (int) $this->input->post('hari'),
			'template_id' => (int) $this->input->post('template_id'), 'aktif' => $this->input->post('aktif') ? 1 : 0);
		$this->pdc_task_model->save_rule($id, $r, $this->user['id']);
		$this->json_ok($id ? 'Aturan diperbarui.' : 'Aturan ditambahkan.', array('reload' => TRUE));
	}

	public function _active_template($id)
	{
		$t = $this->pdc_followup_model->template($id);
		if ($t && $t['aktif']) return TRUE;
		$this->form_validation->set_message('_active_template', 'Pilih template yang aktif.');
		return FALSE;
	}
}

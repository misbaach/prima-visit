<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Wa_message.php';

/**
 * Template pesan WhatsApp Primaderma Center (/pdc/template, migrasi 075): Admin & Admin PDC (izin pdc.settings).
 * Template tidak dihapus — dinonaktifkan supaya follow up lama tetap menunjuk ke templatenya.
 *
 * @property Pdc_followup_model $pdc_followup_model
 */
class Pdc_template extends MY_Controller {

	const PERM  = 'pdc.settings';
	const JENIS = array('umum' => 'Umum', 'pemakaian' => 'Tanya hasil pemakaian', 'ulang_tahun' => 'Ulang tahun',
		'baru' => 'Sapa pelanggan baru', 'perhatian' => 'Perlu perhatian');

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(self::PERM);
		$this->load->model('pdc_followup_model');
	}

	public function index()
	{
		$this->render('pdc/template', array('rows' => $this->pdc_followup_model->templates(FALSE)),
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
}

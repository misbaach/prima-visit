<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Wa_message.php';

/**
 * Template WhatsApp follow up Retail (/follow-up/template, migrasi 094, keputusan 23 Des 2026).
 * BA (followup.manage): template pribadinya — tambah, ubah, hapus; template bersama hanya dibaca (bisa disalin jadi pribadi).
 * Admin (followup.template): template bersama untuk semua BA — tambah, ubah, nonaktifkan (tidak dihapus).
 *
 * @property Retail_wa_template_model $retail_wa_template_model
 */
class Follow_up_template extends MY_Controller {

	const SHARED = 'followup.template';
	const MANAGE = 'followup.manage';

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(array(self::MANAGE, self::SHARED));
		$this->load->model('retail_wa_template_model');
	}

	public function index()
	{
		$m = $this->retail_wa_template_model;
		$this->render('follow_up/template', array('shared' => $m->shared(), 'can_shared' => $this->can(self::SHARED),
			'mine' => $this->can(self::MANAGE) ? $m->personal($this->user['id']) : NULL),
			array('title' => 'Template WhatsApp', 'active' => 'follow_up',
				'breadcrumbs' => array('Follow up' => 'follow-up', 'Template WhatsApp' => NULL)));
	}

	/** POST id (0 = baru), bersama (1 = template bersama — Admin), nama, jenis, isi, aktif */
	public function simpan()
	{
		$this->require_post();
		$shared = $this->input->post('bersama') === '1';
		$this->require_perm($shared ? self::SHARED : self::MANAGE);
		if ( ! $this->validate($this->_rules())) return;
		$id = (int) $this->input->post('id');
		if ($id && ! $this->_editable($id, $shared)) return $this->json_error('Template tidak ditemukan.', array(), 404);
		$post = $this->input->post(array('nama', 'jenis', 'isi'));
		$row  = array('nama' => trim($post['nama']), 'jenis' => $post['jenis'], 'isi' => trim($post['isi']),
			'aktif' => $shared ? (int) ($this->input->post('aktif') === '1') : 1);
		$this->retail_wa_template_model->save($id, $row, $shared ? NULL : (int) $this->user['id'], $this->user['id']);
		$this->json_ok('Template tersimpan.', array('reload' => TRUE));
	}

	/** Template bersama: semua template bersama; pribadi: hanya milik akun ini */
	protected function _editable($id, $shared)
	{
		$t = $this->retail_wa_template_model->find($id);
		return $t && ($shared ? $t['pemilik_id'] === NULL : (int) $t['pemilik_id'] === (int) $this->user['id']);
	}

	/** POST — hapus template pribadi milik sendiri */
	public function hapus($id = 0)
	{
		$this->require_perm(self::MANAGE);
		$this->require_post();
		if ( ! $this->_editable($id, FALSE)) return $this->json_error('Template tidak ditemukan.', array(), 404);
		$this->retail_wa_template_model->delete_personal($id, $this->user['id']);
		$this->json_ok('Template dihapus.', array('reload' => TRUE));
	}

	protected function _rules()
	{
		return array(
			'nama'  => array('Nama template', 'trim|required|max_length[80]'),
			'jenis' => array('Dipakai untuk', 'required|in_list['.implode(',', array_keys(Retail_wa_template_model::KINDS)).']'),
			'isi'   => array('Isi pesan', 'trim|required|max_length['.Wa_message::MAX_LENGTH.']'),
		);
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Wa_message.php';

/**
 * Template WhatsApp follow up Retail (/follow-up/template, migrasi 094, keputusan 23 Des 2026).
 * BA (followup.manage): template pribadinya — tambah, ubah, hapus; template bersama hanya dibaca (bisa disalin jadi pribadi).
 * Admin (followup.template): template bersama untuk semua BA — tambah, ubah, nonaktifkan (tidak dihapus); pengaturan follow up
 * otomatis (migrasi 096: aktif & jumlah hari per pemicu — BA hanya melihat ringkasannya).
 * Revisi UI 25 Des 2026: Admin = tab "Template WA" & "Aturan otomatis" (/follow-up/aturan) di halaman Follow up; BA = Template saya
 * dengan formulir di samping (sisipkan variabel + pratinjau). Akun yang punya kedua izin melihat tampilan Admin.
 *
 * @property Retail_wa_template_model   $retail_wa_template_model
 * @property Retail_followup_auto_model $retail_followup_auto_model
 */
class Follow_up_template extends MY_Controller {

	const SHARED = 'followup.template';
	const MANAGE = 'followup.manage';

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(array(self::MANAGE, self::SHARED));
		$this->load->model(array('retail_wa_template_model', 'retail_followup_auto_model'));
		$this->load->helper('follow_up');
	}

	/** Admin: tab "Template WA" halaman Follow up (template bersama); BA: Template saya + template bersama (salin & ubah) */
	public function index()
	{
		$m = $this->retail_wa_template_model;
		if ($this->can(self::SHARED)) return $this->_monitor_tab('follow_up/template', array('shared' => $m->shared()));
		$this->load->model('master_model');
		$stores = $this->master_model->stores_of_ba($this->user['id']);
		$this->render('follow_up/template_saya', array('stores' => $stores, 'mine' => $m->personal($this->user['id']),
			'shared' => array_values(array_filter($m->shared(), function ($t) { return (int) $t['aktif']; })),
			'auto' => $this->retail_followup_auto_model->settings(),
			'sample' => Retail_wa_template_model::sample_vars($stores ? reset($stores)['nama_toko'] : '', Wa_message::sender($this->user))),
			array('title' => 'Template WA', 'active' => 'follow_up',
				'breadcrumbs' => array('Follow up' => 'follow-up', 'Template WA' => NULL)));
	}

	/** Admin: tab "Aturan otomatis" — pemicu follow up otomatis (migrasi 096) */
	public function aturan()
	{
		$this->require_perm(self::SHARED);
		$this->_monitor_tab('follow_up/aturan', array('auto' => $this->retail_followup_auto_model->settings()));
	}

	protected function _monitor_tab($view, array $data)
	{
		$this->load->model('retail_followup_model');
		$this->render($view, $data + array('due' => $this->retail_followup_model->due_all(), 'can_template' => TRUE,
			'sample' => Retail_wa_template_model::sample_vars('', '')),
			array('title' => 'Follow up', 'active' => 'follow_up_pantau', 'breadcrumbs' => array('Follow up' => NULL)));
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

	/** POST aktif[kode] = 1, hari[kode] (1–365; ulang tahun tanpa hari) — follow up otomatis, langsung dijalankan ulang */
	public function otomatis()
	{
		$this->require_perm(self::SHARED);
		$this->require_post();
		list($days, $errors) = $this->_auto_days();
		if ($errors) return $this->json_error(reset($errors), $errors);
		$made = $this->retail_followup_auto_model->save_settings($days, $this->user['id']);
		$msg  = 'Pengaturan follow up otomatis disimpan'.($made ? ' — '.$made.' follow up baru dibuat.' : '.');
		$this->json_ok($msg, array('reload' => TRUE));
	}

	/** @return array [kode => hari | NULL (nonaktif), galat per isian hari[kode]] */
	protected function _auto_days()
	{
		$on   = (array) $this->input->post('aktif');
		$hari = (array) $this->input->post('hari');
		$days = $errors = array();
		foreach (array_keys(Retail_followup_auto_model::RULES) as $code) {
			$value = $code === 'ultah' ? '0' : trim((string) (isset($hari[$code]) ? $hari[$code] : ''));
			$ok = ctype_digit($value) && ($code === 'ultah' || ((int) $value >= 1 && (int) $value <= Retail_followup_auto_model::MAX_DAYS));
			if ( ! empty($on[$code]) && ! $ok) $errors['hari['.$code.']'] = 'Isi 1–'.Retail_followup_auto_model::MAX_DAYS.' hari.';
			$days[$code] = empty($on[$code]) ? NULL : (int) $value;
		}
		return array($days, $errors);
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

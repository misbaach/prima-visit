<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Pengaturan aplikasi (Admin, izin akses.users): email tujuan surat permohonan.
 * - Email distributor bawaan: surat Produk Jual yang disetujui MR (kota tanpa email distributor sendiri)
 * - Email pabrik / gudang: surat Tester & Sample
 * @property Setting_model $setting_model
 */
class Pengaturan extends MY_Controller {

	const PERM = 'akses.users';

	public function index()
	{
		$this->require_perm(self::PERM);
		$this->load->model('setting_model');
		$this->render('pengaturan/index', array('nilai' => $this->setting_model->all(), 'perubahan' => $this->setting_model->changes()),
			array('title' => 'Pengaturan', 'active' => 'pengaturan'));
	}

	public function simpan()
	{
		$this->require_perm(self::PERM);
		$this->require_post();
		$this->load->model('setting_model');
		$this->setting_model->save_emails($this->input->post(Setting_model::KEYS), $this->user['id']);
		$this->json_ok('Pengaturan email disimpan.', array('reload' => TRUE));
	}
}

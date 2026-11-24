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
		$this->load->library('request_letter');
		$this->render('pengaturan/index', array('nilai' => $this->setting_model->all(), 'perubahan' => $this->setting_model->changes(), 'smtp' => $this->request_letter->smtp_info(),
			'harian' => array('terakhir' => $this->setting_model->last_daily_run(), 'telat' => $this->setting_model->daily_run_late())),
			array('title' => 'Pengaturan', 'active' => 'pengaturan'));
	}

	/** Kirim email uji ke satu alamat — memastikan pengaturan SMTP (email.local.php) benar tanpa Terminal */
	public function tes_email()
	{
		$this->require_perm(self::PERM);
		$this->require_post();
		if ( ! $this->validate(array('email_uji' => array('Alamat tujuan', 'trim|required|valid_email|max_length[150]')))) return;
		$this->load->library('request_letter');
		$result = $this->request_letter->send_test(array(strtolower($this->input->post('email_uji'))));
		if ($result['status'] === 'Gagal') return $this->json_error($result['pesan'], array(), 502);
		$this->json_ok($result['status'] === 'Terkirim' ? $result['pesan'].' Cek kotak masuk (dan folder spam).' : $result['pesan']);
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

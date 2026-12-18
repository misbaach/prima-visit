<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Pengaturan live selling PDC (/pdc/live/pengaturan, migrasi 084 — izin pdc.live_settings: Admin & Admin PDC):
 * akun live per platform, BA penanggung jawab akun, dan target durasi harian per BA. Penanggung jawab & target berlaku sejak
 * tanggal tertentu (hari ini atau sebelumnya — tanggal mundur dipakai bila BA sudah live sebelum diatur).
 *
 * @property Pdc_live_setting_model $pdc_live_setting_model
 */
class Pdc_live_pengaturan extends MY_Controller {

	const PERM = 'pdc.live_settings';

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(self::PERM);
		$this->load->model('pdc_live_setting_model');
	}

	public function index()
	{
		$this->render('pdc/live_pengaturan', array('accounts' => $this->pdc_live_setting_model->accounts(),
			'bas' => $this->pdc_live_setting_model->bas()), array('title' => 'Pengaturan live selling', 'active' => 'pdc_live',
			'breadcrumbs' => array('Live selling' => 'pdc/live', 'Pengaturan' => NULL)));
	}

	/** POST id (0 = baru), platform, nama_toko, pemilik, nama_mitra (wajib bila mitra), shopee_user_id, aktif */
	public function simpan_akun()
	{
		$this->require_post();
		if ( ! $this->validate($this->_account_rules())) return;
		$p = $this->input->post() + array('id' => 0, 'nama_mitra' => '', 'shopee_user_id' => '', 'aktif' => '');
		$d = array('platform' => $p['platform'], 'nama_toko' => trim($p['nama_toko']), 'pemilik' => $p['pemilik'],
			'nama_mitra' => $p['pemilik'] === 'mitra' ? trim($p['nama_mitra']) : NULL,
			'shopee_user_id' => $p['platform'] === 'shopee' ? (trim((string) $p['shopee_user_id']) ?: NULL) : NULL,
			'aktif' => empty($p['aktif']) ? 0 : 1);
		$id = (int) $p['id'];
		if ($id && ! $this->pdc_live_setting_model->find_account($id)) return $this->json_error('Akun tidak ditemukan.', array(), 404);
		$this->pdc_live_setting_model->save_account($id, $d, $this->user['id']);
		$this->json_ok('Akun live '.$d['nama_toko'].' tersimpan.', array('reload' => TRUE));
	}

	/** POST akun_id, user_id (kosong = tanpa BA), berlaku_sejak */
	public function simpan_ba()
	{
		$this->require_post();
		if ( ! $this->validate(array('akun_id' => array('Akun', 'required|is_natural_no_zero'),
			'user_id' => array('BA', 'callback__ba_or_none'),
			'berlaku_sejak' => array('Berlaku sejak', 'required|callback__past_date')))) return;
		$akun = $this->pdc_live_setting_model->find_account($this->input->post('akun_id'));
		if ( ! $akun) return $this->json_error('Akun tidak ditemukan.', array(), 404);
		$this->pdc_live_setting_model->set_host($akun['id'], array('user_id' => (int) $this->input->post('user_id') ?: NULL,
			'berlaku_sejak' => $this->input->post('berlaku_sejak'), 'dibuat_oleh' => $this->user['id']));
		$this->json_ok('Penanggung jawab '.$akun['nama_toko'].' tersimpan.', array('reload' => TRUE));
	}

	/** POST user_id, jam, menit (0 jam 0 menit = tanpa target), berlaku_sejak */
	public function simpan_target()
	{
		$this->require_post();
		if ( ! $this->validate(array('user_id' => array('BA', 'required|callback__ba_or_none'),
			'jam' => array('Jam', 'is_natural|less_than_equal_to[24]'), 'menit' => array('Menit', 'is_natural|less_than[60]'),
			'berlaku_sejak' => array('Berlaku sejak', 'required|callback__past_date')))) return;
		$minutes = (int) $this->input->post('jam') * 60 + (int) $this->input->post('menit');
		if ($minutes > 1440) return $this->json_error('Target paling lama 24 jam.', array('jam' => 'Target paling lama 24 jam per hari.'));
		$this->pdc_live_setting_model->set_target($this->input->post('user_id'), array('menit_per_hari' => $minutes,
			'berlaku_sejak' => $this->input->post('berlaku_sejak'), 'dibuat_oleh' => $this->user['id']));
		$this->json_ok($minutes ? 'Target durasi tersimpan.' : 'Target durasi dihapus mulai tanggal itu.', array('reload' => TRUE));
	}

	protected function _account_rules()
	{
		$mitra = $this->input->post('pemilik') === 'mitra' ? 'required|' : '';
		return array(
			'platform'       => array('Platform', 'required|in_list['.implode(',', array_keys(Pdc_live_setting_model::PLATFORMS)).']'),
			'nama_toko'      => array('Nama toko', 'trim|required|min_length[3]|max_length[120]'),
			'pemilik'        => array('Pemilik', 'required|in_list['.implode(',', array_keys(Pdc_live_setting_model::OWNERS)).']'),
			'nama_mitra'     => array('Nama mitra', 'trim|'.$mitra.'max_length[120]'),
			'shopee_user_id' => array('User Id Shopee', 'trim|numeric|max_length[30]'),
		);
	}

	public function _ba_or_none($id)
	{
		$ok = (string) $id === '' || $this->pdc_live_setting_model->is_ba($id);
		if ( ! $ok) $this->form_validation->set_message('_ba_or_none', 'Pilih BA PDC yang aktif.');
		return $ok;
	}

	public function _past_date($date)
	{
		$t  = DateTime::createFromFormat('Y-m-d', (string) $date);
		$ok = $t && $t->format('Y-m-d') === $date && $date <= date('Y-m-d');
		if ( ! $ok) $this->form_validation->set_message('_past_date', 'Isi tanggal hari ini atau sebelumnya.');
		return $ok;
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Wa_message.php';

/**
 * @property Password_model $password_model
 * @property Signature      $signature
 * @property Pin_model      $pin_model
 */
class Akun extends MY_Controller {

	/** akun sendiri tetap bisa diubah akun pantau saja */
	protected $watch_writes = array('simpan_password', 'simpan_username', 'simpan_pin', 'simpan_ttd', 'hapus_ttd');

	public function index()
	{
		redirect('akun/password');
	}

	public function password()
	{
		if ($this->user['wajib_ganti_sandi']) return $this->_forced_password_page();
		$crumbs = array('Akun' => NULL, 'Ganti Password' => NULL);
		$page   = array('title' => 'Ganti Password', 'active' => 'password', 'breadcrumbs' => $crumbs);
		$this->render('akun/password', array(), $page);
	}

	public function simpan_password()
	{
		$this->require_post();
		$verified = $this->user['wajib_ganti_sandi'] && $this->_temp_password_verified();
		if ( ! $this->validate($this->_password_rules($verified))) return;
		$was_forced = $this->password_model->change_own($this->user['id'], $this->input->post(array('old', 'new')), $verified);
		$this->session->unset_userdata('sandi_sementara');
		$this->session->sess_regenerate(TRUE);
		$this->session->set_userdata('sesi_versi', (int) $this->user_model->find($this->user['id'])['sesi_versi']);   // versi baru: perangkat ini tetap masuk, yang lain keluar
		if ($was_forced) return $this->json_ok('Kata sandi berhasil diganti. Selamat bekerja!', array('redirect' => site_url('dashboard')));
		$this->json_ok('Kata sandi berhasil diganti.');
	}

	public function username()
	{
		$crumbs = array('Akun' => NULL, 'Username' => NULL);
		$data   = array('username' => (string) $this->user['username'], 'panggilan' => Wa_message::panggilan($this->user['nama_lengkap']));
		$this->render('akun/username', $data, array('title' => 'Username', 'active' => 'username', 'breadcrumbs' => $crumbs));
	}

	public function simpan_username()
	{
		$this->require_post();
		if ( ! $this->validate(array('username' => array('Username', User_model::USERNAME_RULES)))) return;
		$this->user_model->set_username($this->user['id'], $this->input->post('username'));
		$this->json_ok('Username tersimpan.', array('reload' => TRUE));
	}

	/** PIN TTD untuk menyetujui surat lewat link WhatsApp tanpa login (Manager Retail) */
	public function pin()
	{
		$this->require_perm('permohonan.approve_mr');
		$this->render('akun/pin', array('diatur' => $this->user['pin_ttd_diatur'], 'punya_ttd' => ! empty($this->user['tanda_tangan_url'])), array('title' => 'PIN TTD', 'active' => 'pin', 'breadcrumbs' => array('Akun' => NULL, 'PIN TTD' => NULL)));
	}

	public function simpan_pin()
	{
		$this->require_perm('permohonan.approve_mr');
		$this->require_post();
		$this->load->model('pin_model');
		if ( ! $this->validate(array('pin' => array('PIN', Pin_model::RULES), 'pin2' => array('Ulangi PIN', 'required|matches[pin]'), 'password' => array('Kata sandi akun', 'required')))) return;
		$this->pin_model->set_own($this->user['id'], $this->input->post(array('pin', 'password')));
		$this->json_ok('PIN TTD tersimpan. Pakai PIN ini saat membuka link persetujuan dari WhatsApp.', array('reload' => TRUE));
	}

	public function tanda_tangan()
	{
		$this->require_perm(Permission_model::REQUEST_ACCESS);
		$this->load->library('signature');
		$this->render('akun/tanda_tangan', array(
			'ttd'        => $this->signature->url($this->user['tanda_tangan_url']),
			'diperbarui' => $this->user['ttd_diperbarui'],
			'pemohon'    => $this->can('permohonan.create'),
		), array('title' => 'Tanda Tangan', 'active' => 'ttd', 'breadcrumbs' => array('Akun' => NULL, 'Tanda Tangan' => NULL)));
	}

	public function simpan_ttd()
	{
		$this->require_perm(Permission_model::REQUEST_ACCESS);
		$this->require_post();
		$this->load->library('signature');
		$file = $this->_saved_signature_file();
		$this->signature->delete($this->user_model->replace_signature($this->user, $file)); // berkas lama yang tidak dipakai surat langsung dibuang
		$extra = $this->input->post('inline') ? array('ttd' => $this->signature->url($file)) : array('reload' => TRUE);
		$this->json_ok($this->_signature_saved_message(), $extra);
	}

	public function hapus_ttd()
	{
		$this->require_perm(Permission_model::REQUEST_ACCESS);
		$this->require_post();
		if (empty($this->user['tanda_tangan_url'])) return $this->json_error('Belum ada tanda tangan untuk dihapus.');
		$this->load->library('signature');
		$this->signature->delete($this->user_model->clear_signature($this->user['id']));
		$this->json_ok('Tanda tangan dihapus. Buat tanda tangan baru sebelum mengirim atau menyetujui surat permohonan.', array('reload' => TRUE));
	}

	/** Wajib ganti (masuk pertama / setelah reset Admin): halaman penuh bergaya login, tanpa sidebar */
	protected function _forced_password_page()
	{
		$this->load->helper('form');
		$page = array('konten' => 'auth/sandi_baru', 'judul' => 'Buat kata sandi baru', 'perlu_lama' => ! $this->_temp_password_verified());
		$this->load->view('auth/_kerangka', $page + array('user' => $this->user));
	}

	/** Sandi sementara baru saja dipakai masuk lewat form di sesi ini (≤ 1 jam) → tidak perlu diketik ulang */
	protected function _temp_password_verified()
	{
		$at = (int) $this->session->userdata('sandi_sementara');
		return $at > 0 && time() - $at < 3600;
	}

	/** @param bool $old_verified tanpa isian kata sandi lama (lihat _temp_password_verified) */
	protected function _password_rules($old_verified)
	{
		$this->load->model('password_model');
		$rules = array(
			'old'     => array('Kata sandi saat ini', 'required'),
			'new'     => array('Kata sandi baru', Password_model::RULES.'|differs[old]'),
			'confirm' => array('Ulangi kata sandi baru', 'required|matches[new]'),
		);
		if ( ! $old_verified) return $rules;
		unset($rules['old']);
		$rules['new'][1] = Password_model::RULES;
		return $rules;
	}

	protected function _saved_signature_file()
	{
		$canvas = input_str($this->input->post('ttd_kanvas'));
		if ($canvas !== '')
		{
			return $this->_for_field('ttd_kanvas', function () use ($canvas) { return $this->signature->save_canvas($canvas); });
		}
		return $this->_for_field('ttd', function () { return $this->signature->save_upload(isset($_FILES['ttd']) ? $_FILES['ttd'] : NULL); });
	}

	protected function _signature_saved_message()
	{
		return $this->can('permohonan.create') && ! $this->can_any(Permission_model::REQUEST_APPROVE)
			? 'Tanda tangan disimpan. Surat permohonan yang Anda kirim berikutnya akan memakai tanda tangan ini.'
			: 'Tanda tangan disimpan. Surat yang Anda tanda tangani berikutnya akan memakai tanda tangan ini.';
	}
}

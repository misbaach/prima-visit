<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Akun sendiri: ganti kata sandi dan tanda tangan (pemohon & penyetuju surat permohonan).
 *
 * @property Password_model $password_model
 * @property Signature      $signature
 */
class Akun extends MY_Controller {

	public function index()
	{
		redirect('akun/password');
	}

	public function password()
	{
		$this->render('akun/password', array('wajib' => $this->user['wajib_ganti_sandi']), array('title' => 'Ganti Password', 'active' => 'password'));
	}

	public function simpan_password()
	{
		$this->require_post();
		if ( ! $this->validate($this->_password_rules())) return;
		$was_forced = $this->password_model->change_own($this->user['id'], $this->input->post(array('old', 'new')));
		$this->session->sess_regenerate(TRUE);
		if ($was_forced) return $this->json_ok('Kata sandi berhasil diganti. Selamat bekerja!', array('redirect' => site_url('dashboard')));
		$this->json_ok('Kata sandi berhasil diganti.');
	}

	public function tanda_tangan()
	{
		$this->require_perm(Permission_model::REQUEST_ACCESS);
		$this->load->library('signature');
		$this->render('akun/tanda_tangan', array(
			'ttd'        => $this->signature->data_uri($this->user['ttd_file']),
			'diperbarui' => $this->user['ttd_diperbarui'],
			'pemohon'    => $this->can('permohonan.create'),
		), array('title' => 'Tanda Tangan', 'active' => 'ttd'));
	}

	/**
	 * POST multipart: ttd (PNG/JPG) — atau ttd_kanvas (data URI PNG, digambar langsung di layar).
	 * inline=1: dipanggil dari form lain (mis. Buat Surat) → tanpa reload, kembalikan gambar untuk pratinjau.
	 */
	public function simpan_ttd()
	{
		$this->require_perm(Permission_model::REQUEST_ACCESS);
		$this->require_post();
		$this->load->library('signature');
		$file = $this->_saved_signature_file();
		$this->signature->delete($this->user_model->replace_signature($this->user, $file)); // berkas lama yang tidak dipakai surat langsung dibuang
		$extra = $this->input->post('inline') ? array('ttd' => $this->signature->data_uri($file)) : array('reload' => TRUE);
		$this->json_ok($this->_signature_saved_message(), $extra);
	}

	/** POST: hapus tanda tangan aktif (surat yang sudah disetujui tetap memakai salinannya) */
	public function hapus_ttd()
	{
		$this->require_perm(Permission_model::REQUEST_ACCESS);
		$this->require_post();
		if (empty($this->user['ttd_file'])) return $this->json_error('Belum ada tanda tangan untuk dihapus.');
		$this->load->library('signature');
		$this->signature->delete($this->user_model->clear_signature($this->user['id']));
		$this->json_ok('Tanda tangan dihapus. Buat tanda tangan baru sebelum mengirim atau menyetujui surat permohonan.', array('reload' => TRUE));
	}

	protected function _password_rules()
	{
		$this->load->model('password_model');
		return array(
			'old'     => array('Kata sandi saat ini', 'required'),
			'new'     => array('Kata sandi baru', Password_model::RULES.'|differs[old]'),
			'confirm' => array('Ulangi kata sandi baru', 'required|matches[new]'),
		);
	}

	/** Tanda tangan digambar di layar (field ttd_kanvas) atau diunggah (field ttd) */
	protected function _saved_signature_file()
	{
		$canvas = (string) $this->input->post('ttd_kanvas');
		if ($canvas !== '')
		{
			return $this->_for_field('ttd_kanvas', function () use ($canvas) { return $this->signature->save_canvas($canvas, $this->user['id']); });
		}
		return $this->_for_field('ttd', function () { return $this->signature->save_upload(isset($_FILES['ttd']) ? $_FILES['ttd'] : NULL, $this->user['id']); });
	}

	protected function _signature_saved_message()
	{
		return $this->can('permohonan.create') && ! $this->can_any(Permission_model::REQUEST_APPROVE)
			? 'Tanda tangan disimpan. Surat permohonan yang Anda kirim berikutnya akan memakai tanda tangan ini.'
			: 'Tanda tangan disimpan. Surat yang Anda tanda tangani berikutnya akan memakai tanda tangan ini.';
	}
}

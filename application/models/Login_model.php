<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Masuk dengan email & kata sandi, dengan pembatasan brute force di database (tabel login_attempts) —
 * bukan di sesi, yang bisa dibuang penyerang dengan menghapus cookie.
 *
 * @property User_model     $user_model
 * @property Password_model $password_model
 */
class Login_model extends MY_Model {

	const MAX_PER_EMAIL = 5;   // gagal per email dalam jendela waktu
	const MAX_PER_IP    = 30;  // gagal per alamat IP dalam jendela waktu
	const WINDOW_MIN    = 15;  // menit

	/** Kata sandi bawaan akun demo/awal — dipakai untuk memaksa penggantian, jangan dipakai sebagai kata sandi nyata */
	const DEFAULT_PASSWORD = 'Primaderma123';

	/** Hash tiruan: email tak terdaftar tetap menjalankan verifikasi agar waktu respons tidak membocorkan akun yang ada */
	const DUMMY_HASH = '$2y$10$abcdefghijklmnopqrstuuJ3b7mT0kz6pNqLMEPZcSMS9NqY2iSi6';

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('user_model', 'password_model'));
	}

	/**
	 * @param array $credentials email, password, ip
	 * @return array pengguna aktif yang berhasil masuk (Domain_exception berisi pesan untuk form login bila gagal)
	 */
	public function authenticate(array $credentials)
	{
		$email    = strtolower(trim((string) $credentials['email']));
		$password = (string) $credentials['password'];
		$this->_ensure_not_locked($email, $credentials['ip']);
		$user = $this->_verified_user($email, $password, $credentials['ip']);
		if ( ! $user['status_aktif']) throw new Domain_exception('Akun ini sedang nonaktif. Hubungi Admin.');
		$this->db->where('email', $email)->delete('login_attempts');
		$this->_flag_default_password($user, $password);
		return $user;
	}

	protected function _ensure_not_locked($email, $ip)
	{
		$wait = $this->_wait_seconds('email', $email, self::MAX_PER_EMAIL) ?: $this->_wait_seconds('ip', $ip, self::MAX_PER_IP);
		if ($wait) throw new Domain_exception('Terlalu banyak percobaan masuk. Coba lagi dalam '.max(1, (int) ceil($wait / 60)).' menit.');
	}

	/** @return int detik sampai boleh mencoba lagi (0 = boleh) */
	protected function _wait_seconds($column, $value, $max)
	{
		if ($value === '') return 0;
		$since = date('Y-m-d H:i:s', time() - self::WINDOW_MIN * 60);
		$row   = $this->db->select('COUNT(*) AS n, MIN(dicoba_pada) AS awal', FALSE)->where($column, $value)->where('dicoba_pada >=', $since)->get('login_attempts')->row();
		return (int) $row->n >= $max ? max(1, strtotime($row->awal) + self::WINDOW_MIN * 60 - time()) : 0;
	}

	/** Pengguna dengan kata sandi yang cocok; selain itu kegagalan dicatat */
	protected function _verified_user($email, $password, $ip)
	{
		$user  = $email !== '' ? $this->user_model->find_by_email($email) : NULL;
		$valid = $user ? $this->password_model->verify($user, $password) : password_verify($password, self::DUMMY_HASH);
		if ($user && $valid) return $user;
		$this->db->insert('login_attempts', array('email' => mb_substr($email, 0, 150), 'ip' => mb_substr($ip, 0, 45), 'dicoba_pada' => date('Y-m-d H:i:s')));
		$this->db->where('dicoba_pada <', date('Y-m-d H:i:s', strtotime('-1 day')))->delete('login_attempts'); // bersihkan catatan lama
		throw new Domain_exception('Email atau kata sandi salah.');
	}

	/**
	 * Masih memakai kata sandi bawaan (demo/awal) → wajib diganti sebelum memakai aplikasi.
	 * Env PF_IZINKAN_SANDI_DEMO=1 hanya untuk server uji otomatis dengan data demo.
	 */
	protected function _flag_default_password(array $user, $password)
	{
		if (hash_equals(self::DEFAULT_PASSWORD, $password) && empty($user['wajib_ganti_sandi']) && ! getenv('PF_IZINKAN_SANDI_DEMO'))
		{
			$this->password_model->require_change($user['id']);
		}
	}
}

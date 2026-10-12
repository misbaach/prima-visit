<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Kata sandi akun: verifikasi, ganti sendiri, reset oleh Admin, dan aturan kekuatan.
 * Kata sandi yang dibuat orang lain (akun baru / reset Admin) wajib diganti pemiliknya saat masuk (users.wajib_ganti_sandi).
 *
 * @property User_model           $user_model
 * @property Remember_token_model $remember_token_model
 */
class Password_model extends MY_Model {

	/** Aturan form_validation kata sandi baru: 8–72 karakter, huruf kecil, huruf besar, dan angka */
	const RULES = 'required|min_length[8]|max_length[72]|regex_match[/[a-z]/]|regex_match[/[A-Z]/]|regex_match[/\d/]';

	/** Huruf & angka kata sandi acak (tanpa yang mirip: I, l, O, 0, 1) */
	const RANDOM_CHARS = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('user_model', 'remember_token_model'));
	}

	public function verify($user, $plain)
	{
		return isset($user['kata_sandi']) && password_verify((string) $plain, $user['kata_sandi']);
	}

	/** @param bool $must_change TRUE bila kata sandi dibuat orang lain (reset Admin) — pemilik wajib menggantinya */
	public function set($user_id, $plain, $must_change = FALSE)
	{
		$this->db->where('id', (int) $user_id)->update('users', array('kata_sandi' => password_hash($plain, PASSWORD_DEFAULT), 'wajib_ganti_sandi' => $must_change ? 1 : 0));
	}

	public function require_change($user_id)
	{
		$this->db->where('id', (int) $user_id)->update('users', array('wajib_ganti_sandi' => 1));
	}

	/**
	 * Ganti kata sandi sendiri; semua sesi "Ingat saya" dicabut.
	 *
	 * @param array $input old, new
	 * @return bool TRUE bila sebelumnya wajib ganti (arahkan ke dashboard)
	 */
	public function change_own($user_id, array $input)
	{
		$user = $this->user_model->find($user_id);
		if ( ! $this->verify($user, $input['old'])) throw new Domain_exception('Kata sandi saat ini salah.', array('old' => 'Kata sandi saat ini salah.'));
		if ($this->is_guessable((string) $input['new'], $user))
		{
			throw new Domain_exception('Kata sandi terlalu mudah ditebak.', array('new' => 'Jangan memakai kata sandi bawaan, kata "primaderma", atau nama / email Anda.'));
		}
		$this->set($user['id'], (string) $input['new']);
		$this->remember_token_model->delete_all($user['id']);
		return ! empty($user['wajib_ganti_sandi']);
	}

	/** Memuat "primaderma" (termasuk kata sandi bawaan) atau bagian nama / email pengguna (min. 4 huruf), mis. "rahma" */
	public function is_guessable($password, array $user)
	{
		$words = preg_split('/[^a-z]+/', strtolower(strstr($user['email'], '@', TRUE).' '.$user['nama_lengkap']));
		foreach (array_merge(array('primaderma'), $words) as $word)
		{
			if (strlen($word) >= 4 && stripos($password, $word) !== FALSE) return TRUE;
		}
		return FALSE;
	}

	/**
	 * Reset oleh Admin: kata sandi acak yang wajib diganti saat masuk; sesi "Ingat saya" dicabut.
	 *
	 * @return array array(pengguna, kata sandi baru)
	 */
	public function reset($user_id)
	{
		$user = $this->user_model->find($user_id);
		if ( ! $user) throw new Domain_exception('Pengguna tidak ditemukan.', array(), array(), 404);
		$password = self::random();
		$this->set($user['id'], $password, TRUE);
		$this->remember_token_model->delete_all($user['id']);
		return array($user, $password);
	}

	/** Acak dengan minimal satu huruf kecil, satu huruf besar, dan satu angka */
	public static function random($length = 10)
	{
		do
		{
			$password = '';
			for ($i = 0; $i < $length; $i++) $password .= self::RANDOM_CHARS[random_int(0, strlen(self::RANDOM_CHARS) - 1)];
		}
		while ( ! preg_match('/[a-z]/', $password) || ! preg_match('/[A-Z]/', $password) || ! preg_match('/\d/', $password));
		return $password;
	}
}

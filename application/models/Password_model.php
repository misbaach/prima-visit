<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * @property User_model           $user_model
 * @property Remember_token_model $remember_token_model
 */
class Password_model extends MY_Model {

	const RULES = 'required|min_length[8]|max_length[72]|regex_match[/[a-z]/]|regex_match[/[A-Z]/]|regex_match[/\d/]';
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

	/** @param bool $must_change TRUE */
	public function set($user_id, $plain, $must_change = FALSE)
	{
		$this->db->set('sesi_versi', 'sesi_versi + 1', FALSE)   // sesi di perangkat lain keluar (MY_Controller::_same_session_version, migrasi 058)
			->where('id', (int) $user_id)->update('users', array('kata_sandi' => password_hash($plain, PASSWORD_DEFAULT), 'wajib_ganti_sandi' => $must_change ? 1 : 0));
	}

	public function require_change($user_id)
	{
		$this->db->where('id', (int) $user_id)->update('users', array('wajib_ganti_sandi' => 1));
	}

	/**
	 * @param array $input old, new
	 * @return bool
	 */
	public function change_own($user_id, array $input)
	{
		$user = $this->user_model->find($user_id);
		if ( ! $this->verify($user, $input['old'])) throw new Domain_exception('Kata sandi saat ini salah.', array('old' => 'Kata sandi saat ini salah.'));
		if ($this->is_guessable((string) $input['new'], $user)){
			throw new Domain_exception('Kata sandi terlalu mudah ditebak.', array('new' => 'Jangan memakai kata sandi bawaan, kata "primaderma", atau nama / email Anda.'));
		}
		$this->set($user['id'], (string) $input['new']);
		$this->remember_token_model->delete_all($user['id']);
		return ! empty($user['wajib_ganti_sandi']);
	}

	public function is_guessable($password, array $user)
	{
		$words = preg_split('/[^a-z]+/', strtolower(strstr($user['email'], '@', TRUE).' '.$user['nama_lengkap']));
		foreach (array_merge(array('primaderma'), $words) as $word){
			if (strlen($word) >= 4 && stripos($password, $word) !== FALSE) return TRUE;
		}
		return FALSE;
	}

	/**
	 * @return array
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

	public static function random($length = 10)
	{
		do{
			$password = '';
			for ($i = 0; $i < $length; $i++) $password .= self::RANDOM_CHARS[random_int(0, strlen(self::RANDOM_CHARS) - 1)];
		}
		while ( ! preg_match('/[a-z]/', $password) || ! preg_match('/[A-Z]/', $password) || ! preg_match('/\d/', $password));
		return $password;
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * @property User_model     $user_model
 * @property Password_model $password_model
 */
class Login_model extends MY_Model {

	const MAX_PER_EMAIL = 5;
	const MAX_PER_IP    = 30;
	const WINDOW_MIN    = 15;
	const DEFAULT_PASSWORD = 'Primaderma123';
	const DUMMY_HASH = '$2y$10$abcdefghijklmnopqrstuuJ3b7mT0kz6pNqLMEPZcSMS9NqY2iSi6';

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('user_model', 'password_model'));
	}

	public static function quick_login_allowed()
	{
		return ENVIRONMENT === 'development' && PF_LOCAL_REQUEST && preg_match('/_test$/', get_instance()->db->database) === 1;
	}

	/**
	 * @param array $credentials email, password, ip
	 * @return array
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
		if ( ! $wait) return;
		$message = 'Terlalu banyak percobaan masuk. Coba lagi dalam '.max(1, (int) ceil($wait / 60)).' menit.';
		throw new Domain_exception($message, array(), array('retry_after' => $wait), 429);
	}

	/** @return int */
	protected function _wait_seconds($column, $value, $max)
	{
		if ($value === '') return 0;
		$since = date('Y-m-d H:i:s', time() - self::WINDOW_MIN * 60);
		$row   = $this->db->select('COUNT(*) AS n, MIN(dicoba_pada) AS awal', FALSE)->where($column, $value)->where('dicoba_pada >=', $since)->get('login_attempts')->row();
		return (int) $row->n >= $max ? max(1, strtotime($row->awal) + self::WINDOW_MIN * 60 - time()) : 0;
	}

	protected function _verified_user($email, $password, $ip)
	{
		$user  = $email !== '' ? $this->user_model->find_by_email($email) : NULL;
		$valid = $user ? $this->password_model->verify($user, $password) : password_verify($password, self::DUMMY_HASH);
		if ($user && $valid) return $user;
		$this->db->insert('login_attempts', array('email' => mb_substr($email, 0, 150), 'ip' => mb_substr($ip, 0, 45), 'dicoba_pada' => date('Y-m-d H:i:s')));
		$this->db->where('dicoba_pada <', date('Y-m-d H:i:s', strtotime('-1 day')))->delete('login_attempts'); // bersihkan catatan lama
		throw new Domain_exception('Email atau kata sandi salah.');
	}

	protected function _flag_default_password(array $user, $password)
	{
		if (hash_equals(self::DEFAULT_PASSWORD, $password) && empty($user['wajib_ganti_sandi']) && ! $this->_demo_password_allowed()){
			$this->password_model->require_change($user['id']);
		}
	}

	/**
	 * Kata sandi bawaan tanpa wajib ganti (akun demo di uji otomatis): hanya bila PF_IZINKAN_SANDI_DEMO di-set DAN aplikasi berjalan
	 * di mode development atau di database uji (*_test, sama dengan pengaman migrate fresh). Env yang tidak sengaja ter-set di
	 * server produksi tidak berpengaruh (F20). Server uji sengaja berjalan di mode production, karena itu syarat database uji.
	 */
	protected function _demo_password_allowed()
	{
		return getenv('PF_IZINKAN_SANDI_DEMO') && (ENVIRONMENT === 'development' || substr($this->db->database, -5) === '_test');
	}
}

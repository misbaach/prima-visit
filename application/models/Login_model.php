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
	 * @param array $credentials email (atau username), password, ip
	 * @return array
	 */
	public function authenticate(array $credentials)
	{
		$login    = strtolower(trim((string) $credentials['email']));
		$password = (string) $credentials['password'];
		$user     = $login !== '' ? $this->user_model->find_by_login($login) : NULL;
		$email    = $user ? $user['email'] : $login;   // email & username satu akun berbagi satu batas percobaan
		$this->_ensure_not_locked($email, $credentials['ip']);
		$user = $this->_verified_user($user, $email, $password, $credentials['ip']);
		if ( ! $user['status_aktif']) throw new Domain_exception('Akun ini sedang nonaktif. Hubungi Admin.');
		$this->db->where('email', $email)->delete('login_attempts');
		if ($this->_flag_default_password($user, $password)) $user['wajib_ganti_sandi'] = 1;
		return $user;
	}

	/** Terkunci → 429 + retry_after (detik) + sebab: 'email' (akun ini) atau 'ip' (jaringan ini) */
	protected function _ensure_not_locked($email, $ip)
	{
		$wait = $this->_wait_seconds('email', $email, self::MAX_PER_EMAIL);
		$by   = $wait ? 'email' : 'ip';
		if ( ! $wait) $wait = $this->_wait_seconds('ip', $ip, self::MAX_PER_IP);
		if ( ! $wait) return;
		$message = 'Terlalu banyak percobaan masuk. Coba lagi dalam '.max(1, (int) ceil($wait / 60)).' menit.';
		throw new Domain_exception($message, array(), array('retry_after' => $wait, 'sebab' => $by), 429);
	}

	/** @return int */
	protected function _wait_seconds($column, $value, $max)
	{
		if ($value === '') return 0;
		$row = $this->_recent_attempts($column, $value);
		return (int) $row->n >= $max ? max(1, strtotime($row->awal) + self::WINDOW_MIN * 60 - time()) : 0;
	}

	/** @return object n, awal (percobaan gagal dalam jendela WINDOW_MIN menit) */
	protected function _recent_attempts($column, $value)
	{
		$since = date('Y-m-d H:i:s', time() - self::WINDOW_MIN * 60);
		return $this->db->select('COUNT(*) AS n, MIN(dicoba_pada) AS awal', FALSE)
			->where($column, $value)->where('dicoba_pada >=', $since)->get('login_attempts')->row();
	}

	/** Gagal → dicatat; percobaan ke-MAX_PER_EMAIL langsung mengunci (429), sebelumnya membawa sisa percobaan */
	protected function _verified_user($user, $email, $password, $ip)
	{
		$valid = $user ? $this->password_model->verify($user, $password) : password_verify($password, self::DUMMY_HASH);
		if ($user && $valid) return $user;
		$this->_record_failure($email, $ip);
		$this->_ensure_not_locked($email, $ip);
		$left = $email === '' ? NULL : self::MAX_PER_EMAIL - (int) $this->_recent_attempts('email', $email)->n;
		throw new Domain_exception('Email/username atau kata sandi salah.', array(), array('sisa' => $left));
	}

	protected function _record_failure($email, $ip)
	{
		$row = array('email' => mb_substr($email, 0, 150), 'ip' => mb_substr($ip, 0, 45), 'dicoba_pada' => date('Y-m-d H:i:s'));
		$this->db->insert('login_attempts', $row);
		$this->db->where('dicoba_pada <', date('Y-m-d H:i:s', strtotime('-1 day')))->delete('login_attempts'); // bersihkan catatan lama
	}

	/** @return bool TRUE bila akun baru saja ditandai wajib ganti kata sandi */
	protected function _flag_default_password(array $user, $password)
	{
		if ( ! hash_equals(self::DEFAULT_PASSWORD, $password) || ! empty($user['wajib_ganti_sandi'])) return FALSE;
		if ($this->_demo_password_allowed()) return FALSE;
		$this->password_model->require_change($user['id']);
		return TRUE;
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

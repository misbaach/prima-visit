<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Penjaga sebelum halaman dibuka (dipindah dari MY_Controller): siapa yang login (sesi + versi sesi + "ingat saya"),
 * wajib ganti kata sandi, dan BA/TL wajib memilih toko hari ini.
 * Penolakan tamu sengaja TETAP di MY_Controller::_reject_guest(), karena controller boleh menimpanya (Tanda_tangan → 401 teks).
 * Jawaban JSON lewat MY_Controller::_exit_if_ajax() / _json_exit() (publik, berawalan _ sehingga bukan URL).
 */
class Session_guard {

	const PASSWORD_CHANGE_PAGES = array('akun/password', 'akun/simpan_password');
	/** Controller yang tetap bisa dibuka BA/TL sebelum memilih toko hari ini */
	const BEFORE_TODAY_STORE = array('toko_hari_ini', 'akun', 'notifikasi', 'foto_produk');

	/** @var MY_Controller */
	protected $CI;

	public function __construct()
	{
		$this->CI =& get_instance();
	}

	/** @return array|NULL pengguna aktif dengan versi sesi yang cocok (tanpa kata_sandi); NULL = tamu */
	public function user()
	{
		$user_id = (int) $this->CI->session->userdata('user_id');
		$user    = $user_id ? $this->CI->user_model->find($user_id) : $this->_resume_remembered_login();
		if ( ! $user || ! $user['status_aktif'] || ! $this->_same_session_version($user)) return NULL;
		unset($user['kata_sandi']);
		return $user;
	}

	/** Akun yang wajib ganti kata sandi hanya boleh membuka halaman ganti sandi */
	public function enforce_password_change(array $user)
	{
		$page = $this->CI->router->fetch_class().'/'.$this->CI->router->fetch_method();
		if ( ! $user['wajib_ganti_sandi'] || in_array($page, self::PASSWORD_CHANGE_PAGES, TRUE)) return;
		$change = array('ok' => FALSE, 'message' => 'Ganti kata sandi Anda terlebih dahulu.', 'redirect' => site_url('akun/password'));
		$this->CI->_exit_if_ajax($change, 403);
		redirect('akun/password');
	}

	/**
	 * BA & TL wajib memilih toko hari ini dulu (sekali per hari); tanpa toko di kotanya → tidak ditahan.
	 * @param string[] $read_only aksi yang hanya membaca sesi (foto dsb.) — tidak ditahan
	 */
	public function require_today_store(array $user, array $read_only)
	{
		if ( ! $this->_needs_today_store($user, $read_only)) return;
		$message = 'Pilih dulu toko tempatmu bertugas hari ini.';
		$this->CI->_exit_if_ajax(array('ok' => FALSE, 'message' => $message, 'redirect' => site_url('toko-hari-ini')), 409);
		if ($this->CI->input->method() !== 'get') $this->CI->_json_exit(array('ok' => FALSE, 'message' => $message), 409);
		$this->CI->session->set_userdata('after_today_store', $this->current_path());
		redirect('toko-hari-ini');
	}

	/** Alamat halaman ini + query string, untuk kembali ke sini setelah login / memilih toko */
	public function current_path()
	{
		$query = (string) $this->CI->input->server('QUERY_STRING');
		return uri_string().($query !== '' ? '?'.$query : '');
	}

	/**
	 * Sesi berlaku hanya bila versinya sama dengan users.sesi_versi (migrasi 058) — naik setiap kata sandi diganti / direset,
	 * sehingga sesi di perangkat lain keluar. Versi ditulis saat login, saat "ingat saya" dipakai, dan saat ganti sandi sendiri;
	 * sesi tanpa versi (dibuat sebelum aturan ini) tidak diterima (fail-closed).
	 */
	protected function _same_session_version(array $user)
	{
		$version = $this->CI->session->userdata('sesi_versi');
		return $version !== NULL && (int) $version === (int) $user['sesi_versi'];
	}

	protected function _resume_remembered_login()
	{
		$this->CI->load->library('remember');
		$user_id = (int) $this->CI->remember->user_from_cookie();
		$user    = $user_id ? $this->CI->user_model->find($user_id) : NULL;
		if ($user){
			$this->CI->session->sess_regenerate(TRUE);
			$this->CI->session->set_userdata(array('user_id' => $user['id'], 'sesi_versi' => (int) $user['sesi_versi']));
		}
		return $user;
	}

	protected function _needs_today_store(array $user, array $read_only)
	{
		$this->CI->load->model('daily_store_model');   // juga dipakai controller Toko_hari_ini & Layout
		$exempt = in_array($this->CI->router->fetch_class(), self::BEFORE_TODAY_STORE, TRUE);
		if ( ! Daily_store_model::applies_to($user) || $exempt) return FALSE;
		if (in_array($this->CI->router->fetch_method(), $read_only, TRUE)) return FALSE;   // foto dsb.
		return ! $this->CI->daily_store_model->today_id($user['id']) && $this->CI->daily_store_model->stores_for($user);
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * @property Login_model      $login_model
 * @property User_model       $user_model
 * @property Permission_model $permission_model
 * @property Remember         $remember
 */
class Auth extends CI_Controller {

	const DEMO_ROLES = array(Role::ADMIN, Role::MANAGER_RETAIL, Role::TL, Role::BA);

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('login_model', 'user_model', 'permission_model'));
		$this->load->library('remember');
		$this->load->helper('form');
	}

	public function login()
	{
		if ($this->session->userdata('user_id')) redirect('dashboard');
		if ($this->input->method() === 'get') $this->_resume_remembered();
		$state = $this->input->method() === 'post' ? $this->_attempt_login() : array();
		$page  = array('konten' => 'auth/login', 'judul' => 'Masuk', 'email' => $this->input->post('email'));
		$demo  = array('demo' => $this->_demo_accounts(), 'roles' => $this->permission_model->roles());
		$this->load->view('auth/_kerangka', $state + $page + $demo);
	}

	public function as_role($role = '')
	{
		if ( ! Login_model::quick_login_allowed()) show_404();
		$accounts = $this->user_model->by_role($role);
		if ( ! $accounts) show_404();
		$this->session->unset_userdata('redirect_after_login');
		$this->_sign_in($accounts[0]);
	}

	public function logout()
	{
		$this->remember->forget();
		$this->session->sess_destroy();
		// Foto yang sempat tersimpan di browser (tablet bersama) ikut dihapus saat keluar
		header('Clear-Site-Data: "cache"');   // langsung, karena redirect() tidak mengirim header Output
		redirect('login');
	}

	protected function _resume_remembered()
	{
		$user_id = $this->remember->user_from_cookie();
		$user    = $user_id ? $this->user_model->find($user_id) : NULL;
		if ($user && $user['status_aktif']) $this->_sign_in($user);
	}

	/** @return array state form saat gagal (lihat _failed_state); berhasil → redirect */
	protected function _attempt_login()
	{
		$credentials = $this->input->post(array('email', 'password')) + array('ip' => $this->input->ip_address());
		try{
			$user = $this->login_model->authenticate($credentials);
		}
		catch (Domain_exception $e){
			return $this->_failed_state($e);
		}
		$this->_sign_in($user, (bool) $this->input->post('remember'), TRUE);
	}

	/** Salah → pesan + sisa percobaan; dikunci sementara → form tetap tampil dengan hitung mundur, status 429 + Retry-After */
	protected function _failed_state(Domain_exception $e)
	{
		if ($e->status !== 429) return array('error' => $e->getMessage(), 'sisa' => isset($e->data['sisa']) ? $e->data['sisa'] : NULL);
		$this->output->set_status_header(429)->set_header('Retry-After: '.(int) $e->data['retry_after']);
		return array('kunci' => (int) $e->data['retry_after'], 'sebab' => $e->data['sebab']);
	}

	protected function _demo_accounts()
	{
		if ( ! Login_model::quick_login_allowed()) return array();
		$demo = array();
		foreach (self::DEMO_ROLES as $role)
		{
			$accounts = $this->user_model->by_role($role);
			if ($accounts) $demo[$role] = $accounts[0];
		}
		return $demo;
	}

	/** @param bool $with_password masuk lewat form (bukan Ingat saya / masuk cepat): sandi sementara terbukti di sesi ini */
	protected function _sign_in(array $user, $remember = FALSE, $with_password = FALSE)
	{
		$fresh_temp = $with_password && ! empty($user['wajib_ganti_sandi']);
		if ($remember) $this->remember->issue($user['id']);
		$return_to = $this->session->userdata('redirect_after_login');
		$this->session->sess_regenerate(TRUE);
		$this->session->unset_userdata('redirect_after_login');
		// sesi_versi: lihat Session_guard::_same_session_version
		$this->session->set_userdata(array('user_id' => $user['id'], 'sesi_versi' => (int) $user['sesi_versi']));
		if ($fresh_temp) $this->session->set_userdata('sandi_sementara', time());
		$this->session->set_flashdata('toast', 'Selamat datang, '.$user['nama_lengkap'].' ('.$user['role_label'].').');
		$this->user_model->touch_login($user['id']);
		redirect($this->_is_safe_return($return_to) ? $return_to : 'dashboard');
	}

	protected function _is_safe_return($path)
	{
		return $path && preg_match('#^[a-z0-9/_\-?=&+.%]*$#i', $path) && strpos($path, '//') === FALSE;
	}
}

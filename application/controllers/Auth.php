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
		$error = $this->input->method() === 'post' ? $this->_attempt_login() : NULL;
		$this->load->view('auth/login', array('error' => $error, 'email' => $this->input->post('email'), 'demo' => $this->_demo_accounts(), 'roles' => $this->permission_model->roles()));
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

	/** @return string */
	protected function _attempt_login()
	{
		try{
			$user = $this->login_model->authenticate(array('email' => $this->input->post('email'), 'password' => $this->input->post('password'), 'ip' => $this->input->ip_address()));
		}
		catch (Domain_exception $e){
			if ($e->status === 429) $this->_locked_out($e);
			return $e->getMessage();
		}
		$this->_sign_in($user, (bool) $this->input->post('remember'));
	}

	/** Login dikunci sementara (Login_model) → halaman 429 + Retry-After, bukan form login */
	protected function _locked_out(Domain_exception $e)
	{
		$this->load->helper('error_page');
		pf_error_page_exit(429, array('detail' => $e->getMessage(), 'retry_after' => $e->data['retry_after']));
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

	protected function _sign_in(array $user, $remember = FALSE)
	{
		if ($remember) $this->remember->issue($user['id']);
		$return_to = $this->session->userdata('redirect_after_login');
		$this->session->sess_regenerate(TRUE);
		$this->session->unset_userdata('redirect_after_login');
		// sesi_versi: lihat Session_guard::_same_session_version
		$this->session->set_userdata(array('user_id' => $user['id'], 'sesi_versi' => (int) $user['sesi_versi']));
		$this->session->set_flashdata('toast', 'Selamat datang, '.$user['nama_lengkap'].' ('.$user['role_label'].').');
		$this->user_model->touch_login($user['id']);
		redirect($this->_is_safe_return($return_to) ? $return_to : 'dashboard');
	}

	protected function _is_safe_return($path)
	{
		return $path && preg_match('#^[a-z0-9/_\-?=&+.%]*$#i', $path) && strpos($path, '//') === FALSE;
	}
}

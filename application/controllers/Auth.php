<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Masuk / keluar. Pembatasan brute force & kata sandi bawaan: Login_model. "Ingat saya": library Remember.
 *
 * @property Login_model      $login_model
 * @property User_model       $user_model
 * @property Permission_model $permission_model
 * @property Remember         $remember
 */
class Auth extends CI_Controller {

	/** Role yang ditampilkan sebagai tombol masuk cepat (development, laptop sendiri) */
	const DEMO_ROLES = array('admin', 'manager_retail', 'admin_wilayah', 'tl', 'ba');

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

	/** Masuk cepat sebagai akun pertama sebuah role — KHUSUS development dari laptop sendiri (lihat index.php) */
	public function as_role($role = '')
	{
		if (ENVIRONMENT !== 'development' || ! PF_LOCAL_REQUEST) show_404();
		$accounts = $this->user_model->by_role($role);
		if ( ! $accounts) show_404();
		$this->session->unset_userdata('redirect_after_login');
		$this->_sign_in($accounts[0]);
	}

	public function logout()
	{
		$this->remember->forget();
		$this->session->sess_destroy();
		redirect('login');
	}

	/** Cookie "Ingat saya" yang masih sah → langsung masuk */
	protected function _resume_remembered()
	{
		$user_id = $this->remember->user_from_cookie();
		$user    = $user_id ? $this->user_model->find($user_id) : NULL;
		if ($user && $user['status_aktif']) $this->_sign_in($user);
	}

	/** @return string pesan kesalahan untuk form (berhasil → diarahkan, tidak kembali) */
	protected function _attempt_login()
	{
		try
		{
			$user = $this->login_model->authenticate(array('email' => $this->input->post('email'), 'password' => $this->input->post('password'), 'ip' => $this->input->ip_address()));
		}
		catch (Domain_exception $e)
		{
			return $e->getMessage();
		}
		$this->_sign_in($user, (bool) $this->input->post('remember'));
	}

	/** Akun pertama tiap role untuk tombol masuk cepat — hanya development dari laptop sendiri */
	protected function _demo_accounts()
	{
		if (ENVIRONMENT !== 'development' || ! PF_LOCAL_REQUEST) return array();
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
		$this->session->unset_userdata(array('redirect_after_login', 'autoclose_day'));
		$this->session->set_userdata('user_id', $user['id']);
		$this->session->set_flashdata('toast', 'Selamat datang, '.$user['nama_lengkap'].' ('.$user['role_label'].').');
		$this->user_model->touch_login($user['id']);
		redirect($this->_is_safe_return($return_to) ? $return_to : 'dashboard');
	}

	/** Hanya path relatif aplikasi (cegah open redirect ke situs lain) */
	protected function _is_safe_return($path)
	{
		return $path && preg_match('#^[a-z0-9/_\-?=&+.%]*$#i', $path) && strpos($path, '//') === FALSE;
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Login "Ingat saya" (30 hari): cookie httpOnly berisi selector + token acak; database hanya menyimpan hash token.
 * Token sekali pakai — dirotasi tiap kali dipakai untuk masuk kembali.
 */
class Remember {

	const COOKIE = 'pd_remember';
	const DAYS   = 30;

	/** @var Remember_token_model */
	protected $tokens;

	/** @var CI_Input */
	protected $input;

	public function __construct()
	{
		$CI =& get_instance();
		$CI->load->model('remember_token_model');
		$this->tokens = $CI->remember_token_model;
		$this->input = $CI->input;
	}

	public function issue($user_id)
	{
		$this->_set_cookie($this->tokens->create($user_id, self::DAYS), self::DAYS * 86400);
	}

	/** @return int|NULL id pengguna dari cookie yang masih sah (token langsung dirotasi) */
	public function user_from_cookie()
	{
		$cookie = $this->input->cookie(self::COOKIE);
		if ( ! $cookie) return NULL;
		$user_id = $this->tokens->consume($cookie);
		if ( ! $user_id)
		{
			$this->_set_cookie('', '');
			return NULL;
		}
		$this->issue($user_id);
		return $user_id;
	}

	public function forget()
	{
		$this->tokens->delete($this->input->cookie(self::COOKIE));
		$this->_set_cookie('', '');
	}

	protected function _set_cookie($value, $expire)
	{
		$this->input->set_cookie(array(
			'name'     => self::COOKIE,
			'value'    => $value,
			'expire'   => $expire,
			'path'     => '/',
			'secure'   => is_https(),
			'httponly' => TRUE,
			'samesite' => 'Lax',
		));
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/** Token CSRF tidak cocok/kedaluwarsa → 419 "Halaman kedaluwarsa" (bawaan CI: 403 berbahasa Inggris) */
class MY_Security extends CI_Security {

	public function csrf_show_error()
	{
		require_once APPPATH.'helpers/error_page_helper.php';
		log_message('info', 'CSRF ditolak (419): '.(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : ''));
		pf_error_page_exit(419);
	}
}

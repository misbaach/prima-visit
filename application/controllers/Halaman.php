<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/** Halaman 404 aplikasi ($route['404_override']) — tampil di dalam layout bila pengguna sudah login */
class Halaman extends MY_Controller {

	public function tidak_ditemukan()
	{
		$this->_not_found();
	}
}

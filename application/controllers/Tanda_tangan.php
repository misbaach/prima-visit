<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * @property Signature $signature
 */
class Tanda_tangan extends MY_Controller {

	public function lihat($file = '')
	{
		$this->load->library('signature');
		$path = $this->signature->path(Signature::DIR.$file);
		if ( ! $path){
			return $this->_not_found();
		}
		$this->output->set_header('Content-Type: image/png')
			->set_header('Content-Disposition: inline; filename="'.basename($path).'"')
			->set_output(file_get_contents($path));
	}

	protected function _reject_guest()
	{
		$this->session->unset_userdata('user_id');
		$this->output->set_status_header(401)->set_content_type('text/plain')->set_output('Silakan masuk untuk melihat tanda tangan.')->_display();
		exit;
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * @property Area_model 
 */
class Wilayah extends MY_Controller {

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(array('logbook.create', 'customer.edit', 'customer.create'));   // form LogBook (BA), ubah & tambah customer
		$this->load->model('area_model');
	}

	public function kabupaten($provinsi = '')
	{
		$items = preg_match('/^\d{2}$/', $provinsi) ? $this->area_model->regencies($provinsi) : array();
		$this->_cached(array('ok' => TRUE, 'items' => $items));
	}

	public function kecamatan($kabupaten = '')
	{
		$items = preg_match('/^\d{2}\.\d{2}$/', $kabupaten) ? $this->area_model->districts($kabupaten) : array();
		$this->_cached(array('ok' => TRUE, 'items' => $items));
	}

	protected function _cached(array $data)
	{
		$this->output->set_header('Cache-Control: private, max-age=86400');
		$this->json($data);
	}
}

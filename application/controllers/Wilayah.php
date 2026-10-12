<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Data dropdown wilayah berantai (provinsi → kabupaten/kota → kecamatan) untuk form LogBook.
 * GET wilayah/kabupaten/35, GET wilayah/kecamatan/35.71 → JSON {ok, items: [{kode, nama}]}
 *
 * @property Area_model 
 */
class Wilayah extends MY_Controller {

	public function __construct()
	{
		parent::__construct();
		$this->require_perm('logbook.create');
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

	/** Data wilayah jarang berubah: boleh di-cache browser 1 hari */
	protected function _cached(array $data)
	{
		$this->output->set_header('Cache-Control: private, max-age=86400');
		$this->json($data);
	}
}

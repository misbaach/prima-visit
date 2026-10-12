<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Data master (kota, retailer, toko, produk, BA) lewat satu halaman CRUD generik.
 * Perbedaan tiap jenis ada di models/master/*_entity.php — controller ini sama untuk semua jenis.
 *
 * @property Master_model $master_model
 */
class Master extends MY_Controller {

	/** Segmen URL => model entitas di models/master/ */
	const ENTITIES = array(
		'kota'     => 'city_entity',
		'retailer' => 'retailer_entity',
		'toko'     => 'store_entity',
		'produk'   => 'product_entity',
		'ba'       => 'ba_entity',
	);

	public function __construct()
	{
		parent::__construct();
		$this->load->model('master_model');
	}

	public function index()
	{
		redirect('master/kota');
	}

	public function kota()
	{
		$this->_page('kota');
	}

	public function retailer()
	{
		$this->_page('retailer');
	}

	public function toko()
	{
		$this->_page('toko');
	}

	public function produk()
	{
		$this->_page('produk');
	}

	public function ba()
	{
		$this->_page('ba');
	}

	/** POST id (kosong = data baru) + field form entitas */
	public function simpan($key = '')
	{
		$entity = $this->_entity($key);
		$this->require_post();
		$id = (int) $this->input->post('id');
		$entity->ensure_exists($id);
		if ( ! $this->validate($entity->rules($id))) return;
		$entity->save($id, $this->input->post());
		$this->json_ok($id ? 'Perubahan disimpan.' : 'Data ditambahkan.', array('reload' => TRUE));
	}

	public function hapus($key = '', $id = 0)
	{
		$entity = $this->_entity($key);
		$this->require_post();
		$this->json_ok($entity->delete((int) $id));
	}

	public function export($key = '')
	{
		list($filename, $header, $rows) = $this->_entity($key)->export($this->_region_summary());
		$this->xlsx($filename, $header, $rows);
	}

	protected function _page($key)
	{
		$cfg = $this->_entity($key)->page($this->_region_summary());
		$this->render('master/crud', array('cfg' => $cfg), array('title' => $cfg['title'], 'active' => $cfg['menu'], 'breadcrumbs' => array('Data Master' => NULL, $cfg['title'] => NULL)));
	}

	/** Entitas dari segmen URL (404 bila tidak dikenal), setelah memeriksa permission-nya */
	protected function _entity($key)
	{
		if ( ! isset(self::ENTITIES[$key])) show_404();
		$name = self::ENTITIES[$key];
		$this->load->model('master/'.$name);
		$entity = $this->$name;
		$this->require_perm($entity::PERMISSION);
		return $entity;
	}

	/** Wilayah pengguna + jumlah toko aktif di dalamnya; NULL = semua wilayah */
	protected function _region_summary()
	{
		if ( ! $this->region) return NULL;
		return array('has_area' => (bool) $this->region['kota_ids'], 'nama' => $this->region['nama'] ?: 'Anda', 'toko' => count($this->master_model->stores(TRUE)));
	}
}

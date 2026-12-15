<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__.'/Regional_master_entity.php';

class Store_entity extends Regional_master_entity {

	const KEY        = 'toko';
	const PERMISSION = 'master.toko';
	const MENU       = 'm_toko';
	const TABLE      = 'stores';
	const COLUMNS = array(
		array('key' => 'nama',     'label' => 'Toko', 'type' => 'title', 'sub' => 'alamat'),
		array('key' => 'kode',     'label' => 'Kode', 'type' => 'code', 'more' => TRUE),
		array('key' => 'retailer', 'label' => 'Retailer', 'type' => 'text', 'more' => TRUE),
		array('key' => 'kota',     'label' => 'Kota', 'type' => 'text'),
		array('key' => 'ba',       'label' => 'BA bertugas', 'type' => 'text'),
		array('key' => 'status',   'label' => 'Status', 'type' => 'status'),
	);

	protected function _page($region)
	{
		return array(
			'title'    => 'Toko',
			'entity'   => 'Toko',
			'wide'     => TRUE,
			'subtitle' => 'Toko tujuan kunjungan beserta kota dan retailernya. Status aktif otomatis: aktif bila ada BA yang ditugaskan '
				.'(menu Penugasan BA) dan tidak ditutup pabrik.',
			'columns'  => self::COLUMNS,
			'filters'  => array($this->_city_filter(), array('key' => 'retailer', 'label' => 'Semua retailer', 'options' => array_column($this->master_model->retailers(), 'nama_retailer')), $this->_status_filter()),
		);
	}

	public function fields()
	{
		return array(
			array('name' => 'nama_toko', 'label' => 'Nama toko', 'type' => 'text', 'required' => TRUE, 'col' => 'full', 'upper' => TRUE, 'rules' => 'trim|required|max_length[150]'),
			array('name' => 'kode', 'label' => 'Kode singkat', 'type' => 'text', 'required' => TRUE, 'help' => 'Singkatan toko untuk tampilan ringkas.', 'rules' => 'trim|required|max_length[20]'),
			array('name' => 'retailer_id', 'label' => 'Retailer', 'type' => 'select', 'required' => TRUE, 'options' => array_column($this->master_model->retailers(TRUE), 'nama_retailer', 'id'), 'rules' => 'required|is_natural_no_zero'),
			array('name' => 'kota_id', 'label' => 'Kota', 'type' => 'select', 'required' => TRUE, 'options' => array_column($this->master_model->cities(), 'nama_kota', 'id'), 'rules' => 'required|is_natural_no_zero'),
			array('name' => 'alamat', 'label' => 'Alamat', 'type' => 'textarea', 'col' => 'full', 'rules' => 'trim|max_length[500]'),
		);
	}

	public function rows($region)
	{
		$bas = $this->_ba_names();
		return array_values(array_map(function ($s) use ($bas) {
			$status = $this->_status_label($s['status_aktif']);
			return array(
				'id'      => $s['id'],
				'cells'   => array('nama' => $s['nama_toko'], 'alamat' => $s['alamat'], 'kode' => $s['kode'],
					'retailer' => $s['nama_retailer'],
					'kota' => $s['nama_kota'], 'ba' => isset($bas[$s['id']]) ? $bas[$s['id']] : '-', 'status' => $status),
				'filters' => array('status' => $status, 'kota' => $s['nama_kota'], 'retailer' => $s['nama_retailer']),
				'fill'    => array('id' => $s['id'], 'nama_toko' => $s['nama_toko'], 'kode' => $s['kode'], 'kota_id' => $s['kota_id'],
					'retailer_id' => $s['retailer_id'], 'alamat' => $s['alamat']),
				'name'    => $s['nama_toko'],
			);
		}, $this->master_model->stores()));
	}

	public function save($id, array $input)
	{
		$this->_ensure_in_region($id, $input['kota_id']);
		if ( ! $this->master_model->exists('cities', $input['kota_id']) || ! $this->master_model->exists('retailers', $input['retailer_id'])){
			throw new Domain_exception('Kota atau retailer tidak ditemukan.');
		}
		$this->master_model->save_store($id, $input);
	}

	public function export($region)
	{
		$rows = array_map(function ($s) {
			return array($s['nama_toko'], $s['kode'], $s['nama_retailer'], $s['nama_kota'], $s['alamat'], $this->_status_label($s['status_aktif']));
		}, $this->master_model->stores());
		return array('toko', array('Toko', 'Kode', 'Retailer', 'Kota', 'Alamat', 'Status'), array_values($rows));
	}

	/** Termasuk akun nasional (Admin & MR): toko Primaderma Center bukan bagian Data Master (menu Primaderma Center, 068) */
	public function ensure_exists($id)
	{
		if ($id && ! $this->_visible($id)) throw new Domain_exception('Data tidak ditemukan.', array(), array(), 404);
	}

	public function delete($id)
	{
		$this->ensure_exists((int) $id);
		return parent::delete($id);
	}

	protected function _visible($id)
	{
		return (bool) $this->master_model->store($id);
	}

	/** @return string[] store_id => nama BA yang ditugaskan (dipisah koma) */
	protected function _ba_names()
	{
		$rows = $this->db->select("sb.store_id, GROUP_CONCAT(u.nama_lengkap ORDER BY u.nama_lengkap SEPARATOR ', ') AS ba", FALSE)
			->from('store_ba sb')->join('users u', 'u.id = sb.user_id')->group_by('sb.store_id')->get()->result_array();
		return array_column($rows, 'ba', 'store_id');
	}
}

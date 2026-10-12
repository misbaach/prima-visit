<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__.'/Master_entity.php';

/** Jaringan retail tempat toko berada */
class Retailer_entity extends Master_entity {

	const KEY        = 'retailer';
	const PERMISSION = 'master.kota';
	const MENU       = 'm_retailer';
	const TABLE      = 'retailers';

	const COLUMNS = array(
		array('key' => 'nama',   'label' => 'Nama retailer', 'type' => 'title'),
		array('key' => 'toko',   'label' => 'Jumlah toko', 'type' => 'number'),
		array('key' => 'status', 'label' => 'Status', 'type' => 'status'),
	);

	protected function _page($region)
	{
		return array(
			'title'    => 'Retailer',
			'entity'   => 'Retailer',
			'subtitle' => 'Jaringan retail tempat toko berada.',
			'columns'  => self::COLUMNS,
			'filters'  => array($this->_status_filter()),
		);
	}

	public function fields()
	{
		return array(
			array('name' => 'nama_retailer', 'label' => 'Nama retailer', 'type' => 'text', 'required' => TRUE, 'rules' => 'trim|required|max_length[100]'),
			array('name' => 'status_aktif', 'label' => 'Retailer aktif', 'type' => 'switch', 'help' => 'Retailer nonaktif tidak muncul saat membuat toko baru.'),
		);
	}

	public function rows($region)
	{
		return array_map(function ($r) {
			$status = $this->_status_label($r['status_aktif']);
			return array(
				'id'      => (int) $r['id'],
				'cells'   => array('nama' => $r['nama_retailer'], 'toko' => (int) $r['n_toko'], 'status' => $status),
				'filters' => array('status' => $status),
				'fill'    => array('id' => (int) $r['id'], 'nama_retailer' => $r['nama_retailer'], 'status_aktif' => (bool) $r['status_aktif']),
				'name'    => $r['nama_retailer'],
				'lock'    => $r['n_toko'] > 0 ? 'Retailer ini masih menaungi '.$r['n_toko'].' toko. Nonaktifkan saja bila tidak dipakai.' : NULL,
			);
		}, $this->master_model->retailers_with_usage());
	}

	public function save($id, array $input)
	{
		$this->_ensure_unique(array('nama_retailer' => trim($input['nama_retailer'])), $id, 'Nama retailer sudah ada.');
		$this->master_model->save_retailer($id, $input);
	}

	public function export($region)
	{
		$rows = array_map(function ($r) { return array($r['nama_retailer'], $r['n_toko'], $this->_status_label($r['status_aktif'])); }, $this->master_model->retailers_with_usage());
		return array('retailer', array('Retailer', 'Jumlah Toko', 'Status'), $rows);
	}
}

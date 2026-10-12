<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__.'/Master_entity.php';

/**
 * @property Area_model $area_model
 */
class City_entity extends Master_entity {

	const KEY        = 'kota';
	const PERMISSION = 'master.kota';
	const MENU       = 'm_kota';
	const TABLE      = 'cities';

	const COLUMNS = array(
		array('key' => 'nama', 'label' => 'Nama kota', 'type' => 'title'),
		array('key' => 'kode', 'label' => 'Kode', 'type' => 'code'),
		array('key' => 'provinsi', 'label' => 'Provinsi', 'type' => 'text'),
		array('key' => 'distributor', 'label' => 'Email distributor', 'type' => 'text'),
		array('key' => 'toko', 'label' => 'Toko', 'type' => 'number'),
		array('key' => 'ba', 'label' => 'Beauty Advisor', 'type' => 'number'),
	);

	protected function _page($region)
	{
		return array(
			'title'    => 'Kota',
			'entity'   => 'Kota',
			'subtitle' => 'Daftar kota lokasi toko & Beauty Advisor. Provinsi menentukan wilayah Admin Wilayah; email distributor menerima surat permohonan produk jual yang sudah selesai.',
			'columns'  => self::COLUMNS,
		);
	}

	public function fields()
	{
		$this->load->model('area_model');
		return array(
			array('name' => 'nama_kota', 'label' => 'Nama kota', 'type' => 'text', 'required' => TRUE, 'placeholder' => 'Mis. Jakarta', 'rules' => 'trim|required|max_length[100]'),
			array('name' => 'kode_kota', 'label' => 'Kode kota', 'type' => 'text', 'required' => TRUE, 'placeholder' => 'Mis. JKT', 'help' => '2–5 huruf, unik.', 'pattern' => '[A-Za-z]{2,5}', 'rules' => 'trim|required|alpha|min_length[2]|max_length[5]'),
			array('name' => 'provinsi_kode', 'label' => 'Provinsi', 'type' => 'select', 'required' => TRUE, 'col' => 'full', 'options' => $this->area_model->provinces(), 'help' => 'Kota ini masuk wilayah Admin Wilayah provinsi tersebut.',
				'rules' => array('required', 'exact_length[2]', array('valid_province', array($this, 'valid_province')))),
			array('name' => 'email_distributor', 'label' => 'Email distributor', 'type' => 'text', 'col' => 'full', 'placeholder' => 'distributor@contoh.com', 'help' => 'Penerima surat permohonan produk jual yang sudah selesai. Lebih dari satu: pisahkan dengan koma.',
				'rules' => array('trim', 'max_length[255]', array('valid_email_list', array($this, 'valid_email_list')))),
		);
	}

	public function rows($region)
	{
		return array_map(array($this, '_row'), $this->master_model->cities_with_usage());
	}

	protected function _row(array $c)
	{
		$provinsi = $c['provinsi'] ?: '— belum diisi';
		return array(
			'id'      => (int) $c['id'],
			'cells'   => array('nama' => $c['nama_kota'], 'kode' => $c['kode_kota'], 'provinsi' => $provinsi, 'distributor' => $c['email_distributor'] ?: '— belum diisi', 'toko' => (int) $c['n_toko'], 'ba' => (int) $c['n_ba']),
			'filters' => array('provinsi' => $provinsi),
			'fill'    => array('id' => (int) $c['id'], 'nama_kota' => $c['nama_kota'], 'kode_kota' => $c['kode_kota'], 'provinsi_kode' => (string) $c['provinsi_kode'], 'email_distributor' => $c['email_distributor']),
			'name'    => $c['nama_kota'],
			'lock'    => $c['n_toko'] > 0 ? 'Kota ini masih dipakai '.$c['n_toko'].' toko.' : NULL,
		);
	}

	public function save($id, array $input)
	{
		$this->_ensure_unique(array('kode_kota' => strtoupper($input['kode_kota'])), $id, 'Kode kota sudah dipakai.');
		$this->master_model->save_city($id, $input);
	}

	public function export($region)
	{
		$rows = array_map(function ($c) {
			return array($c['nama_kota'], $c['kode_kota'], (string) $c['provinsi'], (string) $c['email_distributor'], $c['n_toko'], $c['n_ba']);
		}, $this->master_model->cities_with_usage());
		return array('kota', array('Kota', 'Kode', 'Provinsi', 'Email Distributor', 'Jumlah Toko', 'Jumlah BA'), $rows);
	}

	/* Aturan form_validation (callable) */

	public function valid_province($kode)
	{
		if (isset($this->area_model->provinces()[$kode])) return TRUE;
		$this->form_validation->set_message('valid_province', 'Pilih provinsi dari daftar.');
		return FALSE;
	}

	/** Daftar email dipisah koma/titik koma — boleh kosong */
	public function valid_email_list($value)
	{
		foreach (preg_split('/[\s,;]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY) as $email)
		{
			if (filter_var($email, FILTER_VALIDATE_EMAIL)) continue;
			$this->form_validation->set_message('valid_email_list', 'Alamat email tidak valid: '.$email);
			return FALSE;
		}
		return TRUE;
	}
}

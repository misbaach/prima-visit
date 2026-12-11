<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Primaderma Center / PDC (migrasi 068, docs/RANCANGAN-PDC.md): satu toko ber-unit 'pdc' + akun berperan PDC (Role::PDC).
 * Toko PDC tidak muncul di daftar toko lapangan (Master_model::_stores_query) dan status aktifnya tidak dihitung dari
 * penugasan BA (Store_ba_model::REFRESH_SQL).
 *
 * @property Master_model $master_model
 */
class Pdc_model extends MY_Model {

	/** @return array store (toko PDC | NULL), team (akun PDC) */
	/** @return array store, team, jubelio (status sinkron penjualan POS, migrasi 069) */
	public function overview()
	{
		$this->load->model('jubelio_sync_model');
		return array('store' => $this->store(), 'team' => $this->team(), 'jubelio' => $this->jubelio_sync_model->status());
	}

	/** @return array|NULL toko PDC + nama kota & retailer */
	public function store()
	{
		return $this->db->select('s.*, c.nama_kota, r.nama_retailer')->from('stores s')->join('cities c', 'c.id = s.kota_id')
			->join('retailers r', 'r.id = s.retailer_id')->where('s.unit', self::UNIT_PDC)->order_by('s.id')->limit(1)
			->get()->row_array() ?: NULL;
	}

	/** @return array akun berperan PDC: aktif dulu, lalu Admin PDC, Supervisor PDC, BA PDC, lalu nama */
	public function team()
	{
		$order = "FIELD(r.kode, '".implode("', '", array_reverse(Role::PDC))."')";
		return $this->db->select('u.id, u.nama_lengkap, u.email, u.status_aktif, r.kode AS role, r.nama_role')->from('users u')
			->join('roles r', 'r.id = u.role_id')->where_in('r.kode', Role::PDC)
			->order_by('u.status_aktif DESC, '.$order.', u.nama_lengkap', '', FALSE)->get()->result_array();
	}

	/**
	 * Buat atau ubah toko PDC (hanya satu). Selalu aktif: tidak bergantung pada penugasan BA lapangan.
	 * @param array $input nama_toko, kode, kota_id, retailer_id, alamat (sudah divalidasi Pdc::simpan_toko)
	 * @return bool TRUE bila toko baru dibuat
	 */
	public function save_store(array $input)
	{
		$this->load->model('master_model');
		$city     = $this->master_model->exists('cities', $input['kota_id']);
		$retailer = $this->master_model->exists('retailers', $input['retailer_id']);
		if ( ! $city || ! $retailer) throw new Domain_exception('Kota atau retailer tidak ditemukan.');
		$row = array('nama_toko' => nama_besar($input['nama_toko']), 'kode' => trim($input['kode']), 'kota_id' => (int) $input['kota_id'],
			'retailer_id' => (int) $input['retailer_id'], 'status_aktif' => 1,
			'alamat' => isset($input['alamat']) ? trim((string) $input['alamat']) : '');
		$store = $this->store();
		if ($store) $this->db->where('id', (int) $store['id'])->update('stores', $row);
		else $this->db->insert('stores', $row + array('unit' => self::UNIT_PDC));
		return ! $store;
	}
}

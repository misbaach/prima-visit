<?php

defined('BASEPATH') OR exit('No direct script access allowed');

class Master_model extends MY_Model {

	const DELETE_BLOCKERS = array(
		'cities'    => array(array('stores', 'kota_id', 'toko'), array('users', 'kota_id', 'pengguna')),
		'retailers' => array(array('stores', 'retailer_id', 'toko')),
		'stores'    => array(
			array('visits', 'store_id', 'LogBook'),
			array('customers', 'bergabung_store_id', 'customer'),
			array('stock_movements', 'store_id', 'riwayat stok'),
			array('stock_requests', 'store_id', 'surat permohonan'),
			array('tl_visits', 'store_id', 'kunjungan Team Leader'),
		),
		'products'  => array(
			array('logbook_items', 'produk_id', 'item LogBook'),
			array('stock_movements', 'produk_id', 'riwayat stok'),
			array('stock_request_items', 'produk_id', 'surat permohonan'),
			array('skin_analysis_products', 'produk_id', 'analisis kulit'),
			array('tl_stocks', 'produk_id', 'stok TL'),
			array('tl_shipment_items', 'produk_id', 'kiriman TL'),
		),
	);

	public function cities()
	{
		$this->where_kota('id');
		return $this->_index($this->db->order_by('nama_kota')->get('cities')->result_array());
	}

	public function cities_with_usage()
	{
		$stores = '(SELECT COUNT(*) FROM stores s WHERE s.kota_id = c.id)';
		$bas    = "(SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.kode = '".Role::BA."'
			AND (u.kota_id = c.id OR u.id IN (SELECT user_id FROM user_cities WHERE kota_id = c.id)))";
		return $this->db->select("c.*, wp.nama AS provinsi, $stores AS n_toko, $bas AS n_ba", FALSE)->from('cities c')
			->join('wil_provinsi wp', 'wp.kode = c.provinsi_kode', 'left')->order_by('c.nama_kota')->get()->result_array();
	}

	public function save_city($id, array $data)
	{
		$raw    = isset($data['email_distributor']) ? (string) $data['email_distributor'] : '';
		$emails = preg_split('/[\s,;]+/', $raw, -1, PREG_SPLIT_NO_EMPTY);
		return $this->_save('cities', $id, array(
			'nama_kota' => trim($data['nama_kota']), 'kode_kota' => strtoupper(trim($data['kode_kota'])),
			'provinsi_kode' => ! empty($data['provinsi_kode']) ? (string) $data['provinsi_kode'] : NULL,
			'email_distributor' => $emails ? implode(', ', array_unique($emails)) : NULL));
	}

	public function retailers($active_only = FALSE)
	{
		if ($active_only) $this->db->where('status_aktif', 1);
		return $this->_index($this->db->order_by('nama_retailer')->get('retailers')->result_array());
	}

	public function retailers_with_usage()
	{
		return $this->db->select('r.*, (SELECT COUNT(*) FROM stores s WHERE s.retailer_id = r.id) AS n_toko', FALSE)
			->from('retailers r')->order_by('r.nama_retailer')->get()->result_array();
	}

	public function save_retailer($id, array $data)
	{
		return $this->_save('retailers', $id,
			array('nama_retailer' => trim($data['nama_retailer']), 'status_aktif' => empty($data['status_aktif']) ? 0 : 1));
	}

	public function stores($active_only = FALSE, $kota_id = NULL)
	{
		$this->_stores_query($active_only, $kota_id);
		return $this->_index($this->db->order_by('c.nama_kota, s.nama_toko')->get()->result_array());
	}

	public function store($id)
	{
		$this->_stores_query(FALSE, NULL)->where('s.id', (int) $id);
		$rows = $this->_index($this->db->get()->result_array());
		return $rows ? current($rows) : NULL;
	}

	protected function _stores_query($active_only, $kota_id)
	{
		$this->db->select('s.*, c.nama_kota, r.nama_retailer')->from('stores s')
			->join('cities c', 'c.id = s.kota_id')->join('retailers r', 'r.id = s.retailer_id')
			->where('s.unit', self::UNIT_FIELD);   // toko Primaderma Center hanya di modul PDC (migrasi 068)
		if ($active_only) $this->db->where('s.status_aktif', 1);
		if ($kota_id) $this->db->where_in('s.kota_id', array_map('intval', (array) $kota_id));   // satu kota atau beberapa (BA multi-kota)
		return $this->where_kota('s.kota_id');
	}

	/** @return array id => toko AKTIF yang ditugaskan ke BA ini (Penugasan BA, migrasi 066) */
	public function stores_of_ba($user_id)
	{
		$this->_stores_query(TRUE, NULL)->join('store_ba sb', 'sb.store_id = s.id')->where('sb.user_id', (int) $user_id);
		return $this->_index($this->db->order_by('c.nama_kota, s.nama_toko')->get()->result_array());
	}

	/** @return array id => toko yang boleh dikunjungi TL: semua toko di wilayahnya (termasuk yang belum ada BA) kecuali ditutup pabrik */
	public function visitable_stores()
	{
		$this->_stores_query(FALSE, NULL)->where('COALESCE(s.aktif_pabrik, 1) = 1', NULL, FALSE);
		return $this->_index($this->db->order_by('c.nama_kota, s.nama_toko')->get()->result_array());
	}

	public function visitable_store($id)
	{
		$this->where_kota('kota_id')->where('unit', self::UNIT_FIELD)->where('COALESCE(aktif_pabrik, 1) = 1', NULL, FALSE);
		return $this->db->get_where('stores', array('id' => (int) $id))->row_array();
	}

	public function active_store($id)
	{
		$this->where_kota('kota_id');
		return $this->db->get_where('stores', array('id' => (int) $id, 'status_aktif' => 1, 'unit' => self::UNIT_FIELD))->row_array();
	}

	/** Status aktif tidak diisi dari form: dihitung dari penugasan BA (Store_ba_model::refresh); toko baru = nonaktif sampai ada BA */
	public function save_store($id, array $data)
	{
		$row = array(
			'nama_toko'   => nama_besar($data['nama_toko']),
			'kode'        => trim($data['kode']),
			'kota_id'     => (int) $data['kota_id'],
			'retailer_id' => (int) $data['retailer_id'],
			'alamat'      => isset($data['alamat']) ? trim((string) $data['alamat']) : '',
		);
		return $this->_save('stores', $id, $id ? $row : $row + array('status_aktif' => 0));
	}

	public function products($jenis = NULL, $active_only = FALSE)
	{
		if ($jenis) $this->db->where_in('jenis', (array) $jenis);
		if ($active_only) $this->db->where('status_aktif', 1);
		$rows = $this->db->order_by("FIELD(jenis, 'Jual', 'Tester', 'Sample'), kode_barang", '', FALSE)->get('products')->result_array();
		return $this->_index(array_map(function ($p) { $p['batas_stok_minimum'] = (int) $p['batas_stok_minimum']; return $p; }, $rows));
	}

	public function active_product($id, $jenis = NULL)
	{
		$where = array('id' => (int) $id, 'status_aktif' => 1);
		if ($jenis) $where['jenis'] = $jenis;
		return $this->db->get_where('products', $where)->row_array();
	}

	public function save_product($id, array $data)
	{
		$price = isset($data['harga']) ? preg_replace('/\D/', '', $data['harga']) : '';
		$row   = array(
			'kode_barang'        => strtoupper(trim($data['kode_barang'])),
			'nama_produk'        => trim($data['nama_produk']),
			'jenis'              => $data['jenis'],
			'produk_jual_id'     => isset($data['produk_jual_id']) ? $data['produk_jual_id'] : NULL,   // Sample/Tester (migrasi 107)
			'satuan'             => $data['satuan'],
			'harga'              => $price !== '' ? (int) $price : NULL,
			'batas_stok_minimum' => (int) $data['batas_stok_minimum'],
			'status_aktif'       => empty($data['status_aktif']) ? 0 : 1,
		);
		if (isset($data['batas_stok_tl']) && $data['batas_stok_tl'] !== ''){   // tidak dikirim: nilai lama / bawaan DB 20
			$row['batas_stok_tl'] = (int) $data['batas_stok_tl'];
		}
		return $this->_save('products', $id, $row);
	}

	/** @return string|NULL */
	public function delete_blocker($table, $id)
	{
		foreach (self::DELETE_BLOCKERS[$table] as list($user_table, $column, $label)){
			$count = $this->db->where($column, (int) $id)->count_all_results($user_table);
			$advice = $table === 'cities' ? 'Pindahkan datanya terlebih dahulu.' : 'Nonaktifkan saja agar riwayat tetap utuh.';
			if ($count > 0) return 'Masih dipakai '.$count.' '.$label.'. '.$advice;
		}
		return NULL;
	}

	public function delete($table, $id)
	{
		return $this->db->where('id', (int) $id)->delete($table);
	}

	public function exists($table, $id)
	{
		return $this->db->where('id', (int) $id)->count_all_results($table) > 0;
	}

	/** @param array */
	public function is_taken($table, array $field, $except_id = NULL)
	{
		$this->db->where($field);
		if ($except_id) $this->db->where('id !=', (int) $except_id);
		return $this->db->count_all_results($table) > 0;
	}

	/** @return int */
	protected function _save($table, $id, array $row)
	{
		if ( ! $id){
			$this->db->insert($table, $row);
			return (int) $this->db->insert_id();
		}
		$this->db->where('id', (int) $id)->update($table, $row);
		return (int) $id;
	}

	protected function _index(array $rows)
	{
		$indexed = array();
		foreach ($rows as $row){
			foreach (array('id', 'kota_id', 'retailer_id') as $key){
				if (isset($row[$key])) $row[$key] = (int) $row[$key];
			}
			if (isset($row['status_aktif'])) $row['status_aktif'] = (bool) $row['status_aktif'];
			$indexed[$row['id']] = $row;
		}
		return $indexed;
	}
}

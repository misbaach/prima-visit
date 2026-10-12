<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Data master: kota, retailer, toko, produk (query & simpan), dibatasi wilayah pengguna bila relevan.
 * Halaman CRUD tiap jenis ada di models/master/*_entity.php.
 */
class Master_model extends MY_Model {

	/** Data lain yang menghalangi penghapusan: tabel => list(tabel pemakai, kolom, label) */
	const DELETE_BLOCKERS = array(
		'cities'    => array(array('stores', 'kota_id', 'toko'), array('users', 'kota_id', 'pengguna')),
		'retailers' => array(array('stores', 'retailer_id', 'toko')),
		'stores'    => array(array('schedules', 'store_id', 'jadwal'), array('stock_movements', 'store_id', 'riwayat stok'), array('stock_requests', 'store_id', 'surat permohonan')),
		'products'  => array(array('logbook_items', 'produk_id', 'item LogBook'), array('stock_movements', 'produk_id', 'riwayat stok'), array('stock_request_items', 'produk_id', 'surat permohonan')),
	);

	/* ------------------------------------------------------------------
	 * Kota & retailer
	 * ------------------------------------------------------------------ */

	/** Kota di wilayah pengguna, id => baris */
	public function cities()
	{
		$this->where_kota('id');
		return $this->_index($this->db->order_by('nama_kota')->get('cities')->result_array());
	}

	/** Semua kota + nama provinsi, jumlah toko & BA */
	public function cities_with_usage()
	{
		$stores = '(SELECT COUNT(*) FROM stores s WHERE s.kota_id = c.id)';
		$bas    = "(SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE u.kota_id = c.id AND r.kode = 'ba')";
		return $this->db->select("c.*, wp.nama AS provinsi, $stores AS n_toko, $bas AS n_ba", FALSE)->from('cities c')
			->join('wil_provinsi wp', 'wp.kode = c.provinsi_kode', 'left')->order_by('c.nama_kota')->get()->result_array();
	}

	/** Kota dalam satu provinsi (wilayah Admin Wilayah) — tanpa batas wilayah */
	public function cities_in_province($kode)
	{
		return $this->db->select('id, nama_kota')->where('provinsi_kode', (string) $kode)->order_by('nama_kota')->get('cities')->result_array();
	}

	public function save_city($id, array $data)
	{
		$emails = preg_split('/[\s,;]+/', isset($data['email_distributor']) ? (string) $data['email_distributor'] : '', -1, PREG_SPLIT_NO_EMPTY);
		return $this->_save('cities', $id, array('nama_kota' => trim($data['nama_kota']), 'kode_kota' => strtoupper(trim($data['kode_kota'])),
			'provinsi_kode' => ! empty($data['provinsi_kode']) ? (string) $data['provinsi_kode'] : NULL,
			'email_distributor' => $emails ? implode(', ', array_unique($emails)) : NULL));
	}

	public function retailers($active_only = FALSE)
	{
		if ($active_only) $this->db->where('status_aktif', 1);
		return $this->_index($this->db->order_by('nama_retailer')->get('retailers')->result_array());
	}

	/** Semua retailer + jumlah toko */
	public function retailers_with_usage()
	{
		return $this->db->select('r.*, (SELECT COUNT(*) FROM stores s WHERE s.retailer_id = r.id) AS n_toko', FALSE)
			->from('retailers r')->order_by('r.nama_retailer')->get()->result_array();
	}

	public function save_retailer($id, array $data)
	{
		return $this->_save('retailers', $id, array('nama_retailer' => trim($data['nama_retailer']), 'status_aktif' => empty($data['status_aktif']) ? 0 : 1));
	}

	/* ------------------------------------------------------------------
	 * Toko
	 * ------------------------------------------------------------------ */

	/** Toko di wilayah pengguna (+ nama kota & retailer), id => baris */
	public function stores($active_only = FALSE, $kota_id = NULL)
	{
		$this->_stores_query($active_only, $kota_id);
		return $this->_index($this->db->order_by('c.nama_kota, s.nama_toko')->get()->result_array());
	}

	/** Satu toko di wilayah pengguna (aktif/nonaktif); NULL bila tidak ada */
	public function store($id)
	{
		$this->_stores_query(FALSE, NULL)->where('s.id', (int) $id);
		$rows = $this->_index($this->db->get()->result_array());
		return $rows ? current($rows) : NULL;
	}

	protected function _stores_query($active_only, $kota_id)
	{
		$this->db->select('s.*, c.nama_kota, r.nama_retailer')->from('stores s')->join('cities c', 'c.id = s.kota_id')->join('retailers r', 'r.id = s.retailer_id');
		if ($active_only) $this->db->where('s.status_aktif', 1);
		if ($kota_id) $this->db->where('s.kota_id', (int) $kota_id);
		return $this->where_kota('s.kota_id');
	}

	/** Toko aktif di wilayah pengguna; NULL bila tidak ada / nonaktif / di luar wilayah */
	public function active_store($id)
	{
		$this->where_kota('kota_id');
		return $this->db->get_where('stores', array('id' => (int) $id, 'status_aktif' => 1))->row_array();
	}

	public function save_store($id, array $data)
	{
		return $this->_save('stores', $id, array(
			'nama_toko'    => trim($data['nama_toko']),
			'kode'         => trim($data['kode']),
			'kota_id'      => (int) $data['kota_id'],
			'retailer_id'  => (int) $data['retailer_id'],
			'alamat'       => isset($data['alamat']) ? trim((string) $data['alamat']) : '',
			'status_aktif' => empty($data['status_aktif']) ? 0 : 1,
		));
	}

	/* ------------------------------------------------------------------
	 * Produk
	 * ------------------------------------------------------------------ */

	/** Produk (opsional: jenis tertentu / aktif saja), urut jenis lalu kode; id => baris */
	public function products($jenis = NULL, $active_only = FALSE)
	{
		if ($jenis) $this->db->where_in('jenis', (array) $jenis);
		if ($active_only) $this->db->where('status_aktif', 1);
		$rows = $this->db->order_by("FIELD(jenis, 'Jual', 'Tester', 'Sample'), kode_barang", '', FALSE)->get('products')->result_array();
		return $this->_index(array_map(function ($p) { $p['batas_stok_minimum'] = (int) $p['batas_stok_minimum']; return $p; }, $rows));
	}

	/** Produk aktif (opsional: jenis tertentu); NULL bila tidak ada */
	public function active_product($id, $jenis = NULL)
	{
		$where = array('id' => (int) $id, 'status_aktif' => 1);
		if ($jenis) $where['jenis'] = $jenis;
		return $this->db->get_where('products', $where)->row_array();
	}

	public function save_product($id, array $data)
	{
		$price = isset($data['harga']) ? preg_replace('/\D/', '', $data['harga']) : '';
		return $this->_save('products', $id, array(
			'kode_barang'        => strtoupper(trim($data['kode_barang'])),
			'nama_produk'        => trim($data['nama_produk']),
			'jenis'              => $data['jenis'],
			'satuan'             => $data['satuan'],
			'harga'              => $price !== '' ? (int) $price : NULL,
			'batas_stok_minimum' => (int) $data['batas_stok_minimum'],
			'status_aktif'       => empty($data['status_aktif']) ? 0 : 1,
		));
	}

	/* ------------------------------------------------------------------
	 * Umum
	 * ------------------------------------------------------------------ */

	/** @return string|NULL alasan data tidak boleh dihapus (masih dipakai data lain) */
	public function delete_blocker($table, $id)
	{
		foreach (self::DELETE_BLOCKERS[$table] as list($user_table, $column, $label))
		{
			$count = $this->db->where($column, (int) $id)->count_all_results($user_table);
			if ($count > 0) return 'Masih dipakai '.$count.' '.$label.'. '.($table === 'cities' ? 'Pindahkan datanya terlebih dahulu.' : 'Nonaktifkan saja agar riwayat tetap utuh.');
		}
		return NULL;
	}

	public function delete($table, $id)
	{
		if ($table === 'stores') $this->db->where('store_id', (int) $id)->delete('kpi_targets'); // target ikut hilang bersama tokonya
		return $this->db->where('id', (int) $id)->delete($table);
	}

	public function exists($table, $id)
	{
		return $this->db->where('id', (int) $id)->count_all_results($table) > 0;
	}

	/** Nilai kolom sudah dipakai baris lain? @param array $field kolom => nilai */
	public function is_taken($table, array $field, $except_id = NULL)
	{
		$this->db->where($field);
		if ($except_id) $this->db->where('id !=', (int) $except_id);
		return $this->db->count_all_results($table) > 0;
	}

	/** Insert ($id kosong) atau update; @return int id */
	protected function _save($table, $id, array $row)
	{
		if ( ! $id)
		{
			$this->db->insert($table, $row);
			return (int) $this->db->insert_id();
		}
		$this->db->where('id', (int) $id)->update($table, $row);
		return (int) $id;
	}

	/** Baris → id => baris (id, kota_id, retailer_id bertipe int; status_aktif bool) */
	protected function _index(array $rows)
	{
		$indexed = array();
		foreach ($rows as $row)
		{
			foreach (array('id', 'kota_id', 'retailer_id') as $key)
			{
				if (isset($row[$key])) $row[$key] = (int) $row[$key];
			}
			if (isset($row['status_aktif'])) $row['status_aktif'] = (bool) $row['status_aktif'];
			$indexed[$row['id']] = $row;
		}
		return $indexed;
	}
}

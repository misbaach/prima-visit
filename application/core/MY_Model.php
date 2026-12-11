<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'core/Domain_exception.php';
require_once APPPATH.'core/Role.php';
require_once APPPATH.'core/Region_scope.php';

class MY_Model extends CI_Model {

	// Agregat dari ringkasan item yang disimpan di tiap LogBook (migrasi 031) — tanpa join logbook_items; alias tabel LogBook = l
	const SQL_SOLD_UNITS      = 'COALESCE(SUM(l.terjual), 0)';
	const SQL_SALES_VALUE     = 'COALESCE(SUM(l.nilai), 0)';
	const SQL_SAMPLE_UNITS    = 'COALESCE(SUM(l.sample), 0)';
	const SQL_TESTER_COUNT    = 'COALESCE(SUM(l.tester), 0)';
	const SQL_BUYING_LOGBOOKS = 'COALESCE(SUM(l.membeli), 0)';

	/** stores.unit (migrasi 068): toko retail lapangan vs Primaderma Center — daftar toko lapangan hanya UNIT_FIELD */
	const UNIT_FIELD = 'lapangan';
	const UNIT_PDC   = 'pdc';

	/** @var int[]|NULL */
	protected static $wilayah = NULL;
	/** Customer yang hanya pernah ada di Primaderma Center ikut tampil (migrasi 069): hanya Admin — fail-closed */
	protected static $pdc_visible = FALSE;

	public static function set_pdc_visible($visible)
	{
		self::$pdc_visible = (bool) $visible;
	}

	public static function pdc_visible()
	{
		return self::$pdc_visible;
	}

	/** @param int|int[]|NULL $kota_ids */
	public static function set_wilayah($kota_ids)
	{
		if ($kota_ids === NULL)
		{
			self::$wilayah = NULL;
			return;
		}
		self::$wilayah = array_values(array_unique(array_filter(array_map('intval', (array) $kota_ids))));
	}

	/** @return int[]|NULL */
	public static function wilayah()
	{
		return self::$wilayah;
	}

	public static function within($kota_ids, callable $work)
	{
		$previous = self::$wilayah;
		self::set_wilayah($kota_ids);
		try{
			return $work();
		}
		finally{
			self::$wilayah = $previous;
		}
	}

	protected static function _in()
	{
		return self::$wilayah ? implode(',', self::$wilayah) : '0';
	}

	protected function where_kota($col)
	{
		if (self::$wilayah !== NULL) $this->db->where($col.' IN ('.self::_in().')', NULL, FALSE);
		return $this->db;
	}

	protected function where_store($col)
	{
		if (self::$wilayah !== NULL) $this->db->where($col.' IN (SELECT id FROM stores WHERE kota_id IN ('.self::_in().'))', NULL, FALSE);
		return $this->db;
	}

	/** Team Leader yang memegang minimal satu kota di wilayah aktif (user_cities, migrasi 042) */
	protected function where_tl($col)
	{
		if (self::$wilayah !== NULL) $this->db->where($col.' IN (SELECT user_id FROM user_cities WHERE kota_id IN ('.self::_in().'))', NULL, FALSE);
		return $this->db;
	}

	/** BA yang memegang minimal satu kota di wilayah aktif: kota utama atau user_cities (BA multi-kota, migrasi 065) */
	protected function where_ba($col)
	{
		if (self::$wilayah !== NULL) $this->db->where('('.self::user_in_cities_sql($col, self::_in()).')', NULL, FALSE);
		return $this->db;
	}

	/** @param string $cities id kota (angka, dipisah koma) — kondisi SQL "akun memegang salah satu kota ini" */
	public static function user_in_cities_sql($col, $cities)
	{
		return $col.' IN (SELECT id FROM users WHERE kota_id IN ('.$cities.'))
			OR '.$col.' IN (SELECT user_id FROM user_cities WHERE kota_id IN ('.$cities.'))';
	}

	protected function _transaction(callable $work, $failure = 'Gagal menyimpan data. Silakan coba lagi.')
	{
		$this->db->trans_begin();
		try{
			$result = $work();
		}
		catch (Throwable $e){
			$this->db->trans_rollback();
			throw $e;
		}
		return $this->_commit($result, $failure);
	}

	protected function _commit($result, $failure)
	{
		if ($this->db->trans_status() === FALSE){
			$this->db->trans_rollback();
			throw new Domain_exception($failure);
		}
		$this->db->trans_commit();
		return $result;
	}

	protected function _where_ids($column, array $ids)
	{
		$ids = array_map('intval', $ids) ?: array(0);
		return $this->db->where($column.' IN ('.implode(',', $ids).')', NULL, FALSE);
	}

	protected function _insert_ignore($table, array $row)
	{
		return $this->db->query(preg_replace('/^INSERT/', 'INSERT IGNORE', $this->db->insert_string($table, $row)));
	}

	protected function _get_for_update($table)
	{
		return $this->db->query($this->db->get_compiled_select($table).' FOR UPDATE')->row_array();
	}
}

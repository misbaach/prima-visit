<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'core/Domain_exception.php';

/**
 * Batas wilayah data: daftar kota yang boleh dilihat pengguna (NULL = semua).
 * Team Leader / Manager Retail berkota: satu kota. Admin Wilayah: semua kota di provinsinya.
 * Daftar kosong = belum punya wilayah → tidak melihat data apa pun.
 */
class MY_Model extends CI_Model {

	/*
	 * Agregat item LogBook untuk laporan, target & performa (alias tabel: li = logbook_items, l = logbooks, p = products).
	 * Nilai penjualan memakai harga saat transaksi; data lama tanpa salinan harga memakai harga produk sekarang.
	 */
	const SQL_SOLD_UNITS      = "COALESCE(SUM(CASE WHEN li.jenis_item = 'Purchase' THEN li.jumlah END), 0)";
	const SQL_SALES_VALUE     = "COALESCE(SUM(CASE WHEN li.jenis_item = 'Purchase' THEN li.jumlah * COALESCE(li.harga_satuan, p.harga, 0) END), 0)";
	const SQL_SAMPLE_UNITS    = "COALESCE(SUM(CASE WHEN li.jenis_item = 'Sample' THEN li.jumlah END), 0)";
	const SQL_TESTER_COUNT    = "COUNT(CASE WHEN li.jenis_item = 'Tester' THEN 1 END)";
	const SQL_BUYING_LOGBOOKS = "COUNT(DISTINCT CASE WHEN li.jenis_item = 'Purchase' THEN l.id END)";

	/** @var int[]|NULL */
	protected static $wilayah = NULL;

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

	/** Daftar id kota untuk SQL "IN (...)"; 0 bila kosong (tidak cocok dengan kota mana pun) */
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

	protected function where_ba($col)
	{
		if (self::$wilayah !== NULL) $this->db->where($col.' IN (SELECT id FROM users WHERE kota_id IN ('.self::_in().'))', NULL, FALSE);
		return $this->db;
	}

	/**
	 * Jalankan $work dalam satu transaksi. Exception apa pun → rollback lalu diteruskan;
	 * query gagal → rollback + Domain_exception($failure). Mengembalikan hasil $work.
	 */
	protected function _transaction(callable $work, $failure = 'Gagal menyimpan data. Silakan coba lagi.')
	{
		$this->db->trans_begin();
		try
		{
			$result = $work();
		}
		catch (Throwable $e)
		{
			$this->db->trans_rollback();
			throw $e;
		}
		return $this->_commit($result, $failure);
	}

	protected function _commit($result, $failure)
	{
		if ($this->db->trans_status() === FALSE)
		{
			$this->db->trans_rollback();
			throw new Domain_exception($failure);
		}
		$this->db->trans_commit();
		return $result;
	}

	/**
	 * WHERE kolom IN (id, ...) untuk daftar id panjang (mis. ekspor ribuan LogBook). Id dijadikan angka sehingga aman
	 * dipasang langsung — pemrosesan identifier Query Builder CI3 memakai regex yang gagal untuk daftar sangat panjang.
	 */
	protected function _where_ids($column, array $ids)
	{
		$ids = array_map('intval', $ids) ?: array(0);
		return $this->db->where($column.' IN ('.implode(',', $ids).')', NULL, FALSE);
	}

	/** INSERT IGNORE (baris yang bentrok dengan kunci unik dilewati) — Query Builder CodeIgniter 3 belum punya insert_ignore */
	protected function _insert_ignore($table, array $row)
	{
		return $this->db->query(preg_replace('/^INSERT/', 'INSERT IGNORE', $this->db->insert_string($table, $row)));
	}

	/** Satu baris dari Query Builder yang sedang disusun, dikunci sampai transaksi selesai (QB CodeIgniter 3 belum punya FOR UPDATE) */
	protected function _get_for_update($table)
	{
		return $this->db->query($this->db->get_compiled_select($table).' FOR UPDATE')->row_array();
	}
}

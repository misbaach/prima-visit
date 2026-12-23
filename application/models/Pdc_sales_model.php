<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Sales_period.php';

/**
 * Penjualan Primaderma Center (/pdc/penjualan, migrasi 073) dari transaksi POS Jubelio (jubelio_orders, migrasi 069).
 * Semua order Jubelio yang disimpan = POS Primaderma Center (marketplace tidak ditarik), jadi tidak ada filter toko/wilayah.
 * Nilai = grand_total order; barang = kode & nama Jubelio (katalog PDC, tidak ditautkan ke Master Produk retail).
 */
class Pdc_sales_model extends MY_Model {

	const PER_PAGE  = 20;
	const TOP_ITEMS = 5;
	const TOP_BUYERS = 5;

	/** @return array omzet, transaksi, customer (unik), baru (order PDC pertamanya di periode ini), umum (transaksi tanpa customer) */
	public function totals($dari, $sampai)
	{
		$r = $this->_orders_in($dari, $sampai)->select('COALESCE(SUM(o.grand_total), 0) omzet, COUNT(*) transaksi,
			COUNT(DISTINCT o.customer_id) customer, COALESCE(SUM(o.customer_id IS NULL), 0) umum', FALSE)->get()->row_array();
		$first = $this->db->select('o.customer_id, MIN(o.tanggal) pertama', FALSE)->from('jubelio_orders o')
			->where('o.customer_id IS NOT NULL')->group_by('o.customer_id')->get_compiled_select();
		$baru  = $this->db->query('SELECT COUNT(*) n FROM ('.$first.') f WHERE f.pertama BETWEEN ? AND ?', self::_bounds($dari, $sampai))
			->row('n');
		return array('omzet' => (float) $r['omzet'], 'transaksi' => (int) $r['transaksi'], 'customer' => (int) $r['customer'],
			'baru' => (int) $baru, 'umum' => (int) $r['umum']);
	}

	/** @return string|NULL waktu transaksi POS terakhir yang tersimpan (subjudul halaman Penjualan) */
	public function last_order()
	{
		return $this->db->select_max('tanggal')->get('jubelio_orders')->row('tanggal');
	}

	/**
	 * @param string $grain 'hari' | 'bulan' (Sales_period)
	 * @return array<string, float> omzet per tanggal / bulan, termasuk yang kosong
	 */
	public function trend($dari, $sampai, $grain)
	{
		$key  = $grain === 'hari' ? 'DATE(o.tanggal)' : "DATE_FORMAT(o.tanggal, '%Y-%m')";
		$axis = $grain === 'hari' ? date_range($dari, $sampai) : Sales_period::months($dari, $sampai);
		$rows = $this->_orders_in($dari, $sampai)->select($key.' k, SUM(o.grand_total) omzet', FALSE)->group_by('k')->get()->result_array();
		return array_map('floatval', array_merge(array_fill_keys($axis, 0), array_column($rows, 'omzet', 'k')));
	}

	/** @return array<string, array> Y-m => omzet, transaksi — termasuk bulan tanpa transaksi (grafik Beranda PDC) */
	public function monthly($dari, $sampai)
	{
		$rows = $this->_orders_in($dari, $sampai)->select("DATE_FORMAT(o.tanggal, '%Y-%m') k, SUM(o.grand_total) omzet, COUNT(*) n", FALSE)
			->group_by('k')->get()->result_array();
		$out  = array_fill_keys(Sales_period::months($dari, $sampai), array('omzet' => 0.0, 'transaksi' => 0));
		foreach ($rows as $r) $out[$r['k']] = array('omzet' => (float) $r['omzet'], 'transaksi' => (int) $r['n']);
		return $out;
	}

	/** @return array kode, nama, qty, nilai — barang dengan nilai terbesar (barang tanpa kode dikelompokkan per nama) */
	public function top_items($dari, $sampai)
	{
		return $this->_orders_in($dari, $sampai)->join('jubelio_order_items i', 'i.salesorder_id = o.salesorder_id')
			->select("i.kode_barang kode, MAX(i.nama_barang) nama, SUM(i.qty) qty, SUM(i.jumlah) nilai", FALSE)
			->group_by("i.kode_barang, IF(i.kode_barang = '', i.nama_barang, '')", FALSE)
			->order_by('nilai DESC, qty DESC, nama')->limit(self::TOP_ITEMS)->get()->result_array();
	}

	/** @return array id, nama, kode, transaksi, nilai — customer dengan belanja terbesar */
	public function top_buyers($dari, $sampai)
	{
		return $this->_orders_in($dari, $sampai)->join('customers c', 'c.id = o.customer_id')
			->select('c.id, c.nama_customer nama, c.kode, COUNT(*) transaksi, SUM(o.grand_total) nilai', FALSE)
			->group_by('c.id')->order_by('nilai DESC, transaksi DESC, c.nama_customer')->limit(self::TOP_BUYERS)->get()->result_array();
	}

	/** @return array satu halaman transaksi terbaru: id, no, tanggal, total, customer_id, nama, kode, items[] */
	public function orders($dari, $sampai, $offset)
	{
		$orders = $this->_orders_in($dari, $sampai)->join('customers c', 'c.id = o.customer_id', 'left')
			->select('o.salesorder_id id, o.salesorder_no no, o.tanggal, o.grand_total total, o.customer_id, o.nama_pembeli,
				c.nama_customer, c.kode')
			->order_by('o.tanggal DESC, o.salesorder_id DESC')->limit(self::PER_PAGE, (int) $offset)->get()->result_array();
		$items = $this->items_of(array_column($orders, 'id'));
		return array_map(function ($o) use ($items) {
			return $o + array('items' => isset($items[$o['id']]) ? $items[$o['id']] : array());
		}, $orders);
	}

	/** @return array baris Excel: satu baris per barang (order tanpa barang tetap satu baris), urut tanggal */
	public function export_rows($dari, $sampai)
	{
		return $this->_orders_in($dari, $sampai)->join('jubelio_order_items i', 'i.salesorder_id = o.salesorder_id', 'left')
			->join('customers c', 'c.id = o.customer_id', 'left')
			->select('o.tanggal, o.salesorder_no, c.kode, COALESCE(c.nama_customer, o.nama_pembeli) pembeli, o.grand_total,
				i.kode_barang, i.nama_barang, i.qty, i.harga, i.diskon, i.jumlah', FALSE)
			->order_by('o.tanggal, o.salesorder_id, i.id')->get()->result_array();
	}

	/** @return array<int, array> barang per order: kode_barang, nama_barang, qty, jumlah (juga Analitik tab Transaksi) */
	public function items_of(array $ids)
	{
		if ( ! $ids) return array();
		$rows = $this->db->select('salesorder_id, kode_barang, nama_barang, qty, jumlah')->where_in('salesorder_id', $ids)
			->order_by('id')->get('jubelio_order_items')->result_array();
		$by = array();
		foreach ($rows as $r) $by[$r['salesorder_id']][] = $r;
		return $by;
	}

	/** Query builder: order dengan tanggal transaksi di antara $dari & $sampai (termasuk seluruh hari $sampai) */
	protected function _orders_in($dari, $sampai)
	{
		list($from, $to) = self::_bounds($dari, $sampai);
		return $this->db->from('jubelio_orders o')->where('o.tanggal >=', $from)->where('o.tanggal <=', $to);
	}

	protected static function _bounds($dari, $sampai)
	{
		return array($dari.' 00:00:00', $sampai.' 23:59:59');
	}
}

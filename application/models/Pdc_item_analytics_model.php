<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Sales_period.php';

/**
 * Analitik barang Primaderma Center (/pdc/analitik, keputusan 23 Des 2026 — docs/keputusan/2026-12-23-analitik-pdc.md) dari barang
 * transaksi POS Jubelio (jubelio_order_items). Kunci barang = kode Jubelio; barang tanpa kode dikelompokkan per nama ("#nama").
 * - Nominal = jumlah baris barang (setelah diskon); kontribusi = bagian dari nominal semua barang periode itu.
 * - Pembeli ulang: dari pembeli periode ini (customer tertaut), berapa % yang membeli barang itu di ≥ 2 hari berbeda sampai akhir
 *   periode; jeda = rata-rata hari antar pembelian barang itu oleh customer yang sama.
 * - Melambat: periode sebelumnya terjual ≥ SLOW_MIN dan qty periode ini turun ≥ SLOW_DROP %.
 * - Sering dibeli bersama: pasangan barang dalam satu transaksi, minimal PAIR_MIN transaksi.
 */
class Pdc_item_analytics_model extends MY_Model {

	const KEY_SQL   = "IF(i.kode_barang = '', CONCAT('#', i.nama_barang), i.kode_barang)";
	const SORTS     = array('nilai' => 'Nominal', 'qty' => 'Qty keluar');
	const SLOW_MIN  = 3;
	const SLOW_DROP = 50;
	const PAIRS     = 10;
	const PAIR_MIN  = 2;
	const TOP       = 10;
	const NUMBERS   = array('qty', 'nilai', 'diskon', 'transaksi', 'pembeli');

	/**
	 * Tabel semua barang periode itu. @param string $sort kunci SORTS
	 * @return array rows (barang terjual + angka periode lalu, ulang, jeda), slow (melambat), totals, names (k => nama)
	 */
	public function board(array $p, $sort)
	{
		$now  = $this->items($p['dari'], $p['sampai']);
		$prev = $this->items($p['prev_dari'], $p['prev_sampai']);
		$rep  = $this->repeat($p['dari'], $p['sampai']);
		$rows = array();
		foreach ($now as $k => $r) {
			$rows[] = $r + self::_prev($prev, $k) + (isset($rep[$k]) ? $rep[$k] : array('ulang' => NULL, 'jeda' => NULL));
		}
		usort($rows, function ($a, $b) use ($sort) { return $b[$sort] <=> $a[$sort] ?: strcmp($a['nama'], $b['nama']); });
		return array('rows' => $rows, 'slow' => self::slowing($now, $prev), 'totals' => $this->totals($p['dari'], $p['sampai'], $now),
			'names' => array_column($now, 'nama', 'k'));
	}

	/** @return array<string, array> k => k, kode, nama, qty, nilai, diskon, transaksi, pembeli */
	public function items($dari, $sampai)
	{
		$rows = $this->_lines($dari, $sampai)->select(self::KEY_SQL.' k, MAX(i.kode_barang) kode, MAX(i.nama_barang) nama, SUM(i.qty) qty,
			SUM(i.jumlah) nilai, SUM(i.diskon) diskon, COUNT(DISTINCT o.salesorder_id) transaksi,
			COUNT(DISTINCT o.customer_id) pembeli', FALSE)->group_by('k')->get()->result_array();
		return array_column(array_map(array('Pdc_item_analytics_model', '_numbers'), $rows), NULL, 'k');
	}

	/** @return array qty, nilai, jenis (barang berbeda), transaksi (berisi barang), per_transaksi (rata-rata qty) */
	public function totals($dari, $sampai, array $items)
	{
		$orders = (int) $this->_lines($dari, $sampai)->select('COUNT(DISTINCT o.salesorder_id) n', FALSE)->get()->row('n');
		$qty    = array_sum(array_column($items, 'qty'));
		return array('qty' => $qty, 'nilai' => array_sum(array_column($items, 'nilai')), 'jenis' => count($items),
			'transaksi' => $orders, 'per_transaksi' => $orders ? $qty / $orders : 0);
	}

	/** @return array<string, array> k => ulang (% | NULL), jeda (hari | NULL) — lihat docblock kelas; $key = satu barang saja */
	public function repeat($dari, $sampai, $key = NULL)
	{
		$this->db->distinct()->select(self::KEY_SQL.' k, o.customer_id c, DATE(o.tanggal) d', FALSE)->from('jubelio_orders o')
			->join('jubelio_order_items i', 'i.salesorder_id = o.salesorder_id')->where('o.customer_id IS NOT NULL', NULL, FALSE)
			->where('o.tanggal <=', $sampai.' 23:59:59');
		if ($key !== NULL) $this->db->where(self::KEY_SQL.' = '.$this->db->escape($key), NULL, FALSE);
		return self::repeat_stats($this->db->order_by('d')->get()->result_array(), $dari);
	}

	/** @param array $rows k, c (customer), d (tanggal) urut tanggal @return array<string, array> k => ulang, jeda */
	public static function repeat_stats(array $rows, $dari)
	{
		$dates = array();
		foreach ($rows as $r) $dates[$r['k']][$r['c']][] = $r['d'];
		return array_map(function ($by) use ($dari) { return self::_repeat_item($by, $dari); }, $dates);
	}

	/** @return array barang melambat: k, kode, nama, qty, qty_lalu, turun (%) — turun terbesar dulu */
	public static function slowing(array $now, array $prev)
	{
		$out = array();
		foreach ($prev as $k => $p) {
			$qty = isset($now[$k]) ? $now[$k]['qty'] : 0.0;
			if ($p['qty'] < self::SLOW_MIN || $qty > $p['qty'] * (100 - self::SLOW_DROP) / 100) continue;
			$out[] = array('k' => $k, 'kode' => $p['kode'], 'nama' => $p['nama'], 'qty' => $qty, 'qty_lalu' => $p['qty'],
				'turun' => (int) round(($p['qty'] - $qty) * 100 / $p['qty']));
		}
		usort($out, function ($a, $b) { return $b['turun'] <=> $a['turun'] ?: $b['qty_lalu'] <=> $a['qty_lalu']; });
		return $out;
	}

	/**
	 * Pasangan barang dalam satu transaksi. $key = hanya pasangan barang itu (ka = $key).
	 * @return array ka, kb, n (transaksi berisi keduanya) — terbanyak dulu
	 */
	public function pairs($dari, $sampai, $key = NULL, $limit = self::PAIRS)
	{
		$basket = 'SELECT DISTINCT i.salesorder_id s, '.self::KEY_SQL.' k FROM jubelio_order_items i
			JOIN jubelio_orders o ON o.salesorder_id = i.salesorder_id WHERE o.tanggal BETWEEN ? AND ?';
		$on     = $key === NULL ? 'a.k < b.k' : 'a.k = ? AND b.k <> a.k';
		$bind   = array_merge(self::_bounds($dari, $sampai), self::_bounds($dari, $sampai), $key === NULL ? array() : array($key));
		return $this->db->query("SELECT a.k ka, b.k kb, COUNT(*) n FROM ($basket) a JOIN ($basket) b ON b.s = a.s AND $on
			GROUP BY ka, kb HAVING n >= ".self::PAIR_MIN.' ORDER BY n DESC, ka, kb LIMIT '.(int) $limit, $bind)->result_array();
	}

	/**
	 * @return array|NULL detail satu barang: item, prev, trend (qty & nilai), buyers, sellers, pairs, repeat, names;
	 *                    NULL = kunci tidak dikenal
	 */
	public function detail($key, array $p)
	{
		$name = $this->name_of($key);
		if ($name === NULL) return NULL;
		$now  = $this->items($p['dari'], $p['sampai']);
		$item = isset($now[$key]) ? $now[$key] : array('k' => $key, 'kode' => $key[0] === '#' ? '' : $key, 'nama' => $name)
			+ array_fill_keys(self::NUMBERS, 0);
		$rep  = $this->repeat($p['dari'], $p['sampai'], $key);
		return array('item' => $item, 'prev' => self::_prev($this->items($p['prev_dari'], $p['prev_sampai']), $key),
			'trend' => $this->trend($key, $p['dari'], $p['sampai'], $p['grain']), 'buyers' => $this->buyers($key, $p['dari'], $p['sampai']),
			'sellers' => $this->sellers($key, $p['dari'], $p['sampai']), 'pairs' => $this->pairs($p['dari'], $p['sampai'], $key, self::TOP),
			'repeat' => isset($rep[$key]) ? $rep[$key] : array('ulang' => NULL, 'jeda' => NULL),
			'names' => array_column($now, 'nama', 'k'));
	}

	/** @return string|NULL nama terakhir barang ini di semua transaksi (NULL = kunci tidak dikenal) */
	public function name_of($key)
	{
		$row = $this->db->select('i.nama_barang')->from('jubelio_order_items i')
			->where(self::KEY_SQL.' = '.$this->db->escape((string) $key), NULL, FALSE)->order_by('i.id', 'DESC')->limit(1)->get()->row();
		return $row ? $row->nama_barang : NULL;
	}

	/** @return array qty & nilai: [Y-m-d | Y-m => angka], termasuk hari / bulan kosong */
	public function trend($key, $dari, $sampai, $grain)
	{
		$col  = $grain === 'hari' ? 'DATE(o.tanggal)' : "DATE_FORMAT(o.tanggal, '%Y-%m')";
		$axis = array_fill_keys($grain === 'hari' ? date_range($dari, $sampai) : Sales_period::months($dari, $sampai), 0.0);
		$rows = $this->_lines($dari, $sampai, $key)->select($col.' d, SUM(i.qty) qty, SUM(i.jumlah) nilai', FALSE)->group_by('d')
			->get()->result_array();
		return array('qty' => array_map('floatval', array_merge($axis, array_column($rows, 'qty', 'd'))),
			'nilai' => array_map('floatval', array_merge($axis, array_column($rows, 'nilai', 'd'))));
	}

	/** @return array pembeli terbesar barang ini: id, nama, kode, qty, nilai, transaksi */
	public function buyers($key, $dari, $sampai)
	{
		return $this->_lines($dari, $sampai, $key)->join('customers c', 'c.id = o.customer_id')
			->select('c.id, c.nama_customer nama, c.kode, SUM(i.qty) qty, SUM(i.jumlah) nilai,
				COUNT(DISTINCT o.salesorder_id) transaksi', FALSE)
			->group_by('c.id')->order_by('qty DESC, nilai DESC, c.nama_customer')->limit(self::TOP)->get()->result_array();
	}

	/** @return array penjual barang ini: nama (penjual Jubelio | NULL = tanpa penjual), qty, nilai, transaksi */
	public function sellers($key, $dari, $sampai)
	{
		return $this->_lines($dari, $sampai, $key)->join('jubelio_salesmen s', 's.salesmen_id = o.salesmen_id', 'left')
			->select('s.nama, SUM(i.qty) qty, SUM(i.jumlah) nilai, COUNT(DISTINCT o.salesorder_id) transaksi', FALSE)
			->group_by('o.salesmen_id, s.nama')->order_by('qty DESC, nilai DESC')->limit(self::TOP)->get()->result_array();
	}

	protected static function _repeat_item(array $by, $dari)
	{
		$buyers = $again = 0;
		$gaps   = array();
		foreach ($by as $days) {
			if (end($days) < $dari) continue;   // tidak membeli barang ini di periode terpilih
			$buyers++;
			if (count($days) > 1) $again++;
			for ($i = 1, $n = count($days); $i < $n; $i++) $gaps[] = (strtotime($days[$i]) - strtotime($days[$i - 1])) / 86400;
		}
		return array('ulang' => $buyers ? (int) round($again * 100 / $buyers) : NULL,
			'jeda' => $gaps ? (int) round(array_sum($gaps) / count($gaps)) : NULL);
	}

	protected static function _prev(array $prev, $k)
	{
		return array('qty_lalu' => isset($prev[$k]) ? $prev[$k]['qty'] : 0.0, 'nilai_lalu' => isset($prev[$k]) ? $prev[$k]['nilai'] : 0.0);
	}

	protected static function _numbers(array $r)
	{
		foreach (self::NUMBERS as $n) $r[$n] = (float) $r[$n];
		return $r;
	}

	/** Query builder baris barang + order dalam periode; $key = satu barang */
	protected function _lines($dari, $sampai, $key = NULL)
	{
		list($from, $to) = self::_bounds($dari, $sampai);
		$this->db->from('jubelio_order_items i')->join('jubelio_orders o', 'o.salesorder_id = i.salesorder_id')
			->where('o.tanggal >=', $from)->where('o.tanggal <=', $to);
		if ($key !== NULL) $this->db->where(self::KEY_SQL.' = '.$this->db->escape((string) $key), NULL, FALSE);
		return $this->db;
	}

	protected static function _bounds($dari, $sampai)
	{
		return array($dari.' 00:00:00', $sampai.' 23:59:59');
	}
}

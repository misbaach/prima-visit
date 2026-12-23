<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Pdc_order_filter.php';
require_once APPPATH.'models/Pdc_customer_model.php';
require_once APPPATH.'models/Pdc_salesman_model.php';
require_once APPPATH.'models/Pdc_item_analytics_model.php';

/**
 * Analitik transaksi Primaderma Center (tab Transaksi di /pdc/analitik, keputusan 23 Des 2026 — docs/keputusan/2026-12-23-analitik-pdc.md):
 * transaksi POS Jubelio satu periode yang disaring Pdc_order_filter → ringkasan, peta panas hari × jam, sebaran nominal, daftar
 * transaksi & pelanggan, ekspor. Alias query: o (order), c (customers), s (penjual Jubelio), q (jumlah barang per order),
 * st (ringkasan belanja seumur customer: pertama, terakhir, hari — dasar baru/lama & segmen saat ini).
 *
 * @property Pdc_sales_model    $pdc_sales_model
 * @property Pdc_salesman_model $pdc_salesman_model
 */
class Pdc_order_analytics_model extends MY_Model {

	const PER_PAGE = 20;
	const QTY_SQL  = '(SELECT salesorder_id, SUM(qty) qty FROM jubelio_order_items GROUP BY salesorder_id)';
	const AGE_SQL  = 'TIMESTAMPDIFF(YEAR, c.tanggal_lahir, CURDATE())';
	/** transaksi cocok terbaru per pelanggan (dalam GROUP BY c.id) */
	const LAST_ORDER_SQL = "SUBSTRING_INDEX(GROUP_CONCAT(o.salesorder_id ORDER BY o.tanggal DESC, o.salesorder_id DESC), ',', 1)";
	/** Sebaran nominal per transaksi: batas atas (tidak termasuk) => label; NULL = tanpa batas atas */
	const BUCKETS  = array(100000 => '< Rp100 rb', 200000 => 'Rp100–199 rb', 500000 => 'Rp200–499 rb', 1000000 => 'Rp500–999 rb',
		'' => '≥ Rp1 jt');
	/** Jam yang selalu tampil di peta panas = jam buka toko 09–18 (jam di luar ini ikut tampil hanya bila ada transaksi) */
	const HOURS    = array(9, 18);
	const EXPORT_ORDERS = array('Tanggal', 'Jam', 'No. Order', 'Kode Customer', 'Pembeli', 'Pelanggan', 'Gender', 'Usia', 'Segmen',
		'Penjual', 'Jumlah Barang', 'Barang', 'Total (Rp)');
	const EXPORT_CUSTOMERS = array('Kode', 'Nama', 'No. HP', 'Gender', 'Usia', 'Segmen', 'Transaksi', 'Belanja (Rp)',
		'Belanja Pertama di PDC', 'Terakhir di Periode', 'Status WhatsApp');

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('pdc_sales_model', 'pdc_salesman_model'));
	}

	/** @return array transaksi, omzet, rata, pelanggan (unik bernomor), umum (transaksi tanpa nomor), qty */
	public function summary($dari, $sampai, array $f)
	{
		$r = $this->_base($dari, $sampai, $f)->select('COUNT(*) transaksi, COALESCE(SUM(o.grand_total), 0) omzet,
			COUNT(DISTINCT o.customer_id) pelanggan, COALESCE(SUM(o.customer_id IS NULL), 0) umum, COALESCE(SUM(q.qty), 0) qty', FALSE)
			->get()->row_array();
		$n = (int) $r['transaksi'];
		return array('transaksi' => $n, 'omzet' => (float) $r['omzet'], 'rata' => $n ? $r['omzet'] / $n : 0.0,
			'pelanggan' => (int) $r['pelanggan'], 'umum' => (int) $r['umum'], 'qty' => (float) $r['qty']);
	}

	/** @return array cells [hari 1–7][jam] => transaksi, hours (jam yang tampil), max */
	public function heatmap($dari, $sampai, array $f)
	{
		$rows = $this->_base($dari, $sampai, $f)->select('WEEKDAY(o.tanggal) + 1 d, HOUR(o.tanggal) h, COUNT(*) n', FALSE)
			->group_by('d, h')->get()->result_array();
		return self::grid($rows);
	}

	/** @param array $rows d (1 = Senin), h, n @return array lihat heatmap() */
	public static function grid(array $rows)
	{
		$hours = array_merge(self::HOURS, array_map('intval', array_column($rows, 'h')));
		$cells = array_fill_keys(array_keys(Pdc_order_filter::DAYS), array());
		foreach ($rows as $r) $cells[(int) $r['d']][(int) $r['h']] = (int) $r['n'];
		return array('cells' => $cells, 'hours' => range(min($hours), max($hours)),
			'max' => $rows ? max(array_map('intval', array_column($rows, 'n'))) : 0);
	}

	/** @return array[] label, min, max (untuk tautan filter), transaksi, omzet — urut BUCKETS */
	public function buckets($dari, $sampai, array $f)
	{
		$case = 'CASE';
		foreach (array_filter(array_keys(self::BUCKETS)) as $i => $top) $case .= ' WHEN o.grand_total < '.(int) $top.' THEN '.$i;
		$rows = $this->_base($dari, $sampai, $f)->select($case.' ELSE '.(count(self::BUCKETS) - 1).' END b, COUNT(*) n,
			SUM(o.grand_total) omzet', FALSE)->group_by('b')->get()->result_array();
		return self::bucket_rows(array_column($rows, NULL, 'b'));
	}

	/** @param array $by indeks bucket => n, omzet @return array[] lihat buckets() */
	public static function bucket_rows(array $by)
	{
		$out = array();
		$low = '';
		foreach (array_values(array_keys(self::BUCKETS)) as $i => $top){
			$out[] = array('label' => array_values(self::BUCKETS)[$i], 'min' => $low, 'max' => $top === '' ? '' : (string) ($top - 1),
				'transaksi' => isset($by[$i]) ? (int) $by[$i]['n'] : 0, 'omzet' => isset($by[$i]) ? (float) $by[$i]['omzet'] : 0.0);
			$low = (string) $top;
		}
		return $out;
	}

	/** @return array satu halaman transaksi (bentuk Pdc_sales_model::orders + qty), terbaru dulu */
	public function orders($dari, $sampai, array $f, $offset)
	{
		$orders = $this->_base($dari, $sampai, $f)->select('o.salesorder_id id, o.salesorder_no no, o.tanggal, o.grand_total total,
			o.customer_id, o.nama_pembeli, c.nama_customer, c.kode, q.qty', FALSE)
			->order_by('o.tanggal DESC, o.salesorder_id DESC')->limit(self::PER_PAGE, (int) $offset)->get()->result_array();
		$items = $this->pdc_sales_model->items_of(array_column($orders, 'id'));
		return array_map(function ($o) use ($items) {
			return $o + array('items' => isset($items[$o['id']]) ? $items[$o['id']] : array());
		}, $orders);
	}

	/**
	 * Pelanggan bernomor dari transaksi yang tersaring (angka transaksi & belanja hanya dari transaksi itu), belanja terbesar dulu.
	 * $limit NULL = semua (ekspor; dipakai juga untuk follow up dari hasil filter).
	 * @return array id, kode, nama_customer, no_hp, gender, usia, segmen, pertama, transaksi, belanja, terakhir, wa_setuju_pada,
	 *               jangan_hubungi_pada, order_terakhir (transaksi cocok terbaru — {produk} follow up dari analitik)
	 */
	public function customers($dari, $sampai, array $f, $offset = 0, $limit = self::PER_PAGE)
	{
		$segment = Rfm_segment::sql('MAX(st.hari)', 'DATEDIFF(CURDATE(), DATE(MAX(st.terakhir)))');
		$this->_base($dari, $sampai, $f)->join('pdc_customer_contact k', 'k.customer_id = c.id', 'left')
			->select('c.id, c.kode, c.nama_customer, c.no_hp, c.gender, '.self::AGE_SQL.' usia, '.$segment.' segmen,
				MAX(st.pertama) pertama,
				COUNT(*) transaksi, SUM(o.grand_total) belanja, MAX(o.tanggal) terakhir, k.wa_setuju_pada, k.jangan_hubungi_pada, '
				.self::LAST_ORDER_SQL.' order_terakhir', FALSE)
			->where('o.customer_id IS NOT NULL', NULL, FALSE)->group_by('c.id')->order_by('belanja DESC, transaksi DESC, c.nama_customer');
		if ($limit !== NULL) $this->db->limit((int) $limit, (int) $offset);
		return $this->db->get()->result_array();
	}

	/** @return array baris Excel transaksi (EXPORT_ORDERS), urut tanggal */
	public function export_orders($dari, $sampai, array $f)
	{
		$people = $this->pdc_salesman_model->people();
		$rows   = $this->_base($dari, $sampai, $f)->select('o.salesorder_id id, o.tanggal, o.salesorder_no, c.kode,
			COALESCE(c.nama_customer, o.nama_pembeli) pembeli, o.customer_id, st.pertama, c.gender, '.self::AGE_SQL.' usia, '
			.self::_segment_sql().' segmen, '.Pdc_salesman_model::PERSON.' pk, q.qty, o.grand_total', FALSE)
			->order_by('o.tanggal, o.salesorder_id')->get()->result_array();
		$items  = array();
		foreach (array_chunk(array_column($rows, 'id'), 500) as $ids) $items += $this->pdc_sales_model->items_of($ids);
		$from   = $dari.' 00:00:00';
		return array_map(function ($r) use ($people, $items, $from) {
			return self::_order_row($r, isset($items[$r['id']]) ? $items[$r['id']] : array(),
				isset($people[$r['pk']]) ? $people[$r['pk']] : '', $from);
		}, $rows);
	}

	/** @return array baris Excel pelanggan (EXPORT_CUSTOMERS) */
	public function export_customers($dari, $sampai, array $f)
	{
		return array_map(function ($c) {
			$wa = $c['jangan_hubungi_pada'] ? 'Jangan dihubungi' : ($c['wa_setuju_pada'] ? 'Setuju' : '');
			return array((string) $c['kode'], (string) $c['nama_customer'], (string) $c['no_hp'], (string) $c['gender'],
				$c['usia'] === NULL ? '' : (int) $c['usia'], Rfm_segment::label($c['segmen']), (int) $c['transaksi'], (int) $c['belanja'],
				substr((string) $c['pertama'], 0, 10), substr($c['terakhir'], 0, 10), $wa);
		}, $this->customers($dari, $sampai, $f, 0, NULL));
	}

	protected static function _order_row(array $r, array $items, $penjual, $from)
	{
		$barang = implode('; ', array_map(function ($i) {
			return rtrim(rtrim(number_format((float) $i['qty'], 2, ',', ''), '0'), ',').'× '.($i['nama_barang'] ?: $i['kode_barang']);
		}, $items));
		$jenis  = $r['customer_id'] === NULL ? 'Umum' : ($r['pertama'] >= $from ? 'Baru' : 'Lama');
		return array(substr($r['tanggal'], 0, 10), substr($r['tanggal'], 11, 5), $r['salesorder_no'], (string) $r['kode'],
			(string) $r['pembeli'], $jenis, (string) $r['gender'], $r['usia'] === NULL ? '' : (int) $r['usia'],
			$r['customer_id'] === NULL ? '' : Rfm_segment::label($r['segmen']), $penjual, (float) $r['qty'], $barang,
			(int) $r['grand_total']);
	}

	/** Query builder: order di periode + semua join + filter */
	protected function _base($dari, $sampai, array $f)
	{
		$this->db->from('jubelio_orders o')->join('customers c', 'c.id = o.customer_id', 'left')
			->join('jubelio_salesmen s', 's.salesmen_id = o.salesmen_id', 'left')
			->join(self::QTY_SQL.' q', 'q.salesorder_id = o.salesorder_id', 'left', FALSE)
			->join(Pdc_customer_model::STATS_SQL.' st', 'st.customer_id = o.customer_id', 'left', FALSE)
			->where('o.tanggal >=', $dari.' 00:00:00')->where('o.tanggal <=', $sampai.' 23:59:59');
		foreach ($this->_conditions($f, $dari.' 00:00:00') as $sql) $this->db->where($sql, NULL, FALSE);
		return $this->db;
	}

	/** @return string[] kondisi SQL untuk filter yang aktif */
	protected function _conditions(array $f, $from)
	{
		$e = function ($v) { return $this->db->escape((string) $v); };
		$c = array('min' => 'o.grand_total >= '.(int) $f['min'], 'max' => 'o.grand_total <= '.(int) $f['max'],
			'qty' => 'COALESCE(q.qty, 0) >= '.(int) $f['qty'], 'penjual' => Pdc_salesman_model::PERSON.' = '.$e($f['penjual']),
			'barang' => 'EXISTS (SELECT 1 FROM jubelio_order_items i WHERE i.salesorder_id = o.salesorder_id AND '
				.Pdc_item_analytics_model::KEY_SQL.' = '.$e($f['barang']).')',
			'pembeli' => self::_buyer_sql($f['pembeli'], $e($from)),
			'gender' => $f['gender'] === 'kosong' ? 'c.gender IS NULL' : 'c.gender = '.$e($f['gender']),
			'usia' => self::_age_sql($f['usia']), 'segmen' => self::_segment_sql().' = '.$e($f['segmen']),
			'hari' => 'WEEKDAY(o.tanggal) = '.((int) $f['hari'] - 1), 'jam_dari' => 'HOUR(o.tanggal) >= '.(int) $f['jam_dari'],
			'jam_sampai' => 'HOUR(o.tanggal) <= '.(int) $f['jam_sampai']);
		$out = array_values(array_intersect_key($c, Pdc_order_filter::query($f)));
		return Pdc_order_filter::needs_customer($f) ? array_merge(array('o.customer_id IS NOT NULL'), $out) : $out;
	}

	protected static function _buyer_sql($kode, $from_sql)
	{
		$map = array('baru' => 'st.pertama >= '.$from_sql, 'lama' => 'st.pertama < '.$from_sql, 'nomor' => 'o.customer_id IS NOT NULL',
			'umum' => 'o.customer_id IS NULL');
		return isset($map[$kode]) ? $map[$kode] : '';
	}

	protected static function _age_sql($kode)
	{
		if ( ! isset(Pdc_order_filter::AGES[$kode])) return '';
		list(, $lo, $hi) = Pdc_order_filter::AGES[$kode];
		return $lo === NULL ? 'c.tanggal_lahir IS NULL' : self::AGE_SQL.' BETWEEN '.(int) $lo.' AND '.(int) $hi;
	}

	/** Segmen RFM customer hari ini (sama dengan daftar Pembeli PDC) */
	protected static function _segment_sql()
	{
		return Rfm_segment::sql('st.hari', 'DATEDIFF(CURDATE(), DATE(st.terakhir))');
	}
}

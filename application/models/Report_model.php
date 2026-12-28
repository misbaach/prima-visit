<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Sales_presenter.php';   // tab, pembanding & isi ekspor Laporan Penjualan — termuat bersama model

class Report_model extends MY_Model {

	/** Harga jual satu baris item: harga saat transaksi, bila kosong harga produk */
	const ITEM_PRICE    = 'COALESCE(li.harga_satuan, p.harga, 0)';
	const ITEM_SUBTOTAL = 'li.jumlah * '.self::ITEM_PRICE;
	/** Omzet, transaksi (LogBook membeli) & unit dari ringkasan LogBook */
	const SALES_SUMS = self::SQL_SALES_VALUE.' omzet, '.self::SQL_BUYING_LOGBOOKS.' trx, '.self::SQL_SOLD_UNITS.' unit';

	public function logbook_per_day($days = 7)
	{
		$from = date('Y-m-d', strtotime('-'.($days - 1).' days'));
		$this->db->select('v.tanggal, COUNT(*) n')->from('logbooks l')->join('visits v', 'v.id = l.visit_id')->where('v.tanggal >=', $from);
		$counts = array_column($this->where_store('v.store_id')->group_by('v.tanggal')->get()->result_array(), 'n', 'tanggal');
		return array_map(function ($date) use ($counts) {
			return array('date' => $date, 'value' => isset($counts[$date]) ? (int) $counts[$date] : 0);
		}, date_range($from, date('Y-m-d')));
	}

	public function totals_on($date)
	{
		$r = $this->db->select(self::SQL_SOLD_UNITS.' terjual, '.self::SQL_SAMPLE_UNITS.' sample', FALSE)
			->from('logbooks l')->join('visits v', 'v.id = l.visit_id')
			->where('v.tanggal', $date);
		$r = $this->where_store('v.store_id')->get()->row_array();
		return array('terjual' => (int) $r['terjual'], 'sample' => (int) $r['sample']);
	}

	public function ba_totals_on($ba_id, $date)
	{
		$r = $this->db->select('COUNT(*) customer, '.self::SQL_SOLD_UNITS.' terjual, '.self::SQL_SAMPLE_UNITS.' sample', FALSE)
			->from('logbooks l')->join('visits v', 'v.id = l.visit_id')
			->where('v.ba_id', (int) $ba_id)->where('v.tanggal', $date)->get()->row_array();
		return array('customer' => (int) $r['customer'], 'terjual' => (int) $r['terjual'], 'sample' => (int) $r['sample']);
	}

	public function ba_logbooks_in_month($ba_id)
	{
		return $this->db->from('logbooks l')->join('visits v', 'v.id = l.visit_id')
			->where('v.ba_id', (int) $ba_id)->where('v.tanggal >=', date('Y-m-01'))->count_all_results();
	}

	public function top_products($from, $limit = 5)
	{
		$this->db->select('p.nama_produk AS produk, SUM(li.jumlah) qty')
			->from('logbook_items li')->join('logbooks l', 'l.id = li.logbook_id')->join('visits v', 'v.id = l.visit_id')
			->join('products p', 'p.id = li.produk_id')
			->where('li.jenis_item', 'Purchase')->where('v.tanggal >=', $from);
		return $this->where_store('v.store_id')
			->group_by('p.id')->order_by('qty DESC, p.nama_produk')->limit($limit)->get()->result_array();
	}

	/** Ringkasan Laporan Penjualan (revisi UI 25 Des 2026): omzet, transaksi (LogBook membeli), unit & customer pembeli */
	public function sales_summary(array $f)
	{
		$r = $this->_sales_from($f)->select(self::SALES_SUMS.', COUNT(DISTINCT IF(l.membeli = 1, l.customer_id, NULL)) customer', FALSE)
			->get()->row_array();
		return self::_sums($r) + array('customer' => (int) $r['customer']);
	}

	/** @return array tanggal => trx, unit, omzet dari ringkasan LogBook (hari tanpa penjualan bernilai 0) */
	public function sales_daily(array $f)
	{
		$days = array_fill_keys(date_range($f['dari'], $f['sampai']), array('trx' => 0, 'unit' => 0, 'omzet' => 0.0));
		$rows = $this->_sales_from($f)->select('v.tanggal, '.self::SALES_SUMS, FALSE)->group_by('v.tanggal')->get()->result_array();
		foreach ($rows as $r) $days[$r['tanggal']] = self::_sums($r);
		return $days;
	}

	/** Produk terjual (item Purchase) urut omzet terbesar; trx = jumlah LogBook yang membeli produk itu */
	public function sales_products(array $f)
	{
		$rows = $this->_sales_items($f)->select('p.id, p.kode_barang AS kode, p.nama_produk AS nama, SUM(li.jumlah) unit, '
				.'COUNT(DISTINCT l.id) trx, SUM('.self::ITEM_SUBTOTAL.') omzet', FALSE)
			->group_by('p.id')->order_by('omzet DESC, unit DESC, p.nama_produk')->get()->result_array();
		return array_map(function ($r) {
			return array('id' => (int) $r['id'], 'unit' => (int) $r['unit'], 'trx' => (int) $r['trx'], 'omzet' => (float) $r['omzet']) + $r;
		}, $rows);
	}

	/** @return array total = produk jual aktif, rows = yang tidak ada di $sold_ids (urut nama) */
	public function unsold_products(array $sold_ids)
	{
		$all = $this->db->select('id, kode_barang AS kode, nama_produk AS nama')->from('products')
			->where('jenis', 'Jual')->where('status_aktif', 1)->order_by('nama_produk')->get()->result_array();
		$rows = array_filter($all, function ($p) use ($sold_ids) { return ! in_array((int) $p['id'], $sold_ids, TRUE); });
		return array('total' => count($all), 'rows' => array_values($rows));
	}

	/** Transaksi terbaru (LogBook membeli) beserta produk yang dibeli; tampilan dibatasi $limit, ekspor memakai sales_lines() */
	public function sales_transactions(array $f, $limit)
	{
		$rows = $this->_sales_from($f)->select('l.id, v.tanggal, l.jam_kunjungan AS jam, l.nama_customer AS customer, v.store_id, '
				.'s.nama_toko AS toko, v.ba_id, u.nama_lengkap AS ba, l.terjual AS unit, l.nilai AS omzet')
			->join('users u', 'u.id = v.ba_id')->where('l.membeli', 1)
			->order_by('v.tanggal DESC, l.jam_kunjungan DESC, l.id DESC')->limit((int) $limit)->get()->result_array();
		return $this->_with_items($rows);
	}

	/** Semua baris produk terjual per transaksi untuk Ekspor Excel tab Transaksi, urut waktu */
	public function sales_lines(array $f)
	{
		return $this->_sales_items($f)->select('v.tanggal, l.jam_kunjungan AS jam, l.id AS logbook, l.nama_customer AS customer, '
				.'s.nama_toko AS toko, u.nama_lengkap AS ba, p.kode_barang AS kode, p.nama_produk AS nama, li.jumlah AS unit, '
				.self::ITEM_PRICE.' AS harga, '.self::ITEM_SUBTOTAL.' AS subtotal', FALSE)
			->join('users u', 'u.id = v.ba_id')->order_by('v.tanggal, l.jam_kunjungan, l.id, li.id')->get()->result_array();
	}

	protected function _sales_from(array $f)
	{
		$this->db->from('logbooks l')->join('visits v', 'v.id = l.visit_id')->join('stores s', 's.id = v.store_id')
			->where('v.tanggal >=', $f['dari'])->where('v.tanggal <=', $f['sampai']);
		if ( ! empty($f['kota'])) $this->db->where('s.kota_id', (int) $f['kota']);
		if ( ! empty($f['toko'])) $this->db->where('v.store_id', (int) $f['toko']);
		if ( ! empty($f['ba'])) $this->db->where('v.ba_id', (int) $f['ba']);
		return $this->where_kota('s.kota_id');
	}

	/** Baris item Purchase dalam saringan laporan */
	protected function _sales_items(array $f)
	{
		return $this->_sales_from($f)->join('logbook_items li', 'li.logbook_id = l.id')->join('products p', 'p.id = li.produk_id')
			->where('li.jenis_item', 'Purchase');
	}

	protected static function _sums(array $r)
	{
		return array('trx' => (int) $r['trx'], 'unit' => (int) $r['unit'], 'omzet' => (float) $r['omzet']);
	}

	/** Produk yang dibeli per transaksi — satu kueri untuk semua baris */
	protected function _with_items(array $rows)
	{
		if ( ! $rows) return $rows;
		$items = $this->db->select('li.logbook_id, p.nama_produk AS nama, li.jumlah AS unit, '.self::ITEM_SUBTOTAL.' AS subtotal', FALSE)
			->from('logbook_items li')->join('products p', 'p.id = li.produk_id')->where('li.jenis_item', 'Purchase')
			->where_in('li.logbook_id', array_column($rows, 'id'))->order_by('li.id')->get()->result_array();
		$by = array();
		foreach ($items as $i) $by[$i['logbook_id']][] = $i;
		foreach ($rows as $k => $r) $rows[$k]['items'] = isset($by[$r['id']]) ? $by[$r['id']] : array();
		return $rows;
	}

	public function master_counts()
	{
		$ba = $this->db->from('users u')->join('roles r', 'r.id = u.role_id')->where('r.kode', Role::BA)->count_all_results();
		return array(
			array('label' => 'Kota',           'value' => $this->db->count_all('cities'),    'icon' => 'map-pin', 'url' => 'master/kota'),
			array('label' => 'Retailer',       'value' => $this->db->count_all('retailers'), 'icon' => 'bag',     'url' => 'master/retailer'),
			array('label' => 'Toko',           'value' => $this->db->count_all('stores'),    'icon' => 'store',   'url' => 'master/toko'),
			array('label' => 'Produk',         'value' => $this->db->count_all('products'),  'icon' => 'cube',    'url' => 'master/produk'),
			array('label' => 'Beauty Advisor', 'value' => $ba,                               'icon' => 'users',   'url' => 'master/ba'),
			array('label' => 'Pengguna',       'value' => $this->db->count_all('users'),     'icon' => 'user',    'url' => 'pengguna'),
		);
	}
}

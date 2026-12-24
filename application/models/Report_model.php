<?php

defined('BASEPATH') OR exit('No direct script access allowed');

class Report_model extends MY_Model {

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

	public function sales(array $f)
	{
		$per_ba = $this->_sales_per_ba($f);
		$items  = $this->_sales_item_rows($f);
		$daily  = $this->_sales_daily($f);
		return array(
			'daily'        => $daily['qty'],
			'daily_nilai'  => $daily['nilai'],
			'kpi'          => $this->_sales_kpi($f, $per_ba),
			'product_rows' => $this->_fold_products($items, 'Purchase'),
			'sample_rows'  => $this->_fold_products($items, 'Sample'),
			'per_ba'       => $per_ba,
		);
	}

	protected function _sales_from(array $f)
	{
		$this->db->from('logbooks l')->join('visits v', 'v.id = l.visit_id')->join('stores s', 's.id = v.store_id')
			->where('v.tanggal >=', $f['dari'])->where('v.tanggal <=', $f['sampai']);
		if ( ! empty($f['kota'])) $this->db->where('s.kota_id', (int) $f['kota']);
		if ( ! empty($f['toko'])) $this->db->where('v.store_id', (int) $f['toko']);
		return $this->where_kota('s.kota_id');
	}

	/** Total per jenis × produk dalam periode (rincian item hanya untuk tabel produk) */
	protected function _sales_item_rows(array $f)
	{
		return $this->_sales_from($f)
			->select('li.jenis_item, p.id, p.kode_barang AS kode, p.nama_produk AS nama, SUM(li.jumlah) qty, SUM(li.jumlah * COALESCE(li.harga_satuan, p.harga, 0)) nilai', FALSE)
			->join('logbook_items li', 'li.logbook_id = l.id')->join('products p', 'p.id = li.produk_id')
			->where_in('li.jenis_item', array('Purchase', 'Sample'))
			->group_by('li.jenis_item, p.id')->get()->result_array();
	}

	/** Grafik harian dari ringkasan LogBook (migrasi 031) — tanpa membaca item */
	protected function _sales_daily(array $f)
	{
		$days = array_fill_keys(date_range($f['dari'], $f['sampai']), 0);
		$out  = array('qty' => $days, 'nilai' => $days);
		foreach ($this->_sales_from($f)->select('v.tanggal, '.self::SQL_SOLD_UNITS.' qty, '.self::SQL_SALES_VALUE.' nilai', FALSE)->group_by('v.tanggal')->get()->result_array() as $r){
			$out['qty'][$r['tanggal']]   = (int) $r['qty'];
			$out['nilai'][$r['tanggal']] = (float) $r['nilai'];
		}
		return $out;
	}

	protected function _fold_products(array $items, $jenis)
	{
		$per = array();
		foreach ($items as $r){
			if ($r['jenis_item'] !== $jenis) continue;
			$p = isset($per[$r['id']]) ? $per[$r['id']]
				: array('id' => (int) $r['id'], 'kode' => $r['kode'], 'nama' => $r['nama'], 'qty' => 0, 'nilai' => 0.0);
			$p['qty']   += (int) $r['qty'];
			$p['nilai'] += (float) $r['nilai'];
			$per[$r['id']] = $p;
		}
		return $this->_sort_products(array_values($per));
	}

	protected function _sort_products(array $rows)
	{
		usort($rows, function ($a, $b) {
			return array($b['qty'], $b['nilai'], $a['nama']) <=> array($a['qty'], $a['nilai'], $b['nama']);
		});
		return $rows;
	}

	protected function _sales_per_ba(array $f)
	{
		$cities = "COALESCE((SELECT GROUP_CONCAT(cc.nama_kota ORDER BY cc.nama_kota SEPARATOR ', ') FROM user_cities uc
			JOIN cities cc ON cc.id = uc.kota_id WHERE uc.user_id = u.id), c.nama_kota)";   // BA multi-kota: semua kotanya
		return $this->_sales_from($f)->select('u.nama_lengkap AS nama, '.$cities.' AS kota, COUNT(*) logbook, '
				.self::SQL_BUYING_LOGBOOKS.' beli, '
				.self::SQL_SOLD_UNITS.' terjual, '.self::SQL_SAMPLE_UNITS.' sample, '.self::SQL_TESTER_COUNT.' tester, '.self::SQL_SALES_VALUE.' penjualan', FALSE)
			->join('users u', 'u.id = v.ba_id')->join('cities c', 'c.id = u.kota_id', 'left')
			->group_by('u.id')->order_by('penjualan DESC, terjual DESC, u.nama_lengkap')->get()->result_array();
	}

	protected function _sales_kpi(array $f, array $per_ba)
	{
		$kpi = array('logbook' => 0, 'beli' => 0, 'terjual' => 0, 'sample' => 0, 'tester' => 0, 'penjualan' => 0.0);
		foreach ($per_ba as $r)
		{
			foreach ($kpi as $k => $v) $kpi[$k] += $k === 'penjualan' ? (float) $r[$k] : (int) $r[$k];
		}
		$kpi['customer'] = (int) $this->_sales_from($f)->select('COUNT(DISTINCT l.customer_id) n', FALSE)->get()->row()->n;
		return $kpi;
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

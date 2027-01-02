<?php

defined('BASEPATH') OR exit('No direct script access allowed');

class Tester_audit_model extends MY_Model {

	const MIN_CYCLES = 3;
	const BENCHMARK_DAYS = 365;
	const RECENT_DAYS = 90;
	const SQL_START = 'IFNULL(r.diterima_pada, r.diputuskan_pada)';

	/** @var array */
	protected $benchmarks = array();

	/** @return array[] */
	public function for_request(array $request)
	{
		$testers = array_filter($request['items'], function ($i) { return $i['jenis'] === 'Tester'; });
		return array_values(array_map(function ($i) use ($request) { return $this->_item($request, $i); }, $testers));
	}

	protected function _item(array $request, array $item)
	{
		$store = (int) $request['store_id'];
		$pid   = (int) $item['produk_id'];
		$prev  = $this->_previous_start($store, $pid, $request);
		return array('produk' => $item['nama_produk'], 'satuan' => $item['satuan'], 'alasan' => $item['alasan'], 'sebelumnya' => $prev,
			'hari' => $prev ? self::days($prev, $request['dibuat_pada']) : NULL, 'dicoba' => $prev ? $this->_tries($store, $pid, array($prev, $request['dibuat_pada'])) : NULL,
			'pengajuan' => $this->_recent_requests($store, $pid, $request['dibuat_pada']), 'kondisi' => $this->_last_check($store, $pid), 'pembanding' => $this->benchmark($pid));
	}

	public static function days($from, $until)
	{
		return (int) floor((strtotime(substr($until, 0, 10)) - strtotime(substr($from, 0, 10))) / 86400);
	}

	protected function _previous_start($store_id, $produk_id, array $request)
	{
		return $this->_approved_query($produk_id)->select('MAX('.self::SQL_START.') AS mulai', FALSE)->where('r.store_id', (int) $store_id)
			->where('r.id <>', (int) $request['id'])->where(self::SQL_START.' <', $request['dibuat_pada'])->get()->row('mulai');
	}

	protected function _approved_query($produk_id)
	{
		return $this->db->from('stock_requests r')->join('stock_request_items i', 'i.request_id = r.id')->where(array('i.produk_id' => (int) $produk_id, 'r.status' => Stock_request_model::APPROVED));
	}

	protected function _tries($store_id, $produk_id, array $range)
	{
		return $this->db->from('logbook_items li')->join('logbooks l', 'l.id = li.logbook_id')->join('visits v', 'v.id = l.visit_id')
			->where(array('v.store_id' => (int) $store_id, 'li.produk_id' => (int) $produk_id, 'li.jenis_item' => 'Tester'))
			->where('l.tanggal >=', substr($range[0], 0, 10))->where('l.tanggal <=', substr($range[1], 0, 10))->count_all_results();
	}

	protected function _recent_requests($store_id, $produk_id, $until)
	{
		return $this->db->select('COUNT(DISTINCT r.id) AS n', FALSE)->from('stock_requests r')->join('stock_request_items i', 'i.request_id = r.id')
			->where(array('r.store_id' => (int) $store_id, 'i.produk_id' => (int) $produk_id))
			->where_not_in('r.status', array(Stock_request_model::REJECTED, Stock_request_model::CANCELLED))
			->where('r.dibuat_pada >', date('Y-m-d H:i:s', strtotime($until) - self::RECENT_DAYS * 86400))->where('r.dibuat_pada <=', $until)->get()->row('n');
	}

	protected function _last_check($store_id, $produk_id)
	{
		return $this->db->select('isi, dicatat_pada')->where(array('store_id' => (int) $store_id, 'produk_id' => (int) $produk_id))->where_in('sumber', array('Cek', 'Penyesuaian Admin'))
			->order_by('dicatat_pada DESC, id DESC')->limit(1)->get('tester_condition_logs')->row_array();
	}

	/** @return array */
	public function benchmark($produk_id)
	{
		$pid = (int) $produk_id;
		if (isset($this->benchmarks[$pid])) return $this->benchmarks[$pid];
		$cycles = $this->_cycles($this->_starts($pid), $this->_daily_tries($pid));
		$enough = count($cycles) >= self::MIN_CYCLES;
		return $this->benchmarks[$pid] = array('n' => count($cycles), 'hari' => $enough ? self::median(array_column($cycles, 0)) : NULL,
			'dicoba' => $enough ? self::median(array_column($cycles, 1)) : NULL);
	}

	/** @return array */
	protected function _starts($produk_id)
	{
		$rows = $this->_approved_query($produk_id)->select('r.store_id, DATE('.self::SQL_START.') AS mulai', FALSE)
			->where(self::SQL_START.' >=', date('Y-m-d', strtotime('-'.self::BENCHMARK_DAYS.' days')))->order_by('r.store_id, mulai')->get()->result_array();
		$by_store = array();
		foreach ($rows as $r) $by_store[$r['store_id']][] = $r['mulai'];
		return $by_store;
	}

	/** @return array */
	protected function _daily_tries($produk_id)
	{
		$rows = $this->db->select('v.store_id, l.tanggal, COUNT(*) AS n', FALSE)->from('logbook_items li')->join('logbooks l', 'l.id = li.logbook_id')->join('visits v', 'v.id = l.visit_id')
			->where(array('li.produk_id' => (int) $produk_id, 'li.jenis_item' => 'Tester'))->where('l.tanggal >=', date('Y-m-d', strtotime('-'.self::BENCHMARK_DAYS.' days')))
			->group_by('v.store_id, l.tanggal')->get()->result_array();
		$by_store = array();
		foreach ($rows as $r) $by_store[$r['store_id']][$r['tanggal']] = (int) $r['n'];
		return $by_store;
	}

	protected function _cycles(array $starts, array $tries)
	{
		$cycles = array();
		foreach ($starts as $store => $dates){
			for ($k = 1; $k < count($dates); $k++){
				$used = isset($tries[$store]) ? array_sum(array_filter($tries[$store], function ($d) use ($dates, $k) { return $d >= $dates[$k - 1] && $d < $dates[$k]; }, ARRAY_FILTER_USE_KEY)) : 0;
				$cycles[] = array(self::days($dates[$k - 1], $dates[$k]), $used);
			}
		}
		return $cycles;
	}

	public static function median(array $values)
	{
		sort($values);
		$n = count($values);
		return $n % 2 ? $values[intdiv($n, 2)] : (int) round(($values[$n / 2 - 1] + $values[$n / 2]) / 2);
	}
}

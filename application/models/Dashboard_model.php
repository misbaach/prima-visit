<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * @property Report_model           $report_model
 * @property Visit_model            $visit_model
 * @property Logbook_model          $logbook_model
 * @property Stock_model            $stock_model
 * @property User_model             $user_model
 * @property Target_model           $target_model
 * @property Stock_request_model    $stock_request_model
 * @property Master_model           $master_model
 * @property Daily_store_model      $daily_store_model
 */

class Dashboard_model extends MY_Model {

	const LOW_STOCK_STORES = 6;
	const LOW_STOCK_ITEMS  = 5;

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('report_model', 'visit_model', 'logbook_model', 'stock_model', 'user_model', 'target_model', 'tl_visit_model', 'daily_store_model'));
	}

	/** @param int $periode */
	public function manager($periode)
	{
		$chart = $this->report_model->logbook_per_day($periode);
		$low   = $this->stock_model->low_stock();
		return array(
			'chart' => $chart, 'periode' => $periode, 'latest' => $this->_latest_logbooks(),
			'low_stock' => array_slice($low, 0, 6), 'top_products' => $this->report_model->top_products(date('Y-m-d', strtotime('-6 days'))),
			'kpi' => $this->_team_kpi($chart, $low), 'master' => $this->report_model->master_counts(), 'ba_today' => $this->ba_today(),
		);
	}

	/** Posisi & aktivitas BA hari ini (toko hari ini + LogBook): yang sudah mencatat di atas, lalu yang sudah memilih toko */
	public function ba_today()
	{
		$bas  = $this->user_model->bas(TRUE);
		$act  = $this->visit_model->today_activity(array_keys($bas));
		$pos  = $this->daily_store_model->positions(array_keys($bas));
		$rows = array_map(function ($ba) use ($act, $pos) { return $this->_ba_today_row($ba, $act[$ba['id']] ?? NULL, $pos[$ba['id']] ?? NULL); }, array_values($bas));
		usort($rows, function ($a, $b) { return $b['logbook'] - $a['logbook'] ?: (int) ! $a['posisi'] - (int) ! $b['posisi'] ?: strcmp($a['ba'], $b['ba']); });
		return $rows;
	}

	protected function _ba_today_row(array $ba, $act, $pos)
	{
		return array('id' => (int) $ba['id'], 'ba' => $ba['nama_lengkap'], 'kota' => $ba['kota'], 'toko' => $act ? $act['toko'] : NULL,
			'logbook' => $act ? (int) $act['logbook'] : 0, 'terakhir' => $act ? substr($act['terakhir'], 0, 5) : NULL,
			'posisi' => $pos ? $pos['toko'] : NULL, 'jam_pilih' => $pos ? $pos['jam'] : NULL);
	}

	protected function _team_kpi(array $chart, array $low)
	{
		$last  = count($chart) - 1;
		$today = $this->report_model->totals_on(date('Y-m-d'));
		return array(
			'logbook_today' => $chart[$last]['value'], 'logbook_yday' => $chart[$last - 1]['value'],
			'low_stock_count' => count($low), 'out_of_stock' => count(array_filter($low, function ($s) { return $s['stok'] <= 0; })),
			'sales_today' => $today['terjual'], 'sample_today' => $today['sample'],
		);
	}

	protected function _latest_logbooks()
	{
		return array_map(function ($lb) {
			return array('id' => $lb['id'], 'customer' => $lb['nama_customer'], 'hp' => $lb['no_hp'], 'ba' => $lb['ba_nama'], 'toko' => $lb['toko_nama'],
				'jam' => $lb['jam_kunjungan'], 'tanggal' => $lb['tanggal'], 'topik' => $lb['topik_edukasi'], 'items' => $lb['ringkas'], 'wilayah' => $lb['kabupaten']);
		}, $this->logbook_model->latest(6));
	}

	/**
	 * @param bool $with_target
	 * @param mixed $toko pilihan toko aktif (?toko=), kosong = toko aktif BA
	 */
	public function ba(array $ba, $with_target, $toko)
	{
		$choice = $this->visit_model->store_choice($ba, $toko);
		$store  = $choice['store'];
		return $choice + array(
			'logbooks'  => $this->logbook_model->for_ba_on($ba['id'], date('Y-m-d')),
			'stok'      => $store ? $this->stock_model->attention($store['id'], 3) : NULL,
			'followups' => $this->logbook_model->followups($ba['id']),
			'target'    => $with_target ? $this->target_model->ba_progress($ba['id']) : NULL,
			'stats'     => $this->_ba_stats($ba['id']),
			'tl_visit'  => $store ? $this->tl_visit_model->latest_for_store($store['id']) : NULL,   // kunjungan TL terakhir di toko aktif (30 hari)
			'metrics'   => Target_model::METRICS,
		);
	}

	protected function _ba_stats($ba_id)
	{
		$today = $this->report_model->ba_totals_on($ba_id, date('Y-m-d'));
		return array('customer' => $today['customer'], 'terjual' => $today['terjual'], 'sample' => $today['sample'], 'month_logbook' => $this->report_model->ba_logbooks_in_month($ba_id));
	}

	/**
	 * @param string[] $actions
	 */
	public function retail_manager(array $actions)
	{
		$this->load->model('stock_request_model');
		return array(
			'antrean' => $this->request_queue($actions),
			'counts'  => $this->stock_request_model->status_counts(array('actions' => $actions)),
			'recent'  => $this->stock_request_model->search(array('status' => 'Disetujui', 'actions' => $actions, 'limit' => 5)),
		);
	}

	/**
	 * @param string[] $actions
	 */
	public function regional_admin(array $actions)
	{
		$this->load->model(array('master_model', 'stock_model', 'stock_request_model'));
		$low    = $this->stock_model->low_stock();
		$stores = $this->_low_stock_by_store($low);
		return array(
			'stock_kpi'  => $this->_stock_kpi($low) + array('waiting' => $this->stock_request_model->count_waiting($actions)),
			'low_stores' => array_slice($stores, 0, self::LOW_STOCK_STORES),
			'low_more'   => max(0, count($stores) - self::LOW_STOCK_STORES),
			'movements'  => $this->stock_model->movements(NULL, 8),
			'antrean'    => $this->request_queue($actions),
		);
	}

	protected function _stock_kpi(array $low)
	{
		$out = count(array_filter($low, function ($s) { return $s['stok'] <= 0; }));
		return array('stores' => count($this->master_model->stores(TRUE)), 'low' => count($low) - $out, 'out' => $out);
	}

	protected function _low_stock_by_store(array $low)
	{
		$stores = array();
		foreach ($low as $s){
			if ( ! isset($stores[$s['store_id']])) $stores[$s['store_id']] = array('store_id' => $s['store_id'], 'toko' => $s['toko'], 'items' => array());
			$stores[$s['store_id']]['items'][] = $s;
		}
		return array_values(array_map(function ($store){
			$rest = count($store['items']) - self::LOW_STOCK_ITEMS;
			return array_merge($store, array('items' => array_slice($store['items'], 0, self::LOW_STOCK_ITEMS), 'lainnya' => max(0, $rest)));
		}, $stores));
	}

	/** @return string[] nama kota dalam cakupan aktif */
	public function scope_city_names()
	{
		$this->load->model('master_model');
		return array_column($this->master_model->cities(), 'nama_kota');
	}

	public function team_leaders_today()
	{
		$rows = $this->tl_visit_model->today_overview();
		$pos  = $this->daily_store_model->positions(array_column($rows, 'id'));
		return array_map(function ($t) use ($pos) { return $t + array('posisi' => $pos[$t['id']]['toko'] ?? NULL, 'jam_pilih' => $pos[$t['id']]['jam'] ?? NULL); }, $rows);
	}

	public function request_queue(array $actions)
	{
		$this->load->model('stock_request_model');
		return $this->stock_request_model->search(array('status' => 'aksi', 'actions' => $actions, 'limit' => 8));
	}
}

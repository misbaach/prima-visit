<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * @property Report_model           $report_model
 * @property Schedule_model         $schedule_model
 * @property Holiday_model          $holiday_model
 * @property Visit_model            $visit_model
 * @property Logbook_model          $logbook_model
 * @property Stock_model            $stock_model
 * @property User_model             $user_model
 * @property Target_model           $target_model
 * @property Stock_request_model    $stock_request_model
 * @property Master_model           $master_model
 */

class Dashboard_model extends MY_Model {

	const LOW_STOCK_STORES = 6;
	const LOW_STOCK_ITEMS  = 5;

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('report_model', 'schedule_model', 'holiday_model', 'visit_model', 'logbook_model', 'stock_model', 'user_model', 'target_model'));
	}

	/** @param int $periode */
	public function manager($periode)
	{
		$chart  = $this->report_model->logbook_per_day($periode);
		$visits = $this->visit_model->today_overview();
		$low    = $this->stock_model->low_stock();
		$week   = $this->team_week();
		return array(
			'chart' => $chart, 'periode' => $periode, 'visits_today' => $visits, 'latest' => $this->_latest_logbooks(),
			'low_stock' => array_slice($low, 0, 6), 'top_products' => $this->report_model->top_products(date('Y-m-d', strtotime('-6 days'))),
			'week_days' => $week['days'], 'team_schedule' => $week['team'], 'holidays' => $this->holiday_model->for_range($week['days'][0], $week['days'][6], self::$wilayah),
			'kpi' => $this->_team_kpi($chart, $visits, $low), 'master' => $this->report_model->master_counts(),
		);
	}

	protected function _team_kpi(array $chart, array $visits, array $low)
	{
		$status = array_count_values(array_column($visits, 'status')) + array('Berjalan' => 0, 'Selesai' => 0, 'Belum Mulai' => 0);
		$last   = count($chart) - 1;
		$today  = $this->report_model->totals_on(date('Y-m-d'));
		return array(
			'visits_active' => $status['Berjalan'], 'visits_done' => $status['Selesai'], 'visits_pending' => $status['Belum Mulai'], 'visits_total' => count($visits),
			'auto_closed' => $this->visit_model->count_auto_closed(date('Y-m-d', strtotime('-1 day'))),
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

	public function team_week()
	{
		$monday = strtotime('monday this week');
		$days   = date_range(date('Y-m-d', $monday), date('Y-m-d', strtotime('+6 days', $monday)));
		$team   = array();
		foreach ($this->user_model->bas(TRUE) as $ba){
			$team[$ba['id']] = array('ba' => $ba['nama_lengkap'], 'toko' => array_fill(0, 7, NULL));
		}
		foreach ($this->schedule_model->in_range($days[0], $days[6]) as $schedule){
			$day = array_search($schedule['tanggal'], $days, TRUE);
			if (isset($team[$schedule['ba_id']]) && $day !== FALSE) $team[$schedule['ba_id']]['toko'][$day] = $schedule['kode'];
		}
		return array('days' => $days, 'team' => array_values($team));
	}

	/** @param bool $with_target */
	public function ba(array $ba, $with_target)
	{
		$visit = $this->visit_model->today_card($ba['id']);
		return array(
			'visit'     => $visit,
			'logbooks'  => $this->logbook_model->for_ba_on($ba['id'], date('Y-m-d')),
			'stok'      => ! empty($visit['store_id']) ? $this->stock_model->attention($visit['store_id'], 3) : NULL,
			'followups' => $this->logbook_model->followups($ba['id']),
			'upcoming'  => $this->_upcoming_days($ba),
			'target'    => $with_target ? $this->target_model->ba_progress($ba['id']) : NULL,
			'stats'     => $this->_ba_stats($ba['id']),
			'metrics'   => Target_model::METRICS,
		);
	}

	protected function _upcoming_days(array $ba)
	{
		$from     = date('Y-m-d', strtotime('+1 day'));
		$to       = date('Y-m-d', strtotime('+5 days'));
		$stores   = array_column($this->schedule_model->in_range($from, $to, $ba['id']), 'nama_toko', 'tanggal');
		$holidays = $this->holiday_model->for_range($from, $to, $ba['kota_id']);
		return array_map(function ($date) use ($stores, $holidays) {
			return array('tanggal' => $date, 'toko' => isset($stores[$date]) ? $stores[$date] : NULL, 'libur' => isset($holidays[$date]) ? $holidays[$date]['keterangan'] : NULL);
		}, date_range($from, $to));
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
		$this->load->model('tl_visit_model');
		return $this->tl_visit_model->today_overview();
	}

	public function request_queue(array $actions)
	{
		$this->load->model('stock_request_model');
		return $this->stock_request_model->search(array('status' => 'aksi', 'actions' => $actions, 'limit' => 8));
	}
}

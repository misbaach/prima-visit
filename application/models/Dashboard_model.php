<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * @property Report_model           $report_model
 * @property Visit_model            $visit_model
 * @property Logbook_model          $logbook_model
 * @property Retail_followup_model  $retail_followup_model
 * @property Stock_model            $stock_model
 * @property User_model             $user_model
 * @property Target_model           $target_model
 * @property Stock_request_model    $stock_request_model
 * @property Master_model           $master_model
 * @property Daily_store_model      $daily_store_model
 */

class Dashboard_model extends MY_Model {

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('report_model', 'visit_model', 'logbook_model', 'stock_model', 'user_model', 'target_model',
			'tl_visit_model', 'daily_store_model', 'retail_followup_model'));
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
			'stok'      => $store ? Stock_presenter::attention($this->stock_model->store_items($store['id']), 3) : NULL,
			'followups' => $this->retail_followup_model->due($ba['id'], 5),   // follow up WA jatuh tempo (094)
			'fu_due'    => $this->retail_followup_model->due_count($ba['id']),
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
			'recent'  => $this->stock_request_model->search(array('status' => Stock_request_model::APPROVED, 'actions' => $actions, 'limit' => 5)),
		);
	}

	/** @return string[] nama kota dalam cakupan aktif */
	public function scope_city_names()
	{
		$this->load->model('master_model');
		return array_column($this->master_model->cities(), 'nama_kota');
	}

	public function team_leaders_today()
	{
		return $this->tl_visit_model->today_overview();   // posisi TL = kunjungan hari ini (TL tidak memilih toko hari ini)
	}

	public function request_queue(array $actions)
	{
		$this->load->model('stock_request_model');
		return $this->stock_request_model->search(array('status' => 'aksi', 'actions' => $actions, 'limit' => 8));
	}
}

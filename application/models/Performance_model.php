<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * @property Target_model $target_model
 * @property User_model   $user_model
 */
class Performance_model extends MY_Model {

	const MIN_KEHADIRAN    = 90;
	const MAX_LUPA_OUT     = 2; 
	const MIN_PER_VISIT    = 3; 
	const PACE_TOLERANCE   = 20;
	const MIN_PACE_ELAPSED = 20;
	const MIN_SAMPLE       = 3; 
	const MAX_SCORE_PCT = 150;
	const TOP_ITEMS = 5;
	const PACE_METRICS = array('konsumen' => 'data konsumen', 'logbook' => 'customer', 'terjual' => 'unit terjual', 'penjualan' => 'nilai penjualan');

	/** @return array */
	public function board(array $period, $kota_id = NULL)
	{
		$this->load->model('target_model');
		$targets = $this->target_model->for_period($period['periode'], 'ba');
		$rows    = $this->overview($period, $kota_id);
		foreach ($rows as $id => $row){
			$rows[$id] = $this->evaluate($row, isset($targets[$id]) ? $targets[$id] : NULL, $period['progress']);
		}
		return $rows;
	}

	/** @return array */
	public function overview(array $period, $kota_id = NULL)
	{
		$this->load->model('user_model');
		$bas  = $this->user_model->bas(TRUE, $kota_id);
		$data = $bas ? $this->_aggregate($period, array_keys($bas)) : array();
		$rows = array();
		foreach ($bas as $id => $ba){
			$rows[$id] = $this->_derive(array_merge(array('ba' => $ba) + $this->_empty(), isset($data[$id]) ? $data[$id] : array()));
		}
		return $rows;
	}

	public function summary($ba_id, array $period)
	{
		$data = $this->_aggregate($period, array((int) $ba_id));
		return $this->_derive(array_merge($this->_empty(), isset($data[$ba_id]) ? $data[$ba_id] : array()));
	}

	public function team(array $rows)
	{
		$sums = array();
		foreach (array('jadwal', 'hadir', 'konsumen', 'konsumen_baru', 'konsumen_loyal', 'logbook', 'terjual', 'penjualan', 'beli') as $key){
			$sums[$key] = array_sum(array_column($rows, $key));
		}
		$team = array_merge(array('ba' => count($rows)), $sums, $this->_attention_counts($rows));
		$team['kehadiran'] = $team['jadwal'] ? round(min($team['hadir'], $team['jadwal']) / $team['jadwal'] * 100) : NULL;
		$team['konversi']  = $team['logbook'] ? round($team['beli'] / $team['logbook'] * 100, 1) : 0;
		return $team;
	}

	protected function _attention_counts(array $rows)
	{
		$scored = array_filter($rows, function ($r) { return $r['target_score'] !== NULL; });
		return array(
			'perhatian' => count(array_filter($rows, function ($r) { return (bool) $r['issues']; })),
			'tercapai'  => count(array_filter($scored, function ($r) { return $r['target_score'] >= 100; })),
			'bertarget' => count($scored),
		);
	}

	public function evaluate(array $row, $target, array $progress)
	{
		$row = $this->with_target($row, $target);
		$row['issues'] = $this->issues($row, $progress);
		return $row;
	}

	public function with_target(array $row, $target)
	{
		$row['target'] = $target;
		$row['pct']    = array();
		foreach (array_keys(Target_model::METRICS) as $metric){
			$goal = $target ? $target[$metric] : NULL;
			$row['pct'][$metric] = $goal ? round($row[$metric === 'kunjungan' ? 'hadir' : $metric] / $goal * 100) : NULL;
		}
		$scores = array_filter($row['pct'], function ($v) { return $v !== NULL; });
		$row['target_score'] = $scores ? (int) round(array_sum(array_map(function ($v) { return min(self::MAX_SCORE_PCT, $v); }, $scores)) / count($scores)) : NULL;
		return $row;
	}

	/** @return string[] */
	public function issues(array $row, array $progress)
	{
		return array_merge($this->_attendance_issues($row), $this->_pace_issues($row, $progress));
	}

	protected function _attendance_issues(array $r)
	{
		$issues = array();
		if ($r['jadwal'] >= self::MIN_SAMPLE && $r['kehadiran'] !== NULL && $r['kehadiran'] < self::MIN_KEHADIRAN) $issues[] = 'Kehadiran '.$r['kehadiran'].'% ('.$r['hadir'].'/'.$r['jadwal'].' jadwal)';
		if ($r['lupa_out'] >= self::MAX_LUPA_OUT) $issues[] = 'Lupa check-out '.$r['lupa_out'].'×';
		if ($r['hadir'] >= self::MIN_SAMPLE && $r['per_kunjungan'] < self::MIN_PER_VISIT) $issues[] = 'Rata-rata '.str_replace('.', ',', $r['per_kunjungan']).' customer/kunjungan';
		return $issues;
	}

	protected function _pace_issues(array $r, array $progress)
	{
		if ($progress['elapsed'] <= 0 || $progress['pct'] < self::MIN_PACE_ELAPSED || empty($r['pct'])) return array();
		$issues = array();
		foreach (self::PACE_METRICS as $metric => $label){
			$pct = $r['pct'][$metric];
			if ($pct !== NULL && $pct < $progress['pct'] - self::PACE_TOLERANCE) $issues[] = 'Target '.$label.' tertinggal ('.$pct.'% vs waktu '.$progress['pct'].'%)';
		}
		return $issues;
	}

	public function daily($ba_id, array $period)
	{
		$days = array();
		foreach (date_range($period['dari'], $period['sampai']) as $date){
			$days[$date] = array('date' => $date, 'logbook' => 0, 'terjual' => 0, 'penjualan' => 0, 'hadir' => FALSE);
		}
		foreach ($this->_visit_sales($ba_id, $period, 'v.tanggal')->group_by('v.tanggal')->get()->result_array() as $r){
			$days[$r['tanggal']] = array_merge($days[$r['tanggal']], array('logbook' => (int) $r['logbook'], 'terjual' => (int) $r['terjual'], 'penjualan' => (float) $r['penjualan'], 'hadir' => TRUE));
		}
		return array_values($days);
	}

	public function per_store($ba_id, array $period)
	{
		return $this->_visit_sales($ba_id, $period, 's.id, s.nama_toko, COUNT(DISTINCT v.id) kunjungan')->select(self::SQL_BUYING_LOGBOOKS.' beli', FALSE)
			->join('stores s', 's.id = v.store_id')->group_by('s.id')->order_by('logbook DESC, s.nama_toko')->get()->result_array();
	}

	protected function _visit_sales($ba_id, array $period, $leading)
	{
		return $this->db->select($leading.', COUNT(DISTINCT l.id) logbook, '.self::SQL_SOLD_UNITS.' terjual, '.self::SQL_SALES_VALUE.' penjualan', FALSE)
			->from('visits v')->join('logbooks l', 'l.visit_id = v.id', 'left')->join('logbook_items li', 'li.logbook_id = l.id', 'left')->join('products p', 'p.id = li.produk_id', 'left')
			->where('v.ba_id', (int) $ba_id)->where('v.tanggal >=', $period['dari'])->where('v.tanggal <=', $period['sampai']);
	}

	public function top_items($ba_id, array $period, $jenis_item)
	{
		return $this->db->select('p.nama_produk, SUM(COALESCE(li.jumlah, 1)) qty', FALSE)
			->from('logbook_items li')->join('logbooks l', 'l.id = li.logbook_id')->join('visits v', 'v.id = l.visit_id')->join('products p', 'p.id = li.produk_id')
			->where('v.ba_id', (int) $ba_id)->where('v.tanggal >=', $period['dari'])->where('v.tanggal <=', $period['sampai'])->where('li.jenis_item', $jenis_item)
			->group_by('p.id')->order_by('qty DESC, p.nama_produk')->limit(self::TOP_ITEMS)->get()->result_array();
	}

	protected function _empty()
	{
		return array('jadwal' => 0, 'hadir' => 0, 'lupa_out' => 0, 'avg_in' => NULL, 'avg_durasi' => NULL,
			'konsumen' => 0, 'konsumen_baru' => 0, 'konsumen_loyal' => 0, 'logbook' => 0, 'terjual' => 0, 'penjualan' => 0, 'sample' => 0, 'tester' => 0, 'beli' => 0);
	}

	/** @return array */
	protected function _aggregate(array $period, array $ids)
	{
		$ids = array_map('intval', $ids);
		return array_replace_recursive($this->_schedule_counts($period, $ids), $this->_attendance($period, $ids), $this->_customers($period, $ids),
			$this->_sales($period, $ids), $this->_consumers($period, $ids));
	}

	protected function _consumers(array $period, array $ids)
	{
		$this->load->model('target_model');
		return $this->target_model->consumers('ba', $period, $ids);
	}

	protected function _schedule_counts(array $period, array $ids)
	{
		$rows = $this->db->select('ba_id, COUNT(*) n', FALSE)->where('tanggal >=', $period['dari'])->where('tanggal <=', min($period['sampai'], date('Y-m-d')))
			->where('status !=', 'Dibatalkan')->where_in('ba_id', $ids)->group_by('ba_id')->get('schedules')->result_array();
		return $this->_by_ba($rows, function ($r) { return array('jadwal' => (int) $r['n']); });
	}

	protected function _attendance(array $period, array $ids)
	{
		$rows = $this->db->select("ba_id, COUNT(*) hadir, SUM(status = 'Ditutup Otomatis') lupa_out, AVG(TIME_TO_SEC(TIME(waktu_check_in))) avg_in,
				AVG(CASE WHEN status = 'Selesai' THEN TIMESTAMPDIFF(MINUTE, waktu_check_in, waktu_check_out) END) avg_durasi", FALSE)
			->where('tanggal >=', $period['dari'])->where('tanggal <=', $period['sampai'])->where_in('ba_id', $ids)->group_by('ba_id')->get('visits')->result_array();
		return $this->_by_ba($rows, function ($r) {
			return array('hadir' => (int) $r['hadir'], 'lupa_out' => (int) $r['lupa_out'], 'avg_in' => $r['avg_in'] !== NULL ? (int) $r['avg_in'] : NULL,
				'avg_durasi' => $r['avg_durasi'] !== NULL ? (int) round($r['avg_durasi']) : NULL);
		});
	}

	protected function _customers(array $period, array $ids)
	{
		$rows = $this->db->select('v.ba_id, COUNT(*) lb', FALSE)
			->from('logbooks l')->join('visits v', 'v.id = l.visit_id')
			->where('v.tanggal >=', $period['dari'])->where('v.tanggal <=', $period['sampai'])->where_in('v.ba_id', $ids)->group_by('v.ba_id')->get()->result_array();
		return $this->_by_ba($rows, function ($r) { return array('logbook' => (int) $r['lb']); });
	}

	protected function _sales(array $period, array $ids)
	{
		$rows = $this->db->select('v.ba_id, '.self::SQL_SOLD_UNITS.' terjual, '.self::SQL_SALES_VALUE.' penjualan, '.self::SQL_SAMPLE_UNITS.' sample, '
				.self::SQL_TESTER_COUNT.' tester, '.self::SQL_BUYING_LOGBOOKS.' beli', FALSE)
			->from('logbook_items li')->join('logbooks l', 'l.id = li.logbook_id')->join('visits v', 'v.id = l.visit_id')->join('products p', 'p.id = li.produk_id', 'left')
			->where('v.tanggal >=', $period['dari'])->where('v.tanggal <=', $period['sampai'])->where_in('v.ba_id', $ids)->group_by('v.ba_id')->get()->result_array();
		return $this->_by_ba($rows, function ($r) {
			return array('terjual' => (int) $r['terjual'], 'penjualan' => (float) $r['penjualan'], 'sample' => (int) $r['sample'], 'tester' => (int) $r['tester'], 'beli' => (int) $r['beli']);
		});
	}

	protected function _by_ba(array $rows, callable $map)
	{
		$by_ba = array();
		foreach ($rows as $row){
			$by_ba[(int) $row['ba_id']] = $map($row);
		}
		return $by_ba;
	}

	protected function _derive(array $r)
	{
		$r['kehadiran']     = $r['jadwal'] ? round(min($r['hadir'], $r['jadwal']) / $r['jadwal'] * 100) : NULL;
		$r['per_kunjungan'] = $r['hadir'] ? round($r['logbook'] / $r['hadir'], 1) : 0;
		$r['konversi']      = $r['logbook'] ? round($r['beli'] / $r['logbook'] * 100, 1) : 0;
		$r['avg_in_label']  = $r['avg_in'] !== NULL ? sprintf('%02d:%02d', floor($r['avg_in'] / 3600), floor($r['avg_in'] % 3600 / 60)) : '—';
		return $r;
	}
}

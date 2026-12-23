<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Rfm_segment.php';

/**
 * Siklus belanja pribadi pelanggan Primaderma Center (Analitik tahap G, migrasi 101 — keputusan 23–24 Des 2026,
 * docs/keputusan/2026-12-23-progres-siklus-ringkasan-pdc.md):
 * - hari belanja = tanggal berbeda di kasir PDC (beberapa nota sehari = satu hari); butuh ≥ MIN_DAYS hari belanja
 * - jarak biasa = median jarak antar hari belanja dari RECENT hari belanja terakhir (kebiasaan terbaru), dibulatkan
 * - tugas "Siklus belanja" tampil sejak 1,25 × jarak biasa sampai sebelum 2 × jarak biasa atau sebelum masuk Perlu perhatian
 *   (Rfm_segment::ACTIVE_DAYS + 1) — mana yang lebih dulu; jarak biasa < MIN_GAP hari tidak dibuatkan tugas (pelanggan rutin)
 * Dihitung langsung dari jubelio_orders (tanpa tabel); median dihitung di PHP (tanpa window function).
 */
class Pdc_shopping_cycle_model extends MY_Model {

	const MIN_DAYS = 3;
	const RECENT   = 12;
	const MIN_GAP  = 7;

	/** @var array|NULL jarak => customer_id[] (cache selama permintaan) */
	protected $gaps;

	/** @return array|NULL jarak, hari, terakhir, perkiraan (terakhir + jarak), mulai (hari pertama tugas bisa tampil | NULL) */
	public function for_customer($customer_id)
	{
		$days = array_column($this->db->query('SELECT DISTINCT DATE(tanggal) d FROM jubelio_orders WHERE customer_id = ? ORDER BY d',
			array((int) $customer_id))->result_array(), 'd');
		$gap  = self::median_gap($days);
		if ($gap === NULL) return NULL;
		$last = end($days);
		$win  = self::window($gap);
		return array('jarak' => $gap, 'hari' => count($days), 'terakhir' => $last, 'perkiraan' => self::add_days($last, $gap),
			'mulai' => $win ? self::add_days($last, $win[0]) : NULL);
	}

	/**
	 * Syarat SQL tugas "Siklus belanja" (Pdc_task_model): pelanggan per jarak biasa + rentang hari sejak belanja terakhir.
	 * @param string $since ekspresi SQL jumlah hari sejak belanja terakhir
	 */
	public function condition_sql($since)
	{
		$parts = array();
		foreach ($this->gaps() as $gap => $ids) {
			list($from, $to) = self::window($gap);
			$parts[] = '(c.id IN ('.implode(',', $ids).") AND $since BETWEEN $from AND $to)";
		}
		return $parts ? '('.implode(' OR ', $parts).')' : '0 = 1';
	}

	/** @return int|NULL jarak biasa pelanggan yang mungkin jatuh tempo hari ini */
	public function gap_of($customer_id)
	{
		foreach ($this->gaps() as $gap => $ids) if (in_array((int) $customer_id, $ids, TRUE)) return $gap;
		return NULL;
	}

	/** @return array jarak => customer_id[] — hanya pelanggan yang belanja terakhirnya ≤ ACTIVE_DAYS hari lalu & punya rentang tugas */
	public function gaps()
	{
		if ($this->gaps !== NULL) return $this->gaps;
		$rows = $this->db->query('SELECT DISTINCT o.customer_id, DATE(o.tanggal) d FROM jubelio_orders o JOIN (SELECT customer_id
			FROM jubelio_orders WHERE customer_id IS NOT NULL GROUP BY customer_id HAVING COUNT(DISTINCT DATE(tanggal)) >= ?
			AND MAX(tanggal) >= CURDATE() - INTERVAL ? DAY) x ON x.customer_id = o.customer_id ORDER BY o.customer_id, d',
			array(self::MIN_DAYS, Rfm_segment::ACTIVE_DAYS))->result_array();
		$days = array();
		foreach ($rows as $r) $days[(int) $r['customer_id']][] = $r['d'];
		return $this->gaps = self::group($days);
	}

	/** @param array $days customer_id => tanggal Y-m-d urut naik @return array jarak => customer_id[] (yang punya rentang tugas) */
	public static function group(array $days)
	{
		$out = array();
		foreach ($days as $id => $d) {
			$gap = self::median_gap($d);
			if ($gap !== NULL && self::window($gap)) $out[$gap][] = (int) $id;
		}
		ksort($out);
		return $out;
	}

	/** @param string[] $days tanggal Y-m-d berbeda, urut naik @return int|NULL median jarak (hari) dari RECENT hari terakhir */
	public static function median_gap(array $days)
	{
		if (count($days) < self::MIN_DAYS) return NULL;
		$days = array_slice(array_values($days), -self::RECENT);
		$gaps = array();
		for ($i = 1; $i < count($days); $i++) $gaps[] = (int) round((strtotime($days[$i]) - strtotime($days[$i - 1])) / 86400);
		sort($gaps);
		$mid = intdiv(count($gaps), 2);
		return count($gaps) % 2 ? $gaps[$mid] : (int) round(($gaps[$mid - 1] + $gaps[$mid]) / 2);
	}

	/** @return int[]|NULL [hari pertama, hari terakhir] sejak belanja terakhir tugas tampil; NULL = tanpa tugas */
	public static function window($gap)
	{
		if ($gap < self::MIN_GAP) return NULL;
		$from = intdiv($gap * 5 + 3, 4);   // pembulatan ke atas 1,25 × jarak
		$to   = min(Rfm_segment::ACTIVE_DAYS, 2 * $gap - 1);
		return $from <= $to ? array($from, $to) : NULL;
	}

	public static function add_days($date, $days)
	{
		return date('Y-m-d', strtotime($date.' +'.(int) $days.' days'));
	}
}

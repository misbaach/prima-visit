<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Rfm_segment.php';

/**
 * Retensi pelanggan Primaderma Center (tab Analitik › Pelanggan, tanpa migrasi, keputusan 23 Des 2026 —
 * docs/keputusan/2026-12-23-kampanye-retensi-pdc.md). Pelanggan = pembeli POS dengan customer (pembeli umum tidak). Semua dihitung
 * per tanggal (beberapa transaksi sehari = satu hari belanja, sama dengan Rfm_segment), langsung dari jubelio_orders.
 * - Kohort: bulan belanja pertama; "kembali ≤ N hari" = hari belanja kedua ≤ N hari setelah yang pertama, dihitung HANYA dari
 *   pelanggan yang jendela N harinya sudah lewat (pelanggan kemarin belum sempat kembali, jadi tidak menurunkan angka).
 * - Nilai seumur hidup = total belanja sejak awal data, dikelompokkan menurut jumlah hari belanja.
 * - Perpindahan segmen: segmen sehari sebelum periode dibanding segmen di akhir periode (rumus Rfm_segment pada tanggal itu).
 * Tanpa window function (versi MySQL server belum pasti).
 */
class Pdc_retention_model extends MY_Model {

	const WINDOWS  = array(30, 60, 90);
	const MONTHS   = 12;
	/** kelompok frekuensi: hari belanja minimal => label */
	const FREQUENCY = array(1 => '1 kali', 2 => '2 kali', 3 => '3–5 kali', 6 => '6 kali atau lebih');
	const ACTIVE   = array('setia', 'potensial', 'baru');
	const NEW_KEY  = 'belum';
	/** jenis perpindahan segmen => [label, keterangan] */
	const MOVES    = array('baru' => array('Pelanggan baru', 'belanja pertama'), 'naik' => array('Naik kelas', 'mis. Baru → Potensial'),
		'kembali' => array('Kembali aktif', 'dari Perlu perhatian atau lebih jauh'),
		'turun' => array('Menjauh', 'pindah ke segmen yang lebih jauh'),
		'tetap' => array('Tetap', 'segmen sama'));
	/** per pelanggan: hari belanja pertama & kedua, jumlah hari belanja, total belanja */
	const CUSTOMER_SQL = '(SELECT f.customer_id, f.pertama, MIN(CASE WHEN DATE(o.tanggal) > f.pertama THEN DATE(o.tanggal) END) kedua,
		COUNT(DISTINCT DATE(o.tanggal)) hari, SUM(o.grand_total) belanja FROM (SELECT customer_id, MIN(DATE(tanggal)) pertama
		FROM jubelio_orders WHERE customer_id IS NOT NULL GROUP BY customer_id) f JOIN jubelio_orders o ON o.customer_id = f.customer_id
		GROUP BY f.customer_id, f.pertama)';

	/** @return array baru, kembali (belanja di periode & sudah pernah belanja sebelumnya), pembeli */
	public function buyers($dari, $sampai)
	{
		$in  = 'o.tanggal >= '.$this->db->escape($dari.' 00:00:00').' AND o.tanggal <= '.$this->db->escape($sampai.' 23:59:59');
		$row = $this->db->select('COUNT(*) pembeli, COALESCE(SUM(r.pertama >= '.$this->db->escape($dari).'), 0) baru', FALSE)
			->from(self::CUSTOMER_SQL.' r', FALSE)
			->where('EXISTS (SELECT 1 FROM jubelio_orders o WHERE o.customer_id = r.customer_id AND '.$in.')', NULL, FALSE)
			->get()->row_array();
		return array('pembeli' => (int) $row['pembeli'], 'baru' => (int) $row['baru'], 'kembali' => $row['pembeli'] - $row['baru']);
	}

	/**
	 * @return array kohort MONTHS bulan s.d. bulan $sampai, terbaru dulu: bulan (Y-m), baru, layak_N & kembali_N per WINDOWS,
	 *               pernah (pernah kembali kapan pun), belanja (rata-rata seumur hidup), rate_N (persen | NULL)
	 */
	public function cohorts($sampai, $today)
	{
		$from = date('Y-m-01', strtotime(substr($sampai, 0, 7).'-01 -'.(self::MONTHS - 1).' months'));
		$sel  = array("DATE_FORMAT(r.pertama, '%Y-%m') bulan", 'COUNT(*) baru', 'SUM(r.kedua IS NOT NULL) pernah',
			'AVG(r.belanja) belanja');
		foreach (self::WINDOWS as $n) {
			$ready = 'r.pertama <= '.$this->db->escape(date('Y-m-d', strtotime($today.' -'.$n.' days')));
			$sel[] = 'SUM('.$ready.') layak_'.$n;
			$sel[] = 'SUM('.$ready.' AND r.kedua IS NOT NULL AND DATEDIFF(r.kedua, r.pertama) <= '.$n.') kembali_'.$n;
		}
		$rows = $this->db->select(implode(', ', $sel), FALSE)->from(self::CUSTOMER_SQL.' r', FALSE)->where('r.pertama >=', $from)
			->where('r.pertama <=', date('Y-m-t', strtotime($sampai)))->group_by('bulan')->order_by('bulan', 'DESC')->get()->result_array();
		return array_map('Pdc_retention_model::with_rates', $rows);
	}

	/** @return array per FREQUENCY: label, pelanggan, belanja (rata-rata), porsi (% dari total belanja) */
	public function frequency()
	{
		$case = 'CASE';
		foreach (array_reverse(self::FREQUENCY, TRUE) as $min => $label) $case .= ' WHEN r.hari >= '.$min.' THEN '.$min;
		$rows = $this->db->select($case.' END grup, COUNT(*) pelanggan, SUM(r.belanja) total', FALSE)
			->from(self::CUSTOMER_SQL.' r', FALSE)->group_by('grup')->get()->result_array();
		return self::frequency_rows(array_column($rows, NULL, 'grup'));
	}

	/** @return array<string, array<string, int>> [segmen awal | 'belum'][segmen akhir] => pelanggan; awal = sehari sebelum $dari */
	public function movement($dari, $sampai)
	{
		$a  = $this->db->escape(date('Y-m-d', strtotime($dari.' -1 day')));
		$b  = $this->db->escape($sampai);
		$in = 'SELECT customer_id, COUNT(DISTINCT CASE WHEN DATE(tanggal) <= '.$a.' THEN DATE(tanggal) END) d_a,
			DATEDIFF('.$a.', MAX(CASE WHEN DATE(tanggal) <= '.$a.' THEN DATE(tanggal) END)) s_a, COUNT(DISTINCT DATE(tanggal)) d_b,
			DATEDIFF('.$b.', MAX(DATE(tanggal))) s_b FROM jubelio_orders WHERE customer_id IS NOT NULL AND tanggal <= '
			.$this->db->escape($sampai.' 23:59:59').' GROUP BY customer_id';
		$rows = $this->db->query("SELECT CASE WHEN m.d_a = 0 THEN '".self::NEW_KEY."' ELSE ".Rfm_segment::sql('m.d_a', 'm.s_a')
			.' END awal, '.Rfm_segment::sql('m.d_b', 'm.s_b').' akhir, COUNT(*) n FROM ('.$in.') m GROUP BY awal, akhir')->result_array();
		$matrix = array();
		foreach ($rows as $r) $matrix[$r['awal']][$r['akhir']] = (int) $r['n'];
		return $matrix;
	}

	/** @return string|NULL tanggal order Jubelio paling awal — pelanggan pada bulan itu belum tentu benar-benar baru */
	public function data_start()
	{
		return $this->db->select('MIN(DATE(tanggal)) awal', FALSE)->get('jubelio_orders')->row('awal');
	}

	/** Tambah rate_N: kembali_N / layak_N dalam persen bulat, NULL bila belum ada yang layak */
	public static function with_rates(array $r)
	{
		foreach (self::WINDOWS as $n) {
			$r['rate_'.$n] = (int) $r['layak_'.$n] > 0 ? (int) round($r['kembali_'.$n] / $r['layak_'.$n] * 100) : NULL;
		}
		return $r;
	}

	/** @return array jumlah semua kohort (baru, layak_N, kembali_N, pernah) + rate_N */
	public static function cohort_total(array $cohorts)
	{
		$keys = array('baru', 'pernah');
		foreach (self::WINDOWS as $n) array_push($keys, 'layak_'.$n, 'kembali_'.$n);
		$sum = array_fill_keys($keys, 0);
		foreach ($cohorts as $c) foreach ($keys as $k) $sum[$k] += (int) $c[$k];
		return self::with_rates($sum);
	}

	/** @param array $rows grup => pelanggan, total — semua FREQUENCY tampil (0 bila kosong) */
	public static function frequency_rows(array $rows)
	{
		$all = array_sum(array_column($rows, 'total'));
		$out = array();
		foreach (self::FREQUENCY as $min => $label) {
			$n = isset($rows[$min]) ? (int) $rows[$min]['pelanggan'] : 0;
			$t = isset($rows[$min]) ? (float) $rows[$min]['total'] : 0;
			$out[] = array('label' => $label, 'pelanggan' => $n, 'belanja' => $n ? (int) round($t / $n) : 0,
				'porsi' => $all > 0 ? (int) round($t / $all * 100) : 0);
		}
		return $out;
	}

	/** @return array jumlah per jenis perpindahan (move_kind): baru, naik, kembali, turun, tetap */
	public static function movement_summary(array $matrix)
	{
		$sum = array_fill_keys(array_keys(self::MOVES), 0);
		foreach ($matrix as $from => $row) foreach ($row as $to => $n) $sum[self::move_kind($from, $to)] += $n;
		return $sum;
	}

	/**
	 * baru (belum pernah belanja → belanja), naik (segmen aktif ke yang lebih baik), kembali (tidak aktif → aktif lagi), turun (ke
	 * segmen yang lebih jauh), tetap. Urutan Rfm_segment::SEGMENTS = dari yang terbaik.
	 */
	public static function move_kind($from, $to)
	{
		if ($from === self::NEW_KEY) return 'baru';
		$rank = array_flip(array_keys(Rfm_segment::SEGMENTS));
		if ($rank[$to] === $rank[$from]) return 'tetap';
		if ($rank[$to] > $rank[$from]) return 'turun';
		return in_array($from, self::ACTIVE, TRUE) ? 'naik' : 'kembali';
	}
}

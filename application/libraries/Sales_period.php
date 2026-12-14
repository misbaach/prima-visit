<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Periode laporan penjualan Primaderma Center (/pdc/penjualan) + periode pembanding yang sama panjang (keputusan 14 Des 2026):
 * preset bulanan digeser per bulan (1–14 Des ↔ 1–14 Nov; bulan penuh ↔ bulan penuh sebelumnya), rentang pilihan sendiri
 * digeser sepanjang jumlah harinya. Kelas murni (tanpa database), diuji di tools/tests/unit/sales_period.php.
 */
class Sales_period {

	/** kode => [label, mundur berapa bulan dari bulan ini untuk awal periode, sampai akhir bulan lalu?, geser pembanding (bulan)] */
	const PRESETS = array(
		'bulan'      => array('Bulan ini', 0, FALSE, 1),
		'bulan-lalu' => array('Bulan lalu', 1, TRUE, 1),
		'3-bulan'    => array('3 bulan', 2, FALSE, 3),
		'12-bulan'   => array('12 bulan', 11, FALSE, 12),
	);
	const CUSTOM    = 'pilih';
	const MAX_DAYS  = 1100;   // rentang pilihan sendiri maks. ±3 tahun
	const DAILY_MAX = 62;     // ≤ 62 hari: grafik per hari, lebih panjang: per bulan

	/**
	 * @param string $kode  kunci PRESETS atau 'pilih' (rentang $dari–$sampai, Y-m-d); tidak dikenal / tidak sah → 'bulan'
	 * @return array kode, dari, sampai, prev_dari, prev_sampai, grain ('hari' | 'bulan')
	 */
	public static function resolve($kode, $dari, $sampai, $today)
	{
		if ($kode === self::CUSTOM && self::valid_range($dari, $sampai)){
			$days = self::days($dari, $sampai);
			$prev = date('Y-m-d', strtotime($dari.' -1 day'));
			return self::_period(self::CUSTOM, $dari, $sampai, date('Y-m-d', strtotime($prev.' -'.($days - 1).' days')), $prev);
		}
		$kode = isset(self::PRESETS[$kode]) ? $kode : 'bulan';
		list(, $back, $last_month, $shift) = self::PRESETS[$kode];
		$dari   = self::shift_months(date('Y-m-01', strtotime($today)), $back);
		$sampai = $last_month ? date('Y-m-t', strtotime($dari)) : $today;
		return self::_period($kode, $dari, $sampai, self::shift_months($dari, $shift), self::shift_months($sampai, $shift));
	}

	/** Tanggal mundur $n bulan; tanggal akhir bulan tetap akhir bulan, tanggal lain dipotong ke akhir bulan tujuan (31 Mar → 28/29 Feb) */
	public static function shift_months($date, $n)
	{
		$time  = strtotime($date);
		$first = strtotime(date('Y-m-01', $time).' -'.(int) $n.' months');
		$last  = (int) date('t', $first);
		$day   = date('Y-m-t', $time) === $date ? $last : min($last, (int) date('j', $time));
		return date('Y-m-', $first).sprintf('%02d', $day);
	}

	public static function valid_range($dari, $sampai)
	{
		foreach (array($dari, $sampai) as $d){
			if ( ! is_string($d) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) || ! checkdate($m[2], $m[3], $m[1])) return FALSE;
		}
		return $dari <= $sampai && self::days($dari, $sampai) <= self::MAX_DAYS;
	}

	/** @return int jumlah hari termasuk kedua ujung */
	public static function days($dari, $sampai)
	{
		return (int) round((strtotime($sampai) - strtotime($dari)) / 86400) + 1;
	}

	/** @return string[] bulan Y-m dari $dari sampai $sampai (sumbu grafik per bulan) */
	public static function months($dari, $sampai)
	{
		$out = array();
		for ($m = substr($dari, 0, 7); $m <= substr($sampai, 0, 7); $m = date('Y-m', strtotime($m.'-01 +1 month'))) $out[] = $m;
		return $out;
	}

	protected static function _period($kode, $dari, $sampai, $prev_dari, $prev_sampai)
	{
		$grain = self::days($dari, $sampai) <= self::DAILY_MAX ? 'hari' : 'bulan';
		return compact('kode', 'dari', 'sampai', 'prev_dari', 'prev_sampai', 'grain');
	}
}

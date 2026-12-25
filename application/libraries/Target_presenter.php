<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Tampilan Target & KPI (revisi UI 26 Des 2026, docs/keputusan/2026-12-26-revisi-ui-target.md) — tanpa database:
 * KPI yang dipakai bulan ini (= minimal satu BA punya target untuk KPI itu, tanpa kolom baru), capaian per BA per KPI,
 * total tim per KPI, dan status laju dibanding waktu berjalan (aturan sama dengan Performa BA: Performance_presenter::status).
 */
class Target_presenter {

	/** Urutan & label pendek KPI di halaman ini (Target_model::METRICS tetap urutan lama untuk dashboard BA) */
	const LABEL = array('konsumen' => 'Data konsumen', 'penjualan' => 'Nilai penjualan', 'terjual' => 'Unit terjual',
		'konversi' => 'Konversi');
	/** Satuan di kolom isian target (Nilai penjualan memakai awalan Rp) */
	const UNIT = array('konsumen' => 'org', 'penjualan' => '', 'terjual' => 'unit', 'konversi' => '%');
	/** KPI terpilih bawaan bila bulan ini & bulan lalu belum punya target */
	const DEFAULT_KPIS = array('konsumen', 'penjualan');
	/** Peringatan "target berlaku seluruh bulan" di Atur target mulai hari ke-N bulan berjalan */
	const LATE_FROM_DAY = 8;
	const EMPTY_REAL = array('konsumen' => 0, 'konsumen_baru' => 0, 'konsumen_loyal' => 0, 'konsumen_beli' => 0, 'terjual' => 0,
		'penjualan' => 0.0, 'konversi' => 0.0);

	/** @return string[] KPI (urut LABEL) yang punya target untuk minimal satu BA */
	public static function active(array $targets)
	{
		return array_values(array_filter(array_keys(self::LABEL), function ($m) use ($targets) {
			foreach ($targets as $t) if ($t[$m] !== NULL) return TRUE;
			return FALSE;
		}));
	}

	/** KPI terpilih saat membuka Atur target: bulan ini → bulan lalu → bawaan */
	public static function preset(array $targets, array $previous)
	{
		return self::active($targets) ?: (self::active($previous) ?: self::DEFAULT_KPIS);
	}

	public static function real(array $real, $id)
	{
		return isset($real[$id]) ? $real[$id] + self::EMPTY_REAL : self::EMPTY_REAL;
	}

	/** @return array real, goal (NULL = tanpa target), pct, bar (0–100), status */
	public static function cell($metric, array $real, $target, array $time)
	{
		$goal = $target ? $target[$metric] : NULL;
		$pct  = $goal ? (int) round($real[$metric] / $goal * 100) : NULL;
		return array('real' => $real[$metric], 'goal' => $goal, 'pct' => $pct, 'bar' => $pct === NULL ? 0 : min(100, $pct),
			'status' => self::status($pct, $time, $metric));
	}

	/** Baris capaian satu BA: sel per KPI dipakai + status keseluruhan (rata-rata persen KPI bertarget, maks. 150%) */
	public static function row(array $real, $target, array $kpis, array $time)
	{
		$cells = array();
		foreach ($kpis as $m) $cells[$m] = self::cell($m, $real, $target, $time);
		$scores = array_filter(array_column($cells, 'pct'), function ($p) { return $p !== NULL; });
		$score  = $scores ? (int) round(array_sum(array_map(function ($p) {
			return min(Performance_model::MAX_SCORE_PCT, $p);
		}, $scores)) / count($scores)) : NULL;
		return array('cells' => $cells, 'score' => $score, 'status' => self::status($score, $time, 'target'));
	}

	/**
	 * Total tim satu KPI, hanya BA yang punya target KPI itu. Konversi = rasio tim (membeli / data konsumen) vs rata-rata target.
	 * @param array $reals id => realisasi (lihat real())
	 */
	public static function team($metric, array $reals, array $targets, array $time)
	{
		$ids  = array_keys(array_filter($targets, function ($t) use ($metric) { return $t[$metric] !== NULL; }));
		$mine = array_intersect_key($reals, array_flip($ids));
		$goal = $ids ? array_sum(array_map(function ($id) use ($targets, $metric) { return $targets[$id][$metric]; }, $ids)) : 0;
		if ($metric === 'konversi'){
			$base = array_sum(array_column($mine, 'konsumen'));
			$real = $base ? round(array_sum(array_column($mine, 'konsumen_beli')) / $base * 100, 1) : 0.0;
			$goal = $ids ? round($goal / count($ids), 1) : 0;
		} else {
			$real = array_sum(array_column($mine, $metric));
		}
		$pct = $goal ? round($real / $goal * 100, 1) : NULL;
		return array('real' => $real, 'goal' => $goal, 'pct' => $pct, 'bar' => $pct === NULL ? 0 : min(100, $pct), 'n' => count($ids),
			'status' => self::status($pct, $time, $metric));
	}

	/** Status laju; bulan yang belum mulai tanpa status. Konversi = rasio, dibanding 100% target */
	public static function status($pct, array $time, $metric)
	{
		if ($pct === NULL || $time['elapsed'] <= 0) return NULL;
		return Performance_presenter::status($pct, $time, $metric === 'konversi' ? 'konversi' : 'target');
	}

	/** Sisa hari untuk peringatan di Atur target bila bulan berjalan sudah lewat minggu pertama (NULL = tanpa peringatan) */
	public static function late(array $time)
	{
		return $time['current'] && $time['elapsed'] >= self::LATE_FROM_DAY ? $time['days'] - $time['elapsed'] : NULL;
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Pencocokan ekspor bulanan dengan laporan harian BA (migrasi 085, docs/keputusan/2026-12-18-live-selling-pdc.md §4.5).
 * Tanda tidak memblokir apa pun; Supervisor yang memutuskan saat verifikasi.
 * - TikTok (per sesi): sesi ekspor dipasangkan dengan laporan di akun yang sama bila jam mulai selisih ≤ 15 menit (terdekat
 *   dulu). Tanda: sesi tanpa laporan, laporan tanpa sesi ekspor, durasi berbeda > 10 menit.
 * - Shopee (rekap sebulan): jumlah live ≠ jumlah laporan, atau total durasi berbeda > 5 %.
 */
class Live_export_match {

	const WINDOW       = 900;
	const DURATION_GAP = 600;
	const PERCENT      = 5;
	const STATUS = array('cocok' => 'Cocok', 'durasi' => 'Durasi berbeda', 'tanpa_laporan' => 'Tanpa laporan BA',
		'tanpa_ekspor' => 'Tidak ada di ekspor');

	/**
	 * @param array[] $exported sesi ekspor TikTok (mulai, durasi_detik, …)
	 * @param array[] $reports  laporan harian akun itu di bulan yang sama (mulai, durasi_detik, …)
	 * @return array[] ekspor|NULL, laporan|NULL, status (kunci STATUS) — urut jam mulai
	 */
	public static function tiktok(array $exported, array $reports)
	{
		$exported = array_values($exported);
		$reports  = array_values($reports);
		$pairs = self::_pairs($exported, $reports);
		$rows  = array();
		foreach ($exported as $i => $e) $rows[] = self::_row($e, isset($pairs[$i]) ? $reports[$pairs[$i]] : NULL);
		foreach (array_diff_key($reports, array_flip($pairs)) as $r) $rows[] = self::_row(NULL, $r);
		usort($rows, function ($a, $b) { return strcmp(self::_start($a), self::_start($b)); });
		return $rows;
	}

	/** @return array sesi & durasi ekspor vs laporan + tanda[] ('sesi', 'durasi') */
	public static function shopee(array $sum, array $reports)
	{
		$secs  = array_sum(array_column($reports, 'durasi_detik'));
		$exp   = (int) $sum['durasi_detik'];
		$flags = array();
		if ((int) $sum['sesi'] !== count($reports)) $flags[] = 'sesi';
		if (abs($exp - $secs) * 100 > max($exp, 1) * self::PERCENT) $flags[] = 'durasi';
		return array('sesi_ekspor' => (int) $sum['sesi'], 'sesi_laporan' => count($reports), 'durasi_ekspor' => $exp,
			'durasi_laporan' => $secs, 'tanda' => $flags);
	}

	/** @return int jumlah tanda dari hasil tiktok() / shopee() */
	public static function flags($platform, array $match)
	{
		if ($platform === 'shopee') return count($match['tanda']);
		return count(array_filter($match, function ($r) { return $r['status'] !== 'cocok'; }));
	}

	/** @return int[] indeks ekspor => indeks laporan; pasangan dengan selisih jam mulai terkecil dulu */
	protected static function _pairs(array $exported, array $reports)
	{
		$cand = array();
		foreach ($exported as $i => $e) foreach ($reports as $j => $r){
			$gap = abs(strtotime($e['mulai']) - strtotime($r['mulai']));
			if ($gap <= self::WINDOW) $cand[] = array($gap, $i, $j);
		}
		sort($cand);
		$pairs = array();
		foreach ($cand as $c) if ( ! isset($pairs[$c[1]]) && ! in_array($c[2], $pairs, TRUE)) $pairs[$c[1]] = $c[2];
		return $pairs;
	}

	protected static function _row(array $e = NULL, array $r = NULL)
	{
		if ( ! $r) $status = 'tanpa_laporan';
		elseif ( ! $e) $status = 'tanpa_ekspor';
		else $status = abs((int) $e['durasi_detik'] - (int) $r['durasi_detik']) > self::DURATION_GAP ? 'durasi' : 'cocok';
		return array('ekspor' => $e, 'laporan' => $r, 'status' => $status);
	}

	protected static function _start(array $row)
	{
		return $row['ekspor'] ? $row['ekspor']['mulai'] : $row['laporan']['mulai'];
	}
}

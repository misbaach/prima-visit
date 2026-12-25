<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Peringkat Performa BA per tab (revisi UI 25 Des 2026): urutan, angka utama, persen target, dan status laju
 * (Sesuai jalur / Sedikit tertinggal / Tertinggal) dibanding waktu berjalan. Dipakai views/performa/index.php & _rapor.php.
 */
class Performance_presenter {

	const TABS = array(
		'target' => 'Capaian target', 'penjualan' => 'Nilai penjualan', 'konsumen' => 'Data konsumen', 'konversi' => 'Konversi',
	);

	/** Status laju => label pil */
	const STATUS = array('sesuai' => 'Sesuai jalur', 'sedikit' => 'Sedikit tertinggal', 'tertinggal' => 'Tertinggal');

	public static function tab($value)
	{
		return isset(self::TABS[$value]) ? $value : 'target';
	}

	/** @return array baris board diurutkan untuk tab, tiap baris + 'p' (persen target metrik tab, NULL = tanpa target) */
	public static function rank(array $rows, $tab)
	{
		foreach ($rows as $id => $r) $rows[$id]['p'] = self::pct($r, $tab);
		uasort($rows, function ($a, $b) use ($tab) {
			return self::sort_value($b, $tab) <=> self::sort_value($a, $tab) ?: $b['konsumen'] <=> $a['konsumen']
				?: strcmp($a['ba']['nama_lengkap'], $b['ba']['nama_lengkap']);
		});
		return $rows;
	}

	public static function pct(array $r, $tab)
	{
		return $tab === 'target' ? $r['target_score'] : $r['pct'][$tab];
	}

	/** Capaian target: tanpa target paling bawah; tab lain: nilai mentah (siapa paling banyak) */
	protected static function sort_value(array $r, $tab)
	{
		if ($tab === 'target') return $r['target_score'] === NULL ? -1 : $r['target_score'];
		return (float) $r[$tab];
	}

	/**
	 * Laju dibanding waktu berjalan ($time['pct']; bulan lalu = 100). Konversi adalah rasio, jadi dibanding 100% target.
	 * @return string|null sesuai | sedikit | tertinggal; NULL = tanpa target
	 */
	public static function status($p, array $time, $tab)
	{
		if ($p === NULL) return NULL;
		$pace = $tab === 'konversi' ? 100 : $time['pct'];
		if ($p >= $pace) return 'sesuai';
		return $p >= $pace - Performance_model::PACE_TOLERANCE ? 'sedikit' : 'tertinggal';
	}

	/** Angka utama di podium / daftar */
	public static function value(array $r, $tab)
	{
		switch ($tab){
			case 'penjualan': return rupiah_singkat($r['penjualan']);
			case 'konsumen':  return angka($r['konsumen']);
			case 'konversi':  return angka($r['konversi'], 1).'%';
		}
		return $r['target_score'] === NULL ? '—' : $r['target_score'].'%';
	}

	/** Keterangan di bawah angka: $short = podium HP ("78 / 90") */
	public static function sub(array $r, $tab, $short = FALSE)
	{
		$goal = $r['target'] ? $r['target'] : NULL;
		$of   = $short ? ' / ' : ' dari ';
		if ($tab === 'konversi') return angka($r['konsumen_beli']).$of.angka($r['konsumen']).($short ? '' : ' konsumen membeli');
		if ($tab === 'penjualan') return $goal && $goal['penjualan']
			? ($short ? '' : 'dari ').rupiah_singkat($goal['penjualan']) : ($short ? '' : 'Tanpa target');
		if ($tab === 'target' && $r['target_score'] === NULL) return 'Belum ada target';
		if ( ! $goal || ! $goal['konsumen']) return $tab === 'target' ? ($short ? 'rata-rata KPI' : 'Rata-rata KPI bertarget') : '';
		return angka($r['konsumen']).($short ? ' / ' : ' dari ').angka($goal['konsumen']).($short ? '' : ' data konsumen');
	}

	/** Ringkasan satu baris di atas podium */
	public static function team_line(array $rows, array $team, array $time, $tab)
	{
		$scored = array_filter($rows, function ($r) { return $r['p'] !== NULL; });
		$counts = array_count_values(array_map(function ($r) use ($time, $tab) { return self::status($r['p'], $time, $tab); }, $scored));
		$parts  = array(self::team_lead($scored, $team, $tab));
		foreach (self::STATUS as $key => $label){
			$n = isset($counts[$key]) ? $counts[$key] : 0;
			$parts[] = $n.($key === 'sesuai' ? ' BA ' : ' ').mb_strtolower($label);
		}
		if (count($rows) > count($scored)) $parts[] = (count($rows) - count($scored)).' belum punya target';
		return implode(' · ', $parts);
	}

	protected static function team_lead(array $scored, array $team, $tab)
	{
		$avg = $scored ? (int) round(array_sum(array_column($scored, 'p')) / count($scored)) : NULL;
		$of  = $avg === NULL ? '' : ' · rata-rata '.$avg.'% dari target';
		switch ($tab){
			case 'penjualan': return 'Total tim '.rupiah_singkat($team['penjualan']).$of;
			case 'konsumen':  return 'Total tim '.angka($team['konsumen']).' data konsumen'.$of;
			case 'konversi':  return 'Konversi tim '.angka($team['konversi'], 1).'%'.$of;
		}
		return $avg === NULL ? 'Belum ada target bulan ini' : 'Rata-rata tim '.$avg.'% dari target';
	}

	/** Kalimat di bawah cincin rapor: posisi vs waktu berjalan + sisa target data konsumen */
	public static function pace_note(array $r, array $time)
	{
		if ($r['target_score'] === NULL) return 'Belum ada target bulan ini — atur di Target & KPI.';
		$goal = $r['target']['konsumen'];
		$need = $goal ? max(0, (int) $goal - $r['konsumen']) : NULL;
		$done = $need === NULL ? '' : ($need ? ' Kurang '.angka($need).' data konsumen dari target.' : ' Target data konsumen tercapai.');
		if ( ! $time['current']) return 'Bulan sudah selesai.'.$done;
		$pos  = ($r['target_score'] >= $time['pct'] ? 'Di atas' : 'Di bawah').' waktu berjalan ('.$time['pct'].'%).';
		$left = $time['days'] - $time['elapsed'];
		if ($need === NULL) return $pos;
		return $pos.($need ? ' Perlu '.angka($need).' data konsumen lagi dalam '.$left.' hari.' : ' Target data konsumen tercapai.');
	}
}

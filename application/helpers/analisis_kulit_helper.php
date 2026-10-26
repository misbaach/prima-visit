<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/*
 * Komponen tampilan Analisis Kulit (lihat & riwayat customer).
 * Penilaian hanya dari status LineVu; selisih angka ditampilkan netral (naik/turun) tanpa warna baik/buruk.
 * Makna tidak pernah hanya lewat warna: setiap chip berisi ikon + teks.
 */

if ( ! function_exists('skin_value')){
	function skin_value($v, $suffix = '')
	{
		return $v !== NULL && $v !== '' ? (int) $v.$suffix : '—';
	}
}

if ( ! function_exists('skin_status_badge')){
	/** Status LineVu: Baik / Normal / Buruk (sebum: Kering … Berminyak) */
	function skin_status_badge($status)
	{
		$tone = array('Baik' => 'bg-brand-mint-50 text-brand-mint-900 ring-brand-mint-300', 'Buruk' => 'bg-red-50 text-red-800 ring-red-200');
		$c    = isset($tone[$status]) ? $tone[$status] : 'bg-line-100 text-ink-800 ring-line-300';
		return '<span class="inline-flex items-center whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset '.$c.'">'.html_escape($status ?: '—').'</span>';
	}
}

if ( ! function_exists('skin_verdict_chip')){
	/** Hasil Skin_analysis_model::verdict(): membaik | memburuk | tetap | berubah */
	function skin_verdict_chip($verdict)
	{
		$map = array(
			'membaik'  => array('trend-up', 'Membaik', 'bg-brand-mint-50 text-brand-mint-900 ring-brand-mint-300'),
			'memburuk' => array('trend-down', 'Memburuk', 'bg-red-50 text-red-800 ring-red-200'),
			'tetap'    => array('minus-circle', 'Tetap', 'bg-line-100 text-ink-800 ring-line-300'),
			'berubah'  => array('refresh', 'Berubah', 'bg-brand-peach-50 text-brand-peach-900 ring-brand-peach-200'),
		);
		list($ic, $text, $c) = $map[$verdict];
		return '<span class="inline-flex items-center gap-1 whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-semibold ring-1 ring-inset '.$c.'">'.icon($ic, 'h-3.5 w-3.5').$text.'</span>';
	}
}

if ( ! function_exists('skin_delta')){
	/** Selisih netral: "naik 4", "turun 2%", "sama" ('' bila salah satu kosong) */
	function skin_delta($from, $to, $unit = '')
	{
		if ($from === NULL || $to === NULL) return '';
		$d = (int) $to - (int) $from;
		return $d === 0 ? 'sama' : ($d > 0 ? 'naik ' : 'turun ').abs($d).$unit;
	}
}

if ( ! function_exists('skin_photo_src')){
	/** URL foto bertanda tangan (disajikan tanpa memuat framework) — pakai hanya di halaman yang sudah memeriksa izin */
	function skin_photo_src($path)
	{
		require_once APPPATH.'libraries/Skin_photo_url.php';
		return Skin_photo_url::url($path);
	}
}

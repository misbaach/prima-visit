<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Tampilan hasil Mark-Vu (migrasi 102). Tingkat 1–5 mengikuti warna laporan Mark-Vu: 1 merah (paling perlu perawatan) …
 * 5 hijau (paling baik); label teks dari Markvu_report::LEVELS agar tidak bergantung pada warna saja.
 */

require_once APPPATH.'libraries/Markvu_report.php';

if ( ! function_exists('markvu_bar_class')){
	/** Warna batang nilai per tingkat */
	function markvu_bar_class($tingkat)
	{
		$bars = array(1 => 'bg-red-500', 2 => 'bg-orange-500', 3 => 'bg-amber-500', 4 => 'bg-sky-500', 5 => 'bg-green-700');
		return isset($bars[(int) $tingkat]) ? $bars[(int) $tingkat] : 'bg-line-300';
	}
}

if ( ! function_exists('markvu_level_badge')){
	/** Lencana tingkat (label kita; keterangan asli Mark-Vu sebagai title) */
	function markvu_level_badge($tingkat, $keterangan = '')
	{
		$tones = array(1 => 'bg-red-50 text-red-800 ring-red-200', 2 => 'bg-brand-peach-50 text-brand-peach-900 ring-brand-peach-200',
			3 => 'bg-amber-100 text-amber-900 ring-amber-200', 4 => 'bg-brand-mint-50 text-brand-mint-900 ring-brand-mint-300',
			5 => 'bg-brand-mint-50 text-brand-mint-900 ring-brand-mint-300');
		$t = (int) $tingkat;
		if ( ! isset($tones[$t])) return '';
		$title = $keterangan !== '' ? ' title="'.html_escape($keterangan).'"' : '';
		return '<span class="inline-flex items-center whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset '
			.$tones[$t].'"'
			.$title.' data-markvu-level="'.$t.'">'.html_escape(Markvu_report::LEVELS[$t]).'</span>';
	}
}

if ( ! function_exists('markvu_status_badge')){
	/** Terhubung ke Data Customer (tanpa lencana), Belum terhubung, atau Menunggu data (Tahap 2B — laporan belum terambil) */
	function markvu_status_badge($customer_id, $pending = FALSE)
	{
		if ($pending){
			return '<span class="inline-flex items-center gap-1 whitespace-nowrap rounded-full bg-sky-50 px-2 py-0.5 text-xs font-medium '
				.'text-sky-900 ring-1 ring-inset ring-sky-200" data-markvu-pending-badge>Menunggu data</span>';
		}
		return $customer_id
			? ''
			: '<span class="inline-flex items-center gap-1 whitespace-nowrap rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium '
				.'text-amber-900 ring-1 ring-inset ring-amber-200" data-markvu-unlinked>Belum terhubung</span>';
	}
}

if ( ! function_exists('markvu_texts')){
	/** Isi kartu teks laporan / Baumann (kesimpulan, perhatian, saran) — teks vendor di-escape; '' bila semuanya kosong */
	function markvu_texts(array $teks)
	{
		$labels = array('kesimpulan' => 'Kesimpulan', 'perhatian' => 'Yang perlu diperhatikan', 'saran' => 'Saran perawatan');
		$html = '';
		foreach (array_filter(array_intersect_key($teks, $labels), 'strlen') as $key => $t){
			$html .= '<div><h3 class="text-sm font-semibold text-ink-900">'.$labels[$key].'</h3>'
				.'<p class="mt-1 whitespace-pre-line text-sm text-ink-700">'.html_escape($t).'</p></div>';
		}
		return $html;
	}
}

if ( ! function_exists('markvu_bar')){
	/** Batang nilai 0–100 berwarna tingkat; '' bila nilai tidak ada */
	function markvu_bar($nama, $nilai, $tingkat)
	{
		if ($nilai === NULL) return '';
		// span (bukan div): juga dipakai di dalam <summary> yang hanya boleh berisi elemen sebaris
		return '<span class="mt-1.5 block h-2 overflow-hidden rounded-full bg-line-100" role="img" aria-label="'.html_escape($nama).' '
			.(int) $nilai.' dari 100"><span class="block h-full rounded-full '.markvu_bar_class($tingkat).'" style="width: '
			.max(2, min(100, (int) $nilai)).'%"></span></span>';
	}
}

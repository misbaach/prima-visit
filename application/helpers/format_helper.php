<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/*
| Format teks untuk tampilan & ekspor: tanggal Indonesia, durasi, rupiah, angka KPI, nomor HP, nama produk,
| ringkasan item LogBook, dan status stok.
*/

if ( ! function_exists('tanggal_indo'))
{
	/**
	 * @param string|int $date   tanggal (teks) atau timestamp
	 * @param string     $format full "Senin, 5 Oktober 2026" · short "5 Okt" · bulan "Oktober 2026" · day "Sen"
	 */
	function tanggal_indo($date, $format = 'full')
	{
		static $hari  = array('Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu');
		static $bulan = array(1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember');
		$ts = is_numeric($date) ? (int) $date : strtotime($date);
		$h  = $hari[(int) date('w', $ts)];
		$b  = $bulan[(int) date('n', $ts)];
		$formats = array('day' => substr($h, 0, 3), 'bulan' => $b.' '.date('Y', $ts), 'short' => date('j', $ts).' '.substr($b, 0, 3));
		return isset($formats[$format]) ? $formats[$format] : $h.', '.date('j', $ts).' '.$b.' '.date('Y', $ts);
	}
}

if ( ! function_exists('date_range'))
{
	/** Semua tanggal (Y-m-d) dari $from sampai $to, inklusif */
	function date_range($from, $to)
	{
		$days = array();
		for ($d = new DateTime($from), $end = new DateTime($to); $d <= $end; $d->modify('+1 day'))
		{
			$days[] = $d->format('Y-m-d');
		}
		return $days;
	}
}

if ( ! function_exists('durasi'))
{
	/** "5j 12m" antara dua waktu; NULL bila salah satu kosong atau tidak positif */
	function durasi($from, $to)
	{
		if ( ! $from || ! $to)
		{
			return NULL;
		}
		$m = (int) round((strtotime($to) - strtotime($from)) / 60);
		return $m > 0 ? floor($m / 60).'j '.($m % 60).'m' : NULL;
	}
}

if ( ! function_exists('normalize_hp'))
{
	/** Hanya digit, awalan 62 → 0 (format penyimpanan) */
	function normalize_hp($hp)
	{
		$digits = preg_replace('/\D/', '', (string) $hp);
		return strpos($digits, '62') === 0 ? '0'.substr($digits, 2) : $digits;
	}
}

if ( ! function_exists('format_hp'))
{
	/** 081234567890 → 0812-3456-7890 */
	function format_hp($hp)
	{
		$d = normalize_hp($hp);
		if (strlen($d) <= 4) return $d;
		return trim(substr($d, 0, 4).'-'.substr($d, 4, 4).(strlen($d) > 8 ? '-'.substr($d, 8) : ''), '-');
	}
}

if ( ! function_exists('nama_ringkas'))
{
	/** Nama produk tanpa awalan merek "PRIMADERMA" untuk daftar padat (nama lengkap tetap di title / surat) */
	function nama_ringkas($nama)
	{
		$short = preg_replace('/^PRIMADERMA\s+/i', '', (string) $nama);
		return $short !== '' ? $short : (string) $nama;
	}
}

if ( ! function_exists('item_summary'))
{
	/** Ringkasan item LogBook, mis. array("2 Sample", "1 Tester", "1 Beli") — tester dihitung per produk */
	function item_summary($items)
	{
		static $labels = array('Sample' => 'Sample', 'Tester' => 'Tester', 'Purchase' => 'Beli');
		$sum = array_fill_keys(array_keys($labels), 0);
		foreach ($items as $it)
		{
			$sum[$it['jenis_item']] += $it['jenis_item'] === 'Tester' ? 1 : (int) $it['jumlah'];
		}
		$out = array();
		foreach (array_filter($sum) as $jenis => $n) $out[] = $n.' '.$labels[$jenis];
		return $out;
	}
}

if ( ! function_exists('stock_status'))
{
	function stock_status($stok, $min)
	{
		if ((int) $stok <= 0) return 'Habis';
		return (int) $stok <= (int) $min ? 'Menipis' : 'Aman';
	}
}

if ( ! function_exists('rupiah'))
{
	function rupiah($v)
	{
		return 'Rp '.number_format((float) $v, 0, ',', '.');
	}
}

if ( ! function_exists('rupiah_singkat'))
{
	/** Rp 1,25 M · Rp 12,5 jt · Rp 950 rb · Rp 500 */
	function rupiah_singkat($v)
	{
		$v = (float) $v;
		if ($v >= 1e9) return 'Rp '.angka_ringkas($v / 1e9).' M';
		if ($v >= 1e6) return 'Rp '.angka_ringkas($v / 1e6).' jt';
		if ($v >= 1e3) return 'Rp '.number_format($v / 1e3, 0, ',', '.').' rb';
		return 'Rp '.number_format($v, 0, ',', '.');
	}
}

if ( ! function_exists('angka_ringkas'))
{
	/** Maksimal 2 desimal tanpa nol di belakang: 1,50 → "1,5"; 2,00 → "2" */
	function angka_ringkas($v)
	{
		return rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',');
	}
}

if ( ! function_exists('format_kpi'))
{
	/** Nilai KPI sesuai metriknya: penjualan → rupiah, konversi → persen, lainnya → bilangan bulat */
	function format_kpi($metric, $value, $short = TRUE)
	{
		if ($value === NULL) return '—';
		if ($metric === 'penjualan') return $short ? rupiah_singkat($value) : rupiah($value);
		if ($metric === 'konversi') return number_format((float) $value, 1, ',', '.').'%';
		return number_format((float) $value, 0, ',', '.');
	}
}

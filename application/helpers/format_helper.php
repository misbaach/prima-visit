<?php

defined('BASEPATH') OR exit('No direct script access allowed');

if ( ! function_exists('uuid')){
	/** UUID v4 acak, mis. nama berkas unggahan (Image_store) */
	function uuid()
	{
		$bytes    = random_bytes(16);
		$bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
		$bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
	}
}

if ( ! function_exists('input_str')){
	/**
	 * Nilai input GET/POST sebagai teks: parameter berbentuk array (mis. ?bulan[]=x, dikirim orang iseng / pemindai)
	 * menjadi '' — bukan "Array" + peringatan PHP.
	 */
	function input_str($value)
	{
		return is_scalar($value) ? (string) $value : '';
	}
}

if ( ! function_exists('tanggal_indo')){
	/**
	 * @param string|int $date
	 * @param string     $format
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

if ( ! function_exists('rentang_tanggal')){
	/** Rentang tanggal ringkas (Y-m-d): "1–17 Des 2026", "1 Okt – 17 Des 2026", "1 Des 2025 – 17 Des 2026", satu hari "17 Des 2026" */
	function rentang_tanggal($dari, $sampai)
	{
		$end = tanggal_indo($sampai, 'short').' '.substr($sampai, 0, 4);
		if ($dari === $sampai) return $end;
		if (substr($dari, 0, 7) === substr($sampai, 0, 7)) return date('j', strtotime($dari)).'–'.$end;
		$year = substr($dari, 0, 4) !== substr($sampai, 0, 4) ? ' '.substr($dari, 0, 4) : '';
		return tanggal_indo($dari, 'short').$year.' – '.$end;
	}
}

if ( ! function_exists('waktu_lalu')){
	/** Waktu relatif ringkas untuk notifikasi: "baru saja", "5 menit lalu", "3 jam lalu", "kemarin 14.20", "12 Nov 09.15" (beda tahun: "12 Nov 2025 09.15") */
	function waktu_lalu($datetime, $now = NULL)
	{
		$ts  = strtotime($datetime);
		$now = $now ?: time();
		$m   = (int) floor(($now - $ts) / 60);
		if ($m < 1) return 'baru saja';
		if ($m < 60) return $m.' menit lalu';
		if (date('Y-m-d', $ts) === date('Y-m-d', $now)) return floor($m / 60).' jam lalu';
		if (date('Y-m-d', $ts) === date('Y-m-d', strtotime('-1 day', $now))) return 'kemarin '.date('H.i', $ts);
		return tanggal_indo($ts, 'short').(date('Y', $ts) !== date('Y', $now) ? ' '.date('Y', $ts) : '').' '.date('H.i', $ts);
	}
}

if ( ! function_exists('lama_proses')){
	/** Lama proses ringkas dari jam: "< 1 jam", "5 jam", "2,5 hari" (Laporan Kiriman) */
	function lama_proses($hours)
	{
		if ($hours === NULL) return '—';
		if ($hours < 1) return '< 1 jam';
		if ($hours < 24) return round($hours).' jam';
		return str_replace('.', ',', (string) round($hours / 24, 1)).' hari';
	}
}

if ( ! function_exists('date_range')){
	function date_range($from, $to)
	{
		$days = array();
		for ($d = new DateTime($from), $end = new DateTime($to); $d <= $end; $d->modify('+1 day')){
			$days[] = $d->format('Y-m-d');
		}
		return $days;
	}
}

if ( ! function_exists('durasi')){
	function durasi($from, $to)
	{
		if ( ! $from || ! $to){
			return NULL;
		}
		$m = (int) round((strtotime($to) - strtotime($from)) / 60);
		return $m > 0 ? floor($m / 60).'j '.($m % 60).'m' : NULL;
	}
}

if ( ! function_exists('jam_menit')){
	/** Durasi dari detik → "2j 05m", "45m", "< 1m", "0m" (live selling PDC) */
	function jam_menit($detik)
	{
		$m = (int) floor((int) $detik / 60);
		if ($m < 1) return (int) $detik > 0 ? '< 1m' : '0m';
		return $m >= 60 ? intdiv($m, 60).'j '.sprintf('%02d', $m % 60).'m' : $m.'m';
	}
}

if ( ! function_exists('nama_besar')){
	/** Nama customer / pengguna / toko disimpan HURUF BESAR dengan spasi dirapikan (fitur 7, migrasi 051) */
	function nama_besar($nama)
	{
		return mb_strtoupper(preg_replace('/\s+/u', ' ', trim((string) $nama)), 'UTF-8');
	}
}

if ( ! function_exists('normalize_hp')){
	/** Nomor HP → angka saja berawalan 0: "+62 812…"/"62812…" → "0812…"; nomor lengkap tanpa 0 ("812…", 9–12 digit) → "0812…".
	    Potongan nomor pendek (pencarian, mis. "8901") dibiarkan apa adanya. */
	function normalize_hp($hp)
	{
		$digits = preg_replace('/\D/', '', (string) $hp);
		if (strpos($digits, '62') === 0) return '0'.substr($digits, 2);
		return preg_match('/^8\d{8,11}$/', $digits) ? '0'.$digits : $digits;
	}
}

if ( ! function_exists('format_hp')){
	function format_hp($hp)
	{
		$d = normalize_hp($hp);
		if (strlen($d) <= 4) return $d;
		return trim(substr($d, 0, 4).'-'.substr($d, 4, 4).(strlen($d) > 8 ? '-'.substr($d, 8) : ''), '-');
	}
}

if ( ! function_exists('hp_gap')){
	/** Jumlah digit berbeda dua nomor HP (levenshtein angka ternormalisasi) — pelanggan ganda; NULL bila salah satu kosong */
	function hp_gap($a, $b)
	{
		list($a, $b) = array(normalize_hp($a), normalize_hp($b));
		return $a === '' || $b === '' ? NULL : levenshtein($a, $b);
	}
}

if ( ! function_exists('hp_gap_at_end')){
	/** Beda dua nomor HP ada di 4 digit terakhir (awalannya sama) — kemungkinan salah ketik */
	function hp_gap_at_end($a, $b)
	{
		list($a, $b) = array(normalize_hp($a), normalize_hp($b));
		return $a !== '' && $b !== '' && strspn($a ^ $b, "\0") >= min(strlen($a), strlen($b)) - 4;
	}
}

if ( ! function_exists('nama_ringkas')){
	function nama_ringkas($nama)
	{
		$short = preg_replace('/^PRIMADERMA\s+/i', '', (string) $nama);
		return $short !== '' ? $short : (string) $nama;
	}
}

if ( ! function_exists('item_summary')){
	function item_summary($items)
	{
		static $labels = array('Sample' => 'Sample', 'Tester' => 'Tester', 'Purchase' => 'Beli');
		$sum = array_fill_keys(array_keys($labels), 0);
		foreach ($items as $it){
			$sum[$it['jenis_item']] += $it['jenis_item'] === 'Tester' ? 1 : (int) $it['jumlah'];
		}
		$out = array();
		foreach (array_filter($sum) as $jenis => $n) $out[] = $n.' '.$labels[$jenis];
		return $out;
	}
}

if ( ! function_exists('stock_status')){
	function stock_status($stok, $min)
	{
		if ((int) $stok <= 0) return 'Habis';
		return (int) $stok <= (int) $min ? 'Menipis' : 'Aman';
	}
}

if ( ! function_exists('angka')){
	/** 1234567 → "1.234.567" (pemisah ribuan titik, desimal koma) */
	function angka($v, $dec = 0)
	{
		return number_format((float) $v, $dec, ',', '.');
	}
}

if ( ! function_exists('jam')){
	/** TIME 'H:i:s' atau DATETIME 'Y-m-d H:i:s' → 'H:i'; $empty bila kosong */
	function jam($value, $empty = NULL)
	{
		if ( ! $value) return $empty;
		return strlen($value) > 8 ? substr($value, 11, 5) : substr($value, 0, 5);
	}
}

if ( ! function_exists('waktu_singkat')){
	/** DATETIME → "8 Des 2026 14:30" */
	function waktu_singkat($datetime)
	{
		return tanggal_indo(substr($datetime, 0, 10), 'short').' '.substr($datetime, 11, 5);
	}
}

if ( ! function_exists('rupiah')){
	function rupiah($v)
	{
		return 'Rp '.number_format((float) $v, 0, ',', '.');
	}
}

if ( ! function_exists('rupiah_singkat')){
	function rupiah_singkat($v)
	{
		$v = (float) $v;
		if ($v >= 1e9) return 'Rp '.angka_ringkas($v / 1e9).' M';
		if ($v >= 1e6) return 'Rp '.angka_ringkas($v / 1e6).' jt';
		if ($v >= 1e3) return 'Rp '.number_format($v / 1e3, 0, ',', '.').' rb';
		return 'Rp '.number_format($v, 0, ',', '.');
	}
}

if ( ! function_exists('angka_ringkas')){
	function angka_ringkas($v)
	{
		return rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',');
	}
}

if ( ! function_exists('format_kpi')){
	function format_kpi($metric, $value, $short = TRUE)
	{
		if ($value === NULL) return '—';
		if ($metric === 'penjualan') return $short ? rupiah_singkat($value) : rupiah($value);
		if ($metric === 'konversi') return number_format((float) $value, 1, ',', '.').'%';
		return number_format((float) $value, 0, ',', '.');
	}
}

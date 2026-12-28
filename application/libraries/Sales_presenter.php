<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Sales_period.php';   // days(): jumlah hari rentang Pilih tanggal

/**
 * Laporan Penjualan Retail (revisi UI 25 Des 2026, docs/keputusan/2026-12-25-revisi-ui-laporan-penjualan.md): tab, periode
 * pembanding, kumulatif harian, porsi omzet, dan isi Ekspor Excel yang mengikuti tab aktif.
 */
class Sales_presenter {

	const TABS   = array('harian' => 'Harian', 'produk' => 'Per produk', 'transaksi' => 'Transaksi');
	const HINTS  = array(
		'harian' => 'Ekspor Excel mengikuti lembar ini', 'produk' => 'Urut menurut omzet', 'transaksi' => 'Klik baris untuk melihat produk',
	);
	const SHEETS = array('harian' => 'Penjualan harian', 'produk' => 'Penjualan per produk', 'transaksi' => 'Transaksi penjualan');

	const HEADER_DAILY   = array('Tanggal', 'Transaksi', 'Unit', 'Omzet (Rp)', 'Kumulatif (Rp)');
	const HEADER_PRODUCT = array('No.', 'Kode Barang', 'Produk', 'Unit', 'Transaksi', 'Omzet (Rp)', 'Porsi Omzet (%)');
	const HEADER_TRX     = array('Tanggal', 'Waktu', 'No. Order', 'Kode Barang', 'Nama Barang', 'Qty', 'Harga Jual (Rp)', 'Nilai (Rp)',
		'Toko', 'BA', 'Customer');   // urutan diminta 28 Des 2026; No. Order = nomor LogBook

	const PERIODS  = array(7, 14, 30, 90);   // pilihan cepat (hari, s.d. hari ini)
	const CUSTOM   = 'pilih';                // periode=pilih&dari=Y-m-d&sampai=Y-m-d
	const MAX_DAYS = 366;

	public static function tab($value)
	{
		return isset(self::TABS[$value]) ? $value : 'harian';
	}

	/**
	 * @param string $kode jumlah hari PERIODS atau CUSTOM; $dari, $sampai Y-m-d (hanya untuk CUSTOM); $today Y-m-d
	 * @return array periode (jumlah hari), custom (bool), dari, sampai. Pilih tanggal: urutan terbalik ditukar, sampai paling lambat
	 *               hari ini, lebih dari MAX_DAYS hari dipotong dari awal; tanggal tidak sah / setelah hari ini → 7 hari terakhir
	 */
	public static function period($kode, $dari, $sampai, $today)
	{
		if ($kode === self::CUSTOM && self::_date($dari) && self::_date($sampai)) {
			list($dari, $sampai) = array(min($dari, $sampai), min(max($dari, $sampai), $today));
			$dari = max($dari, date('Y-m-d', strtotime($sampai.' -'.(self::MAX_DAYS - 1).' days')));
			if ($dari <= $sampai) {
				return array('periode' => Sales_period::days($dari, $sampai), 'custom' => TRUE) + compact('dari', 'sampai');
			}
		}
		$days = in_array((int) $kode, self::PERIODS, TRUE) ? (int) $kode : self::PERIODS[0];
		return array('periode' => $days, 'custom' => FALSE, 'dari' => date('Y-m-d', strtotime($today.' -'.($days - 1).' days')),
			'sampai' => $today);
	}

	/** @return array query periode untuk tautan (tab, ekspor): periode=N atau periode=pilih&dari&sampai */
	public static function period_query(array $f)
	{
		return $f['custom'] ? array('periode' => self::CUSTOM, 'dari' => $f['dari'], 'sampai' => $f['sampai'])
			: array('periode' => $f['periode']);
	}

	/** Rentang pembanding: jumlah hari sama, tepat sebelum tanggal awal periode (saringan lain ikut) */
	public static function previous(array $f)
	{
		$from = strtotime($f['dari']);
		$dari = date('Y-m-d', strtotime('-'.(int) $f['periode'].' days', $from));
		return array('dari' => $dari, 'sampai' => date('Y-m-d', strtotime('-1 day', $from))) + $f;
	}

	/** Rentang ringkas untuk baris pembanding: "11–17 Des" (tahun hanya bila bukan tahun ini) */
	public static function range_label($dari, $sampai)
	{
		$year = date('Y');
		$text = rentang_tanggal($dari, $sampai);
		return substr($dari, 0, 4) === $year && substr($sampai, 0, 4) === $year ? substr($text, 0, -5) : $text;
	}

	/** @param array $daily tanggal => trx, unit, omzet → tiap hari ditambah omzet kumulatif sejak awal periode */
	public static function cumulative(array $daily)
	{
		$sum = 0.0;
		foreach ($daily as $date => $r){
			$sum += $r['omzet'];
			$daily[$date]['kumulatif'] = $sum;
		}
		return $daily;
	}

	public static function share($part, $total)
	{
		return $total > 0 ? $part / $total * 100 : 0.0;
	}

	public static function average(array $kpi)
	{
		return $kpi['trx'] ? $kpi['omzet'] / $kpi['trx'] : 0.0;
	}

	/** Jam kunjungan 'H:i:s' → '11.48' (penulisan jam Indonesia); kosong bila tidak tercatat */
	public static function clock($time)
	{
		return $time ? str_replace(':', '.', substr($time, 0, 5)) : '';
	}

	/** @return array header & baris Ekspor Excel tab Harian (baris terakhir: total) */
	public static function daily_sheet(array $daily)
	{
		$rows = $sum = array();
		foreach ($daily as $date => $r){
			$rows[] = array($date, $r['trx'], $r['unit'], (int) round($r['omzet']), (int) round($r['kumulatif']));
		}
		foreach (array('trx', 'unit', 'omzet') as $k) $sum[$k] = array_sum(array_column($daily, $k));
		$rows[] = array('Total '.count($daily).' hari', $sum['trx'], $sum['unit'], (int) round($sum['omzet']), '');
		return array('header' => self::HEADER_DAILY, 'rows' => $rows);
	}

	/** @return array header & baris Ekspor Excel tab Per produk (baris terakhir: total) */
	public static function product_sheet(array $products)
	{
		$total = array_sum(array_column($products, 'omzet'));
		$rows  = array();
		foreach (array_values($products) as $i => $p){
			$share  = round(self::share($p['omzet'], $total), 1);
			$rows[] = array($i + 1, $p['kode'], $p['nama'], $p['unit'], $p['trx'], (int) round($p['omzet']), $share);
		}
		$units  = array_sum(array_column($products, 'unit'));
		$rows[] = array('', '', 'Total '.count($products).' produk terjual', $units, '', (int) round($total), $products ? 100 : 0);
		return array('header' => self::HEADER_PRODUCT, 'rows' => $rows);
	}

	/**
	 * @return array header & baris Ekspor Excel tab Transaksi: satu baris per produk per transaksi. Waktu "19:30", bukan clock() "19.30":
	 * Xlsx_stream menyimpan teks mirip angka sebagai angka, jadi "19.30" tampil 19,3 di Excel
	 */
	public static function transaction_sheet(array $lines)
	{
		$rows = array();
		foreach ($lines as $l){
			$rows[] = array($l['tanggal'], substr((string) $l['jam'], 0, 5), (int) $l['logbook'], $l['kode'], $l['nama'], (int) $l['unit'],
				(int) round($l['harga']), (int) round($l['subtotal']), $l['toko'], $l['ba'], $l['customer']);
		}
		return array('header' => self::HEADER_TRX, 'rows' => $rows);
	}

	/** @return bool tanggal Y-m-d yang sah */
	protected static function _date($d)
	{
		return Sales_period::valid_range($d, $d);
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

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
	const HEADER_TRX     = array('Tanggal', 'Jam', 'LogBook', 'Customer', 'Toko', 'BA', 'Kode Barang', 'Produk', 'Unit', 'Subtotal (Rp)');

	public static function tab($value)
	{
		return isset(self::TABS[$value]) ? $value : 'harian';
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

	/** @return array header & baris Ekspor Excel tab Transaksi: satu baris per produk per transaksi */
	public static function transaction_sheet(array $lines)
	{
		$rows = array();
		foreach ($lines as $l){
			$rows[] = array($l['tanggal'], self::clock($l['jam']), (int) $l['logbook'], $l['customer'], $l['toko'], $l['ba'],
				$l['kode'], $l['nama'], (int) $l['unit'], (int) round($l['subtotal']));
		}
		return array('header' => self::HEADER_TRX, 'rows' => $rows);
	}
}

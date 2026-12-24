<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Saringan wilayah Analitik Retail (keputusan 24 Des 2026 — docs/keputusan/2026-12-24-analitik-retail.md): kota, retailer, toko
 * dari query string. Pilihan diambil dari toko Retail di wilayah akun (Master_model::stores — sudah dibatasi MY_Model::$wilayah),
 * jadi id di luar wilayah otomatis diabaikan. Kelas murni (tanpa database).
 */
class Retail_area_filter {

	const FIELDS = array('kota', 'retailer', 'toko');

	/**
	 * @param array $get    query string
	 * @param array $stores toko Retail di wilayah akun: id, kota_id, nama_kota, retailer_id, nama_retailer, nama_toko, status_aktif
	 * @return array kota, retailer, toko (int; 0 = semua)
	 */
	public static function parse(array $get, array $stores)
	{
		$f = array();
		foreach (self::FIELDS as $k) $f[$k] = isset($get[$k]) && is_scalar($get[$k]) ? (int) $get[$k] : 0;
		$in = function ($col, $v) use ($stores) { return $v > 0 && in_array($v, array_map('intval', array_column($stores, $col)), TRUE); };
		if ( ! $in('kota_id', $f['kota'])) $f['kota'] = 0;
		if ( ! $in('retailer_id', $f['retailer'])) $f['retailer'] = 0;
		if ( ! in_array($f['toko'], array_map('intval', array_column(self::stores_of($stores, $f), 'id')), TRUE)) $f['toko'] = 0;
		return $f;
	}

	/** @return array saringan yang dipakai saja (untuk tautan & ekspor) */
	public static function query(array $f)
	{
		return array_filter($f);
	}

	/** @return array pilihan saringan: cities (id => nama), retailers (id => nama), stores (toko sesuai kota & retailer terpilih) */
	public static function options(array $stores, array $f)
	{
		$cities = array_column($stores, 'nama_kota', 'kota_id');
		$chains = array_column($stores, 'nama_retailer', 'retailer_id');
		natcasesort($cities);
		natcasesort($chains);
		return array('cities' => $cities, 'retailers' => $chains, 'stores' => self::stores_of($stores, $f));
	}

	/** @return array toko yang cocok dengan kota & retailer terpilih */
	public static function stores_of(array $stores, array $f)
	{
		return array_values(array_filter($stores, function ($s) use ($f) {
			return ( ! $f['kota'] || (int) $s['kota_id'] === $f['kota'])
				&& ( ! $f['retailer'] || (int) $s['retailer_id'] === $f['retailer']);
		}));
	}
}

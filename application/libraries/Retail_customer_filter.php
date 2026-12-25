<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Saringan "Ajak kembali" Analitik Retail tab Pelanggan (keputusan 25 Des 2026 §4.6 —
 * docs/keputusan/2026-12-25-analitik-retail-lanjutan.md): customer yang datang di periode & saringan wilayah, dipersempit dengan
 * produk dibeli (di periode), tidak datang lagi ≥ N hari (kunjungan Retail terakhir, dihitung dari hari ini), hanya sekali datang,
 * gender, kelompok usia, tipe kulit.
 * Dipakai juga halaman Buat follow up (/analitik/follow-up/buat) agar hasilnya sama persis. Pilihan gender & tipe kulit =
 * Customer_model, kelompok usia = Retail_product_analytics_model::AGES (keduanya dimuat Retail_customer_analytics_model).
 */
class Retail_customer_filter {

	const ABSENT  = array(30, 60, 90);

	/** @return array produk (id | 0), absen (0 | ABSENT), sekali (bool), gender, usia (kunci AGES), kulit — nilai asing diabaikan */
	public static function parse(array $in)
	{
		$get = function ($k) use ($in) { return isset($in[$k]) && is_scalar($in[$k]) ? trim((string) $in[$k]) : ''; };
		return array('produk' => max(0, (int) $get('produk')),
			'absen' => in_array((int) $get('absen'), self::ABSENT, TRUE) ? (int) $get('absen') : 0, 'sekali' => $get('sekali') === '1',
			'gender' => in_array($get('gender'), Customer_model::GENDERS, TRUE) ? $get('gender') : '',
			'usia' => isset(Retail_product_analytics_model::AGES[$get('usia')]) ? $get('usia') : '',
			'kulit' => in_array($get('kulit'), Customer_model::SKIN_TYPES, TRUE) ? $get('kulit') : '');
	}

	/** @return array query yang tidak kosong (dibawa ke tautan & formulir) */
	public static function query(array $c)
	{
		$q = array('produk' => $c['produk'] ?: '', 'absen' => $c['absen'] ?: '', 'sekali' => $c['sekali'] ? '1' : '',
			'gender' => $c['gender'], 'usia' => $c['usia'], 'kulit' => $c['kulit']);
		return array_filter($q, 'strlen');
	}

	/** @param string $product nama produk yang disaring ('' = tidak) @return array[] label saringan aktif (key, label) */
	public static function chips(array $c, $product)
	{
		$out = array();
		if ($c['produk']) $out[] = array('key' => 'produk', 'label' => 'Membeli '.($product !== '' ? $product : 'produk #'.$c['produk']));
		if ($c['absen']) $out[] = array('key' => 'absen', 'label' => 'Tidak datang ≥ '.$c['absen'].' hari');
		if ($c['sekali']) $out[] = array('key' => 'sekali', 'label' => 'Baru sekali datang');
		foreach (array('gender' => '', 'usia' => 'Usia ', 'kulit' => 'Kulit ') as $k => $prefix) {
			if ($c[$k] !== '') $out[] = array('key' => $k, 'label' => $prefix.($k === 'kulit' ? mb_strtolower($c[$k]) : $c[$k]));
		}
		return $out;
	}

	/**
	 * Syarat SQL atas baris customer (alias cu) + ringkasan kunjungan Retail (alias r: terakhir, hari).
	 * @return string[] syarat (digabung AND)
	 */
	public static function where(array $c, $today, $db)
	{
		$w = array();
		if ($c['absen']) $w[] = 'r.terakhir <= '.$db->escape(date('Y-m-d', strtotime($today.' -'.$c['absen'].' days')));
		if ($c['sekali']) $w[] = 'r.hari = 1';
		if ($c['gender'] !== '') $w[] = 'cu.gender = '.$db->escape($c['gender']);
		if ($c['kulit'] !== '') $w[] = 'cu.tipe_kulit = '.$db->escape($c['kulit']);
		if ($c['usia'] !== '') {
			list($min, $max) = Retail_product_analytics_model::AGES[$c['usia']];
			$w[] = 'cu.tanggal_lahir IS NOT NULL AND TIMESTAMPDIFF(YEAR, cu.tanggal_lahir, '.$db->escape($today).') BETWEEN '
				.(int) $min.' AND '.(int) $max;
		}
		return $w;
	}
}

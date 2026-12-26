<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Saringan menu Pembeli Online PDC (/pdc/online, migrasi 110 — docs/keputusan/2026-12-25-pembeli-online-pdc.md §6). Murni (tanpa DB):
 * merapikan query string, query untuk tautan, label saringan aktif. Nilai kosong ('') = tidak disaring.
 * - Saringan pesanan: kanal (platform), toko (store_name Jubelio dari config kanal_online), barang (kode barang Jubelio).
 * - Saringan pembeli (ringkasan seumur di online_buyers): wil (kode wil_* domisili provinsi / kota / kecamatan, dipisah koma),
 *   pesanan (berapa kali belanja), min & max (total belanja, Rp), diam (tidak belanja lagi ≥ N hari), pembeli (segmen),
 *   tautan (tertaut customer ya / belum), q (username, nama, ID pembeli, atau nomor pesanan).
 */
class Online_buyer_filter {

	const FIELDS    = array('q', 'kanal', 'toko', 'barang', 'wil', 'pesanan', 'min', 'max', 'diam', 'pembeli', 'tautan');
	const PLATFORMS = array('shopee' => 'Shopee', 'tokopedia' => 'Tokopedia');
	/** kunci => [label, jumlah terendah, tertinggi (NULL = tanpa batas), lencana] */
	const ORDERS    = array('1' => array('Belanja 1×', 1, 1, 'Baru'), '2-4' => array('Belanja 2–4×', 2, 4, 'Mulai kembali'),
		'5-19' => array('Belanja 5–19×', 5, 19, 'Sering belanja'), '20' => array('Belanja 20× ke atas', 20, NULL, 'Loyal'));
	const IDLE      = array('30' => 'Tidak belanja lagi ≥ 30 hari', '60' => 'Tidak belanja lagi ≥ 60 hari',
		'90' => 'Tidak belanja lagi ≥ 90 hari');
	/** Segmen (Online_buyer_model::SEGMENT_SQL untuk waktunya & menghilang, RESELLER_SQL untuk reseller) */
	const BUYERS    = array('waktunya' => 'Waktunya belanja lagi', 'ulang' => 'Pelanggan lama', 'baru' => 'Baru',
		'pertama' => 'Pertama kali di periode ini', 'menghilang' => 'Mulai menghilang', 'reseller' => 'Reseller');
	const LINKS     = array('ya' => 'Tertaut customer', 'belum' => 'Belum tertaut');
	const MONEY_MAX = 1000000000;
	const WIL_MAX   = 50;

	/**
	 * @param array $stores nama toko yang sah (config jubelio.kanal_online)
	 * @return array<string, string> semua FIELDS, sudah dirapikan ('' = tidak disaring)
	 */
	public static function parse(array $in, array $stores = array())
	{
		$get = function ($k) use ($in) { return isset($in[$k]) && is_scalar($in[$k]) ? trim((string) $in[$k]) : ''; };
		list($min, $max) = self::_pair(self::_money($get('min')), self::_money($get('max')));
		$q = preg_replace('/\s+/u', ' ', $get('q'));
		return array('q' => mb_strlen($q) >= 2 && mb_strlen($q) <= 100 ? $q : '',
			'kanal' => self::_pick($get('kanal'), self::PLATFORMS), 'toko' => in_array($get('toko'), $stores, TRUE) ? $get('toko') : '',
			'barang' => mb_strlen($get('barang')) <= 60 ? $get('barang') : '', 'wil' => self::_codes(isset($in['wil']) ? $in['wil'] : ''),
			'pesanan' => self::_pick($get('pesanan'), self::ORDERS), 'min' => $min, 'max' => $max,
			'diam' => self::_pick($get('diam'), self::IDLE), 'pembeli' => self::_pick($get('pembeli'), self::BUYERS),
			'tautan' => self::_pick($get('tautan'), self::LINKS));
	}

	/** @return array<string, string> saringan yang aktif saja (untuk tautan / http_build_query) */
	public static function query(array $f)
	{
		return array_filter(array_intersect_key($f, array_flip(self::FIELDS)), 'strlen');
	}

	/**
	 * Segmen (pembeli) tidak ikut: tampil sebagai tombol segmen.
	 * @param array $names barang, wil => nama tampilan (kunci tak dikenal tampil apa adanya)
	 * @return array[] label (teks biasa), drop (kunci yang dihapus tombol ×) — urut FIELDS
	 */
	public static function chips(array $f, array $names = array())
	{
		$name  = function ($k) use ($f, $names) { return isset($names[$k]) && $names[$k] !== '' ? $names[$k] : $f[$k]; };
		$label = function ($k, $text) use ($f) { return $f[$k] === '' ? NULL : array($text, array($k)); };
		$chips = array($label('q', 'Cari: '.$f['q']), $label('kanal', $f['kanal'] === '' ? '' : self::PLATFORMS[$f['kanal']]),
			$label('toko', 'Toko: '.$f['toko']), $label('barang', 'Barang: '.$name('barang')), $label('wil', 'Daerah: '.$name('wil')),
			$label('pesanan', $f['pesanan'] === '' ? '' : self::ORDERS[$f['pesanan']][0]), self::_money_chip($f),
			$label('diam', $f['diam'] === '' ? '' : self::IDLE[$f['diam']]),
			$label('tautan', $f['tautan'] === '' ? '' : self::LINKS[$f['tautan']]));
		return array_map(function ($c) { return array('label' => $c[0], 'drop' => $c[1]); }, array_values(array_filter($chips)));
	}

	/** @return string lencana menurut berapa kali belanja (ORDERS) */
	public static function level($n)
	{
		foreach (self::ORDERS as $o) if ($n >= $o[1] && ($o[2] === NULL || $n <= $o[2])) return $o[3];
		return '';
	}

	/** Peta area Analitik: kode wilayah berjenjang, kota harus di provinsi itu, kecamatan di kota itu (yang tidak sesuai dibuang) */
	public static function region(array $in)
	{
		$get  = function ($k) use ($in) { return isset($in[$k]) && is_scalar($in[$k]) ? trim((string) $in[$k]) : ''; };
		$prov = preg_match('/^\d{2}$/', $get('provinsi')) ? $get('provinsi') : '';
		$kota = $prov !== '' && preg_match('/^\d{2}\.\d{2}$/', $get('kota')) && strpos($get('kota'), $prov.'.') === 0 ? $get('kota') : '';
		$kec  = $kota !== '' && preg_match('/^\d{2}\.\d{2}\.\d{2,4}$/', $get('kecamatan')) && strpos($get('kecamatan'), $kota.'.') === 0
			? $get('kecamatan') : '';
		return array('provinsi' => $prov, 'kota' => $kota, 'kecamatan' => $kec);
	}

	/** Larik kotak centang wil[] atau "32,32.73.02" → kode provinsi / kota / kecamatan yang sah, unik, urut, dipisah koma */
	protected static function _codes($v)
	{
		$list = is_array($v) ? $v : explode(',', is_scalar($v) ? (string) $v : '');
		$list = array_filter(array_map(function ($c) { return is_scalar($c) ? trim((string) $c) : ''; }, $list), function ($c) {
			return (bool) preg_match('/^\d{2}(\.\d{2}(\.\d{2,4})?)?$/', $c);
		});
		$list = array_unique($list);
		sort($list, SORT_STRING);
		return implode(',', array_slice($list, 0, self::WIL_MAX));
	}

	protected static function _money_chip(array $f)
	{
		if ($f['min'] === '' && $f['max'] === '') return NULL;
		$rp = function ($v) { return 'Rp'.number_format((int) $v, 0, ',', '.'); };
		if ($f['max'] === '') $label = 'Total belanja ≥ '.$rp($f['min']);
		elseif ($f['min'] === '') $label = 'Total belanja ≤ '.$rp($f['max']);
		else $label = 'Total belanja '.$rp($f['min']).'–'.$rp($f['max']);
		return array($label, array('min', 'max'));
	}

	/** "Rp200.000" / "200000" → '200000'; kosong / 0 / di luar batas → '' */
	protected static function _money($v)
	{
		$n = preg_replace('/\D/', '', $v);
		return $n !== '' && strlen($n) <= 10 && (int) $n > 0 && (int) $n <= self::MONEY_MAX ? (string) (int) $n : '';
	}

	protected static function _pair($lo, $hi)
	{
		return $lo !== '' && $hi !== '' && (int) $lo > (int) $hi ? array($hi, $lo) : array($lo, $hi);
	}

	protected static function _pick($v, array $options)
	{
		return $v !== '' && isset($options[$v]) ? $v : '';
	}
}

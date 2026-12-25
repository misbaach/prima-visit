<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Pemetaan data Jubelio → Prima Field untuk sinkron penjualan POS Primaderma Center (migrasi 069, docs/RANCANGAN-PDC.md §4)
 * dan pesanan online Shopee & Tokopedia (online_*, migrasi 110).
 * Fungsi murni tanpa database (uji unit tools/tests/unit/jubelio_map.php). Aturan customer (keputusan 11 Des 2026):
 * - C1 nomor HP dinormalisasi ke 08…; C2 nomor tersamar marketplace (mengandung *) atau tidak valid = bukan customer;
 * - C5 nama HURUF BESAR (nama_besar() saat disimpan); jumlah barang POS dari qty_in_base (Jubelio mengirim qty = 0).
 */
class Jubelio_map {

	/** @return string|NULL nomor 08… (10–13 digit) atau NULL bila kosong, tersamar, atau tidak valid */
	public static function phone($raw)
	{
		$raw = trim((string) $raw);
		if ($raw === '' || $raw === '-1' || strpos($raw, '*') !== FALSE) return NULL;
		$digits = normalize_hp($raw);
		return preg_match('/^08\d{8,11}$/', $digits) ? $digits : NULL;
	}

	/** Nomor pembeli yang tertulis di order (POS: customer_phone), NULL bila tidak ada yang valid → dicari di kontak */
	public static function order_phone(array $d)
	{
		foreach (array('customer_phone', 'shipping_phone') as $key){
			$hp = self::phone(self::_get($d, $key));
			if ($hp) return $hp;
		}
		return NULL;
	}

	/** Waktu Jubelio (ISO, biasanya UTC "…Z") → waktu lokal aplikasi 'Y-m-d H:i:s'; NULL bila kosong/tidak terbaca */
	public static function time($iso)
	{
		$ts = $iso ? strtotime((string) $iso) : FALSE;
		return $ts ? date('Y-m-d H:i:s', $ts) : NULL;
	}

	/** Waktu lokal → parameter tanggal Jubelio (ISO UTC) */
	public static function iso($local)
	{
		return gmdate('Y-m-d\TH:i:s\Z', strtotime($local));
	}

	/** Baris daftar order termasuk kanal POS yang disinkronkan (nama kanal / toko, tanpa beda huruf besar-kecil) */
	public static function is_channel(array $row, $channel)
	{
		foreach (array('channel_name', 'store_name', 'source_name') as $key){
			if (isset($row[$key]) && strcasecmp(trim((string) $row[$key]), $channel) === 0) return TRUE;
		}
		return FALSE;
	}

	/** @return int|NULL id kontak Jubelio; 0 / negatif (pembeli umum "PELANGGAN UMUM" = -1 di order lama) → tanpa kontak */
	public static function contact_id(array $d)
	{
		$id = (int) self::_get($d, 'contact_id');
		return $id > 0 ? $id : NULL;
	}

	/** @return array kolom jubelio_orders dari detail order */
	public static function order(array $d)
	{
		return array(
			'salesorder_id'  => (int) $d['salesorder_id'],
			'salesorder_no'  => mb_substr((string) self::_get($d, 'salesorder_no'), 0, 50),
			'contact_id'     => self::contact_id($d),
			'nama_pembeli'   => mb_substr(nama_besar(self::_get($d, 'customer_name')), 0, 150) ?: NULL,
			'tanggal'        => self::time(self::_get($d, 'transaction_date')),
			'grand_total'    => (int) round((float) self::_get($d, 'grand_total')),
			'diubah_jubelio' => self::time(self::_get($d, 'last_modified')),
			'salesmen_id'    => self::salesman($d) ? self::salesman($d)['salesmen_id'] : NULL,
			'penjual_dibaca' => 1,
		);
	}

	/** @return array|NULL penjual order dari detail (salesmen_id, nama — migrasi 078); NULL bila kasir tidak memilih penjual */
	public static function salesman(array $d)
	{
		$id   = (int) self::_get($d, 'salesmen_id');
		$nama = trim(preg_replace('/\s+/', ' ', (string) self::_get($d, 'salesmen_name')));
		return $id > 0 ? array('salesmen_id' => $id, 'nama' => mb_substr($nama !== '' ? $nama : 'Penjual #'.$id, 0, 150)) : NULL;
	}

	/** @return array[] kolom jubelio_order_items; jumlah dari qty_in_base */
	public static function items(array $d)
	{
		$items = isset($d['items']) && is_array($d['items']) ? $d['items'] : array();
		return array_map(function (array $i) {
			return array(
				'kode_barang' => mb_substr((string) self::_get($i, 'item_code'), 0, 60),
				'nama_barang' => mb_substr((string) self::_get($i, 'item_name'), 0, 255),
				'qty'         => (float) self::_get($i, 'qty_in_base'),
				'harga'       => (int) round((float) self::_get($i, 'price')),
				'diskon'      => (int) round((float) self::_get($i, 'disc_amount')),
				'jumlah'      => (int) round((float) self::_get($i, 'amount')),
			);
		}, $items);
	}

	/**
	 * Data customer dari kontak Jubelio (detail kontak, bila ada) — hanya kolom yang terisi, untuk mengisi kolom kosong (C4).
	 * @return array no_hp (NULL bila tidak valid), nama_customer, gender, tanggal_lahir
	 */
	public static function contact(array $c)
	{
		$hp   = self::phone(self::_get($c, 'mobile')) ?: self::phone(self::_get($c, 'phone'));
		$sex  = array('L' => 'Laki-laki', 'P' => 'Perempuan');
		$born = self::_get($c, 'b_birthday') ? strtotime((string) $c['b_birthday']) : FALSE;
		$gender = isset($sex[self::_get($c, 'b_sex')]) ? $sex[$c['b_sex']] : NULL;
		$data   = array('no_hp' => $hp, 'nama_customer' => nama_besar(self::_get($c, 'contact_name')), 'gender' => $gender,
			'tanggal_lahir' => $born ? date('Y-m-d', $born) : NULL);
		return array_filter($data, function ($v) { return $v !== NULL && $v !== ''; });
	}

	/**
	 * Pembeli Online (migrasi 110): platform pesanan dari store_name sesuai config jubelio.kanal_online (tanpa beda huruf besar-kecil).
	 * @return string|NULL shopee | tokopedia; NULL = bukan toko online yang ditarik (POS, INTERNAL, toko lain)
	 */
	public static function online_platform(array $row, array $map)
	{
		$store = strtolower(trim((string) self::_get($row, 'store_name')));
		foreach ($map as $name => $platform){
			if ($store !== '' && strtolower(trim($name)) === $store) return $platform;
		}
		return NULL;
	}

	/** @return array kolom online_orders dari detail pesanan marketplace (tanpa platform, toko & kode wilayah) */
	public static function online_order(array $d)
	{
		return array(
			'salesorder_id'  => (int) $d['salesorder_id'],
			'salesorder_no'  => self::_text($d, 'salesorder_no', 50) ?: '',
			'tanggal'        => self::time(self::_get($d, 'transaction_date')),
			'nilai_barang'   => array_sum(array_column(self::online_items($d), 'jumlah')),
			'sub_total'      => self::_rp($d, 'sub_total'),
			'diskon'         => self::_rp($d, 'total_disc'),
			'ongkir'         => self::_rp($d, 'shipping_cost'),
			'grand_total'    => self::_rp($d, 'grand_total'),
			'kurir'          => self::_text($d, 'courier', 100),
			'cod'            => self::_get($d, 'is_cod') ? 1 : 0,
			'diubah_jubelio' => self::time(self::_get($d, 'last_modified')),
		) + self::online_region($d);
	}

	/** @return array provinsi, kota, kecamatan (teks asli Jubelio, NULL bila kosong) */
	public static function online_region(array $d)
	{
		return array('provinsi' => self::_text($d, 'shipping_province', 100), 'kota' => self::_text($d, 'shipping_city', 100),
			'kecamatan' => self::_text($d, 'shipping_area', 100));
	}

	/** @return array|NULL buyer_id, username (Shopee), nama (apa adanya; Tokopedia tersamar); NULL bila tanpa ID pembeli */
	public static function online_buyer(array $d)
	{
		$id = trim((string) self::_get($d, 'buyer_id'));
		if ($id === '' || $id === '0' || strlen($id) > 40) return NULL;
		return array('buyer_id' => $id, 'username' => self::_text($d, 'username', 100), 'nama' => self::_text($d, 'customer_name', 150));
	}

	/** @return array[] barang pesanan online (kolom seperti items()); baris yang dibatalkan dilewati, qty dari qty bila qty_in_base 0 */
	public static function online_items(array $d)
	{
		$items = isset($d['items']) && is_array($d['items']) ? $d['items'] : array();
		$kept  = array_filter($items, function ($i) { return is_array($i) && empty($i['is_canceled_item']); });
		return array_values(array_map(function (array $i) {
			$row = self::items(array('items' => array($i)))[0];
			if ( ! $row['qty']) $row['qty'] = (float) self::_get($i, 'qty');
			return $row;
		}, $kept));
	}

	/**
	 * Ringkasan sinkron (Jubelio_sync_model::_summary) dalam satu kalimat singkat untuk bilah status Beranda PDC,
	 * mis. "1 order diperbarui, tidak ada order atau customer baru." Teks lain (pesan galat) dikembalikan apa adanya.
	 */
	public static function readable_summary($text)
	{
		if ( ! preg_match('/Order POS baru (\d+), diperbarui (\d+), customer baru (\d+)/', (string) $text, $m)) return (string) $text;
		list($new, $changed, $people) = array_map('intval', array_slice($m, 1));
		$done = array_filter(array($new ? $new.' order baru' : '', $changed ? $changed.' order diperbarui' : '',
			$people ? $people.' customer baru' : ''));
		$none = array_filter(array($new ? '' : 'order', $people ? '' : 'customer'));
		if ($none) $done[] = 'tidak ada '.implode(' atau ', $none).' baru';
		return ucfirst(implode(', ', $done)).'.';
	}

	protected static function _get(array $a, $key)
	{
		return isset($a[$key]) ? $a[$key] : NULL;
	}

	/** @return string|NULL teks satu baris (spasi dirapikan), dipotong $max karakter; NULL bila kosong */
	protected static function _text(array $a, $key, $max)
	{
		$text = trim(preg_replace('/\s+/u', ' ', (string) self::_get($a, $key)));
		return $text === '' ? NULL : mb_substr($text, 0, $max);
	}

	protected static function _rp(array $a, $key)
	{
		return (int) round((float) self::_get($a, $key));
	}
}

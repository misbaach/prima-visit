<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Pemetaan data Jubelio → Prima Field untuk sinkron penjualan POS Primaderma Center (migrasi 069, docs/RANCANGAN-PDC.md §4).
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
}

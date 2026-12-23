<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Rfm_segment.php';

/**
 * Filter transaksi Analitik Primaderma Center (tab Transaksi, keputusan 23 Des 2026 — docs/keputusan/2026-12-23-analitik-pdc.md).
 * Murni (tanpa DB): membaca & merapikan query string, membuat query untuk tautan, dan label filter aktif. Nilai kosong ('') = tidak
 * difilter. Kunci: min & max (belanja per transaksi, Rp), qty (jumlah barang minimal), barang (kunci barang analitik: kode atau #nama),
 * penjual (kunci Pdc_salesman_model::PERSON: u<akun> | s<salesmen_id> | -), pembeli, gender, usia, segmen (Rfm_segment, saat ini),
 * hari (1 = Senin … 7 = Minggu), jam_dari & jam_sampai (0–23, termasuk).
 */
class Pdc_order_filter {

	const FIELDS  = array('min', 'max', 'qty', 'barang', 'penjual', 'pembeli', 'gender', 'usia', 'segmen', 'hari', 'jam_dari',
		'jam_sampai');
	/** baru = belanja PDC pertamanya di periode ini; lama = sudah pernah belanja sebelum periode; umum = transaksi tanpa nomor */
	const BUYERS  = array('baru' => 'Pelanggan baru', 'lama' => 'Pelanggan lama', 'nomor' => 'Semua yang punya nomor',
		'umum' => 'Tanpa nomor (pembeli umum)');
	const GENDERS = array('Perempuan' => 'Perempuan', 'Laki-laki' => 'Laki-laki', 'kosong' => 'Belum diisi');
	/** kunci => [label, umur terendah, umur tertinggi] — umur hari ini dari tanggal lahir */
	const AGES    = array('u25' => array('Di bawah 25 tahun', 0, 24), '25' => array('25–34 tahun', 25, 34),
		'35' => array('35–44 tahun', 35, 44), '45' => array('45 tahun ke atas', 45, 150), 'kosong' => array('Belum diisi', NULL, NULL));
	const DAYS    = array(1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu');
	const MONEY_MAX = 1000000000;
	const QTY_MAX   = 999;
	const KEY_MAX   = 120;

	/** @return array<string, string> semua FIELDS, sudah dirapikan ('' = tidak difilter) */
	public static function parse(array $in)
	{
		$get = function ($k) use ($in) { return isset($in[$k]) && is_scalar($in[$k]) ? trim((string) $in[$k]) : ''; };
		list($min, $max) = self::_pair(self::_money($get('min')), self::_money($get('max')));
		list($from, $to) = self::_pair(self::_int($get('jam_dari'), 0, 23), self::_int($get('jam_sampai'), 0, 23));
		$key = $get('barang');
		return array('min' => $min, 'max' => $max, 'qty' => self::_int($get('qty'), 1, self::QTY_MAX),
			'barang' => mb_strlen($key) <= self::KEY_MAX ? $key : '',
			'penjual' => preg_match('/^(-|[us][1-9]\d{0,9})$/', $get('penjual')) ? $get('penjual') : '',
			'pembeli' => self::_pick($get('pembeli'), self::BUYERS), 'gender' => self::_pick($get('gender'), self::GENDERS),
			'usia' => self::_pick($get('usia'), self::AGES), 'segmen' => self::_pick($get('segmen'), Rfm_segment::SEGMENTS),
			'hari' => self::_int($get('hari'), 1, 7), 'jam_dari' => $from === '0' ? '' : $from, 'jam_sampai' => $to === '23' ? '' : $to);
	}

	/** @return array<string, string> filter yang aktif saja (untuk tautan / http_build_query) */
	public static function query(array $f)
	{
		return array_filter(array_intersect_key($f, array_flip(self::FIELDS)), 'strlen');
	}

	/** Filter data pelanggan (gender, usia, segmen, pembeli baru/lama/nomor) → transaksi tanpa nomor ikut tersaring keluar */
	public static function needs_customer(array $f)
	{
		return $f['gender'] !== '' || $f['usia'] !== '' || $f['segmen'] !== ''
			|| in_array($f['pembeli'], array('baru', 'lama', 'nomor'), TRUE);
	}

	/**
	 * @param array $names barang & penjual => nama tampilan (kunci tak dikenal tampil apa adanya)
	 * @return array[] label (teks biasa), drop (kunci yang dihapus tombol ×) — urut FIELDS
	 */
	public static function chips(array $f, array $names = array())
	{
		$name  = function ($k) use ($f, $names) { return isset($names[$k]) && $names[$k] !== '' ? $names[$k] : $f[$k]; };
		$chips = array(self::_money_chip($f), $f['qty'] === '' ? NULL : array('≥ '.$f['qty'].' barang', array('qty')),
			$f['barang'] === '' ? NULL : array('Barang: '.$name('barang'), array('barang')),
			$f['penjual'] === '' ? NULL : array('Penjual: '.$name('penjual'), array('penjual')),
			$f['pembeli'] === '' ? NULL : array(self::BUYERS[$f['pembeli']], array('pembeli')),
			$f['gender'] === '' ? NULL : array('Gender '.lcfirst(self::GENDERS[$f['gender']]), array('gender')),
			$f['usia'] === '' ? NULL : array('Usia '.lcfirst(self::AGES[$f['usia']][0]), array('usia')),
			$f['segmen'] === '' ? NULL : array('Segmen '.Rfm_segment::label($f['segmen']), array('segmen')),
			$f['hari'] === '' ? NULL : array('Hari '.self::DAYS[$f['hari']], array('hari')), self::_hour_chip($f));
		return array_map(function ($c) { return array('label' => $c[0], 'drop' => $c[1]); }, array_values(array_filter($chips)));
	}

	/** @return string "10.00–12.59" untuk jam_dari & jam_sampai (kosong = 0 / 23) */
	public static function hours_label($from, $to)
	{
		return sprintf('%02d.00–%02d.59', $from === '' ? 0 : (int) $from, $to === '' ? 23 : (int) $to);
	}

	protected static function _money_chip(array $f)
	{
		if ($f['min'] === '' && $f['max'] === '') return NULL;
		$rp = function ($v) { return 'Rp'.number_format((int) $v, 0, ',', '.'); };
		if ($f['max'] === '') $label = 'Belanja ≥ '.$rp($f['min']);
		elseif ($f['min'] === '') $label = 'Belanja ≤ '.$rp($f['max']);
		else $label = 'Belanja '.$rp($f['min']).'–'.$rp($f['max']);
		return array($label, array('min', 'max'));
	}

	protected static function _hour_chip(array $f)
	{
		if ($f['jam_dari'] === '' && $f['jam_sampai'] === '') return NULL;
		return array('Jam '.self::hours_label($f['jam_dari'], $f['jam_sampai']), array('jam_dari', 'jam_sampai'));
	}

	/** "Rp200.000" / "200000" → '200000'; kosong / 0 / di luar batas → '' */
	protected static function _money($v)
	{
		$n = preg_replace('/\D/', '', $v);
		return $n !== '' && strlen($n) <= 10 && (int) $n > 0 && (int) $n <= self::MONEY_MAX ? (string) (int) $n : '';
	}

	protected static function _int($v, $lo, $hi)
	{
		return preg_match('/^\d{1,4}$/', $v) && (int) $v >= $lo && (int) $v <= $hi ? (string) (int) $v : '';
	}

	/** Batas bawah > batas atas → ditukar */
	protected static function _pair($lo, $hi)
	{
		return $lo !== '' && $hi !== '' && (int) $lo > (int) $hi ? array($hi, $lo) : array($lo, $hi);
	}

	protected static function _pick($v, array $options)
	{
		return $v !== '' && isset($options[$v]) ? $v : '';
	}
}

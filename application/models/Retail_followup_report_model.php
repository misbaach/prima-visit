<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Rekap follow up WhatsApp Retail per toko & BA — tahap 2B (menu "Follow up" TL / Manager Retail / Admin, migrasi 098,
 * docs/keputusan/2026-12-23-follow-up-retail-pantau.md). Dasar hitungan: follow up dengan tanggal rencana di bulan terpilih yang
 * sudah jatuh tempo (≤ hari ini); sisanya di bulan itu = Terjadwal. Toko = toko follow up (LogBook asal / terakhir customer).
 * Wilayah mengikuti MY_Model::$wilayah (TL: kotanya; MR: kota tanpa TL; Admin: semua).
 */
class Retail_followup_report_model extends MY_Model {

	const AUTO_SOURCES = "('sample','pembelian','lama','ultah')";
	const NUMBERS = array('jatuh_tempo', 'terkirim', 'tepat', 'belum', 'terlambat', 'dibalas', 'membeli', 'batal', 'otomatis', 'terjadwal');
	const LATE_DAYS = 1;   // tepat waktu = dikirim paling lambat sehari setelah tanggal rencana

	/**
	 * @param string $month Y-m; @param int $store_id 0 = semua toko di wilayah
	 * @return array[] per toko (urut nama): store_id, nama_toko, nama_kota, angka NUMBERS, bas[] (ba_id, ba_nama, ba_aktif, angka)
	 */
	public function stores($month, $store_id = 0)
	{
		$stores = array();
		foreach ($this->_rows($month, $store_id) as $r) {
			$key = (int) $r['store_id'];
			if ( ! isset($stores[$key])) $stores[$key] = array('store_id' => $key, 'nama_toko' => $r['nama_toko'],
				'nama_kota' => $r['nama_kota'], 'bas' => array()) + array_fill_keys(self::NUMBERS, 0);
			foreach (self::NUMBERS as $n) $stores[$key][$n] += (int) $r[$n];
			$keep = array_merge(array('ba_id', 'ba_nama', 'ba_aktif', 'tertua'), self::NUMBERS);
			$stores[$key]['bas'][] = array_intersect_key($r, array_flip($keep));
		}
		return array_values($stores);
	}

	/**
	 * Tabel "Per BA" (revisi UI 25 Des 2026): satu baris per BA & toko, yang paling tertinggal di atas — belum dikirim terbanyak,
	 * lalu follow up belum terkirim yang paling lama. @return array[] baris bas[] + store_id, nama_toko, nama_kota
	 */
	public static function ba_rows(array $stores)
	{
		$rows = array();
		$keep = array_flip(array('store_id', 'nama_toko', 'nama_kota'));
		foreach ($stores as $s) foreach ($s['bas'] as $b) $rows[] = $b + array_intersect_key($s, $keep);
		$key = function ($r) { return array(-(int) $r['belum'], $r['tertua'] ?: '9999', $r['ba_nama']); };
		usort($rows, function ($a, $b) use ($key) { return $key($a) <=> $key($b); });
		return $rows;
	}

	/** @return array angka NUMBERS dijumlah dari stores() */
	public static function totals(array $stores)
	{
		$out = array_fill_keys(self::NUMBERS, 0);
		foreach ($stores as $s) foreach (self::NUMBERS as $n) $out[$n] += $s[$n];
		return $out;
	}

	/** @return int|NULL persen dibulatkan (NULL bila penyebut 0) */
	public static function pct($part, $whole)
	{
		return $whole ? (int) round($part * 100 / $whole) : NULL;
	}

	/** @return array[] toko di wilayah yang punya follow up bertanggal rencana di bulan itu — pilihan filter (id, nama_toko) */
	public function store_options($month)
	{
		list($from, $to) = self::_range($month);
		$this->db->distinct()->select('s.id, s.nama_toko')->from('retail_followups f')->join('stores s', 's.id = f.store_id')
			->where('f.tanggal_rencana >=', $from)->where('f.tanggal_rencana <=', $to);
		return $this->where_store('f.store_id')->order_by('s.nama_toko')->get()->result_array();
	}

	protected function _rows($month, $store_id)
	{
		list($from, $to) = self::_range($month);
		$this->db->select($this->_columns(), FALSE)->from('retail_followups f')->join('users u', 'u.id = f.ba_id')
			->join('stores s', 's.id = f.store_id', 'left')->join('cities k', 'k.id = s.kota_id', 'left')
			->where('f.tanggal_rencana >=', $from)->where('f.tanggal_rencana <=', $to);
		if ($store_id) $this->db->where('f.store_id', (int) $store_id);
		return $this->where_store('f.store_id')->group_by('f.store_id, f.ba_id')
			->order_by('s.nama_toko IS NULL, s.nama_toko, u.nama_lengkap', '', FALSE)->get()->result_array();
	}

	/**
	 * Angka per toko & BA; d = sudah jatuh tempo (≤ hari ini); terlambat = belum dikirim lewat tanggal rencana,
	 * tertua = rencana belum terkirim paling lama
	 */
	protected function _columns()
	{
		$today = $this->db->escape(date('Y-m-d'));
		$d     = 'f.tanggal_rencana <= '.$today;
		$replied = "(f.status IN ('dibalas', 'membeli') OR EXISTS (SELECT 1 FROM retail_followup_log g WHERE g.followup_id = f.id"
			." AND g.status = 'dibalas'))";
		return "f.store_id, s.nama_toko, k.nama_kota, f.ba_id, u.nama_lengkap ba_nama, u.status_aktif ba_aktif,
			SUM($d) jatuh_tempo, SUM($d AND f.terkirim_pada IS NOT NULL) terkirim,
			SUM($d AND DATE(f.terkirim_pada) <= f.tanggal_rencana + INTERVAL ".self::LATE_DAYS." DAY) tepat,
			SUM($d AND f.status = 'direncanakan') belum, SUM($d AND f.status = 'direncanakan' AND f.tanggal_rencana < $today) terlambat,
			MIN(IF($d AND f.status = 'direncanakan', f.tanggal_rencana, NULL)) tertua,
			SUM($d AND $replied) dibalas, SUM($d AND f.status = 'membeli') membeli,
			SUM($d AND f.status = 'batal') batal, SUM($d AND f.sumber IN ".self::AUTO_SOURCES.") otomatis, SUM(NOT ($d)) terjadwal";
	}

	/** @return string[] [tanggal awal, tanggal akhir] bulan Y-m */
	protected static function _range($month)
	{
		return array($month.'-01', date('Y-m-t', strtotime($month.'-01')));
	}
}

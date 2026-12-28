<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Online_buyer_filter.php';
require_once APPPATH.'libraries/Pdc_order_filter.php';

/**
 * Bagian Pembeli Online di Analitik gabungan (Laporan Pembeli Online lama dialihkan ke sana di PR 7B, lihat
 * docs/keputusan/2026-12-27-analitik-gabungan.md): kalimat pelanggan lama, jam teramai peta jam, peringkat area bertingkat menurut
 * domisili pembeli (sama dengan saringan /pdc/online) untuk tab Pelanggan. Alias: o (online_orders), b (online_buyers).
 */
class Online_analytics_model extends MY_Model {

	const AREA_MAX   = 30;
	/** ulang = pembeli yang belanja ≥ 2× */
	const AREA_SORTS = array('pembeli' => 'Pembeli', 'pesanan' => 'Pesanan', 'omzet' => 'Omzet', 'ulang' => 'Ulang');

	/**
	 * Kartu "Apakah pembeli kembali belanja?" (PR F): pelanggan lama per 10 pembeli periode ini & lalu. $sum & $prev = pembeli, lama
	 * (Sales_channel_model::loyal).
	 * @return array ten & ten_prev (0–10, NULL tanpa pembeli), pct & pct_prev (persen | NULL), ubah (kalimat banding periode lalu)
	 */
	public static function loyal(array $sum, array $prev)
	{
		$pct = function ($s) { return $s['pembeli'] ? $s['lama'] * 100 / $s['pembeli'] : NULL; };
		$ten = function ($p) { return $p === NULL ? NULL : (int) round($p / 10); };
		list($now, $was) = array($pct($sum), $pct($prev));
		$ubah = 'Periode lalu belum ada pembeli.';
		if ($was !== NULL && $now !== NULL) {
			$ubah = round($now) == round($was) ? 'Sama dengan periode lalu ('.round($was).'%).'
				: ($now > $was ? 'Naik' : 'Turun').' dari '.round($was).'% di periode lalu.';
		}
		return array('ten' => $ten($now), 'ten_prev' => $ten($was), 'pct' => $now, 'pct_prev' => $was, 'ubah' => $ubah);
	}

	/** @return string "Paling ramai Selasa 20.00–20.59 (2 pesanan)", '' bila peta kosong */
	public static function peak_text(array $grid, $unit)
	{
		$p = self::peak($grid);
		return $p ? 'Paling ramai '.Pdc_order_filter::DAYS[$p['d']].' '.Pdc_order_filter::hours_label((string) $p['h'], (string) $p['h'])
			.' ('.angka($p['n']).' '.$unit.')' : '';
	}

	/**
	 * @param array $grid cells [hari 1–7][jam] => n, max (Pdc_order_analytics_model::grid)
	 * @return array|NULL d, h, n sel teramai (hari & jam paling awal bila seri)
	 */
	public static function peak(array $grid)
	{
		if ( ! $grid['max']) return NULL;
		foreach ($grid['cells'] as $d => $hours) for ($h = 0; $h < 24; $h++){
			if (isset($hours[$h]) && $hours[$h] === $grid['max']) return array('d' => $d, 'h' => $h, 'n' => $hours[$h]);
		}
		return NULL;
	}

	/**
	 * Peringkat wilayah domisili pembeli: provinsi → kota ($prov) → kecamatan ($kota). Wilayah yang tidak cocok tabel wil_* ikut
	 * dengan nama aslinya (kunci '#…', asli = TRUE).
	 * @return array rows (≤ AREA_MAX: kode, nama, asli, pembeli, pesanan, omzet, ulang), total (jumlah wilayah), max (nilai urut terbesar)
	 */
	public function areas($dari, $sampai, $kanal, $prov, $kota, $sort)
	{
		list($key, $text, $where) = self::_level($prov, $kota);
		$db = $this->_orders($dari, $sampai, $kanal)->join('online_buyers b', 'b.id = o.online_buyer_id')
			->select($key.' k, MAX('.$text.') teks, COUNT(DISTINCT b.id) pembeli, COUNT(*) pesanan, SUM(o.nilai_barang) omzet,
				COUNT(DISTINCT CASE WHEN b.jumlah_pesanan >= 2 THEN b.id END) ulang', FALSE);
		if ($where) $db->where($where, NULL, FALSE);
		$rows  = $db->group_by('k')->get()->result_array();
		$sort  = isset(self::AREA_SORTS[$sort]) ? $sort : 'pembeli';
		usort($rows, function ($a, $b) use ($sort) { return $b[$sort] <=> $a[$sort] ?: strcmp($a['k'], $b['k']); });
		$top   = array_slice($rows, 0, self::AREA_MAX);
		return array('rows' => $this->_names($top, $prov, $kota), 'total' => count($rows),
			'max' => $top ? (float) $top[0][$sort] : 0.0, 'sort' => $sort);
	}

	/** @return string[] kode => nama provinsi & kota yang sedang dibuka di peta area */
	public function area_names($prov, $kota)
	{
		$name = function ($table, $kode) { return (string) $this->db->select('nama')->where('kode', $kode)->get($table)->row('nama'); };
		$out  = $prov === '' ? array() : array($prov => $name('wil_provinsi', $prov));
		return $kota === '' ? $out : $out + array($kota => $name('wil_kabupaten', $kota));
	}

	/** @return string[] kunci, teks asli & syarat SQL per tingkat */
	protected function _level($prov, $kota)
	{
		if ($kota !== '') return array("COALESCE(b.kecamatan_kode, CONCAT('#', IFNULL(b.kecamatan, '')))", 'b.kecamatan',
			'b.kabupaten_kode = '.$this->db->escape($kota));
		if ($prov !== '') return array('b.kabupaten_kode', 'b.kota', 'b.kabupaten_kode LIKE '.$this->db->escape($prov.'.%'));
		return array("COALESCE(LEFT(b.kabupaten_kode, 2), CONCAT('#', IFNULL(b.provinsi, '')))", 'b.provinsi', '');
	}

	/** @return array[] baris dengan nama wilayah (wil_*) atau teks asli */
	protected function _names(array $rows, $prov, $kota)
	{
		$table = $kota !== '' ? 'wil_kecamatan' : ($prov !== '' ? 'wil_kabupaten' : 'wil_provinsi');
		$codes = array_values(array_filter(array_column($rows, 'k'), function ($k) { return $k[0] !== '#'; }));
		$found = $codes ? $this->db->select('kode, nama')->where_in('kode', $codes)->get($table)->result_array() : array();
		$names = array_column($found, 'nama', 'kode');
		return array_map(function ($r) use ($names) {
			$asli = $r['k'][0] === '#';
			$nama = $asli ? trim(substr($r['k'], 1)) : (isset($names[$r['k']]) ? $names[$r['k']] : (string) $r['teks']);
			return array('kode' => $asli ? '' : $r['k'], 'nama' => $nama, 'asli' => $asli, 'pembeli' => (int) $r['pembeli'],
				'pesanan' => (int) $r['pesanan'], 'omzet' => (float) $r['omzet'], 'ulang' => (int) $r['ulang']);
		}, $rows);
	}

	/** Pesanan online di periode, boleh satu platform */
	protected function _orders($dari, $sampai, $kanal)
	{
		$this->db->from('online_orders o')->where('o.tanggal >=', $dari.' 00:00:00')->where('o.tanggal <=', $sampai.' 23:59:59');
		if (isset(Online_buyer_filter::PLATFORMS[$kanal])) $this->db->where('o.platform', $kanal);
		return $this->db;
	}
}

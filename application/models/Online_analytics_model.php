<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Online_buyer_filter.php';
require_once APPPATH.'libraries/Pdc_order_filter.php';

/**
 * Laporan Pembeli Online (/pdc/online/laporan, dulu tab Online Analitik PDC — docs/keputusan/2026-12-25-pembeli-online-pdc.md §7):
 * pesanan Shopee & Tokopedia satu periode (Sales_period), boleh satu kanal → peta panas hari × jam, peringkat area bertingkat menurut
 * domisili pembeli (sama dengan saringan /pdc/online), tren 12 bulan, produk terlaris + qty toko fisik (POS, kode barang sama).
 * Alias: o (online_orders), b (online_buyers), i (online_order_items). Omzet = nilai barang (tanpa ongkir).
 */
class Online_analytics_model extends MY_Model {

	const MONTHS     = 12;
	const TOP_ITEMS  = 5;
	const AREA_MAX   = 30;
	const AREA_SORTS = array('pembeli' => 'Pembeli', 'pesanan' => 'Pesanan', 'omzet' => 'Omzet', 'ulang' => 'Pembeli ulang');

	/** @return array cells [hari 1–7][jam] => pesanan, hours 0–23, max */
	public function heatmap($dari, $sampai, $kanal)
	{
		$rows = $this->_orders($dari, $sampai, $kanal)->select('WEEKDAY(o.tanggal) + 1 d, HOUR(o.tanggal) h, COUNT(*) n', FALSE)
			->group_by('d, h')->get()->result_array();
		return self::grid($rows);
	}

	/**
	 * "Yang perlu dilakukan" di Laporan (seri v2 PR 5, tampilan revisi UI PR B) dari angka yang sudah dihitung. $sum & $prev =
	 * Online_buyer_model::summary, $due & $gone = jumlah pembeli Waktunya belanja lagi & Mulai menghilang, $peak = teks jam teramai.
	 * @return array[] kunci (waktunya | menghilang | kembali | omzet | jam | baru) => n (angka di lencana | NULL), judul, teks;
	 *                 urut prioritas
	 */
	public static function advice(array $sum, array $prev, $due, $gone, $peak)
	{
		$share = function ($s) { return $s['pembeli'] ? $s['kembali'] * 100 / $s['pembeli'] : NULL; };
		list($now, $was) = array($share($sum), $share($prev));
		$drop = $prev['omzet'] > 0 ? round(($prev['omzet'] - $sum['omzet']) * 100 / $prev['omzet']) : 0;
		$tip  = function ($n, $judul, $teks) { return array('n' => $n, 'judul' => $judul, 'teks' => $teks); };
		return array_filter(array(
			'waktunya' => $due ? $tip(angka($due), 'Pembeli sudah waktunya belanja lagi', 'Kirim pengingat dari profilnya.') : NULL,
			'menghilang' => $gone ? $tip(angka($gone), 'Pembeli mulai menghilang', 'Ajak kembali, mulai dari belanja terbesar.') : NULL,
			'kembali' => $now !== NULL && $was !== NULL && $was - $now >= 5 ? $tip(round($now).'%', 'Porsi pembeli kembali turun',
				'Dari '.round($was).'% ke '.round($now).'% — perkuat pengingat & layanan purnajual.') : NULL,
			'omzet' => $drop >= 10 ? $tip('−'.$drop.'%', 'Omzet turun dari periode lalu',
				'Cek penanda harga & promo di periode ini.') : NULL,
			'jam' => $peak !== '' ? $tip(NULL, $peak, 'Siapkan promo & balas chat sebelum jam itu.') : NULL,
			'baru' => $sum['baru'] > $sum['kembali'] ? $tip(angka($sum['baru']), 'Pembeli baru lebih banyak dari yang kembali',
				'Tawarkan produk pembuka & paket (Pola produk).') : NULL,
		));
	}

	/**
	 * Kartu "Apakah pembeli kembali belanja?" (PR F): pelanggan lama per 10 pembeli periode ini & lalu. $sum & $prev =
	 * Online_buyer_model::summary.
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

	/** @return string|NULL tanggal pesanan online pertama yang tersinkron (awal data), NULL bila belum ada */
	public function first_order()
	{
		$t = $this->db->select_min('tanggal')->get('online_orders')->row()->tanggal;
		return $t ? substr($t, 0, 10) : NULL;
	}

	/** @return string "Paling ramai Selasa 20.00–20.59 (2 pesanan)", '' bila peta kosong */
	public static function peak_text(array $grid, $unit)
	{
		$p = self::peak($grid);
		return $p ? 'Paling ramai '.Pdc_order_filter::DAYS[$p['d']].' '.Pdc_order_filter::hours_label((string) $p['h'], (string) $p['h'])
			.' ('.angka($p['n']).' '.$unit.')' : '';
	}

	/** @param array $rows d (1 = Senin), h, n @return array lihat heatmap() */
	public static function grid(array $rows)
	{
		$cells = array_fill_keys(array_keys(Pdc_order_filter::DAYS), array());
		foreach ($rows as $r) $cells[(int) $r['d']][(int) $r['h']] = (int) $r['n'];
		return array('cells' => $cells, 'hours' => range(0, 23), 'max' => $rows ? max(array_map('intval', array_column($rows, 'n'))) : 0);
	}

	/** @param array $grid lihat heatmap() @return array|NULL d, h, n sel teramai (hari & jam paling awal bila seri) */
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

	/**
	 * Tren 12 bulan s.d. bulan $sampai.
	 * @return array<string, array> 'Y-m' => pesanan & omzet per platform (shopee, tokopedia), pesanan, omzet, baru, ulang
	 */
	public function trend($sampai, $kanal)
	{
		$end   = date('Y-m-t', strtotime($sampai));
		$start = date('Y-m-01', strtotime(substr($sampai, 0, 7).'-01 -'.(self::MONTHS - 1).' months'));
		$out   = self::months($start);
		$rows  = $this->_orders($start, $end, $kanal)->select("DATE_FORMAT(o.tanggal, '%Y-%m') m, o.platform, COUNT(*) n,
			SUM(o.nilai_barang) omzet", FALSE)->group_by('m, o.platform')->get()->result_array();
		foreach ($rows as $r) $out[$r['m']] = self::_add($out[$r['m']], $r);
		$buyers = $this->_orders($start, $end, $kanal)->join('online_buyers b', 'b.id = o.online_buyer_id')
			->select("DATE_FORMAT(o.tanggal, '%Y-%m') m, COUNT(DISTINCT b.id) pembeli, COUNT(DISTINCT CASE WHEN
				DATE_FORMAT(b.pesanan_pertama, '%Y-%m') = DATE_FORMAT(o.tanggal, '%Y-%m') THEN b.id END) baru", FALSE)
			->group_by('m')->get()->result_array();
		foreach ($buyers as $r) $out[$r['m']] = array('baru' => (int) $r['baru'], 'ulang' => $r['pembeli'] - $r['baru']) + $out[$r['m']];
		return $out;
	}

	/** @return array<string, array> 12 bulan kosong mulai $start (Y-m-d) */
	public static function months($start)
	{
		$zero = array('pesanan' => 0, 'omzet' => 0.0, 'baru' => 0, 'ulang' => 0);
		foreach (array_keys(Online_buyer_filter::PLATFORMS) as $p) $zero += array($p => array('pesanan' => 0, 'omzet' => 0.0));
		$out = array();
		for ($i = 0; $i < self::MONTHS; $i++) $out[date('Y-m', strtotime($start.' +'.$i.' months'))] = $zero;
		return $out;
	}

	protected static function _add(array $m, array $r)
	{
		$m[$r['platform']] = array('pesanan' => (int) $r['n'], 'omzet' => (float) $r['omzet']);
		return array('pesanan' => $m['pesanan'] + $r['n'], 'omzet' => $m['omzet'] + $r['omzet']) + $m;
	}

	/**
	 * Produk terlaris online (urut nilai) + qty di toko fisik (jubelio_order_items POS, kode barang sama, periode sama).
	 * @return array[] k, kode, nama, qty, nilai, pesanan, shopee, tokopedia (qty per platform), toko (qty POS; NULL tanpa kode)
	 */
	public function top_items($dari, $sampai, $kanal)
	{
		$key  = "IF(i.kode_barang = '', CONCAT('#', i.nama_barang), i.kode_barang)";
		$rows = $this->_orders($dari, $sampai, $kanal)->join('online_order_items i', 'i.salesorder_id = o.salesorder_id')
			->select($key." k, MAX(i.kode_barang) kode, MAX(i.nama_barang) nama, SUM(i.qty) qty, SUM(i.jumlah) nilai,
				COUNT(DISTINCT o.salesorder_id) pesanan, SUM(IF(o.platform = 'shopee', i.qty, 0)) shopee,
				SUM(IF(o.platform = 'tokopedia', i.qty, 0)) tokopedia", FALSE)
			->group_by('k')->order_by('nilai DESC, qty DESC, k')->limit(self::TOP_ITEMS)->get()->result_array();
		$pos  = $this->_pos_qty($dari, $sampai, array_values(array_filter(array_column($rows, 'kode'), 'strlen')));
		return array_map(function ($r) use ($pos) {
			return array('qty' => (float) $r['qty'], 'nilai' => (float) $r['nilai'], 'pesanan' => (int) $r['pesanan'],
				'shopee' => (float) $r['shopee'], 'tokopedia' => (float) $r['tokopedia'],
				'toko' => $r['kode'] === '' ? NULL : (isset($pos[$r['kode']]) ? $pos[$r['kode']] : 0.0)) + $r;
		}, $rows);
	}

	/** @return float[] kode => qty terjual di kasir PDC */
	protected function _pos_qty($dari, $sampai, array $codes)
	{
		if ( ! $codes) return array();
		$rows = $this->db->select('i.kode_barang kode, SUM(i.qty) qty', FALSE)->from('jubelio_order_items i')
			->join('jubelio_orders o', 'o.salesorder_id = i.salesorder_id')->where_in('i.kode_barang', $codes)
			->where('o.tanggal >=', $dari.' 00:00:00')->where('o.tanggal <=', $sampai.' 23:59:59')
			->group_by('i.kode_barang')->get()->result_array();
		return array_map('floatval', array_column($rows, 'qty', 'kode'));
	}

	/** Pesanan online di periode, boleh satu platform */
	protected function _orders($dari, $sampai, $kanal)
	{
		$this->db->from('online_orders o')->where('o.tanggal >=', $dari.' 00:00:00')->where('o.tanggal <=', $sampai.' 23:59:59');
		if (isset(Online_buyer_filter::PLATFORMS[$kanal])) $this->db->where('o.platform', $kanal);
		return $this->db;
	}
}

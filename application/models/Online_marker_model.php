<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Online_buyer_filter.php';
require_once APPPATH.'libraries/Sales_period.php';

/**
 * Penanda Laporan Pembeli Online (migrasi 115, seri v2 PR 5): kenaikan harga, promo, kampanye. compare() = pesanan online harian
 * 14 hari sebelum vs 14 hari mulai tanggal penanda; hari promo lain boleh diabaikan agar lonjakan promo tidak mengaburkan
 * dampak kenaikan harga. Hari yang belum lewat tidak dihitung.
 */
class Online_marker_model extends MY_Model {

	const KINDS  = array('harga' => 'Kenaikan harga', 'promo' => 'Promo', 'kampanye' => 'Kampanye', 'lain' => 'Lainnya');
	const WINDOW = 14;

	/** @return array[] penanda yang menyentuh periode (+ pembuat), terbaru dulu */
	public function in_period($dari, $sampai)
	{
		return $this->db->select('m.*, u.nama_lengkap pembuat')->from('online_markers m')->join('users u', 'u.id = m.dibuat_oleh', 'left')
			->where('m.mulai <=', $sampai)->where('COALESCE(m.sampai, m.mulai) >=', $dari)
			->order_by('m.mulai DESC, m.id DESC')->get()->result_array();
	}

	public function find($id)
	{
		return $this->db->get_where('online_markers', array('id' => (int) $id))->row_array();
	}

	/**
	 * @param array $in jenis, judul, mulai, sampai, kode_barang (teks; '' = kosong) @param array $items kode => nama barang online
	 * @return string[] kolom => pesan galat (kosong = sah)
	 */
	public static function invalid(array $in, array $items)
	{
		$len = mb_strlen($in['judul']);
		return array_filter(array(
			'jenis' => isset(self::KINDS[$in['jenis']]) ? '' : 'Pilih jenis penanda.',
			'judul' => $len >= 3 && $len <= 120 ? '' : 'Isi judul 3–120 karakter.',
			'mulai' => Sales_period::valid_range($in['mulai'], $in['mulai']) ? '' : 'Isi tanggal mulai yang valid.',
			'sampai' => $in['sampai'] === '' || Sales_period::valid_range($in['mulai'], $in['sampai']) ? ''
				: 'Tanggal selesai harus sesudah mulai.',
			'kode_barang' => $in['kode_barang'] === '' || isset($items[$in['kode_barang']]) ? ''
				: 'Pilih barang yang pernah terjual online.',
		), 'strlen');
	}

	/** @param array $m jenis, judul, mulai, sampai (NULL), kode_barang (NULL) */
	public function add(array $m, $user_id)
	{
		$this->db->insert('online_markers', $m + array('dibuat_oleh' => (int) $user_id, 'dibuat_pada' => date('Y-m-d H:i:s')));
	}

	public function drop($id)
	{
		$this->db->delete('online_markers', array('id' => (int) $id));
	}

	/**
	 * @param bool $skip_promo hari yang tercakup promo lain diabaikan
	 * @return array days (Y-m-d => sesudah, pesanan, omzet, qty, abaikan: '' | promo | nanti), sum (Online_marker_model::summarize)
	 */
	public function compare(array $marker, $kanal, $skip_promo, $today)
	{
		$from  = date('Y-m-d', strtotime($marker['mulai'].' -'.self::WINDOW.' days'));
		$to    = date('Y-m-d', strtotime($marker['mulai'].' +'.(self::WINDOW - 1).' days'));
		$promo = $skip_promo ? $this->_promo_days($from, $to, $marker['id']) : array();
		$days  = self::frame($marker['mulai'], $promo, $today);
		foreach ($this->_daily($from, $to, $kanal, $marker['kode_barang']) as $r) $days[$r['d']] = array('pesanan' => (int) $r['n'],
			'omzet' => (float) $r['omzet'], 'qty' => (float) $r['qty']) + $days[$r['d']];
		return array('days' => $days, 'sum' => self::summarize($days));
	}

	/** @return array 28 hari kosong di sekitar $start: sesudah (bool), abaikan ('' | promo | nanti) */
	public static function frame($start, array $promo, $today)
	{
		$out = array();
		for ($i = -self::WINDOW; $i < self::WINDOW; $i++) {
			$d = date('Y-m-d', strtotime($start.' '.($i < 0 ? $i : '+'.$i).' days'));
			$out[$d] = array('sesudah' => $i >= 0, 'pesanan' => 0, 'omzet' => 0.0, 'qty' => 0.0,
				'abaikan' => $d > $today ? 'nanti' : (isset($promo[$d]) ? 'promo' : ''));
		}
		return $out;
	}

	/** @return array sebelum & sesudah: hari (dihitung), pesanan, omzet, qty (rata-rata per hari); ubah: % (NULL tanpa pembanding) */
	public static function summarize(array $days)
	{
		$side = array();
		foreach (array('sebelum' => FALSE, 'sesudah' => TRUE) as $k => $after) {
			$rows = array_filter($days, function ($d) use ($after) { return $d['sesudah'] === $after && $d['abaikan'] === ''; });
			$n    = count($rows);
			$avg  = function ($f) use ($rows, $n) { return $n ? array_sum(array_column($rows, $f)) / $n : 0.0; };
			$side[$k] = array('hari' => $n, 'pesanan' => $avg('pesanan'), 'omzet' => $avg('omzet'), 'qty' => $avg('qty'));
		}
		$change = function ($f) use ($side) {
			$a = $side['sebelum'];
			return $a['hari'] && $side['sesudah']['hari'] && $a[$f] > 0 ? round(($side['sesudah'][$f] - $a[$f]) * 100 / $a[$f]) : NULL;
		};
		$keys = array('pesanan', 'omzet', 'qty');
		return $side + array('ubah' => array_combine($keys, array_map($change, $keys)));
	}

	/** @return array[] d, n (pesanan), omzet, qty (barang penanda; 0 tanpa barang) per hari */
	protected function _daily($from, $to, $kanal, $kode)
	{
		$qty = $kode === NULL ? '0' : '(SELECT COALESCE(SUM(i.qty), 0) FROM online_order_items i WHERE i.salesorder_id = o.salesorder_id
			AND i.kode_barang = '.$this->db->escape($kode).')';
		$this->db->select('DATE(o.tanggal) d, COUNT(*) n, SUM(o.nilai_barang) omzet, SUM('.$qty.') qty', FALSE)->from('online_orders o')
			->where('o.tanggal >=', $from.' 00:00:00')->where('o.tanggal <=', $to.' 23:59:59');
		if (isset(Online_buyer_filter::PLATFORMS[$kanal])) $this->db->where('o.platform', $kanal);
		return $this->db->group_by('d')->get()->result_array();
	}

	/** @return array Y-m-d => TRUE: hari yang tercakup promo lain di rentang */
	protected function _promo_days($from, $to, $except)
	{
		$rows = $this->db->select('mulai, COALESCE(sampai, mulai) akhir', FALSE)->where('jenis', 'promo')->where('id <>', (int) $except)
			->where('mulai <=', $to)->where('COALESCE(sampai, mulai) >=', $from)->get('online_markers')->result_array();
		$out  = array();
		foreach ($rows as $r) for ($d = max($r['mulai'], $from); $d <= min($r['akhir'], $to); $d = date('Y-m-d', strtotime($d.' +1 day'))) {
			$out[$d] = TRUE;
		}
		return $out;
	}
}

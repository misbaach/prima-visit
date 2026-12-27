<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Online_buyer_filter.php';
require_once APPPATH.'libraries/Sales_period.php';

/**
 * Penanda Laporan Pembeli Online (migrasi 115, seri v2 PR 5): perubahan harga, promo, kampanye. compare() = pesanan online harian
 * N hari (DAYS) sebelum vs N hari mulai tanggal penanda; hari promo lain boleh diabaikan agar lonjakan promo tidak mengaburkan
 * dampak perubahan harga. Pesanan Selesai + masih berjalan (Online_running_model); hari yang belum lewat & hari ini tidak dihitung.
 */
class Online_marker_model extends MY_Model {

	const KINDS = array('harga' => 'Perubahan harga', 'promo' => 'Promo', 'kampanye' => 'Kampanye', 'lain' => 'Lainnya');
	const DAYS  = array(7, 10, 14);
	const DAY   = 10;
	// Hari ini belum selesai. Hari sebelumnya lengkap karena pesanan yang masih berjalan ikut dihitung (migrasi 116); tanpa itu
	// ±95% pesanan Shopee baru Selesai ≤ 7 hari (diukur 27 Des 2026) dan hari-hari terakhir tampak sepi.
	const FRESH = 1;
	/** Banner "pesanan hampir kosong" (revisi UI PR G): GAP_DAYS hari terakhir vs GAP_BASE hari sebelumnya */
	const GAP_DAYS  = 3;
	const GAP_BASE  = 14;
	const GAP_SHARE = 0.25;
	/** Pembanding < 4 pesanan per hari: volume kecil, hari sepi wajar */
	const GAP_MIN   = 4;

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
	 * @param int $n hari sebelum & sesudah (DAYS) @param bool $skip_promo hari yang tercakup promo lain diabaikan
	 * @return array days (frame + pesanan, omzet, qty), sum (summarize), marks (penanda di rentang grafik, terlama dulu)
	 */
	public function compare(array $marker, $kanal, $n, $skip_promo, $today)
	{
		$from  = date('Y-m-d', strtotime($marker['mulai'].' -'.$n.' days'));
		$to    = date('Y-m-d', strtotime($marker['mulai'].' +'.($n - 1).' days'));
		$marks = array_reverse($this->in_period($from, $to));
		$days  = self::frame($marker, $marks, $n, $skip_promo, $today);
		foreach ($this->_daily($from, $to, $kanal, $marker['kode_barang']) as $r) $days[$r['d']] = array('pesanan' => (int) $r['n'],
			'omzet' => (float) $r['omzet'], 'qty' => (float) $r['qty']) + $days[$r['d']];
		return array('days' => $days, 'sum' => self::summarize($days), 'marks' => $marks);
	}

	/**
	 * @param array[] $marks penanda di rentang grafik
	 * @return array 2×$n hari: sesudah (bool), abaikan ('' | harga | promo | belum: FRESH hari terakhir | nanti: belum lewat)
	 */
	public static function frame(array $marker, array $marks, $n, $skip_promo, $today)
	{
		list($lo, $hi, $promo) = self::limits($marker, $marks, $skip_promo);
		list($out, $fresh) = array(array(), date('Y-m-d', strtotime($today.' -'.self::FRESH.' days')));
		for ($i = -$n; $i < $n; $i++) {
			$d    = date('Y-m-d', strtotime($marker['mulai'].' '.($i < 0 ? $i : '+'.$i).' days'));
			$hit  = array_filter($promo, function ($p) use ($d) { return $d >= $p[0] && $d <= $p[1]; });
			$skip = $d > $today ? 'nanti' : ($d > $fresh ? 'belum' : ($d < $lo || $d >= $hi ? 'harga' : ($hit ? 'promo' : '')));
			$out[$d] = array('sesudah' => $i >= 0, 'pesanan' => 0, 'omzet' => 0.0, 'qty' => 0.0, 'abaikan' => $skip);
		}
		return $out;
	}

	/**
	 * Hanya hari dengan harga yang sama di tiap sisi yang dibandingkan: mulai perubahan harga lain terakhir sebelum penanda, sampai
	 * sehari sebelum perubahan harga berikutnya — tanpa itu dampak diskon 24 Des ikut terhitung sebagai dampak kenaikan 17 Des.
	 * @return array lo (hari pertama), hi (hari pertama yang tidak lagi dihitung), promo (array mulai, akhir per promo lain)
	 */
	public static function limits(array $marker, array $marks, $skip_promo)
	{
		list($lo, $hi, $promo) = array('0000-00-00', '9999-12-31', array());
		foreach ($marks as $m) {
			if ($m['id'] == $marker['id']) continue;
			if ($m['jenis'] === 'harga' && $m['mulai'] < $marker['mulai']) $lo = max($lo, $m['mulai']);
			if ($m['jenis'] === 'harga' && $m['mulai'] > $marker['mulai']) $hi = min($hi, $m['mulai']);
			if ($skip_promo && $m['jenis'] === 'promo') $promo[] = array($m['mulai'], $m['sampai'] ?: $m['mulai']);
		}
		return array($lo, $hi, $promo);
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

	/**
	 * Kalimat judul grafik: omzet dibanding pesanan menjelaskan nilai per pesanan (omzet turun lebih sedikit = tiap pesanan lebih besar).
	 * @param array $ubah summarize()['ubah']
	 * @return string[] pesanan ('turun 19%' | 'hampir sama'), omzet (kalimat | ''); NULL tanpa pembanding
	 */
	public static function story(array $ubah)
	{
		list($p, $o) = array($ubah['pesanan'], $ubah['omzet']);
		if ($p === NULL) return NULL;
		$move = function ($v) { return $v ? ($v < 0 ? 'turun ' : 'naik ').abs($v).'%' : 'hampir sama'; };
		if ($o === NULL || $o == $p) return array('pesanan' => $move($p),
			'omzet' => $o === NULL ? '' : 'Omzet per hari '.($o ? 'ikut ' : 'juga ').$move($o).'.');
		$word = $o && $p && ($o < 0) !== ($p < 0) ? 'justru ' : ($o && abs($o) < abs($p) ? 'hanya ' : '');
		return array('pesanan' => $move($p), 'omzet' => 'Omzet per hari '.$word.$move($o).' karena tiap pesanan bernilai lebih '
			.($o > $p ? 'besar' : 'kecil').'.');
	}

	/** @return array[] d, n (pesanan), omzet, qty (barang penanda; 0 tanpa barang) per hari — pesanan Selesai + masih berjalan */
	/** @return array|NULL gap_of() dari pesanan harian semua kanal (Selesai + masih berjalan) */
	public function gap($today)
	{
		$from = date('Y-m-d', strtotime($today.' -'.(self::GAP_DAYS + self::GAP_BASE).' days'));
		return self::gap_of(array_column($this->_daily($from, date('Y-m-d', strtotime($today.' -1 day')), '', NULL), 'n', 'd'), $today);
	}

	/**
	 * Rata-rata pesanan per hari GAP_DAYS hari terakhir (tanpa hari ini) < GAP_SHARE × rata-rata GAP_BASE hari sebelumnya →
	 * kemungkinan data Jubelio belum masuk. $n = tanggal => pesanan.
	 * @return array|NULL dari, sampai, min, max (pesanan per hari di hari sepi), base_dari, base_sampai, avg (pembanding)
	 */
	public static function gap_of(array $n, $today)
	{
		$day  = function ($k) use ($today) { return date('Y-m-d', strtotime($today.' -'.$k.' days')); };
		$get  = function ($k) use ($n, $day) { return isset($n[$day($k)]) ? (int) $n[$day($k)] : 0; };
		$low  = array_map($get, range(1, self::GAP_DAYS));
		$base = array_sum(array_map($get, range(self::GAP_DAYS + 1, self::GAP_DAYS + self::GAP_BASE))) / self::GAP_BASE;
		if ($base < self::GAP_MIN || array_sum($low) / self::GAP_DAYS >= self::GAP_SHARE * $base) return NULL;
		return array('dari' => $day(self::GAP_DAYS), 'sampai' => $day(1), 'min' => min($low), 'max' => max($low),
			'base_dari' => $day(self::GAP_DAYS + self::GAP_BASE), 'base_sampai' => $day(self::GAP_DAYS + 1), 'avg' => $base);
	}

	protected function _daily($from, $to, $kanal, $kode)
	{
		$db   = $this->db;
		$part = function ($orders, $items) use ($db, $from, $to, $kanal, $kode) {
			$qty = $kode === NULL ? '0' : '(SELECT COALESCE(SUM(i.qty), 0) FROM '.$items.' i WHERE i.salesorder_id = o.salesorder_id
				AND i.kode_barang = '.$db->escape($kode).')';
			return 'SELECT DATE(o.tanggal) d, o.nilai_barang omzet, '.$qty.' qty FROM '.$orders.' o WHERE o.tanggal BETWEEN '
				.$db->escape($from.' 00:00:00').' AND '.$db->escape($to.' 23:59:59')
				.(isset(Online_buyer_filter::PLATFORMS[$kanal]) ? ' AND o.platform = '.$db->escape($kanal) : '');
		};
		$running = $part('online_orders_berjalan', 'online_berjalan_items')
			.' AND NOT EXISTS (SELECT 1 FROM online_orders s WHERE s.salesorder_id = o.salesorder_id)';
		return $db->query('SELECT d, COUNT(*) n, SUM(omzet) omzet, SUM(qty) qty FROM ('.$part('online_orders', 'online_order_items')
			.' UNION ALL '.$running.') t GROUP BY d')->result_array();
	}
}

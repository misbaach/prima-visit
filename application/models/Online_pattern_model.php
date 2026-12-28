<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'models/Pdc_item_model.php';   // ambang jarak & median, sama dengan saran lama pakai PDC

/**
 * Pola produk Pembeli Online (tab Siklus & paket Analitik PDC sejak PR 7B; seri v2 PR 3 — docs/keputusan/2026-12-26-pembeli-online-v2.md).
 * - Siklus beli ulang per barang: jarak antarhari beli barang yang sama oleh pembeli yang sama, dibagi qty pembelian sebelumnya
 *   (2 pcs = 2× lebih lama); jarak < 7 hari diabaikan, median bila ≥ 3 jarak (aturan Pdc_item_model). Angka sendiri = lama pakai
 *   Pengaturan → Produk (pdc_item_durations) bila diisi — satu angka untuk toko & online.
 * - Perlu diingatkan: hari sejak beli terakhir antara 85% (sebelum habis) dan 2× siklus × qty terakhir — 85% hanya di Pola produk,
 *   segmen Waktunya belanja lagi di Daftar tetap mulai 1× (keputusan revisi UI 26 Des 2026).
 * - Produk pembuka (barang di hari belanja pertama), sering dibeli bersama, usulan paket (migrasi 114).
 * $skip = id pembeli yang tidak dihitung (reseller — Online_buyer_model::reseller_ids).
 */
class Online_pattern_model extends MY_Model {

	const BUCKETS     = array(0, 15, 30, 45, 60, 90);   // histogram jarak per pcs: batas bawah (hari)
	const RETURN_DAYS = 90;
	const REGULAR     = 5;    // pelanggan tetap = belanja ≥ 5× (lencana Sering belanja & Loyal)
	const TOP         = 10;
	const MIN_PAIR    = 2;
	const REMIND      = 0.85;
	const SURE        = array('tinggi' => 10, 'sedang' => 6);   // keyakinan siklus dari jumlah jarak; di bawahnya rendah
	const SORTS       = array('ingatkan' => 'Perlu diingatkan', 'siklus' => 'Siklus terpendek', 'yakin' => 'Paling yakin');

	/**
	 * $kode = hanya satu barang (halaman detail).
	 * @return array kode => pembeli, sampel (jumlah jarak), median|NULL, hari (angka sendiri)|NULL, siklus|NULL, hist,
	 *               ingatkan (id pembeli => terakhir, qty, jatuh_tempo) — urut perlu diingatkan lalu pembeli terbanyak
	 */
	public function cycles(array $skip, $kode = NULL)
	{
		list($gaps, $last) = self::walk($this->_purchases($skip, $kode));
		$own = $this->_own(array_keys($last));
		$out = array();
		foreach ($last as $k => $buyers) $out[$k] = self::cycle_row($buyers, isset($gaps[$k]) ? $gaps[$k] : array(),
			isset($own[$k]) ? $own[$k] : NULL, date('Y-m-d'));
		$rank = function ($c) { return array(count($c['ingatkan']), $c['pembeli']); };
		uasort($out, function ($a, $b) use ($rank) { return $rank($b) <=> $rank($a); });
		return $out;
	}

	/**
	 * Baris pembelian urut barang → pembeli → hari: jarak per pcs antar-pembelian & pembelian terakhir tiap pembeli.
	 * @param array[] $rows k (kode), b (id pembeli), d (Y-m-d), q (qty hari itu)
	 * @return array [kode => jarak[], kode => [id => terakhir, qty]]
	 */
	public static function walk(array $rows)
	{
		$gaps = $last = array();
		$prev = NULL;
		foreach ($rows as $r) {
			$qty = max(1.0, (float) $r['q']);
			if ($prev && $prev['k'] === $r['k'] && $prev['b'] === $r['b']){
				$gap = (strtotime($r['d']) - strtotime($prev['d'])) / 86400;
				if ($gap >= Pdc_item_model::MIN_GAP) $gaps[$r['k']][] = $gap / max(1.0, (float) $prev['q']);
			}
			$last[$r['k']][$r['b']] = array('terakhir' => $r['d'], 'qty' => $qty);
			$prev = $r;
		}
		return array($gaps, $last);
	}

	/** @param int|NULL $own lama pakai Pengaturan → Produk */
	public static function cycle_row(array $buyers, array $gaps, $own, $today)
	{
		$median = count($gaps) >= Pdc_item_model::MIN_SAMPLES ? max(1, Pdc_item_model::median($gaps)) : NULL;
		$cycle  = $own ?: $median;
		return array('pembeli' => count($buyers), 'sampel' => count($gaps), 'median' => $median, 'hari' => $own,
			'siklus' => $cycle, 'hist' => self::histogram($gaps), 'ingatkan' => $cycle ? self::due($buyers, $cycle, $today) : array());
	}

	/**
	 * @return array id pembeli => terakhir, qty, jatuh_tempo (hari diingatkan = 85% siklus × qty) — yang hari ini antara 85% dan 2×
	 *               (siklus × qty) sejak beli terakhir, jatuh tempo terlama dulu
	 */
	public static function due(array $buyers, $cycle, $today)
	{
		$out = array();
		foreach ($buyers as $id => $p) {
			$span  = (int) round($cycle * $p['qty']);
			$since = (strtotime($today) - strtotime($p['terakhir'])) / 86400;
			$from  = self::remind_day($cycle * $p['qty']);
			$at    = date('Y-m-d', strtotime($p['terakhir'].' +'.$from.' days'));
			if ($since >= $from && $since <= 2 * $span) $out[$id] = $p + array('jatuh_tempo' => $at);
		}
		uasort($out, function ($a, $b) { return strcmp($a['jatuh_tempo'], $b['jatuh_tempo']); });
		return $out;
	}

	/** @return int hari ke- sejak beli terakhir pembeli diingatkan (85% lama pakai, sebelum habis) */
	public static function remind_day($days)
	{
		return (int) round($days * self::REMIND);
	}

	/** @return string tinggi | sedang | rendah — keyakinan data dari jumlah jarak, juga bila ada angka sendiri (Pengaturan → Produk) */
	public static function confidence(array $c)
	{
		foreach (self::SURE as $level => $min) if ($c['sampel'] >= $min) return $level;
		return 'rendah';
	}

	/** @param string $by kunci SORTS; ingatkan = urutan cycles() @return array barang bersiklus, urut $by */
	public static function rank(array $cycles, $by)
	{
		$known = array_filter($cycles, function ($c) { return $c['siklus']; });
		if ($by === 'siklus') uasort($known, function ($a, $b) { return $a['siklus'] <=> $b['siklus']; });
		if ($by === 'yakin') uasort($known, function ($a, $b) { return $b['sampel'] <=> $a['sampel']; });
		return $known;
	}

	/** @return int[] batas bawah BUCKETS => jumlah jarak */
	public static function histogram(array $gaps)
	{
		$out = array_fill_keys(self::BUCKETS, 0);
		foreach ($gaps as $g) {
			$at = 0;
			foreach (self::BUCKETS as $lo) if ($g >= $lo) $at = $lo;
			$out[$at]++;
		}
		return $out;
	}

	/**
	 * Produk pembuka: barang di hari belanja pertama pembeli. Persentase hanya dari pembeli yang pertama belanja ≥ 90 hari lalu (matang).
	 * @return array[] kode_barang, pembeli, matang, kembali (belanja lagi ≤ 90 hari), tetap (≥ 5×) — pembeli terbanyak dulu
	 */
	public function openers(array $skip)
	{
		$cut = $this->db->escape(date('Y-m-d', strtotime('-'.self::RETURN_DAYS.' days')));
		return $this->db->query('SELECT x.kode_barang, COUNT(*) pembeli, SUM(x.matang) matang, SUM(x.matang AND x.kembali) kembali,
			SUM(x.matang AND x.tetap) tetap FROM (SELECT DISTINCT b.id, i.kode_barang, DATE(b.pesanan_pertama) <= '.$cut.' matang,
			b.jumlah_pesanan >= '.self::REGULAR.' tetap, EXISTS (SELECT 1 FROM online_orders r WHERE r.online_buyer_id = b.id
			AND DATE(r.tanggal) > DATE(b.pesanan_pertama) AND r.tanggal < b.pesanan_pertama + INTERVAL '.self::RETURN_DAYS.' DAY) kembali
			FROM online_buyers b JOIN online_orders o ON o.online_buyer_id = b.id AND DATE(o.tanggal) = DATE(b.pesanan_pertama)
			JOIN online_order_items i ON i.salesorder_id = o.salesorder_id WHERE i.kode_barang <> \'\''.$this->_not($skip, 'b.id').') x
			GROUP BY x.kode_barang ORDER BY pembeli DESC, x.kode_barang LIMIT '.self::TOP)->result_array();
	}

	/** @return array[] kode_a, kode_b, n (pesanan berisi keduanya), pa / pb (% pesanan barang a / b yang juga memuat pasangannya) */
	public function pairs(array $skip)
	{
		$rows = $this->db->query('SELECT a.kode_barang kode_a, b.kode_barang kode_b, COUNT(DISTINCT a.salesorder_id) n
			FROM online_order_items a JOIN online_order_items b ON b.salesorder_id = a.salesorder_id AND b.kode_barang > a.kode_barang
			JOIN online_orders o ON o.salesorder_id = a.salesorder_id WHERE a.kode_barang <> \'\''.$this->_not($skip, 'o.online_buyer_id').'
			GROUP BY a.kode_barang, b.kode_barang HAVING n >= '.self::MIN_PAIR.' ORDER BY n DESC, kode_a, kode_b
			LIMIT '.self::TOP)->result_array();
		$orders = $this->_order_counts(array_merge(array_column($rows, 'kode_a'), array_column($rows, 'kode_b')), $skip);
		return array_map(function ($r) use ($orders) {
			return $r + array('pa' => round($r['n'] * 100 / $orders[$r['kode_a']]), 'pb' => round($r['n'] * 100 / $orders[$r['kode_b']]));
		}, $rows);
	}

	/** @return string|NULL belanja pertama paling awal; kolom Kembali ≤ 90 hari produk pembuka mulai terisi 90 hari sesudahnya */
	public function first_buyer()
	{
		$t = $this->db->select_min('pesanan_pertama')->get('online_buyers')->row()->pesanan_pertama;
		return $t ? substr($t, 0, 10) : NULL;
	}

	/** @return array[] id, kode_a, kode_b, diusulkan_pada, pengusul — terbaru dulu */
	public function bundles()
	{
		return $this->db->select('p.id, p.kode_a, p.kode_b, p.diusulkan_pada, u.nama_lengkap pengusul')->from('online_bundles p')
			->join('users u', 'u.id = p.diusulkan_oleh', 'left')->order_by('p.diusulkan_pada DESC, p.id DESC')->get()->result_array();
	}

	/** Pasangan disimpan sekali (kode_a < kode_b); usulan yang sudah ada dibiarkan */
	public function add_bundle($a, $b, $user_id)
	{
		$pair = array(min($a, $b), max($a, $b));
		$this->db->query('INSERT IGNORE INTO online_bundles (kode_a, kode_b, diusulkan_oleh, diusulkan_pada) VALUES (?, ?, ?, ?)',
			array($pair[0], $pair[1], (int) $user_id, date('Y-m-d H:i:s')));
	}

	public function drop_bundle($id)
	{
		$this->db->delete('online_bundles', array('id' => (int) $id));
	}

	/** @return array[] id, platform, buyer_id, username, nama — urut sesuai $ids */
	public function buyers(array $ids)
	{
		if ( ! $ids) return array();
		$rows = $this->db->select('id, platform, buyer_id, username, nama')->where_in('id', $ids)->get('online_buyers')->result_array();
		$rows = array_column($rows, NULL, 'id');
		return array_values(array_filter(array_map(function ($id) use ($rows) { return isset($rows[$id]) ? $rows[$id] : NULL; }, $ids)));
	}

	protected function _purchases(array $skip, $kode)
	{
		return $this->db->query('SELECT i.kode_barang k, o.online_buyer_id b, DATE(o.tanggal) d, SUM(i.qty) q FROM online_order_items i
			JOIN online_orders o ON o.salesorder_id = i.salesorder_id WHERE o.online_buyer_id IS NOT NULL AND i.kode_barang <> \'\''
			.($kode === NULL ? '' : ' AND i.kode_barang = '.$this->db->escape($kode)).$this->_not($skip, 'o.online_buyer_id').'
			GROUP BY i.kode_barang, o.online_buyer_id, DATE(o.tanggal) ORDER BY k, b, d')->result_array();
	}

	/** @return array kode => lama pakai (hari) yang diisi di Pengaturan → Produk */
	protected function _own(array $codes)
	{
		if ( ! $codes) return array();
		$rows = $this->db->select('kode_barang, hari')->where('hari IS NOT NULL', NULL, FALSE)->where_in('kode_barang', $codes)
			->get('pdc_item_durations')->result_array();
		return array_map('intval', array_column($rows, 'hari', 'kode_barang'));
	}

	protected function _order_counts(array $codes, array $skip)
	{
		if ( ! $codes) return array();
		$rows = $this->db->query('SELECT i.kode_barang, COUNT(DISTINCT i.salesorder_id) n FROM online_order_items i
			JOIN online_orders o ON o.salesorder_id = i.salesorder_id WHERE i.kode_barang IN ?'.$this->_not($skip, 'o.online_buyer_id').'
			GROUP BY i.kode_barang', array(array_values(array_unique($codes))))->result_array();
		return array_column($rows, 'n', 'kode_barang');
	}

	/** @return string " AND kolom NOT IN (…)" untuk pembeli yang dikecualikan, '' bila tidak ada */
	protected function _not(array $skip, $column)
	{
		return $skip ? ' AND ('.$column.' IS NULL OR '.$column.' NOT IN ('.implode(',', array_map('intval', $skip)).'))' : '';
	}
}

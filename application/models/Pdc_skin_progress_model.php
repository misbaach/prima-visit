<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'models/Skin_analysis_model.php';
require_once APPPATH.'models/Pdc_item_analytics_model.php';

/**
 * Progres kulit sebelum–sesudah Primaderma Center (tab Analitik › Kulit, tanpa migrasi, keputusan 23 Des 2026 —
 * docs/keputusan/2026-12-23-progres-siklus-ringkasan-pdc.md). Pasangan = dua cek LineVu berurutan satu pelanggan di toko PDC yang
 * berjarak ≥ MIN_GAP hari. Penilaian per metrik memakai Skin_analysis_model::compare (perubahan STATUS dari LineVu — aplikasi tidak
 * menilai arah angka). Barang = yang dibeli di kasir PDC setelah cek pertama sampai hari cek kedua. Ini pengamatan, bukan uji
 * klinis: produk baru ditampilkan angkanya bila ada ≥ MIN_PAIRS pasangan.
 */
class Pdc_skin_progress_model extends MY_Model {

	const MIN_GAP   = 14;
	const MIN_PAIRS = 3;
	const VERDICTS  = array('membaik', 'memburuk', 'tetap', 'berubah');

	/**
	 * @return array pasangan, urut tanggal cek kedua terbaru: customer_id, nama_customer, sebelum & sesudah (id, tanggal_pemeriksaan),
	 *               hasil (Skin_analysis_model::compare), items (kunci barang => nama)
	 */
	public function pairs()
	{
		$checks = $this->_checks();
		if ( ! $checks) return array();
		$pairs = self::build_pairs($checks, $this->_statuses(array_column($checks, 'id')));
		$items = $this->_items(array_unique(array_column($pairs, 'customer_id')));
		foreach ($pairs as &$p) $p['items'] = self::items_between($items, $p);
		unset($p);
		usort($pairs, function ($a, $b) { return strcmp($b['sesudah']['tanggal_pemeriksaan'], $a['sesudah']['tanggal_pemeriksaan']); });
		return $pairs;
	}

	/** @return array order PDC pelanggan setelah $from sampai hari $to: tanggal, salesorder_no, grand_total, barang (nama, qty) */
	public function purchases_between($customer_id, $from, $to)
	{
		$rows = $this->db->select('o.salesorder_id, o.salesorder_no, o.tanggal, o.grand_total, i.nama_barang, i.qty')
			->from('jubelio_orders o')
			->join('jubelio_order_items i', 'i.salesorder_id = o.salesorder_id', 'left')->where('o.customer_id', (int) $customer_id)
			->where('o.tanggal >', $from.' 23:59:59')->where('o.tanggal <=', $to.' 23:59:59')->order_by('o.tanggal, o.salesorder_id, i.id')
			->get()->result_array();
		$orders = array();
		foreach ($rows as $r) {
			$id = $r['salesorder_id'];
			if ( ! isset($orders[$id])) $orders[$id] = array_intersect_key($r, array_flip(array('salesorder_no', 'tanggal', 'grand_total')))
				+ array('barang' => array());
			if ($r['nama_barang'] !== NULL) $orders[$id]['barang'][] = array('nama' => $r['nama_barang'], 'qty' => (float) $r['qty']);
		}
		return array_values($orders);
	}

	/**
	 * Pasangan cek berurutan per pelanggan yang berjarak ≥ MIN_GAP hari (cek yang terlalu dekat dilewati, pembanding tetap cek
	 * sebelumnya yang sudah dipakai).
	 * @param array $checks urut customer, tanggal, id; $statuses analysis_id => metrik => status
	 */
	public static function build_pairs(array $checks, array $statuses)
	{
		$pairs = array();
		$prev  = NULL;
		foreach ($checks as $c) {
			$own = isset($statuses[$c['id']]) ? $statuses[$c['id']] : array();
			$c['results'] = array_map(function ($s) { return array('status' => $s); }, $own);
			if ($prev && $prev['customer_id'] === $c['customer_id'] && self::_days($prev, $c) < self::MIN_GAP) continue;
			if ($prev && $prev['customer_id'] === $c['customer_id']) {
				$pairs[] = array('customer_id' => $c['customer_id'], 'nama_customer' => $c['nama_customer'],
					'sebelum' => self::_brief($prev), 'sesudah' => self::_brief($c), 'hasil' => Skin_analysis_model::compare($prev, $c));
			}
			$prev = $c;
		}
		return $pairs;
	}

	/** @param array $items customer_id => [[tanggal, kunci, nama]] @return array kunci => nama barang yang dibeli di antara dua cek */
	public static function items_between(array $items, array $pair)
	{
		$out = array();
		$all = isset($items[$pair['customer_id']]) ? $items[$pair['customer_id']] : array();
		foreach ($all as $i) {
			if ($i['tanggal'] > $pair['sebelum']['tanggal_pemeriksaan'] && $i['tanggal'] <= $pair['sesudah']['tanggal_pemeriksaan']) {
				$out[$i['kunci']] = $i['nama'];
			}
		}
		return $out;
	}

	/**
	 * Rekap: semua pasangan, dengan & tanpa belanja di antaranya, per produk (≥ MIN_PAIRS pasangan; sisanya dihitung di "tipis").
	 * @return array total, dengan, tanpa (stats), products (kunci, nama + stats + metrik teratas), tipis (jumlah produk)
	 */
	public static function board(array $pairs)
	{
		$groups = array();
		foreach ($pairs as $p) foreach ($p['items'] as $k => $name) $groups[$k][] = $p + array('nama_barang' => $name);
		$products = array();
		foreach ($groups as $k => $g) {
			if (count($g) >= self::MIN_PAIRS) $products[] = array('kunci' => (string) $k, 'nama' => $g[0]['nama_barang']) + self::stats($g);
		}
		usort($products, function ($a, $b) {
			return $b['pasangan'] - $a['pasangan'] ?: $b['bersih'] - $a['bersih'] ?: strcmp($a['nama'], $b['nama']);
		});
		$with = array_filter($pairs, function ($p) { return (bool) $p['items']; });
		return array('total' => self::stats($pairs), 'dengan' => self::stats($with),
			'tanpa' => self::stats(array_filter($pairs, function ($p) { return ! $p['items']; })),
			'products' => $products, 'tipis' => count($groups) - count($products));
	}

	/**
	 * @return array pasangan, pelanggan, membaik & memburuk (rata-rata metrik per pasangan, 1 desimal), bersih (% pasangan yang
	 *               membaiknya lebih banyak dari memburuknya), metrik (kunci => hitungan per VERDICTS), teratas (metrik paling sering
	 *               membaik)
	 */
	public static function stats(array $pairs)
	{
		$n = count($pairs);
		$sum = array('membaik' => 0, 'memburuk' => 0, 'bersih' => 0);
		$metrics = array_fill_keys(array_keys(Skin_analysis_model::METRICS), array_fill_keys(self::VERDICTS, 0));
		foreach ($pairs as $p) {
			$sum['membaik'] += $p['hasil']['jumlah']['membaik'];
			$sum['memburuk'] += $p['hasil']['jumlah']['memburuk'];
			$sum['bersih'] += (int) ($p['hasil']['jumlah']['membaik'] > $p['hasil']['jumlah']['memburuk']);
			foreach ($p['hasil']['metrik'] as $k => $v) $metrics[$k][$v]++;
		}
		$best = array_filter(array_map(function ($m) { return $m['membaik']; }, $metrics));
		arsort($best);
		return array('pasangan' => $n, 'pelanggan' => count(array_unique(array_column($pairs, 'customer_id'))),
			'membaik' => $n ? round($sum['membaik'] / $n, 1) : 0.0, 'memburuk' => $n ? round($sum['memburuk'] / $n, 1) : 0.0,
			'bersih' => $n ? (int) round($sum['bersih'] / $n * 100) : 0, 'metrik' => $metrics, 'teratas' => key($best));
	}

	/** Cek LineVu di toko PDC milik pelanggan yang punya ≥ 2 cek, urut pelanggan, tanggal, id */
	protected function _checks()
	{
		return $this->db->query("SELECT a.id, a.customer_id, a.tanggal_pemeriksaan, c.nama_customer FROM skin_analyses a
			JOIN stores st ON st.id = a.store_id AND st.unit = 'pdc' JOIN customers c ON c.id = a.customer_id
			WHERE a.customer_id IN (SELECT a2.customer_id FROM skin_analyses a2 JOIN stores s2 ON s2.id = a2.store_id AND s2.unit = 'pdc'
			GROUP BY a2.customer_id HAVING COUNT(*) >= 2) ORDER BY a.customer_id, a.tanggal_pemeriksaan, a.id")->result_array();
	}

	/** @return array analysis_id => metrik => status */
	protected function _statuses(array $ids)
	{
		$out = array();
		$rows = $this->_where_ids('analysis_id', $ids)->select('analysis_id, metrik, status')->get('skin_analysis_results')->result_array();
		foreach ($rows as $r) $out[$r['analysis_id']][$r['metrik']] = $r['status'];
		return $out;
	}

	/** @return array customer_id => [[tanggal (Y-m-d), kunci, nama]] barang yang dibeli di kasir PDC */
	protected function _items(array $customer_ids)
	{
		$out = array();
		if ( ! $customer_ids) return $out;
		$key  = Pdc_item_analytics_model::KEY_SQL;
		$rows = $this->db->select('o.customer_id, DATE(o.tanggal) tanggal, '.$key.' kunci, i.nama_barang nama', FALSE)
			->from('jubelio_orders o')->join('jubelio_order_items i', 'i.salesorder_id = o.salesorder_id')
			->where_in('o.customer_id', array_map('intval', $customer_ids))->get()->result_array();
		foreach ($rows as $r) $out[$r['customer_id']][] = $r;
		return $out;
	}

	protected static function _days(array $a, array $b)
	{
		return (int) ((strtotime($b['tanggal_pemeriksaan']) - strtotime($a['tanggal_pemeriksaan'])) / 86400);
	}

	protected static function _brief(array $c)
	{
		return array('id' => (int) $c['id'], 'tanggal_pemeriksaan' => $c['tanggal_pemeriksaan']);
	}
}

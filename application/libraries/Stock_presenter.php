<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Tampilan stok toko — fungsi murni atas hasil Stock_model::store_items / movements: urutan "perlu perhatian", ringkasan kartu,
 * kartu perhatian dashboard BA, dan label pergerakan. Dipindah dari Stock_model (refactor Tahap 4, 8 Des 2026) supaya model
 * hanya berisi kueri. Termuat bersama Stock_model (require_once di sana).
 */
class Stock_presenter {

	const MOVEMENT_LABELS = array(Stock_model::INBOUND => 'Barang masuk', 'Penyesuaian' => 'Stok opname',
			Stock_model::ADJUST => 'Penyesuaian Admin', 'LogBook' => 'Terjual');

	public static function sort_by_attention(array $items)
	{
		usort($items, function ($a, $b) {
			if ($a['perhatian'] !== $b['perhatian']) return $a['perhatian'] ? -1 : 1;
			if ($a['urgensi'] != $b['urgensi']) return $a['urgensi'] > $b['urgensi'] ? -1 : 1;
			return strcasecmp($a['nama_produk'], $b['nama_produk']);
		});
		return $items;
	}

	/**
	 * Kelompok baris di Stok Toko (revisi UI 25 Des 2026): perhatian (menipis / habis · tester kurang baik), belum (belum diisi ·
	 * tester belum dicek), aman (aman · tester baik — dilipat).
	 */
	public static function group(array $item)
	{
		if ($item['perhatian']) return 'perhatian';
		return in_array($item['status'], array('Belum diisi', 'Belum dicek'), TRUE) ? 'belum' : 'aman';
	}

	public static function summarize(array $items)
	{
		$by_type = array('Jual' => array(), 'Tester' => array());
		foreach ($items as $item)
		{
			if (isset($by_type[$item['jenis']])) $by_type[$item['jenis']][] = $item;
		}
		return array_merge(self::_stock_summary($by_type['Jual']), self::_tester_summary($by_type['Tester']));
	}

	protected static function _stock_summary(array $items)
	{
		return array(
			'jual_produk' => count($items),
			'jual_qty'    => array_sum(array_map(function ($i) { return max(0, $i['stok']); }, $items)),
			'selisih'     => count(array_filter($items, function ($i) { return $i['stok'] < 0; })),
			'menipis'     => self::_count_status($items, 'Menipis'),
			'habis'       => self::_count_status($items, 'Habis'),
		);
	}

	protected static function _tester_summary(array $items)
	{
		return array(
			'tester_total'       => count($items),
			'tester_baik'        => self::_count_status($items, 'Baik'),
			'tester_masalah'     => self::_count_status($items, 'Kurang baik'),
			'tester_belum_dicek' => self::_count_status($items, 'Belum dicek'),
		);
	}

	protected static function _count_status(array $items, $status)
	{
		return count(array_filter($items, function ($i) use ($status) { return $i['status'] === $status; }));
	}

	/**
	  * @return array groups ('Jual'|'Sample'|'Tester' => items (maks. $limit), total), tester_belum_dicek (n), ada_produk (bool),
	  *               counts ('Tester' => Baik, Kurang baik, Belum dicek => n; 'Jual'|'Sample' => Aman, Menipis, Habis, Belum diisi => n)
	 */
	public static function attention(array $items, $limit = 3)
	{
		$groups = array('Jual' => array(), 'Sample' => array(), 'Tester' => array());
		foreach ($items as $item){
			if ($item['perhatian']) $groups[$item['jenis']][] = $item;
		}
		return array(
			'groups'             => array_map(function ($list) use ($limit) { return self::_most_urgent($list, $limit); }, $groups),
			'tester_belum_dicek' => count(array_filter(array_column($items, 'belum_dicek'))),
			'ada_produk'         => (bool) $items,
			'counts'             => self::_status_counts($items),
		);
	}

	protected static function _most_urgent(array $items, $limit)
	{
		usort($items, function ($a, $b) {
			return array($b['urgensi'], $a['stok'], $a['nama_produk']) <=> array($a['urgensi'], $b['stok'], $b['nama_produk']);
		});
		return array('items' => array_slice($items, 0, $limit), 'total' => count($items));
	}

	protected static function _status_counts(array $items)
	{
		$stock  = array('Aman' => 0, 'Menipis' => 0, 'Habis' => 0, 'Belum diisi' => 0);
		$counts = array('Tester' => array('Baik' => 0, 'Kurang baik' => 0, 'Belum dicek' => 0), 'Jual' => $stock, 'Sample' => $stock);
		foreach ($items as $item){
			if (isset($counts[$item['jenis']][$item['status']])) $counts[$item['jenis']][$item['status']]++;
		}
		return $counts;
	}

	/** Label pergerakan; keluar lewat LogBook = "Terjual" (Produk Jual) / "Dibagikan" (Sample) */
	public static function movement_label($sumber, $jenis)
	{
		return $sumber === 'LogBook' && $jenis === 'Sample' ? 'Dibagikan' : self::MOVEMENT_LABELS[$sumber];
	}
}

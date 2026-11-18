<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Rekap stok Produk Jual per bulan (Stok → Rekap): stok awal, barang masuk, terjual (LogBook), penyesuaian stok opname, stok akhir —
 * dikelompokkan per toko / produk / kota, atau per bulan (12 bulan sampai bulan terpilih).
 * Dihitung dari stok sekarang (store_stocks) mundur lewat riwayat stock_movements, jadi data lama ikut terekap tanpa tabel tambahan:
 * stok akhir bulan M = stok sekarang − pergerakan sesudah M; stok awal = stok akhir − pergerakan bulan M.
 */
class Stock_recap_model extends MY_Model {

	const GROUPS = array('toko' => 'Per toko', 'produk' => 'Per produk', 'kota' => 'Per kota', 'bulan' => 'Per bulan');
	const MONTHS_BACK = 12;
	const FIELDS = array('awal', 'masuk', 'terjual', 'opname', 'akhir');

	/**
	 * @param array $f bulan (Y-m), group (GROUPS), kota, toko, produk (0 = semua)
	 * @param int[] $store_ids toko dalam cakupan pengguna
	 * @return array rows (key, label, sub, awal, masuk, terjual, opname, akhir), total, months
	 */
	public function recap(array $f, array $store_ids)
	{
		$months = $this->_months($f);
		$pairs  = $store_ids ? $this->_pairs($f, $store_ids) : array();
		$moves  = $pairs ? $this->_moves($months[0], $f, array_unique(array_column($pairs, 'store_id'))) : array();
		$rows   = array();
		foreach ($pairs as $key => $pair) foreach ($months as $m) $rows = $this->_add($rows, $this->_bucket($pair, $m, $f['group']), $this->_values($pair, isset($moves[$key]) ? $moves[$key] : array(), $m));
		$rows = $this->_sorted($rows, $f['group']);
		return array('rows' => $rows, 'total' => $this->_total($rows, $f['group']), 'months' => $months);
	}

	/** Bulan yang dihitung (Y-m): satu bulan, atau 12 bulan berurutan untuk tampilan per bulan */
	protected function _months(array $f)
	{
		if ($f['group'] !== 'bulan') return array($f['bulan']);
		$months = array();
		for ($i = self::MONTHS_BACK - 1; $i >= 0; $i--) $months[] = date('Y-m', strtotime($f['bulan'].'-01 -'.$i.' months'));
		return $months;
	}

	/** Pasangan toko × Produk Jual yang punya catatan stok, + stok sekarang & label */
	protected function _pairs(array $f, array $store_ids)
	{
		$this->db->select('ss.store_id, ss.produk_id, ss.stok, s.nama_toko, s.kota_id, c.nama_kota, p.kode_barang, p.nama_produk, p.satuan')
			->from('store_stocks ss')->join('stores s', 's.id = ss.store_id')->join('cities c', 'c.id = s.kota_id')->join('products p', 'p.id = ss.produk_id')
			->where('p.jenis', Stock_model::STOCKED_TYPE)->where_in('ss.store_id', array_map('intval', $store_ids));
		foreach (array('kota' => 's.kota_id', 'toko' => 'ss.store_id', 'produk' => 'ss.produk_id') as $k => $col) if ( ! empty($f[$k])) $this->db->where($col, (int) $f[$k]);
		$rows = $this->db->get()->result_array();
		return array_combine(array_map(function ($r) { return $r['store_id'].':'.$r['produk_id']; }, $rows), $rows) ?: array();
	}

	/** "toko:produk" => Y-m => masuk, terjual, opname (bertanda) sejak bulan pertama yang dihitung sampai sekarang */
	protected function _moves($first_month, array $f, array $store_ids)
	{
		$sign = "IF(jenis_pergerakan = 'Masuk', jumlah, -jumlah)";
		$this->db->select("store_id, produk_id, DATE_FORMAT(waktu, '%Y-%m') AS ym, SUM(IF(sumber = 'Penambahan Manual', $sign, 0)) AS masuk,
				SUM(IF(sumber = 'LogBook', -$sign, 0)) AS terjual, SUM(IF(sumber IN ('Penyesuaian', 'Penyesuaian Admin'), $sign, 0)) AS opname", FALSE)
			->from('stock_movements')->where('waktu >=', $first_month.'-01 00:00:00')->where_in('store_id', array_map('intval', $store_ids));
		if ( ! empty($f['produk'])) $this->db->where('produk_id', (int) $f['produk']);
		$out = array();
		foreach ($this->db->group_by('store_id, produk_id, ym')->get()->result_array() as $r){
			$out[$r['store_id'].':'.$r['produk_id']][$r['ym']] = array('masuk' => (int) $r['masuk'], 'terjual' => (int) $r['terjual'], 'opname' => (int) $r['opname']);
		}
		return $out;
	}

	/** Nilai satu pasangan toko × produk pada bulan $m */
	protected function _values(array $pair, array $moves, $m)
	{
		$after = 0;
		foreach ($moves as $ym => $v) if ($ym > $m) $after += $v['masuk'] - $v['terjual'] + $v['opname'];
		$now  = isset($moves[$m]) ? $moves[$m] : array('masuk' => 0, 'terjual' => 0, 'opname' => 0);
		$akhir = (int) $pair['stok'] - $after;
		return array('awal' => $akhir - ($now['masuk'] - $now['terjual'] + $now['opname']), 'masuk' => $now['masuk'], 'terjual' => $now['terjual'], 'opname' => $now['opname'], 'akhir' => $akhir);
	}

	/** Kunci & label baris sesuai pengelompokan */
	protected function _bucket(array $pair, $m, $group)
	{
		if ($group === 'produk') return array('key' => 'p'.$pair['produk_id'], 'label' => nama_ringkas($pair['nama_produk']), 'sub' => $pair['kode_barang'].' · '.$pair['satuan']);
		if ($group === 'kota') return array('key' => 'k'.$pair['kota_id'], 'label' => $pair['nama_kota'], 'sub' => '');
		if ($group === 'bulan') return array('key' => $m, 'label' => tanggal_indo($m.'-01', 'bulan'), 'sub' => '');
		return array('key' => 's'.$pair['store_id'], 'label' => $pair['nama_toko'], 'sub' => $pair['nama_kota']);
	}

	protected function _add(array $rows, array $bucket, array $values)
	{
		$key = $bucket['key'];
		if ( ! isset($rows[$key])) $rows[$key] = $bucket + array_fill_keys(self::FIELDS, 0) + array('n' => 0);
		foreach (self::FIELDS as $field) $rows[$key][$field] += $values[$field];
		$rows[$key]['n']++;
		return $rows;
	}

	protected function _sorted(array $rows, $group)
	{
		if ($group === 'bulan') ksort($rows);
		else uasort($rows, function ($a, $b) { return strnatcasecmp($a['label'].' '.$a['sub'], $b['label'].' '.$b['sub']); });
		return array_values($rows);
	}

	/** Baris total; per bulan: stok awal = bulan pertama, stok akhir = bulan terakhir (bukan dijumlah) */
	protected function _total(array $rows, $group)
	{
		$total = array_fill_keys(self::FIELDS, 0);
		foreach ($rows as $r) foreach (array('masuk', 'terjual', 'opname') as $f) $total[$f] += $r[$f];
		$by_month = $group === 'bulan' && $rows;
		$total['awal']  = $by_month ? $rows[0]['awal'] : array_sum(array_column($rows, 'awal'));
		$total['akhir'] = $by_month ? end($rows)['akhir'] : array_sum(array_column($rows, 'akhir'));
		return $total;
	}
}

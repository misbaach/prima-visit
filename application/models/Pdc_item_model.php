<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Lama pakai barang Jubelio Primaderma Center (migrasi 080): dasar pengingat "hampir habis" di Tugas Hari Ini.
 * Saran = median jarak beli ulang barang yang sama oleh pelanggan yang sama (jarak < 7 hari diabaikan — stok sekaligus,
 * bukan pemakaian); baru disarankan bila ada ≥ 3 jarak.
 */
class Pdc_item_model extends MY_Model {

	const PER_PAGE    = 20;
	const MIN_DAYS    = 14;
	const MAX_DAYS    = 365;
	const MIN_GAP     = 7;
	const MIN_SAMPLES = 3;
	const FILTERS     = array('' => 'Semua barang', 'diatur' => 'Sudah diatur', 'belum' => 'Belum diatur');

	/** @param array $f q, status (FILTERS) @return int */
	public function count(array $f)
	{
		return (int) $this->db->query('SELECT COUNT(*) n FROM ('.$this->_items_sql($f).') x')->row('n');
	}

	/** @return array[] kode_barang, nama_barang, pembeli, terakhir, id, hari, diubah_pada, diubah_oleh — paling banyak pembeli dulu */
	public function search(array $f, $offset)
	{
		$rows = $this->db->query($this->_items_sql($f).' ORDER BY pembeli DESC, kode_barang LIMIT '.self::PER_PAGE.' OFFSET '
			.(int) $offset)->result_array();
		$tips = $this->suggestions(array_column($rows, 'kode_barang'));
		return array_map(function ($r) use ($tips) {
			return $r + array('saran' => isset($tips[$r['kode_barang']]) ? $tips[$r['kode_barang']] : NULL);
		}, $rows);
	}

	/** @return array ringkasan: diatur (barang dengan lama pakai), barang (semua kode yang pernah terjual ke pelanggan) */
	public function summary()
	{
		return array('diatur' => $this->db->where('hari IS NOT NULL', NULL, FALSE)->count_all_results('pdc_item_durations'),
			'barang' => $this->count(array('q' => '', 'status' => '')));
	}

	/** @return string|NULL nama barang terbaru untuk kode ini; NULL = belum pernah terjual */
	public function sold($kode)
	{
		return $this->db->select('nama_barang')->where('kode_barang', (string) $kode)->order_by('id', 'DESC')->limit(1)
			->get('jubelio_order_items')->row('nama_barang');
	}

	/** @param array $item kode_barang, nama_barang, hari (NULL = tanpa pengingat; baris dipertahankan agar id kunci tugas tetap) */
	public function save(array $item, $user_id)
	{
		$row = array('kode_barang' => (string) $item['kode_barang'], 'nama_barang' => mb_substr((string) $item['nama_barang'], 0, 255),
			'hari' => $item['hari'], 'diubah_oleh' => (int) $user_id, 'diubah_pada' => date('Y-m-d H:i:s'));
		$sql = $this->db->insert_string('pdc_item_durations', $row)
			.' ON DUPLICATE KEY UPDATE nama_barang = VALUES(nama_barang), hari = VALUES(hari), diubah_oleh = VALUES(diubah_oleh),'
			.' diubah_pada = VALUES(diubah_pada)';
		return $this->db->query($sql);
	}

	/** @param string[] $codes @return array kode => [hari (median), data (jumlah jarak)] untuk kode yang cukup datanya */
	public function suggestions(array $codes)
	{
		if ( ! $codes) return array();
		$rows = $this->db->query('SELECT DISTINCT i.kode_barang, o.customer_id, DATE(o.tanggal) tgl FROM jubelio_orders o
			JOIN jubelio_order_items i ON i.salesorder_id = o.salesorder_id
			WHERE o.customer_id IS NOT NULL AND i.kode_barang IN ? ORDER BY i.kode_barang, o.customer_id, tgl', array($codes))
			->result_array();
		$gaps = array();
		foreach ($rows as $i => $r) {
			$prev = $i ? $rows[$i - 1] : NULL;
			if ( ! $prev || $prev['kode_barang'] !== $r['kode_barang'] || $prev['customer_id'] !== $r['customer_id']) continue;
			$gap = (int) ((strtotime($r['tgl']) - strtotime($prev['tgl'])) / 86400);
			if ($gap >= self::MIN_GAP) $gaps[$r['kode_barang']][] = $gap;
		}
		return array_map(function ($g) { return array('hari' => self::median($g), 'data' => count($g)); },
			array_filter($gaps, function ($g) { return count($g) >= self::MIN_SAMPLES; }));
	}

	/** @param int[] $values tidak kosong @return int median dibulatkan */
	public static function median(array $values)
	{
		sort($values);
		$n = count($values);
		$mid = intdiv($n, 2);
		return (int) round($n % 2 ? $values[$mid] : ($values[$mid - 1] + $values[$mid]) / 2);
	}

	/** SQL barang yang pernah dibeli pelanggan PDC (kode tidak kosong) + lama pakainya */
	protected function _items_sql(array $f)
	{
		$where = '';
		if ($f['q'] !== '') {
			$like  = $this->db->escape('%'.$this->db->escape_like_str($f['q']).'%');
			$where = " AND (i.kode_barang LIKE $like OR i.nama_barang LIKE $like)";
		}
		$status = array('diatur' => ' HAVING hari IS NOT NULL', 'belum' => ' HAVING hari IS NULL');
		return "SELECT i.kode_barang, MAX(i.nama_barang) nama_barang, COUNT(DISTINCT o.customer_id) pembeli, MAX(o.tanggal) terakhir,
			d.id, d.hari, d.diubah_pada, u.nama_lengkap diubah_oleh
			FROM jubelio_order_items i JOIN jubelio_orders o ON o.salesorder_id = i.salesorder_id
			LEFT JOIN pdc_item_durations d ON d.kode_barang = i.kode_barang LEFT JOIN users u ON u.id = d.diubah_oleh
			WHERE o.customer_id IS NOT NULL AND i.kode_barang <> ''$where
			GROUP BY i.kode_barang, d.id, d.hari, d.diubah_pada, u.nama_lengkap"
			.(isset($status[$f['status']]) ? $status[$f['status']] : '');
	}
}

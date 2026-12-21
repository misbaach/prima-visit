<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Barang Jubelio Primaderma Center (Pengaturan → Produk): lama pakai (migrasi 080) — dasar follow up otomatis "hampir habis" —,
 * tautan ke Master Produk (migrasi 083) — dasar kartu "Produk yang sering dibeli" gabungan retail & PDC di Data Customer — dan
 * cara pakai (migrasi 090) — variabel {cara_pakai} di pesan follow up.
 * Saran lama pakai = median jarak beli ulang barang yang sama oleh pelanggan yang sama (jarak < 7 hari diabaikan — stok sekaligus,
 * bukan pemakaian); baru disarankan bila ada ≥ 3 jarak. Saran tautan = produk Master yang namanya sama setelah dirapikan.
 */
class Pdc_item_model extends MY_Model {

	const PER_PAGE    = 20;
	const MIN_DAYS    = 14;
	const MAX_DAYS    = 365;
	const MIN_GAP     = 7;
	const MIN_SAMPLES = 3;
	const DEFAULT_DAYS = 45;   // isian awal lama pakai (restock) bila data beli ulang belum cukup untuk saran
	const USAGE_MAX   = 300;
	const FILTERS     = array('' => 'Semua barang', 'diatur' => 'Lama pakai diatur', 'belum' => 'Lama pakai belum diatur',
		'tanpa_cara' => 'Cara pakai belum diisi', 'tanpa_produk' => 'Belum ditautkan ke produk');
	/** Kata yang diabaikan saat mencocokkan nama barang Jubelio dengan Master Produk */
	const NAME_NOISE  = array('PRIMADERMA');

	/** @param array $f q, status (FILTERS) @return int */
	public function count(array $f)
	{
		return (int) $this->db->query('SELECT COUNT(*) n FROM ('.$this->_items_sql($f).') x')->row('n');
	}

	/**
	 * @return array[] kode_barang, nama_barang, pembeli, terakhir, id, hari, produk_id, produk, cara_pakai, diubah_pada, diubah_oleh,
	 *                 saran (lama pakai), saran_produk (id produk bernama sama | NULL) — paling banyak pembeli dulu
	 */
	public function search(array $f, $offset)
	{
		$rows = $this->db->query($this->_items_sql($f).' ORDER BY pembeli DESC, kode_barang LIMIT '.self::PER_PAGE.' OFFSET '
			.(int) $offset)->result_array();
		$tips  = $this->suggestions(array_column($rows, 'kode_barang'));
		$names = array_flip(array_map(array(__CLASS__, 'name_key'), $this->products()));
		return array_map(function ($r) use ($tips, $names) {
			$key = self::name_key($r['nama_barang']);
			return $r + array('saran' => isset($tips[$r['kode_barang']]) ? $tips[$r['kode_barang']] : NULL,
				'saran_produk' => isset($names[$key]) ? (int) $names[$key] : NULL);
		}, $rows);
	}

	/** @return array id => nama — produk jual di Master Produk (pilihan tautan) */
	public function products()
	{
		$rows = $this->db->select('id, nama_produk')->where('jenis', 'Jual')->order_by('nama_produk')->get('products')->result_array();
		return array_column($rows, 'nama_produk', 'id');
	}

	/** Nama untuk dicocokkan: huruf besar, tanpa tanda baca & kata NAME_NOISE, spasi tunggal */
	public static function name_key($name)
	{
		$words = preg_split('/[^A-Z0-9.]+/', strtoupper((string) $name), -1, PREG_SPLIT_NO_EMPTY);
		return implode(' ', array_diff($words, self::NAME_NOISE));
	}


	/** @return array ringkasan: diatur (lama pakai diisi), cara (cara pakai diisi), barang (kode yang pernah terjual ke pelanggan) */
	public function summary()
	{
		return array('diatur' => $this->db->where('hari IS NOT NULL', NULL, FALSE)->count_all_results('pdc_item_durations'),
			'cara' => $this->db->where("cara_pakai <> ''", NULL, FALSE)->count_all_results('pdc_item_durations'),
			'barang' => $this->count(array('q' => '', 'status' => '')));
	}

	/** @return string|NULL nama barang terbaru untuk kode ini; NULL = belum pernah terjual */
	public function sold($kode)
	{
		return $this->db->select('nama_barang')->where('kode_barang', (string) $kode)->order_by('id', 'DESC')->limit(1)
			->get('jubelio_order_items')->row('nama_barang');
	}

	/**
	 * @param array $item kode_barang, nama_barang, hari (NULL = tanpa pengingat; baris dipertahankan agar id kunci tugas tetap),
	 *                    produk_id (NULL = belum ditautkan ke Master Produk), cara_pakai (NULL = kosong)
	 */
	public function save(array $item, $user_id)
	{
		$row = array('kode_barang' => (string) $item['kode_barang'], 'nama_barang' => mb_substr((string) $item['nama_barang'], 0, 255),
			'hari' => $item['hari'], 'produk_id' => $item['produk_id'], 'cara_pakai' => $item['cara_pakai'],
			'diubah_oleh' => (int) $user_id, 'diubah_pada' => date('Y-m-d H:i:s'));
		$sql = $this->db->insert_string('pdc_item_durations', $row)
			.' ON DUPLICATE KEY UPDATE nama_barang = VALUES(nama_barang), hari = VALUES(hari), produk_id = VALUES(produk_id),'
			.' cara_pakai = VALUES(cara_pakai), diubah_oleh = VALUES(diubah_oleh), diubah_pada = VALUES(diubah_pada)';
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
		$status = array('diatur' => ' HAVING hari IS NOT NULL', 'belum' => ' HAVING hari IS NULL',
			'tanpa_cara' => " HAVING IFNULL(cara_pakai, '') = ''", 'tanpa_produk' => ' HAVING produk_id IS NULL');
		return "SELECT i.kode_barang, MAX(i.nama_barang) nama_barang, COUNT(DISTINCT o.customer_id) pembeli, MAX(o.tanggal) terakhir,
			d.id, d.hari, d.produk_id, p.nama_produk produk, d.cara_pakai, d.diubah_pada, u.nama_lengkap diubah_oleh
			FROM jubelio_order_items i JOIN jubelio_orders o ON o.salesorder_id = i.salesorder_id
			LEFT JOIN pdc_item_durations d ON d.kode_barang = i.kode_barang LEFT JOIN users u ON u.id = d.diubah_oleh
			LEFT JOIN products p ON p.id = d.produk_id
			WHERE o.customer_id IS NOT NULL AND i.kode_barang <> ''$where
			GROUP BY i.kode_barang, d.id, d.hari, d.produk_id, p.nama_produk, d.cara_pakai, d.diubah_pada, u.nama_lengkap"
			.(isset($status[$f['status']]) ? $status[$f['status']] : '');
	}
}

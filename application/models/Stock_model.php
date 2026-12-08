<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'models/Stock_discrepancy_model.php';   // konstanta ALASAN (migrasi 067)

/**
 * @property Stock_request_model $stock_request_model
 */
class Stock_model extends MY_Model {

	const STOCKED_TYPE = 'Jual';
	/** Jenis yang punya stok per toko: Produk Jual & Sample (fitur 4); Tester hanya dicatat kondisinya */
	const STOCKED_TYPES = array('Jual', 'Sample');
	/** Usulan jumlah surat dari stok menipis: isi kembali sampai sekian × batas minimum (Permohonan::buat?isi=) */
	const RESTOCK_FACTOR = 2;
	const INBOUND    = 'Penambahan Manual';
	const STOCK_TAKE = 'Stok Opname';
	/** Penyesuaian Admin (migrasi 048): isi stok sebenarnya + alasan wajib — pengganti Barang masuk manual & Stok opname Admin */
	const ADJUST     = 'Penyesuaian Admin';
	const MOVEMENT_LABELS = array(self::INBOUND => 'Barang masuk', 'Penyesuaian' => 'Stok opname', self::ADJUST => 'Penyesuaian Admin', 'LogBook' => 'Terjual');
	const MOVEMENT_TYPES  = array(self::INBOUND => 'masuk', 'Penyesuaian' => 'opname', self::ADJUST => 'opname', 'LogBook' => 'terjual');
	const MOVES_PAGE      = 20;
	const SQL_BALANCE_AFTER = "(SELECT IFNULL(MAX(ss.stok), 0) FROM store_stocks ss WHERE ss.store_id = m.store_id AND ss.produk_id = m.produk_id)
		- IFNULL((SELECT SUM(IF(n.jenis_pergerakan = 'Masuk', n.jumlah, -n.jumlah)) FROM stock_movements n
			WHERE n.store_id = m.store_id AND n.produk_id = m.produk_id AND (n.waktu, n.id) > (m.waktu, m.id)), 0)";
	const MAX_QTY = 99999;

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('tester_condition_model', 'master_model'));
	}

	public function store_items($store_id, array $jenis = array('Jual', 'Sample', 'Tester'))
	{
		$rows = $this->_store_items_query((int) $store_id, $jenis)->get()->result_array();
		return array_map(array($this, '_store_item'), $rows);
	}

	protected function _store_items_query($store_id, array $jenis)
	{
		$sold = $this->_sold_last_week_sql($store_id);
		return $this->db->select('p.id, p.kode_barang, p.nama_produk, p.jenis, p.satuan, p.harga, p.batas_stok_minimum, p.foto,
				COALESCE(ss.stok, 0) AS stok, ss.id IS NOT NULL AS terdistribusi, ('.$sold.') AS terpakai,
				tc.isi, tc.wadah, tc.kualitas, tc.catatan AS kondisi_catatan, tc.dicatat_pada AS kondisi_pada, cu.nama_lengkap AS kondisi_oleh', FALSE)
			->from('products p')
			->join('store_stocks ss', 'ss.produk_id = p.id AND ss.store_id = '.$store_id, 'left')
			->join('tester_conditions tc', 'tc.produk_id = p.id AND tc.store_id = '.$store_id, 'left')
			->join('users cu', 'cu.id = tc.dicatat_oleh', 'left')
			->where('p.status_aktif', 1)->where_in('p.jenis', $jenis)
			->order_by("FIELD(p.jenis, 'Jual', 'Tester', 'Sample'), p.nama_produk", '', FALSE);
	}

	protected function _sold_last_week_sql($store_id)
	{
		return $this->db->select('COALESCE(SUM(m.jumlah), 0)', FALSE)->from('stock_movements m')
			->where('m.produk_id = p.id', NULL, FALSE)->where('m.store_id', $store_id)->where('m.jenis_pergerakan', 'Keluar')
			->where('m.waktu >=', date('Y-m-d 00:00:00', strtotime('-6 days')))->get_compiled_select();
	}

	protected function _store_item(array $row)
	{
		$item = array_merge($row, array('id' => (int) $row['id'], 'stok' => (int) $row['stok'], 'batas_stok_minimum' => (int) $row['batas_stok_minimum'],
			'terpakai' => (int) $row['terpakai'], 'terdistribusi' => (bool) $row['terdistribusi']));
		$item = $item['jenis'] === 'Tester' ? Tester_condition_model::assess($item) : $this->_assess_stock($item);
		unset($item['isi'], $item['wadah'], $item['kualitas'], $item['kondisi_catatan'], $item['kondisi_pada'], $item['kondisi_oleh']);
		return $item;
	}

	protected function _assess_stock(array $item)
	{
		$status    = $item['terdistribusi'] ? stock_status($item['stok'], $item['batas_stok_minimum']) : 'Belum diisi';
		$attention = in_array($status, array('Menipis', 'Habis'), TRUE);
		return array_merge($item, array('status' => $status, 'kondisi' => NULL, 'masalah' => array(), 'belum_dicek' => FALSE,
			'perhatian' => $attention, 'urgensi' => $attention ? 2 - $item['stok'] / max(1, $item['batas_stok_minimum']) : 0));
	}

	public function sort_by_attention(array $items)
	{
		usort($items, function ($a, $b) {
			if ($a['perhatian'] !== $b['perhatian']) return $a['perhatian'] ? -1 : 1;
			if ($a['urgensi'] != $b['urgensi']) return $a['urgensi'] > $b['urgensi'] ? -1 : 1;
			return strcasecmp($a['nama_produk'], $b['nama_produk']);
		});
		return $items;
	}

	public function summarize(array $items)
	{
		$by_type = array('Jual' => array(), 'Tester' => array());
		foreach ($items as $item)
		{
			if (isset($by_type[$item['jenis']])) $by_type[$item['jenis']][] = $item;
		}
		return array_merge($this->_stock_summary($by_type['Jual']), $this->_tester_summary($by_type['Tester']));
	}

	protected function _stock_summary(array $items)
	{
		return array(
			'jual_produk' => count($items),
			'jual_qty'    => array_sum(array_map(function ($i) { return max(0, $i['stok']); }, $items)),
			'selisih'     => count(array_filter($items, function ($i) { return $i['stok'] < 0; })),
			'menipis'     => $this->_count_status($items, 'Menipis'),
			'habis'       => $this->_count_status($items, 'Habis'),
		);
	}

	protected function _tester_summary(array $items)
	{
		return array(
			'tester_total'       => count($items),
			'tester_baik'        => $this->_count_status($items, 'Baik'),
			'tester_masalah'     => $this->_count_status($items, 'Kurang baik'),
			'tester_belum_dicek' => $this->_count_status($items, 'Belum dicek'),
		);
	}

	protected function _count_status(array $items, $status)
	{
		return count(array_filter($items, function ($i) use ($status) { return $i['status'] === $status; }));
	}

	/**
	 * @return array('groups' => array('Jual'|'Sample'|'Tester' => array('items' => [...], 'total' => n)), 'tester_belum_dicek' => n, 'ada_produk' => bool,
	 *               'counts' => array('Tester' => array(Baik, Kurang baik, Belum dicek => n), 'Jual'|'Sample' => array(Aman, Menipis, Habis, Belum diisi => n)))
	 */
	public function attention($store_id, $limit = 3)
	{
		$items  = $this->store_items($store_id);
		$groups = array('Jual' => array(), 'Sample' => array(), 'Tester' => array());
		foreach ($items as $item){
			if ($item['perhatian']) $groups[$item['jenis']][] = $item;
		}
		return array(
			'groups'             => array_map(function ($list) use ($limit) { return $this->_most_urgent($list, $limit); }, $groups),
			'tester_belum_dicek' => count(array_filter(array_column($items, 'belum_dicek'))),
			'ada_produk'         => (bool) $items,
			'counts'             => $this->_status_counts($items),
		);
	}

	protected function _most_urgent(array $items, $limit)
	{
		usort($items, function ($a, $b) {
			return array($b['urgensi'], $a['stok'], $a['nama_produk']) <=> array($a['urgensi'], $b['stok'], $b['nama_produk']);
		});
		return array('items' => array_slice($items, 0, $limit), 'total' => count($items));
	}

	protected function _status_counts(array $items)
	{
		$stock  = array('Aman' => 0, 'Menipis' => 0, 'Habis' => 0, 'Belum diisi' => 0);
		$counts = array('Tester' => array('Baik' => 0, 'Kurang baik' => 0, 'Belum dicek' => 0), 'Jual' => $stock, 'Sample' => $stock);
		foreach ($items as $item){
			if (isset($counts[$item['jenis']][$item['status']])) $counts[$item['jenis']][$item['status']]++;
		}
		return $counts;
	}

	/**
	 * @return array('Tester' => [...], 'Sample' => [...], 'Jual' => [...])
	 */
	public function logbook_products($store_id)
	{
		$options = array('Tester' => array(), 'Sample' => array(), 'Jual' => array());
		foreach ($store_id ? $this->store_items($store_id) : array() as $item){   // Produk Jual & Sample membawa stok toko (dibatasi di form & server)
			if ($item['jenis'] === 'Tester' && ! $item['tersedia']) continue;
			$options[$item['jenis']][] = array('id' => $item['id'], 'kode' => $item['kode_barang'], 'nama' => $item['nama_produk'], 'satuan' => $item['satuan'],
				'stok' => $item['stok'], 'min' => $item['batas_stok_minimum'], 'harga' => $item['harga'] !== NULL ? (int) $item['harga'] : NULL, 'foto' => product_photo_url($item));
		}
		return $options;
	}

	/**
	 * Produk Jual / Sample yang menipis / habis di toko ini + jumlah usulan untuk surat permohonan ("Belum diisi" tidak ikut)
	 * @param array  $items store_items()
	 * @param string $jenis Jual | Sample
	 * @return array list produk_id, jumlah, stok, min
	 */
	public static function restock(array $items, $jenis)
	{
		$low = array_filter($items, function ($i) use ($jenis) { return $i['jenis'] === $jenis && in_array($i['status'], array('Menipis', 'Habis'), TRUE); });
		return array_values(array_map(function ($i) {
			return array('produk_id' => $i['id'], 'jumlah' => max(1, self::RESTOCK_FACTOR * $i['batas_stok_minimum'] - max(0, $i['stok'])), 'stok' => $i['stok'], 'min' => $i['batas_stok_minimum']);
		}, $low));
	}

	/**
	 * Produk Jual & Sample yang stoknya ≤ batas minimum di toko aktif (cakupan wilayah pemakai); toko yang belum pernah
	 * punya catatan stok produk itu ("Belum diisi") tidak ikut.
	 * @param int[]|NULL $store_ids
	 */
	public function low_stock($store_ids = NULL, $limit = NULL)
	{
		if ($store_ids !== NULL && ! $store_ids) return array();
		$this->_low_stock_query();
		if ($store_ids !== NULL) $this->db->where_in('s.id', array_map('intval', $store_ids));
		if ($limit) $this->db->limit($limit);
		$rows = $this->db->order_by('ss.stok, s.nama_toko, p.nama_produk')->get()->result_array();
		return array_map(function ($r) { return array_merge($r, array('stok' => (int) $r['stok'], 'min' => (int) $r['min'])); }, $rows);
	}

	protected function _low_stock_query()
	{
		$this->db->select('STRAIGHT_JOIN p.id AS produk_id, p.nama_produk AS produk, p.jenis, p.satuan, p.batas_stok_minimum AS min, s.id AS store_id, s.nama_toko AS toko, ss.stok, ss.diperbarui_pada', FALSE)
			->from('store_stocks ss')->join('stores s', 's.id = ss.store_id')->join('products p', 'p.id = ss.produk_id')
			->where(array('s.status_aktif' => 1, 'p.status_aktif' => 1))->where_in('p.jenis', self::STOCKED_TYPES)
			->where('ss.stok <= p.batas_stok_minimum', NULL, FALSE);
		$this->where_kota('s.kota_id');
	}

	/** @return array */
	public function totals_by_product()
	{
		$this->db->select('ss.produk_id, SUM(ss.stok) AS total, SUM(ss.stok <= p.batas_stok_minimum) AS menipis, COUNT(*) AS toko', FALSE)
			->from('store_stocks ss')->join('stores s', 's.id = ss.store_id')->join('products p', 'p.id = ss.produk_id')
			->where('s.status_aktif', 1)->where_in('p.jenis', self::STOCKED_TYPES)->group_by('ss.produk_id');
		$this->where_kota('s.kota_id');
		$totals = array();
		foreach ($this->db->get()->result_array() as $r){
			$totals[(int) $r['produk_id']] = array('total' => (int) $r['total'], 'menipis' => (int) $r['menipis'], 'toko' => (int) $r['toko']);
		}
		return $totals;
	}

	/**
	 * @return array
	 */
	public function stock_map(array $store_ids)
	{
		$map = array_fill_keys(array_map('intval', $store_ids), array());
		if ( ! $map) return array();
		$rows = $this->db->select('ss.store_id, ss.produk_id, ss.stok')->from('store_stocks ss')->join('products p', 'p.id = ss.produk_id')
			->where_in('p.jenis', self::STOCKED_TYPES)->where_in('ss.store_id', array_keys($map))->get()->result_array();
		foreach ($rows as $r){
			$map[(int) $r['store_id']][(int) $r['produk_id']] = (int) $r['stok'];
		}
		return $map;
	}

	/** Label pergerakan; keluar lewat LogBook = "Terjual" (Produk Jual) / "Dibagikan" (Sample) */
	public static function movement_label($sumber, $jenis)
	{
		return $sumber === 'LogBook' && $jenis === 'Sample' ? 'Dibagikan' : self::MOVEMENT_LABELS[$sumber];
	}

	public function movements($store_id = NULL, $limit = 20, $before = 0)
	{
		$this->db->select('m.*, p.nama_produk AS produk, p.jenis, p.satuan, u.nama_lengkap AS oleh, s.nama_toko AS toko, r.nomor AS surat_nomor')
			->from('stock_movements m')->join('products p', 'p.id = m.produk_id')->join('users u', 'u.id = m.dicatat_oleh')->join('stores s', 's.id = m.store_id', 'left')
			->join('stock_requests r', "r.id = m.referensi_id AND m.sumber = '".self::INBOUND."'", 'left', FALSE);
		if ($store_id) $this->_store_movements($store_id, $before);
		$this->where_kota('s.kota_id');
		$rows = $this->db->order_by('m.waktu DESC, m.id DESC')->limit($limit)->get()->result_array();
		return array_map(function ($m) { return array_merge($m, array('waktu' => substr($m['waktu'], 0, 16), 'tipe' => self::MOVEMENT_TYPES[$m['sumber']])); }, $rows);
	}

	/** Ekspor stok saat ini: Produk Jual & Sample aktif × toko (stok 0 bila belum pernah ada) */
	public function stock_table(array $store_ids, $produk_id = 0)
	{
		if ( ! $store_ids) return array();
		$this->db->select('s.nama_toko, c.nama_kota, r.nama_retailer, p.jenis, p.kode_barang, p.nama_produk, p.satuan, p.batas_stok_minimum AS minimum, COALESCE(ss.stok, 0) AS stok', FALSE)
			->from('stores s')->join('cities c', 'c.id = s.kota_id')->join('retailers r', 'r.id = s.retailer_id')
			->join('products p', "p.jenis IN ('Jual', 'Sample') AND p.status_aktif = 1", 'inner', FALSE)->join('store_stocks ss', 'ss.store_id = s.id AND ss.produk_id = p.id', 'left')
			->where_in('s.id', array_map('intval', $store_ids));
		if ($produk_id) $this->db->where('p.id', (int) $produk_id);
		return $this->db->order_by("c.nama_kota, s.nama_toko, FIELD(p.jenis, 'Jual', 'Sample'), p.nama_produk", '', FALSE)->get()->result_array();
	}

	/** Ekspor riwayat pergerakan: $q = stores (id[]), dari, sampai (Y-m-d), produk (0 = semua) — urut waktu naik */
	public function movement_count(array $q)
	{
		return $this->_movement_export_query($q)->count_all_results();
	}

	/** @param array|NULL $after [waktu, id] baris terakhir halaman sebelumnya — lanjut lewat indeks idx_sm_waktu, tanpa OFFSET */
	public function movement_page(array $q, $limit, $after = NULL)
	{
		$this->_movement_export_query($q)->select('STRAIGHT_JOIN m.*, s.nama_toko, c.nama_kota, p.jenis, p.kode_barang, p.nama_produk, u.nama_lengkap AS oleh, r.nomor AS surat_nomor', FALSE);   // urutan dari idx_sm_waktu, tanpa filesort
		if ($after) $this->db->where('(m.waktu > '.$this->db->escape($after[0]).' OR (m.waktu = '.$this->db->escape($after[0]).' AND m.id > '.(int) $after[1].'))', NULL, FALSE);
		return $this->db->order_by('m.waktu, m.id')->limit($limit)->get()->result_array();
	}

	protected function _movement_export_query(array $q)
	{
		$this->db->from('stock_movements m')->join('stores s', 's.id = m.store_id')->join('cities c', 'c.id = s.kota_id')->join('products p', 'p.id = m.produk_id')
			->join('users u', 'u.id = m.dicatat_oleh')->join('stock_requests r', "r.id = m.referensi_id AND m.sumber = '".self::INBOUND."'", 'left', FALSE)
			->where_in('m.store_id', $q['stores'] ? array_map('intval', $q['stores']) : array(0))->where('m.waktu >=', $q['dari'].' 00:00:00')->where('m.waktu <=', $q['sampai'].' 23:59:59');
		if ( ! empty($q['produk'])) $this->db->where('m.produk_id', (int) $q['produk']);
		return $this->db;
	}

	protected function _store_movements($store_id, $before)
	{
		$this->db->select(self::SQL_BALANCE_AFTER.' AS sisa', FALSE)->where('m.store_id', (int) $store_id);
		if ($before) $this->db->where('(m.waktu, m.id) < (SELECT b.waktu, b.id FROM stock_movements b WHERE b.id = '.(int) $before.')', NULL, FALSE);
	}

	public function lock_stock($store_id, $produk_id)
	{
		$key = array('store_id' => (int) $store_id, 'produk_id' => (int) $produk_id);
		$this->_insert_ignore('store_stocks', $key + array('stok' => 0));
		$this->db->select('stok')->where($key);
		$row = $this->_get_for_update('store_stocks');
		return (int) $row['stok'];
	}

	/**
	 * @param array
	 */
	public function record_movement(array $movement)
	{
		$now = date('Y-m-d H:i:s');
		$this->db->set('stok', 'stok + '.(int) $movement['delta'], FALSE)->set('diperbarui_pada', $now)
			->where(array('store_id' => (int) $movement['store_id'], 'produk_id' => (int) $movement['produk_id']))->update('store_stocks');
		$this->db->insert('stock_movements', $this->_movement_row($movement, $now));
	}

	protected function _movement_row(array $movement, $now)
	{
		$note = isset($movement['catatan']) && $movement['catatan'] !== '' ? mb_substr($movement['catatan'], 0, 255) : NULL;
		return array(
			'produk_id' => (int) $movement['produk_id'], 'store_id' => (int) $movement['store_id'],
			'jenis_pergerakan' => $movement['delta'] > 0 ? 'Masuk' : 'Keluar', 'jumlah' => abs((int) $movement['delta']),
			'sumber' => $movement['sumber'], 'referensi_id' => isset($movement['referensi_id']) ? $movement['referensi_id'] : NULL,
			'catatan' => $note, 'dicatat_oleh' => (int) $movement['user_id'], 'waktu' => $now,
		);
	}

	/**
	 * @param array $change
	 * @return array 
	 */
	public function adjust(array $change, $user_id)
	{
		$this->_validate_change($change);
		$product = $this->master_model->active_product($change['produk_id']);
		$store   = $this->master_model->active_store($change['store_id']);
		$this->_validate_stocked($product, $store);
		$result = $this->_transaction(function () use ($change, $user_id) {
			return $this->_apply_change($change, $user_id);
		}, 'Gagal menyimpan perubahan stok.');
		return array('produk' => $product['nama_produk'], 'satuan' => $product['satuan'], 'toko' => $store['nama_toko']) + $result;
	}

	/**
	 * Isi stok sebenarnya banyak produk sekaligus. Kiriman dari surat permohonan dicatat lewat penerimaan surat (Request_receipt_model).
	 * @param array $batch store_id, jenis (ADJUST | STOCK_TAKE), catatan (alasan), lines (produk_id => stok sebenarnya; kosong = dilewati),
	 *                     types (opsional: jenis produk yang boleh, bawaan STOCKED_TYPES — opname BA hanya Produk Jual),
	 *                     meta (opname BA: produk_id => alasan, foto untuk selisih kurang — Stock_discrepancy_model, migrasi 067)
	 * @return array toko, produk (jumlah baris), disesuaikan (baris dengan selisih)
	 */
	public function adjust_many(array $batch, $user_id)
	{
		$store = $this->master_model->active_store($batch['store_id']);
		if ( ! $store) throw new Domain_exception('Toko tidak ditemukan / nonaktif.');
		$lines  = $this->_batch_lines($batch['lines'], isset($batch['types']) ? $batch['types'] : self::STOCKED_TYPES);
		$result = $this->_transaction(function () use ($batch, $lines, $user_id) { return $this->_apply_batch($batch, $lines, $user_id); }, 'Gagal menyimpan perubahan stok.');
		return array('toko' => $store['nama_toko']) + $result;
	}

	protected function _batch_lines(array $input, array $types)
	{
		$products = $this->master_model->products(array_intersect($types, self::STOCKED_TYPES), TRUE);
		$lines    = array();
		foreach ($input as $id => $qty){
			$qty = trim((string) $qty);
			if ($qty === '') continue;
			if ( ! isset($products[(int) $id])) throw new Domain_exception('Produk tidak ditemukan atau nonaktif. Muat ulang halaman lalu coba lagi.');
			$lines[(int) $id] = $this->_batch_qty($qty, $products[(int) $id]);
		}
		if ( ! $lines) throw new Domain_exception('Isi stok sebenarnya minimal satu produk.');
		return $lines;
	}

	protected function _batch_qty($qty, array $product)
	{
		if (ctype_digit($qty) && (int) $qty <= self::MAX_QTY) return (int) $qty;
		$msg = 'Stok '.nama_ringkas($product['nama_produk']).' harus 0–'.self::MAX_QTY.'.';
		throw new Domain_exception($msg, array('jumlah['.(int) $product['id'].']' => $msg));
	}

	protected function _apply_batch(array $batch, array $lines, $user_id)
	{
		$deltas = array();
		foreach ($lines as $id => $qty){
			$change = array('store_id' => (int) $batch['store_id'], 'produk_id' => $id, 'jenis' => $batch['jenis'], 'jumlah' => $qty,
				'catatan' => trim((string) $batch['catatan']), 'meta' => isset($batch['meta'][$id]) ? $batch['meta'][$id] : NULL);
			$deltas[] = $this->_apply_change($change, $user_id)['selisih'];
		}
		return array('produk' => count($lines), 'disesuaikan' => count(array_filter($deltas)));
	}

	protected function _validate_change(array $change)
	{
		if ( ! in_array($change['jenis'], array(self::ADJUST, self::STOCK_TAKE), TRUE)) $this->_reject_change('Jenis perubahan stok tidak dikenal.');
		if ((int) $change['jumlah'] < 0) $this->_reject_change('Stok sebenarnya tidak boleh minus.');
	}

	protected function _validate_stocked($product, $store)
	{
		if ( ! $product || ! $store) $this->_reject_change('Produk atau toko tidak ditemukan / nonaktif.');
		if ( ! in_array($product['jenis'], self::STOCKED_TYPES, TRUE)) $this->_reject_change('Stok hanya dicatat untuk Produk Jual dan Sample.');
	}

	protected function _reject_change($message)
	{
		throw new Domain_exception($message, array('jumlah' => $message));
	}

	/** @return array */
	protected function _apply_change(array $change, $user_id)
	{
		$current = $this->lock_stock($change['store_id'], $change['produk_id']);
		$jumlah  = (int) $change['jumlah'];
		$admin   = $change['jenis'] === self::ADJUST;
		$delta   = $jumlah - $current;
		if ($delta !== 0){
			$why  = ! $admin && $delta < 0 ? $this->_shortage($change, $current, $user_id) : '';
			$head = ($admin ? 'Penyesuaian: stok sebenarnya ' : 'Stok opname: fisik ').$jumlah.', sistem '.$current.'. ';
			$note = $head.$why.trim((string) $change['catatan']);
			$this->record_movement(array('store_id' => $change['store_id'], 'produk_id' => $change['produk_id'], 'delta' => $delta,
				'sumber' => $admin ? self::ADJUST : 'Penyesuaian', 'user_id' => $user_id, 'catatan' => trim($note)));
		}
		return array('stok' => $current + $delta, 'selisih' => $delta);
	}

	/**
	 * Stok opname BA dengan fisik < sistem: catat selisih yang menunggu verifikasi TL (migrasi 067). Alasan sudah diperiksa
	 * controller berdasarkan stok saat halaman dikirim; bila stok berubah di sela itu, BA diminta memuat ulang.
	 * @return string potongan catatan pergerakan, mis. "Alasan: Rusak. "
	 */
	protected function _shortage(array $change, $current, $user_id)
	{
		$meta = $change['meta'];
		if ( ! $meta || ! isset(Stock_discrepancy_model::ALASAN[$meta['alasan']])){
			$msg = 'Stok berubah sejak halaman dibuka. Muat ulang halaman, lalu isi alasan selisihnya.';
			$field = 'alasan['.(int) $change['produk_id'].']';
			throw new Domain_exception($msg, array($field => 'Pilih alasan selisih kurang.'), array(), 409);
		}
		$this->load->model('stock_discrepancy_model');
		$catatan = trim((string) $change['catatan']);
		$this->stock_discrepancy_model->record(array('store_id' => (int) $change['store_id'], 'produk_id' => (int) $change['produk_id'],
			'ba_id' => (int) $user_id, 'stok_sistem' => $current, 'stok_fisik' => (int) $change['jumlah'], 'alasan' => $meta['alasan'],
			'foto' => $meta['foto'], 'catatan' => $catatan !== '' ? mb_substr($catatan, 0, 200) : NULL));
		return 'Alasan: '.Stock_discrepancy_model::ALASAN[$meta['alasan']].'. ';
	}
}

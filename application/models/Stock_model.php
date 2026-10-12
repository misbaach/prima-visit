<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Stok Produk Jual per toko dan riwayat pergerakannya.
 * Hanya Produk Jual yang punya stok; tester dicatat kondisinya (Tester_condition_model), sample tanpa pencatatan stok
 * (jumlahnya tetap tercatat di LogBook). Stok berkurang otomatis dari penjualan di LogBook.
 */
class Stock_model extends MY_Model {

	/** Satu-satunya jenis produk yang punya stok */
	const STOCKED_TYPE = 'Jual';

	/** Jenis perubahan stok manual (stok.manage) */
	const INBOUND    = 'Penambahan Manual';
	const STOCK_TAKE = 'Stok Opname';

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('tester_condition_model', 'master_model'));
	}

	/* ------------------------------------------------------------------
	 * Daftar stok toko
	 * ------------------------------------------------------------------ */

	/**
	 * Produk aktif di satu toko: stok & terjual 7 hari (Produk Jual) atau kondisi (tester), lengkap dengan status,
	 * perhatian & urgensi (lihat _assess_stock / Tester_condition_model::assess).
	 */
	public function store_items($store_id, array $jenis = array('Jual', 'Tester'))
	{
		$rows = $this->_store_items_query((int) $store_id, $jenis)->get()->result_array();
		return array_map(array($this, '_store_item'), $rows);
	}

	protected function _store_items_query($store_id, array $jenis)
	{
		$sold = $this->_sold_last_week_sql($store_id); // subquery disusun lebih dulu (Query Builder yang sama)
		return $this->db->select('p.id, p.kode_barang, p.nama_produk, p.jenis, p.satuan, p.harga, p.batas_stok_minimum,
				COALESCE(ss.stok, 0) AS stok, ss.id IS NOT NULL AS terdistribusi, ('.$sold.') AS terpakai,
				tc.isi, tc.wadah, tc.kualitas, tc.catatan AS kondisi_catatan, tc.dicatat_pada AS kondisi_pada, cu.nama_lengkap AS kondisi_oleh', FALSE)
			->from('products p')
			->join('store_stocks ss', 'ss.produk_id = p.id AND ss.store_id = '.$store_id, 'left')
			->join('tester_conditions tc', 'tc.produk_id = p.id AND tc.store_id = '.$store_id, 'left')
			->join('users cu', 'cu.id = tc.dicatat_oleh', 'left')
			->where('p.status_aktif', 1)->where_in('p.jenis', $jenis)
			->order_by("FIELD(p.jenis, 'Jual', 'Tester', 'Sample'), p.nama_produk", '', FALSE);
	}

	/** Subquery: unit terjual per produk di toko ini dalam 7 hari terakhir */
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

	/** Produk berstok: perlu perhatian bila menipis/habis; urgensi makin besar makin mendesak (stok minus = perlu stok opname) */
	protected function _assess_stock(array $item)
	{
		$status    = $item['terdistribusi'] ? stock_status($item['stok'], $item['batas_stok_minimum']) : 'Belum diisi';
		$attention = in_array($status, array('Menipis', 'Habis'), TRUE);
		return array_merge($item, array('status' => $status, 'kondisi' => NULL, 'masalah' => array(), 'belum_dicek' => FALSE,
			'perhatian' => $attention, 'urgensi' => $attention ? 2 - $item['stok'] / max(1, $item['batas_stok_minimum']) : 0));
	}

	/** Yang perlu perhatian di atas (paling mendesak dulu), sisanya urut nama */
	public function sort_by_attention(array $items)
	{
		usort($items, function ($a, $b) {
			if ($a['perhatian'] !== $b['perhatian']) return $a['perhatian'] ? -1 : 1;
			if ($a['urgensi'] != $b['urgensi']) return $a['urgensi'] > $b['urgensi'] ? -1 : 1;
			return strcasecmp($a['nama_produk'], $b['nama_produk']);
		});
		return $items;
	}

	/** Kartu ringkasan halaman stok (stok hanya Produk Jual; tester = kondisi) */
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
	 * Ringkasan "perlu perhatian" untuk dashboard BA: maks. $limit produk paling mendesak per jenis.
	 *
	 * @return array('groups' => array('Jual'|'Tester' => array('items' => [...], 'total' => n)), 'tester_belum_dicek' => n, 'ada_produk' => bool,
	 *               'counts' => array('Tester' => array(Baik, Kurang baik, Belum dicek => n), 'Jual' => array(Aman, Menipis, Habis, Belum diisi => n)))
	 */
	public function attention($store_id, $limit = 3)
	{
		$items  = $this->store_items($store_id);
		$groups = array('Jual' => array(), 'Tester' => array());
		foreach ($items as $item)
		{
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
		$counts = array('Tester' => array('Baik' => 0, 'Kurang baik' => 0, 'Belum dicek' => 0), 'Jual' => array('Aman' => 0, 'Menipis' => 0, 'Habis' => 0, 'Belum diisi' => 0));
		foreach ($items as $item)
		{
			if (isset($counts[$item['jenis']][$item['status']])) $counts[$item['jenis']][$item['status']]++;
		}
		return $counts;
	}

	/**
	 * Pilihan produk form LogBook: Jual membawa stok toko (yang stoknya habis tidak bisa dipilih di form),
	 * Sample tanpa stok, tester berisi "Habis" tidak ditampilkan.
	 *
	 * @return array('Tester' => [...], 'Sample' => [...], 'Jual' => [...])
	 */
	public function logbook_products($store_id)
	{
		$options = array('Tester' => array(), 'Sample' => $store_id ? $this->_sample_options() : array(), 'Jual' => array());
		foreach ($store_id ? $this->store_items($store_id) : array() as $item)
		{
			if ($item['jenis'] === 'Tester' && ! $item['tersedia']) continue;
			$options[$item['jenis']][] = array('id' => $item['id'], 'kode' => $item['kode_barang'], 'nama' => $item['nama_produk'], 'satuan' => $item['satuan'],
				'stok' => $item['stok'], 'min' => $item['batas_stok_minimum'], 'harga' => $item['harga'] !== NULL ? (int) $item['harga'] : NULL);
		}
		return $options;
	}

	protected function _sample_options()
	{
		$rows = $this->db->select('id, kode_barang, nama_produk, satuan')->where(array('jenis' => 'Sample', 'status_aktif' => 1))->order_by('nama_produk')->get('products')->result_array();
		return array_map(function ($p) {
			return array('id' => (int) $p['id'], 'kode' => $p['kode_barang'], 'nama' => $p['nama_produk'], 'satuan' => $p['satuan']);
		}, $rows);
	}

	/* ------------------------------------------------------------------
	 * Stok lintas toko
	 * ------------------------------------------------------------------ */

	/**
	 * Produk Jual yang stoknya ≤ batas minimum di toko aktif (wilayah pengguna), stok terkecil dulu.
	 *
	 * @param int[]|NULL $store_ids batasi ke toko ini (array kosong = tidak ada); NULL = semua toko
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
		$this->db->select('p.id AS produk_id, p.nama_produk AS produk, p.jenis, p.satuan, p.batas_stok_minimum AS min, s.id AS store_id, s.nama_toko AS toko, ss.stok')
			->from('store_stocks ss')->join('stores s', 's.id = ss.store_id')->join('products p', 'p.id = ss.produk_id')
			->where(array('s.status_aktif' => 1, 'p.status_aktif' => 1, 'p.jenis' => self::STOCKED_TYPE))
			->where('ss.stok <= p.batas_stok_minimum', NULL, FALSE);
		$this->where_kota('s.kota_id');
	}

	/** @return array produk_id => array(total, menipis, toko) untuk toko aktif di wilayah pengguna (produk tanpa stok tidak ada) */
	public function totals_by_product()
	{
		$this->db->select('ss.produk_id, SUM(ss.stok) AS total, SUM(ss.stok <= p.batas_stok_minimum) AS menipis, COUNT(*) AS toko', FALSE)
			->from('store_stocks ss')->join('stores s', 's.id = ss.store_id')->join('products p', 'p.id = ss.produk_id')
			->where(array('s.status_aktif' => 1, 'p.jenis' => self::STOCKED_TYPE))->group_by('ss.produk_id');
		$this->where_kota('s.kota_id');
		$totals = array();
		foreach ($this->db->get()->result_array() as $r)
		{
			$totals[(int) $r['produk_id']] = array('total' => (int) $r['total'], 'menipis' => (int) $r['menipis'], 'toko' => (int) $r['toko']);
		}
		return $totals;
	}

	/**
	 * Stok Produk Jual per toko untuk banyak toko sekaligus (form surat permohonan).
	 *
	 * @return array store_id => array(produk_id => stok); produk yang belum pernah diisi di toko itu tidak ada di daftar
	 */
	public function jual_stock_map(array $store_ids)
	{
		$map = array_fill_keys(array_map('intval', $store_ids), array());
		if ( ! $map) return array();
		$rows = $this->db->select('ss.store_id, ss.produk_id, ss.stok')->from('store_stocks ss')->join('products p', 'p.id = ss.produk_id')
			->where('p.jenis', self::STOCKED_TYPE)->where_in('ss.store_id', array_keys($map))->get()->result_array();
		foreach ($rows as $r)
		{
			$map[(int) $r['store_id']][(int) $r['produk_id']] = (int) $r['stok'];
		}
		return $map;
	}

	/** Riwayat pergerakan stok terbaru (satu toko atau semua toko di wilayah pengguna) */
	public function movements($store_id = NULL, $limit = 20)
	{
		$this->db->select('m.*, p.nama_produk AS produk, p.jenis, p.satuan, u.nama_lengkap AS oleh, s.nama_toko AS toko')
			->from('stock_movements m')->join('products p', 'p.id = m.produk_id')->join('users u', 'u.id = m.dicatat_oleh')->join('stores s', 's.id = m.store_id', 'left');
		if ($store_id) $this->db->where('m.store_id', (int) $store_id);
		$this->where_kota('s.kota_id');
		$rows = $this->db->order_by('m.waktu DESC, m.id DESC')->limit($limit)->get()->result_array();
		return array_map(function ($m) { return array_merge($m, array('waktu' => substr($m['waktu'], 0, 16))); }, $rows);
	}

	/* ------------------------------------------------------------------
	 * Perubahan stok
	 * ------------------------------------------------------------------ */

	/** Kunci baris stok (dibuat dengan stok 0 bila belum ada) sampai transaksi selesai; mengembalikan stok saat ini */
	public function lock_stock($store_id, $produk_id)
	{
		$key = array('store_id' => (int) $store_id, 'produk_id' => (int) $produk_id);
		$this->_insert_ignore('store_stocks', $key + array('stok' => 0));
		$this->db->select('stok')->where($key);
		$row = $this->_get_for_update('store_stocks');
		return (int) $row['stok'];
	}

	/**
	 * Ubah stok lalu catat pergerakannya. Panggil di dalam transaksi, setelah lock_stock().
	 *
	 * @param array $movement store_id, produk_id, delta (+ masuk / − keluar), sumber, user_id, [referensi_id], [catatan]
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
	 * Ubah stok Produk Jual di satu toko (stok.manage).
	 * - Penambahan Manual: barang masuk, jumlah = banyaknya (≥ 1).
	 * - Stok Opname: jumlah = hasil hitung fisik (≥ 0); selisih terhadap stok sistem dicatat sebagai Penyesuaian.
	 *
	 * @param array $change store_id, produk_id, jenis (INBOUND | STOCK_TAKE), jumlah, catatan
	 * @return array array(produk, satuan, toko, stok, selisih)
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

	protected function _validate_change(array $change)
	{
		$jumlah = (int) $change['jumlah'];
		if ( ! in_array($change['jenis'], array(self::INBOUND, self::STOCK_TAKE), TRUE)) $this->_reject_change('Jenis perubahan stok tidak dikenal.');
		if ($change['jenis'] === self::INBOUND && $jumlah < 1) $this->_reject_change('Jumlah penambahan harus lebih dari 0.');
		if ($change['jenis'] === self::STOCK_TAKE && $jumlah < 0) $this->_reject_change('Jumlah fisik tidak boleh minus.');
	}

	protected function _validate_stocked($product, $store)
	{
		if ( ! $product || ! $store) $this->_reject_change('Produk atau toko tidak ditemukan / nonaktif.');
		if ($product['jenis'] !== self::STOCKED_TYPE) $this->_reject_change('Stok hanya dicatat untuk Produk Jual.');
	}

	/** Kesalahan perubahan stok ditampilkan di field jumlah */
	protected function _reject_change($message)
	{
		throw new Domain_exception($message, array('jumlah' => $message));
	}

	/** @return array array(stok => stok baru, selisih => perubahan) */
	protected function _apply_change(array $change, $user_id)
	{
		$current = $this->lock_stock($change['store_id'], $change['produk_id']);
		$jumlah  = (int) $change['jumlah'];
		$opname  = $change['jenis'] === self::STOCK_TAKE;
		$delta   = $opname ? $jumlah - $current : $jumlah;
		if ($delta !== 0)
		{
			$note = $opname ? trim('Stok opname: fisik '.$jumlah.', sistem '.$current.'. '.$change['catatan']) : (string) $change['catatan'];
			$this->record_movement(array('store_id' => $change['store_id'], 'produk_id' => $change['produk_id'], 'delta' => $delta,
				'sumber' => $opname ? 'Penyesuaian' : self::INBOUND, 'user_id' => $user_id, 'catatan' => $note));
		}
		return array('stok' => $current + $delta, 'selisih' => $delta);
	}
}

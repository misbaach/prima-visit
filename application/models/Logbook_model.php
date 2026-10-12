<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * LogBook: catatan BA untuk setiap customer yang dilayani saat kunjungan (edukasi, tester, sample, pembelian).
 * Langsung berstatus Valid (tanpa validasi Team Leader). Pembelian memotong stok toko dalam transaksi yang sama.
 *
 * @property Customer_model $customer_model
 * @property Stock_model    $stock_model
 * @property Master_model   $master_model
 * @property Visit_model    $visit_model
 */
class Logbook_model extends MY_Model {

	/** Jenis item LogBook => jenis produk yang boleh dipilih */
	const ITEM_SOURCE = array('Tester' => 'Tester', 'Sample' => 'Sample', 'Purchase' => 'Jual');

	/** Jumlah maksimal sample / unit dibeli per baris item */
	const MAX_ITEM_QTY = 999;

	/** Saran topik edukasi di form (BA tetap bisa menulis topik sendiri) */
	const TOPICS = array(
		'Rutinitas skincare kulit berminyak', 'Penggunaan sunscreen harian', 'Perawatan kulit kering & sensitif',
		'Cara double cleansing yang benar', 'Mengatasi jerawat ringan', 'Mencerahkan kulit kusam',
		'Memudarkan bekas jerawat', 'Urutan pemakaian skincare pagi & malam',
	);

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('customer_model', 'area_model'));
	}

	/* ------------------------------------------------------------------
	 * Simpan LogBook
	 * ------------------------------------------------------------------ */

	/**
	 * Simpan LogBook dari form saat kunjungan BA sedang berjalan.
	 *
	 * @param array $entry no_hp, nama_customer, jam_kunjungan, topik_edukasi, tanggal_follow_up, catatan_follow_up,
	 *                     profile (Customer_model::profile)
	 * @param array $items baris produk dari form: produk_id, jenis_item (Tester|Sample|Purchase), jumlah
	 * @return array array(id, stock => info stok produk yang terjual)
	 */
	public function create($ba_id, array $entry, array $items)
	{
		$visit = $this->_running_visit($ba_id);
		$lines = $this->_clean_items($items);
		return $this->_transaction(function () use ($visit, $entry, $lines) {
			return $this->_save_entry($visit, $entry, $lines);
		}, 'Gagal menyimpan LogBook. Silakan coba lagi.');
	}

	protected function _running_visit($ba_id)
	{
		$this->load->model('visit_model');
		$visit = $this->visit_model->active_visit($ba_id);
		if ( ! $visit)
		{
			throw new Domain_exception('LogBook hanya bisa diisi saat kunjungan sedang berjalan.');
		}
		return $visit;
	}

	/** Isi transaksi: kunci & periksa stok, simpan customer, LogBook, item, lalu potong stok */
	protected function _save_entry(array $visit, array $entry, array $lines)
	{
		$stock_before = $this->_lock_sold_stock($visit['store_id'], $lines);
		$customer_id  = $this->customer_model->save_from_logbook($entry);
		$logbook_id   = $this->_insert_logbook($visit['id'], $customer_id, $entry);
		$this->db->insert_batch('logbook_items', array_map(function ($item) use ($logbook_id) { return $item + array('logbook_id' => $logbook_id); }, $lines['items']));
		$this->_check_testers_available($visit['store_id'], $lines);
		$sale = array('store_id' => (int) $visit['store_id'], 'ba_id' => (int) $visit['ba_id'], 'logbook_id' => $logbook_id);
		return array('id' => $logbook_id, 'stock' => $this->_deduct_sold_stock($sale, $lines, $stock_before));
	}

	/**
	 * Periksa item form terhadap katalog produk aktif.
	 *
	 * @return array items (baris logbook_items), deduct (produk_id => unit dibeli), testers (produk_id => TRUE), products (katalog)
	 */
	protected function _clean_items(array $items)
	{
		$this->load->model('master_model');
		$lines = array('items' => array(), 'deduct' => array(), 'testers' => array(), 'products' => $this->master_model->products(NULL, TRUE));
		foreach ($items as $item)
		{
			$line = $this->_clean_item($item, $lines['products']);
			if ( ! $line || ($line['jenis_item'] === 'Tester' && isset($lines['testers'][$line['produk_id']]))) continue; // tester sama cukup sekali
			$lines['items'][] = $line;
			if ($line['jenis_item'] === 'Tester') $lines['testers'][$line['produk_id']] = TRUE;
			if ($line['jenis_item'] === 'Purchase') $lines['deduct'][$line['produk_id']] = (isset($lines['deduct'][$line['produk_id']]) ? $lines['deduct'][$line['produk_id']] : 0) + $line['jumlah'];
		}
		if ( ! $lines['items']) throw new Domain_exception('Tambahkan minimal satu produk (tester, sample, atau produk dibeli).');
		return $lines;
	}

	/** Satu baris item yang valid; NULL bila baris kosong (tanpa produk) */
	protected function _clean_item(array $item, array $products)
	{
		$produk_id = (int) (isset($item['produk_id']) ? $item['produk_id'] : 0);
		$type      = isset($item['jenis_item']) ? $item['jenis_item'] : '';
		$qty       = (int) (isset($item['jumlah']) ? $item['jumlah'] : 0);
		if ( ! $produk_id) return NULL;
		$product = isset($products[$produk_id]) ? $products[$produk_id] : NULL;
		if ( ! $this->_is_valid_item($product, $type, $qty)) throw new Domain_exception('Data produk tidak valid. Muat ulang halaman lalu coba lagi.');
		return array('produk_id' => $produk_id, 'jenis_item' => $type, 'jumlah' => $type === 'Tester' ? NULL : $qty,
			'harga_satuan' => $type === 'Purchase' ? $product['harga'] : NULL); // harga disalin agar nilai penjualan lama tidak berubah
	}

	/** Produk aktif sesuai jenis item; sample & pembelian berjumlah 1–MAX_ITEM_QTY */
	protected function _is_valid_item($product, $type, $qty)
	{
		if ( ! $product || ! isset(self::ITEM_SOURCE[$type]) || $product['jenis'] !== self::ITEM_SOURCE[$type]) return FALSE;
		return $type === 'Tester' || ($qty >= 1 && $qty <= self::MAX_ITEM_QTY);
	}

	/**
	 * Kunci stok produk yang dibeli. Jumlah beli tidak boleh melebihi stok (mencegah stok minus) — karena barisnya dikunci,
	 * dua BA yang menyimpan bersamaan tidak bisa menjual unit terakhir yang sama.
	 *
	 * @return array produk_id => stok sebelum penjualan
	 */
	protected function _lock_sold_stock($store_id, array $lines)
	{
		$this->load->model('stock_model');
		$stock = array();
		foreach ($lines['deduct'] as $produk_id => $qty)
		{
			$stock[$produk_id] = $this->stock_model->lock_stock($store_id, $produk_id);
			if ($stock[$produk_id] < $qty) $this->_reject_insufficient_stock($lines['products'][$produk_id], $stock[$produk_id]);
		}
		return $stock;
	}

	/** Stok berubah sejak form dibuka (mis. terjual oleh BA lain): sertakan stok terbaru agar pilihan produk di form diperbarui */
	protected function _reject_insufficient_stock(array $product, $available)
	{
		$message = $available <= 0
			? 'Stok '.$product['nama_produk'].' di toko ini habis, jadi belum bisa dijual. Minta Admin Wilayah mencatat barang masuk.'
			: 'Stok '.$product['nama_produk'].' di toko ini tinggal '.$available.' '.$product['satuan'].' — kurangi jumlah yang dibeli.';
		throw new Domain_exception($message, array(), array('stock' => array(array('id' => $product['id'], 'sisa' => max(0, $available)))));
	}

	/** Tester berisi "Habis" tidak bisa dicobakan */
	protected function _check_testers_available($store_id, array $lines)
	{
		if ( ! $lines['testers']) return;
		$empty = $this->db->select('produk_id')->where(array('store_id' => $store_id, 'isi' => 'Habis'))->where_in('produk_id', array_keys($lines['testers']))
			->get('tester_conditions')->row_array();
		if ($empty)
		{
			throw new Domain_exception('Tester '.$lines['products'][(int) $empty['produk_id']]['nama_produk'].' tercatat habis di toko ini, jadi tidak bisa dicobakan.');
		}
	}

	protected function _insert_logbook($visit_id, $customer_id, array $entry)
	{
		$profile   = $entry['profile'];
		$follow_up = ! empty($entry['tanggal_follow_up']);
		$this->db->insert('logbooks', array(
			'visit_id' => $visit_id, 'customer_id' => $customer_id, 'nama_customer' => trim($entry['nama_customer']), 'no_hp' => normalize_hp($entry['no_hp']),
			'alamat' => $profile['alamat'], 'kecamatan_kode' => $profile['kecamatan_kode'], 'kebutuhan_kulit' => $profile['kebutuhan_kulit'], 'kebutuhan_lain' => $profile['kebutuhan_lain'],
			'jam_kunjungan' => $entry['jam_kunjungan'], 'topik_edukasi' => trim($entry['topik_edukasi']), 'status_validasi' => 'Valid', 'dibuat_pada' => date('Y-m-d H:i:s'),
			'tanggal_follow_up' => $follow_up ? $entry['tanggal_follow_up'] : NULL,
			'catatan_follow_up' => $follow_up && ! empty($entry['catatan_follow_up']) ? trim($entry['catatan_follow_up']) : NULL,
		));
		return (int) $this->db->insert_id();
	}

	/**
	 * @param array $sale store_id, ba_id, logbook_id
	 * @return array info stok tiap produk yang terjual (untuk toast & pembaruan form)
	 */
	protected function _deduct_sold_stock(array $sale, array $lines, array $stock_before)
	{
		$result = array();
		foreach ($lines['deduct'] as $produk_id => $qty)
		{
			$this->stock_model->record_movement(array('store_id' => $sale['store_id'], 'produk_id' => $produk_id, 'delta' => -$qty,
				'sumber' => 'LogBook', 'user_id' => $sale['ba_id'], 'referensi_id' => $sale['logbook_id']));
			$result[] = $this->_stock_after_sale($lines['products'][$produk_id], $qty, $stock_before[$produk_id] - $qty);
		}
		return $result;
	}

	protected function _stock_after_sale(array $product, $qty, $left)
	{
		return array('id' => $product['id'], 'nama' => $product['nama_produk'], 'jenis' => $product['jenis'], 'satuan' => $product['satuan'], 'jumlah' => $qty,
			'sisa' => $left, 'menipis' => $left <= $product['batas_stok_minimum'], 'selisih' => $left < 0);
	}

	/* ------------------------------------------------------------------
	 * Daftar
	 * ------------------------------------------------------------------ */

	/**
	 * Halaman daftar LogBook. Diurutkan dulu hanya id-nya (indeks visit_id + jam_kunjungan, tanpa membaca baris penuh),
	 * baru baris lengkap untuk id halaman ini — tetap cepat walau rentang tanggal berisi ratusan ribu LogBook.
	 */
	public function search(array $query)
	{
		$query += array('limit' => 15, 'offset' => 0);
		$this->db->select('l.id')->from('logbooks l')->join('visits v', 'v.id = l.visit_id');
		$this->_filter($query);
		$ids = $this->db->order_by('v.tanggal DESC, l.jam_kunjungan DESC, l.id DESC')->limit($query['limit'], $query['offset'])->get()->result_array();
		return $this->_entries_by_ids(array_column($ids, 'id'));
	}

	public function search_count(array $query)
	{
		$this->db->from('logbooks l')->join('visits v', 'v.id = l.visit_id');
		$this->_filter($query);
		return $this->db->count_all_results();
	}

	public function for_ba_on($ba_id, $date)
	{
		$this->_base_select();
		$rows = $this->db->where('v.ba_id', (int) $ba_id)->where('v.tanggal', $date)->order_by('l.jam_kunjungan DESC, l.id DESC')->get()->result_array();
		return $this->_hydrate($rows);
	}

	/** Kunjungan terakhir seorang customer (panel riwayat di form LogBook) */
	public function for_customer($customer_id, $limit)
	{
		$this->_base_select();
		$rows = $this->db->where('l.customer_id', (int) $customer_id)->order_by('v.tanggal DESC, l.id DESC')->limit($limit)->get()->result_array();
		return $this->_hydrate($rows);
	}

	/** LogBook terbaru (dashboard Admin/TL), dibatasi wilayah */
	public function latest($limit = 5)
	{
		$this->db->select('l.id')->from('logbooks l')->join('visits v', 'v.id = l.visit_id');
		$this->where_store('v.store_id');
		$ids = $this->db->order_by('l.dibuat_pada DESC, l.id DESC')->limit($limit)->get()->result_array();
		return $this->_entries_by_ids(array_column($ids, 'id'));
	}

	/** Follow-up mendatang milik BA (dashboard BA) */
	public function followups($ba_id, $limit = 4)
	{
		return $this->db->select('l.nama_customer AS customer, l.no_hp AS hp, l.tanggal_follow_up AS tanggal, l.catatan_follow_up AS catatan')
			->from('logbooks l')->join('visits v', 'v.id = l.visit_id')
			->where('v.ba_id', (int) $ba_id)->where('l.tanggal_follow_up >=', date('Y-m-d'))
			->order_by('l.tanggal_follow_up, l.id')->limit($limit)->get()->result_array();
	}

	/** LogBook lengkap untuk id tertentu, urutannya mengikuti $ids */
	protected function _entries_by_ids(array $ids)
	{
		if ( ! $ids) return array();
		$this->_base_select();
		$rows = array_column($this->_where_ids('l.id', $ids)->get()->result_array(), NULL, 'id');
		$ordered = array();
		foreach ($ids as $id)
		{
			if (isset($rows[$id])) $ordered[] = $rows[$id];
		}
		return $this->_hydrate($ordered);
	}

	protected function _base_select()
	{
		$this->db->select('l.*, v.tanggal, v.ba_id, v.store_id, u.nama_lengkap AS ba_nama, s.nama_toko AS toko_nama,
				cu.gender, cu.tanggal_lahir, cu.tipe_kulit, cu.skincare_sebelumnya,
				wk.nama AS kecamatan, wb.nama AS kabupaten, wp.nama AS provinsi', FALSE)
			->from('logbooks l')
			->join('visits v', 'v.id = l.visit_id')
			->join('users u', 'u.id = v.ba_id')
			->join('stores s', 's.id = v.store_id')
			->join('customers cu', 'cu.id = l.customer_id', 'left');
		$this->_join_area();
	}

	/** Kecamatan → kabupaten → provinsi alamat customer */
	protected function _join_area()
	{
		$this->db->join('wil_kecamatan wk', 'wk.kode = l.kecamatan_kode', 'left')
			->join('wil_kabupaten wb', 'wb.kode = wk.kabupaten_kode', 'left')
			->join('wil_provinsi wp', 'wp.kode = wb.provinsi_kode', 'left');
	}

	/** @param array $f dari, sampai, toko, ba, q (nama/no HP customer, topik, nama BA, atau #id), scope_ba (hanya LogBook BA ini) */
	protected function _filter(array $f)
	{
		$this->where_store('v.store_id');
		if ( ! empty($f['scope_ba'])) $this->db->where('v.ba_id', (int) $f['scope_ba']);
		if ( ! empty($f['dari'])) $this->db->where('v.tanggal >=', $f['dari']);
		if ( ! empty($f['sampai'])) $this->db->where('v.tanggal <=', $f['sampai']);
		if ( ! empty($f['toko'])) $this->db->where('v.store_id', (int) $f['toko']);
		if ( ! empty($f['ba'])) $this->db->where('v.ba_id', (int) $f['ba']);
		if (isset($f['q']) && $f['q'] !== '') $this->_filter_keyword(trim($f['q'], '# '));
	}

	/** Nama BA hanya dibutuhkan untuk pencarian — tanpa kata kunci, hitungan & urutan tidak perlu menyentuh tabel users */
	protected function _filter_keyword($q)
	{
		$hp = normalize_hp($q);
		$this->db->join('users u', 'u.id = v.ba_id')->group_start()->like('l.nama_customer', $q)->or_like('l.topik_edukasi', $q)->or_like('u.nama_lengkap', $q);
		if ($hp !== '') $this->db->or_like('l.no_hp', $hp);
		if (ctype_digit($q)) $this->db->or_where('l.id', (int) $q);
		$this->db->group_end();
	}

	/* ------------------------------------------------------------------
	 * Bentuk tampilan
	 * ------------------------------------------------------------------ */

	/** Baris query → LogBook siap tampil (juga dikirim sebagai JSON ke panel detail — urutan kunci dipertahankan) */
	protected function _hydrate(array $rows)
	{
		if ( ! $rows) return array();
		$items = $this->_items_by_logbook(array_map('intval', array_column($rows, 'id')));
		return array_map(function ($row) use ($items) {
			$own = isset($items[(int) $row['id']]) ? $items[(int) $row['id']] : array();
			return array_merge($this->_identity($row), $this->_contact($row), $this->_address($row), $this->_profile($row), $this->_visit_notes($row), $this->_items_view($own));
		}, $rows);
	}

	/** Item per LogBook: tester, sample, lalu pembelian */
	protected function _items_by_logbook(array $ids)
	{
		$this->db->select('li.logbook_id, li.produk_id, li.jenis_item, li.jumlah, p.kode_barang, p.nama_produk, p.satuan')->from('logbook_items li')->join('products p', 'p.id = li.produk_id');
		$rows = $this->_where_ids('li.logbook_id', $ids)
			->order_by("FIELD(li.jenis_item, 'Tester', 'Sample', 'Purchase'), li.id", '', FALSE)->get()->result_array();
		$items = array();
		foreach ($rows as $item)
		{
			$items[(int) $item['logbook_id']][] = $item;
		}
		return $items;
	}

	protected function _identity(array $r)
	{
		return array('id' => (int) $r['id'], 'visit_id' => (int) $r['visit_id'], 'ba_id' => (int) $r['ba_id'], 'store_id' => (int) $r['store_id'],
			'customer_id' => (int) $r['customer_id'], 'tanggal' => $r['tanggal']);
	}

	protected function _contact(array $r)
	{
		return array('nama_customer' => $r['nama_customer'], 'no_hp' => format_hp($r['no_hp']), 'hp_digits' => $r['no_hp']);
	}

	protected function _address(array $r)
	{
		$detail = $r['alamat'] !== NULL ? trim($r['alamat']) : '';
		$area   = Area_model::label($r['kecamatan'], $r['kabupaten'], $r['provinsi']);
		return array('alamat' => $detail, 'wilayah' => $area, 'kecamatan' => (string) $r['kecamatan'], 'kabupaten' => (string) $r['kabupaten'],
			'provinsi' => (string) $r['provinsi'], 'alamat_lengkap' => implode(', ', array_filter(array($detail, $area))) ?: '-');
	}

	protected function _profile(array $r)
	{
		return array('gender' => (string) $r['gender'], 'tanggal_lahir' => (string) $r['tanggal_lahir'], 'umur' => Customer_model::age($r['tanggal_lahir']),
			'tipe_kulit' => (string) $r['tipe_kulit'], 'kebutuhan' => $r['kebutuhan_kulit'] ? explode(',', $r['kebutuhan_kulit']) : array(),
			'kebutuhan_lain' => (string) $r['kebutuhan_lain'], 'skincare_sebelumnya' => (string) $r['skincare_sebelumnya']);
	}

	protected function _visit_notes(array $r)
	{
		return array('jam_kunjungan' => substr($r['jam_kunjungan'], 0, 5), 'topik_edukasi' => $r['topik_edukasi'], 'tanggal_follow_up' => $r['tanggal_follow_up'],
			'catatan_follow_up' => $r['catatan_follow_up'], 'dibuat_pada' => substr($r['dibuat_pada'], 0, 16), 'ba_nama' => $r['ba_nama'], 'toko_nama' => $r['toko_nama']);
	}

	protected function _items_view(array $items)
	{
		$quantity = function ($it) { return $it['jumlah'] === NULL ? NULL : (int) $it['jumlah']; };
		return array(
			'items'      => array_map(function ($it) use ($quantity) { return array('produk_id' => (int) $it['produk_id'], 'jenis_item' => $it['jenis_item'], 'jumlah' => $quantity($it)); }, $items),
			'items_view' => array_map(function ($it) use ($quantity) { return array('kode' => $it['kode_barang'], 'produk' => $it['nama_produk'], 'jenis' => $it['jenis_item'], 'jumlah' => $quantity($it), 'satuan' => $it['satuan']); }, $items),
			'ringkas'    => item_summary($items),
		);
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * @property Customer_model $customer_model
 * @property Stock_ledger_model $stock_ledger_model
 * @property Master_model   $master_model
 * @property Visit_model    $visit_model
 */
class Logbook_model extends MY_Model {

	const ITEM_SOURCE = array('Tester' => 'Tester', 'Sample' => 'Sample', 'Purchase' => 'Jual');
	/** Item yang mengurangi stok toko & dibatasi stoknya: produk dibeli dan sample dibagikan (fitur 4) */
	const STOCKED_ITEMS = array('Purchase', 'Sample');
	const MAX_ITEM_QTY = 999;
	/** Tanggal kunjungan boleh mundur paling jauh sekian hari (LogBook susulan; keputusan 24 Des 2026) — tidak boleh setelah hari ini */
	const BACKDATE_DAYS = 7;
	const TOPICS = array(
		'Rutinitas skincare kulit berminyak', 'Penggunaan sunscreen harian', 'Perawatan kulit kering & sensitif',
		'Cara double cleansing yang benar', 'Mengatasi jerawat ringan', 'Mencerahkan kulit kusam',
		'Memudarkan bekas jerawat', 'Urutan pemakaian skincare pagi & malam',
	);

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('customer_model', 'area_model', 'retail_followup_model'));
	}

	/**
	 * @param array $ba    user BA (id, kota_id)
	 * @param array $entry store_id (toko pilihan BA), tanggal (kunjungan, Y-m-d), no_hp, nama_customer, jam_kunjungan, topik_edukasi,
	 *                     tanggal_follow_up, catatan_follow_up, profile
	 * @param array $items produk_id, jenis_item, jumlah
	 * @return array 
	 */
	public function create(array $ba, array $entry, array $items)
	{
		$lines = $this->_clean_items($items);
		$this->load->model('visit_model');
		return $this->_transaction(function () use ($ba, $entry, $lines) {
			$visit = $this->visit_model->open_day($ba, $entry['store_id'], isset($entry['tanggal']) ? $entry['tanggal'] : NULL);
			return $this->_save_entry($visit, $entry, $lines);
		}, 'Gagal menyimpan LogBook. Silakan coba lagi.');
	}

	protected function _save_entry(array $visit, array $entry, array $lines)
	{
		$stock_before = $this->_lock_sold_stock($visit['store_id'], $lines);
		$customer_id  = $this->customer_model->save_from_logbook($entry);
		$summary      = self::summary($lines['items']);
		$logbook_id   = $this->_insert_logbook($visit, $customer_id, $entry + array('ringkasan' => $summary));
		$this->db->insert_batch('logbook_items', array_map(function ($item) use ($logbook_id) { return $item + array('logbook_id' => $logbook_id); }, $lines['items']));
		$this->_check_testers_available($visit['store_id'], $lines);
		$this->retail_followup_model->from_logbook($visit, $customer_id, $logbook_id, $entry);   // tanggal follow-up → follow up WA (094)
		$this->customer_model->record_activity($customer_id, array('via' => 'LogBook', 'tanggal' => $visit['tanggal'], 'store_id' => $visit['store_id'], 'kota_id' => NULL,
			'ba_id' => $visit['ba_id'], 'nilai' => $summary['nilai']));
		$sale = array('store_id' => (int) $visit['store_id'], 'ba_id' => (int) $visit['ba_id'], 'logbook_id' => $logbook_id);
		return array('id' => $logbook_id, 'stock' => $this->_deduct_sold_stock($sale, $lines, $stock_before));
	}

	/**
	 * @return array
	 */
	protected function _clean_items(array $items)
	{
		$this->load->model('master_model');
		$lines = array('items' => array(), 'deduct' => array(), 'testers' => array(), 'products' => $this->master_model->products(NULL, TRUE));
		foreach ($items as $item){
			$line = $this->_clean_item($item, $lines['products']);
			if ( ! $line || ($line['jenis_item'] === 'Tester' && isset($lines['testers'][$line['produk_id']]))) continue; // tester sama cukup sekali
			$lines['items'][] = $line;
			if ($line['jenis_item'] === 'Tester') $lines['testers'][$line['produk_id']] = TRUE;
			if (in_array($line['jenis_item'], self::STOCKED_ITEMS, TRUE)) $lines['deduct'][$line['produk_id']] = (isset($lines['deduct'][$line['produk_id']]) ? $lines['deduct'][$line['produk_id']] : 0) + $line['jumlah'];
		}
		if ( ! $lines['items']) throw new Domain_exception('Tambahkan minimal satu produk (tester, sample, atau produk dibeli).');
		return $lines;
	}

	protected function _clean_item(array $item, array $products)
	{
		$produk_id = (int) (isset($item['produk_id']) ? $item['produk_id'] : 0);
		$type      = isset($item['jenis_item']) ? $item['jenis_item'] : '';
		$qty       = (int) (isset($item['jumlah']) ? $item['jumlah'] : 0);
		if ( ! $produk_id) return NULL;
		$product = isset($products[$produk_id]) ? $products[$produk_id] : NULL;
		$invalid = 'Data produk tidak valid. Muat ulang halaman lalu coba lagi.';
		if ( ! self::valid_item($product, $type, $qty)) throw new Domain_exception($invalid);
		return array('produk_id' => $produk_id, 'jenis_item' => $type, 'jumlah' => $type === 'Tester' ? NULL : $qty,
			'harga_satuan' => $type === 'Purchase' ? $product['harga'] : NULL); // harga disalin agar nilai penjualan lama tidak berubah
	}

	/** Juga dipakai Edit LogBook Admin (Logbook_edit_model) */
	public static function valid_item($product, $type, $qty)
	{
		if ( ! $product || ! isset(self::ITEM_SOURCE[$type]) || $product['jenis'] !== self::ITEM_SOURCE[$type]) return FALSE;
		return $type === 'Tester' || ($qty >= 1 && $qty <= self::MAX_ITEM_QTY);
	}

	/**
	 * @return array
	 */
	protected function _lock_sold_stock($store_id, array $lines)
	{
		$this->load->model('stock_ledger_model');
		$stock = array();
		foreach ($lines['deduct'] as $produk_id => $qty){
			$stock[$produk_id] = $this->stock_ledger_model->lock($store_id, $produk_id);
			if ($stock[$produk_id] < $qty) $this->_reject_insufficient_stock($lines['products'][$produk_id], $stock[$produk_id]);
		}
		return $stock;
	}

	protected function _reject_insufficient_stock(array $product, $available)
	{
		$sample  = $product['jenis'] === 'Sample';
		$message = $available <= 0
			? 'Stok '.$product['nama_produk'].' di toko ini habis, jadi belum bisa '.($sample ? 'dibagikan. Ajukan surat permohonan sample.' : 'dijual. Minta Admin menambah stok.')
			: 'Stok '.$product['nama_produk'].' di toko ini tinggal '.$available.' '.$product['satuan'].' — kurangi jumlah '.($sample ? 'sample yang dibagikan.' : 'yang dibeli.');
		throw new Domain_exception($message, array(), array('stock' => array(array('id' => $product['id'], 'sisa' => max(0, $available)))));
	}

	protected function _check_testers_available($store_id, array $lines)
	{
		if ( ! $lines['testers']) return;
		$empty = $this->db->select('produk_id')->where(array('store_id' => $store_id, 'isi' => 'Habis'))->where_in('produk_id', array_keys($lines['testers']))
			->get('tester_conditions')->row_array();
		if ($empty){
			throw new Domain_exception('Tester '.$lines['products'][(int) $empty['produk_id']]['nama_produk'].' tercatat habis di toko ini, jadi tidak bisa dicobakan.');
		}
	}

	protected function _insert_logbook(array $visit, $customer_id, array $entry)
	{
		$profile   = $entry['profile'];
		$follow_up = ! empty($entry['tanggal_follow_up']);
		$this->db->insert('logbooks', $entry['ringkasan'] + array(
			'visit_id' => $visit['id'], 'tanggal' => $visit['tanggal'], 'customer_id' => $customer_id, 'nama_customer' => nama_besar($entry['nama_customer']), 'no_hp' => normalize_hp($entry['no_hp']),
			'alamat' => $profile['alamat'], 'kecamatan_kode' => $profile['kecamatan_kode'], 'kebutuhan_kulit' => $profile['kebutuhan_kulit'], 'kebutuhan_lain' => $profile['kebutuhan_lain'],
			'jam_kunjungan' => $entry['jam_kunjungan'], 'topik_edukasi' => trim($entry['topik_edukasi']), 'status_validasi' => 'Valid', 'dibuat_pada' => date('Y-m-d H:i:s'),
			'pertama' => (int) $this->_is_first_logbook($customer_id), 'tanggal_follow_up' => $follow_up ? $entry['tanggal_follow_up'] : NULL,
			'catatan_follow_up' => $follow_up && ! empty($entry['catatan_follow_up']) ? trim($entry['catatan_follow_up']) : NULL, 'foto' => isset($entry['foto']) ? $entry['foto'] : NULL,
		));
		return (int) $this->db->insert_id();
	}

	/** Untuk KPI Data konsumen. Baris customer sudah terkunci (save_from_logbook), jadi LogBook paralel customer yang sama antre. */
	protected function _is_first_logbook($customer_id)
	{
		$this->db->select('id')->where('customer_id', $customer_id)->limit(1);
		return ! $this->_get_for_update('logbooks');
	}

	/**
	 * Ringkasan item untuk kolom logbooks (migrasi 029 & 031): agregat laporan cukup membaca LogBook tanpa join item
	 * @param array $items produk_id, jenis_item, jumlah, harga_satuan
	 */
	public static function summary(array $items)
	{
		$sum = array('membeli' => 0, 'terjual' => 0, 'nilai' => 0, 'sample' => 0, 'tester' => 0);
		foreach ($items as $it){
			if ($it['jenis_item'] === 'Tester') $sum['tester']++;
			if ($it['jenis_item'] === 'Sample') $sum['sample'] += (int) $it['jumlah'];
			if ($it['jenis_item'] !== 'Purchase') continue;
			$sum = array('membeli' => 1, 'terjual' => $sum['terjual'] + $it['jumlah'], 'nilai' => $sum['nilai'] + $it['jumlah'] * $it['harga_satuan']) + $sum;
		}
		return $sum;
	}

	/** Isi ulang tanggal, flag pertama/membeli & ringkasan item seluruh LogBook — untuk data yang dimasukkan langsung (data demo) */
	public function refresh_summaries()
	{
		$this->db->query('UPDATE logbooks l JOIN visits v ON v.id = l.visit_id LEFT JOIN (SELECT MIN(id) AS id FROM logbooks GROUP BY customer_id) f ON f.id = l.id '
			.'SET l.tanggal = v.tanggal, l.pertama = f.id IS NOT NULL');
		$this->db->query("UPDATE logbooks l LEFT JOIN (SELECT li.logbook_id, SUM(li.jenis_item = 'Purchase') > 0 AS b, SUM(CASE WHEN li.jenis_item = 'Purchase' THEN li.jumlah ELSE 0 END) AS t, "
			."SUM(CASE WHEN li.jenis_item = 'Purchase' THEN li.jumlah * COALESCE(li.harga_satuan, p.harga, 0) ELSE 0 END) AS n, SUM(CASE WHEN li.jenis_item = 'Sample' THEN li.jumlah ELSE 0 END) AS s, "
			."SUM(li.jenis_item = 'Tester') AS te FROM logbook_items li LEFT JOIN products p ON p.id = li.produk_id GROUP BY li.logbook_id) x ON x.logbook_id = l.id "
			.'SET l.membeli = IFNULL(x.b, 0), l.terjual = IFNULL(x.t, 0), l.nilai = IFNULL(x.n, 0), l.sample = IFNULL(x.s, 0), l.tester = IFNULL(x.te, 0)');
	}

	/**
	 * @param array $sale store_id, ba_id, logbook_id
	 * @return array
	 */
	protected function _deduct_sold_stock(array $sale, array $lines, array $stock_before)
	{
		$result = array();
		foreach ($lines['deduct'] as $produk_id => $qty){
			$this->stock_ledger_model->record(array('store_id' => $sale['store_id'], 'produk_id' => $produk_id, 'delta' => -$qty,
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

	public function search(array $query)
	{
		$query += array('limit' => 15, 'offset' => 0);
		// STRAIGHT_JOIN + l.tanggal: urutan dibaca dari indeks idx_lb_tanggal & berhenti setelah satu halaman (migrasi 031)
		$this->db->select('STRAIGHT_JOIN l.id', FALSE)->from('logbooks l')->join('visits v', 'v.id = l.visit_id');
		$this->_filter($query);
		if ( ! empty($query['after'])) $this->_after($query['after']);
		$ids = $this->db->order_by('l.tanggal DESC, l.jam_kunjungan DESC, l.id DESC')->limit($query['limit'], $query['offset'])->get()->result_array();
		return $this->_entries_by_ids(array_column($ids, 'id'));
	}

	public function search_count(array $query)
	{
		$this->db->from('logbooks l');
		if ($this->_needs_visit($query)) $this->db->join('visits v', 'v.id = l.visit_id');
		$this->_filter($query);
		return $this->db->count_all_results();
	}

	/** Tanpa filter wilayah/BA/toko/kata kunci, hitungan cukup dari indeks tanggal LogBook (tanpa join hari kerja) */
	protected function _needs_visit(array $f)
	{
		return self::$wilayah !== NULL || ! empty($f['scope_ba']) || ! empty($f['toko']) || ! empty($f['ba']) || (isset($f['q']) && $f['q'] !== '');
	}

	public function for_ba_on($ba_id, $date)
	{
		$this->_base_select();
		$rows = $this->db->where('v.ba_id', (int) $ba_id)->where('v.tanggal', $date)->order_by('l.jam_kunjungan DESC, l.id DESC')->get()->result_array();
		return $this->_hydrate($rows);
	}

	public function for_customer($customer_id, $limit)
	{
		$this->_base_select();
		$rows = $this->db->where('l.customer_id', (int) $customer_id)->order_by('l.tanggal DESC, l.id DESC')->limit($limit)->get()->result_array();
		return $this->_hydrate($rows);
	}

	public function latest($limit = 5)
	{
		// batas 30 hari: data wilayah yang sepi/kosong tidak membuat MySQL membaca seluruh riwayat LogBook
		$this->db->select('l.id')->from('logbooks l')->join('visits v', 'v.id = l.visit_id')->where('l.tanggal >=', date('Y-m-d', strtotime('-30 days')));
		$this->where_store('v.store_id');
		$ids = $this->db->order_by('l.dibuat_pada DESC, l.id DESC')->limit($limit)->get()->result_array();
		return $this->_entries_by_ids(array_column($ids, 'id'));
	}

	protected function _entries_by_ids(array $ids)
	{
		if ( ! $ids) return array();
		$this->_base_select();
		$rows = array_column($this->_where_ids('l.id', $ids)->get()->result_array(), NULL, 'id');
		$ordered = array();
		foreach ($ids as $id){
			if (isset($rows[$id])) $ordered[] = $rows[$id];
		}
		return $this->_hydrate($ordered);
	}

	protected function _base_select()
	{
		$this->db->select('l.*, v.tanggal, v.ba_id, v.store_id, u.nama_lengkap AS ba_nama, s.nama_toko AS toko_nama,
				cu.gender, cu.tanggal_lahir, cu.tipe_kulit, cu.skincare_sebelumnya, cu.kode AS kode_customer, cu.bergabung_pada, cbs.nama_toko AS toko_bergabung, cbk.nama_kota AS kota_bergabung,
				wk.nama AS kecamatan, wb.nama AS kabupaten, wp.nama AS provinsi, ue.nama_lengkap AS pengubah', FALSE)
			->from('logbooks l')
			->join('visits v', 'v.id = l.visit_id')
			->join('users u', 'u.id = v.ba_id')->join('users ue', 'ue.id = l.diubah_oleh', 'left')   // Edit LogBook Admin (migrasi 105)
			->join('stores s', 's.id = v.store_id')
			->join('customers cu', 'cu.id = l.customer_id', 'left')->join('stores cbs', 'cbs.id = cu.bergabung_store_id', 'left')->join('cities cbk', 'cbk.id = cu.bergabung_kota_id', 'left');
		$this->_join_area();
	}

	protected function _join_area()
	{
		$this->db->join('wil_kecamatan wk', 'wk.kode = l.kecamatan_kode', 'left')
			->join('wil_kabupaten wb', 'wb.kode = wk.kabupaten_kode', 'left')
			->join('wil_provinsi wp', 'wp.kode = wb.provinsi_kode', 'left');
	}

	/** @param array $f */
	protected function _filter(array $f)
	{
		$this->where_store('v.store_id');
		if ( ! empty($f['scope_ba'])) $this->db->where('v.ba_id', (int) $f['scope_ba']);
		if ( ! empty($f['dari'])) $this->db->where('l.tanggal >=', $f['dari']);
		if ( ! empty($f['sampai'])) $this->db->where('l.tanggal <=', $f['sampai']);
		if ( ! empty($f['toko'])) $this->db->where('v.store_id', (int) $f['toko']);
		if ( ! empty($f['ba'])) $this->db->where('v.ba_id', (int) $f['ba']);
		if (isset($f['q']) && $f['q'] !== '') $this->_filter_keyword(trim($f['q'], '# '));
	}

	/** Lanjut dari baris terakhir (ekspor bertahap, tanpa OFFSET): urutan tanggal, jam, id menurun — dibaca dari indeks idx_lb_tanggal */
	protected function _after(array $a)
	{
		list($t, $j, $id) = array($this->db->escape($a[0]), $this->db->escape($a[1]), (int) $a[2]);
		$this->db->where("(l.tanggal < $t OR (l.tanggal = $t AND (l.jam_kunjungan < $j OR (l.jam_kunjungan = $j AND l.id < $id))))", NULL, FALSE);
	}

	protected function _filter_keyword($q)
	{
		$hp = normalize_hp($q);
		$this->db->join('users u', 'u.id = v.ba_id')->group_start()->like('l.nama_customer', $q)->or_like('l.topik_edukasi', $q)->or_like('u.nama_lengkap', $q);
		if ($hp !== '') $this->db->or_like('l.no_hp', $hp);
		if (ctype_digit($q)) $this->db->or_where('l.id', (int) $q);
		$this->db->group_end();
	}

	protected function _hydrate(array $rows)
	{
		if ( ! $rows) return array();
		$items = $this->_items_by_logbook(array_map('intval', array_column($rows, 'id')));
		return array_map(function ($row) use ($items) {
			$own = isset($items[(int) $row['id']]) ? $items[(int) $row['id']] : array();
			return array_merge($this->_identity($row), $this->_contact($row), $this->_address($row), $this->_profile($row), $this->_visit_notes($row), $this->_items_view($own));
		}, $rows);
	}

	protected function _items_by_logbook(array $ids)
	{
		$this->db->select('li.logbook_id, li.produk_id, li.jenis_item, li.jumlah, p.kode_barang, p.nama_produk, p.satuan')->from('logbook_items li')->join('products p', 'p.id = li.produk_id');
		$rows = $this->_where_ids('li.logbook_id', $ids)
			->order_by("FIELD(li.jenis_item, 'Tester', 'Sample', 'Purchase'), li.id", '', FALSE)->get()->result_array();
		$items = array();
		foreach ($rows as $item){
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
		return array('nama_customer' => $r['nama_customer'], 'no_hp' => format_hp($r['no_hp']), 'hp_digits' => $r['no_hp'], 'kode_customer' => (string) $r['kode_customer'], 'customer_url' => site_url('customer/lihat/'.$r['customer_id']),
			'bergabung_pada' => (string) $r['bergabung_pada'], 'toko_bergabung' => (string) $r['toko_bergabung'], 'kota_bergabung' => (string) $r['kota_bergabung']);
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
			'catatan_follow_up' => $r['catatan_follow_up'], 'dibuat_pada' => substr($r['dibuat_pada'], 0, 16), 'ba_nama' => $r['ba_nama'], 'toko_nama' => $r['toko_nama'],
			'foto_url' => empty($r['foto']) ? NULL : site_url('logbook/foto/'.(int) $r['id']),
			'diubah' => empty($r['diubah_pada']) ? NULL : array('pada' => substr($r['diubah_pada'], 0, 16), 'oleh' => $r['pengubah']));
	}

	/**
	 * Path foto bersama customer (migrasi 036) — query ringan untuk endpoint gambar, dengan batas yang sama seperti daftar LogBook
	 * @param int|NULL $scope_ba hanya LogBook BA ini (pemegang logbook.view_own); wilayah aktif selalu berlaku
	 */
	public function photo_of($id, $scope_ba)
	{
		$this->db->select('l.foto')->from('logbooks l')->join('visits v', 'v.id = l.visit_id')->where('l.id', (int) $id);
		$this->where_store('v.store_id');
		if ($scope_ba) $this->db->where('v.ba_id', (int) $scope_ba);
		return $this->db->get()->row('foto');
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

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Stok toko: Produk Jual (stok) dan tester (kondisi).
 *
 * @property Master_model           $master_model
 * @property Tester_condition_model $tester_condition_model
 */
class Stok extends MY_Controller {

	/** Filter status daftar (?status=…); 'perhatian' = semua yang perlu perhatian */
	const FILTER_STATUSES = array('perhatian', 'Aman', 'Menipis', 'Habis', 'Belum diisi', 'Baik', 'Kurang baik', 'Belum dicek');

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('stock_model', 'tester_condition_model', 'visit_model', 'master_model'));
	}

	public function index()
	{
		$this->require_perm('stok.view');
		$stores = $this->_allowed_stores();
		$data   = $stores ? $this->_store_page($stores) : array('stores' => array(), 'store' => NULL);
		$this->render('stok/index', $data, array('title' => 'Stok Toko', 'active' => 'stok'));
	}

	/**
	 * Barang masuk / stok opname Produk Jual (stok.manage: Admin semua toko, Admin Wilayah toko di wilayahnya).
	 * BA & TL hanya melihat; stok berkurang otomatis dari penjualan di LogBook.
	 */
	public function simpan()
	{
		$this->require_perm('stok.manage');
		$this->require_post();
		if ( ! $this->validate($this->_adjust_rules())) return;
		$change = $this->input->post(array('store_id', 'produk_id', 'jenis', 'jumlah', 'catatan'));
		$result = $this->stock_model->adjust($change, $this->user['id']);
		$this->json_ok($this->_adjust_message($result, $change['jenis']), $this->_fragments($change['store_id'], $change['produk_id']));
	}

	/**
	 * Catat kondisi tester (isi, wadah, kualitas) — stok.kondisi_tester.
	 * BA: hanya toko jadwalnya hari ini (toko ditentukan server). Admin: toko mana pun.
	 */
	public function kondisi_tester()
	{
		$this->require_perm('stok.kondisi_tester');
		$this->require_post();
		if ( ! $this->validate($this->_tester_rules())) return;
		$record = array('store_id' => $this->_tester_store_id()) + $this->input->post(array('produk_id', 'isi', 'wadah', 'kualitas', 'catatan'));
		$result = $this->tester_condition_model->save($record, $this->user['id']);
		$this->json_ok($this->_tester_message($result), $this->_fragments($record['store_id'], $record['produk_id']));
	}

	/* ------------------------------------------------------------------
	 * Halaman
	 * ------------------------------------------------------------------ */

	protected function _store_page(array $stores)
	{
		$today    = $this->_today_store();
		$store_id = $this->_selected_store_id($stores, $today);
		$items    = $this->stock_model->sort_by_attention($this->stock_model->store_items($store_id));
		$tab      = $this->_can_tester($store_id) && $today && $today['id'] === $store_id ? 'Tester' : 'Jual';
		return array_merge(
			$this->_stock_data($stores, $store_id, $items),
			$this->_form_data($store_id),
			array('today_store' => $today, 'jenis_default' => $tab, 'filter' => $this->_list_filter($tab))
		);
	}

	protected function _stock_data(array $stores, $store_id, array $items)
	{
		return array(
			'stores'    => $stores,
			'store'     => $stores[$store_id],
			'items'     => $items,
			'summary'   => $this->stock_model->summarize($items),
			'movements' => $this->stock_model->movements($store_id, 20),
			'others'    => $this->stock_model->low_stock(array_diff(array_keys($stores), array($store_id)), 8),
		);
	}

	/** Data form ubah stok & kondisi tester */
	protected function _form_data($store_id)
	{
		return array('products' => $this->master_model->products(Stock_model::STOCKED_TYPE, TRUE)) + $this->_row_options($store_id);
	}

	/** Tombol aksi di tiap baris produk (stok/_row) */
	protected function _row_options($store_id)
	{
		return array(
			'can_adjust'     => $this->can('stok.manage'),
			'can_tester'     => $this->_can_tester($store_id),
			'tester_options' => Tester_condition_model::OPTIONS,
		);
	}

	/** Toko dari ?toko=, atau (BA) toko jadwal hari ini, atau toko pertama */
	protected function _selected_store_id(array $stores, $today)
	{
		$store_id = (int) $this->input->get('toko');
		if ( ! isset($stores[$store_id]) && $today) $store_id = $today['id'];
		return isset($stores[$store_id]) ? $store_id : (int) key($stores);
	}

	/** Filter daftar dari URL (?jenis=Tester&status=perhatian&q=sunscreen) — bertahan saat ganti toko/refresh, reset dari menu */
	protected function _list_filter($default_tab)
	{
		$jenis  = $this->input->get('jenis');
		$status = $this->input->get('status');
		return array(
			'jenis'  => in_array($jenis, array('Tester', 'Jual'), TRUE) ? $jenis : $default_tab,
			'status' => in_array($status, self::FILTER_STATUSES, TRUE) ? $status : ($this->input->get('perhatian') === '1' ? 'perhatian' : ''),
			'q'      => mb_substr(trim((string) $this->input->get('q')), 0, 60),
		);
	}

	protected function _allowed_stores()
	{
		if ( ! $this->is_role('ba'))
		{
			return $this->master_model->stores(TRUE); // TL & Admin Wilayah: dibatasi wilayah oleh MY_Model
		}
		return $this->user['kota_id'] ? $this->master_model->stores(TRUE, $this->user['kota_id']) : array();
	}

	/* ------------------------------------------------------------------
	 * Simpan
	 * ------------------------------------------------------------------ */

	protected function _adjust_rules()
	{
		return array(
			'store_id'  => array('Toko', 'required|is_natural_no_zero'),
			'produk_id' => array('Produk', 'required|is_natural_no_zero'),
			'jenis'     => array('Jenis', 'required|in_list['.Stock_model::INBOUND.','.Stock_model::STOCK_TAKE.']'),
			'jumlah'    => array('Jumlah', 'required|integer|greater_than[-1]|less_than[100000]'),
			'catatan'   => array('Catatan', 'trim|max_length[255]'),
		);
	}

	protected function _adjust_message(array $result, $jenis)
	{
		$message = 'Stok '.$result['produk'].' di '.$result['toko'].' sekarang '.$result['stok'].' '.$result['satuan'];
		if ($jenis === Stock_model::STOCK_TAKE)
		{
			$message .= $result['selisih'] ? ' (selisih '.($result['selisih'] > 0 ? '+' : '').$result['selisih'].' disesuaikan)' : ' — sudah sesuai, tidak ada selisih';
		}
		return $message.'.';
	}

	protected function _tester_message(array $result)
	{
		$verdict = $result['masalah'] ? ' — perlu perhatian: '.implode(', ', $result['masalah']) : ' — kondisi baik';
		return 'Kondisi '.$result['produk'].' di '.$result['toko'].' tersimpan'.$verdict.'.';
	}

	protected function _tester_rules()
	{
		$rules = array('produk_id' => array('Produk', 'required|is_natural_no_zero'));
		$labels = array('isi' => 'Isi tester', 'wadah' => 'Wadah / kemasan', 'kualitas' => 'Kualitas isi');
		foreach ($labels as $aspect => $label)
		{
			$rules[$aspect] = array($label, 'required|in_list['.implode(',', array_keys(Tester_condition_model::OPTIONS[$aspect])).']');
		}
		$rules['catatan'] = array('Catatan', 'trim|max_length[255]');
		if ( ! $this->is_role('ba')) $rules['store_id'] = array('Toko', 'required|is_natural_no_zero');
		return $rules;
	}

	/** BA: toko jadwalnya hari ini (ditentukan server); lainnya: toko pilihan di form */
	protected function _tester_store_id()
	{
		if ( ! $this->is_role('ba'))
		{
			return (int) $this->input->post('store_id');
		}
		$today = $this->_today_store();
		if ( ! $today)
		{
			throw new Domain_exception('Kondisi tester dicatat saat ada jadwal kunjungan hari ini.', array(), array(), 409);
		}
		return $today['id'];
	}

	/**
	 * Potongan HTML untuk memperbarui halaman tanpa reload (baris produk, ringkasan, riwayat).
	 * Bila yang disimpan bukan toko yang sedang dilihat (mis. memilih toko lain di form), halaman dimuat ulang.
	 */
	protected function _fragments($store_id, $produk_id)
	{
		$items = (int) $this->input->post('view_store') === (int) $store_id ? $this->stock_model->store_items($store_id) : array();
		$row   = current(array_filter($items, function ($p) use ($produk_id) { return $p['id'] === (int) $produk_id; }));
		if ( ! $row)
		{
			return array('reload' => TRUE);
		}
		return array('fragments' => array(
			'produk_id' => (int) $produk_id,
			'row'       => $this->load->view('stok/_row', array('p' => $row, 'store' => array('id' => (int) $store_id)) + $this->_row_options($store_id), TRUE),
			'summary'   => $this->load->view('stok/_summary', array('summary' => $this->stock_model->summarize($items)), TRUE),
			'movements' => $this->load->view('stok/_movements', array('movements' => $this->stock_model->movements($store_id, 20)), TRUE),
		));
	}

	/* ------------------------------------------------------------------
	 * Akses
	 * ------------------------------------------------------------------ */

	/** Boleh mencatat kondisi tester di toko ini? BA hanya di toko jadwalnya hari ini. */
	protected function _can_tester($store_id)
	{
		if ( ! $this->can('stok.kondisi_tester')) return FALSE;
		if ( ! $this->is_role('ba')) return TRUE;
		$today = $this->_today_store();
		return $today && $today['id'] === (int) $store_id;
	}

	/** BA: toko jadwalnya hari ini (array id, nama_toko); peran lain / tanpa jadwal: NULL */
	protected function _today_store()
	{
		$card = $this->is_role('ba') ? $this->visit_model->today_card($this->user['id']) : NULL;
		return ! empty($card['store_id']) ? array('id' => (int) $card['store_id'], 'nama_toko' => $card['toko']) : NULL;
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Stok Toko: daftar stok per toko, penyesuaian satu produk (Admin), kondisi tester (BA: cek; Admin: penyesuaian) & riwayat
 * pergerakan. Dipecah pada refactor Tahap 2 (8 Des 2026) — URL lama tetap lewat routes:
 * isian banyak produk (penyesuaian / stok opname) → Stok_massal, selisih stok opname → Selisih_stok, rekap & ekspor → Rekap_stok.
 * Cakupan toko & toko terpilih: Stock_stores.
 *
 * @property Tester_condition_model $tester_condition_model
 * @property Stock_stores           $stock_stores
 * @property Stock_ledger_model     $stock_ledger_model
 */
class Stok extends MY_Controller {

	const FILTER_STATUSES = array('perhatian', 'Aman', 'Menipis', 'Habis', 'Belum diisi', 'Baik', 'Kurang baik', 'Belum dicek');
	const LEGACY_STATUSES = array('Menipis' => 'perhatian', 'Habis' => 'perhatian', 'Kurang baik' => 'perhatian', 'Belum diisi' => '');
	const REASON_RULE  = 'trim|required|min_length[5]|max_length[200]';

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('stock_model', 'stock_ledger_model', 'tester_condition_model'));
		$this->load->library('stock_stores', array('user' => $this->user));
	}

	public function index()
	{
		$this->require_perm('stok.view');
		$stores = $this->stock_stores->allowed();
		$data   = $stores ? $this->_store_page($stores) : array('stores' => array(), 'store' => NULL);
		$this->render('stok/index', $data, array('title' => 'Stok Toko', 'active' => 'stok'));
	}

	public function simpan()
	{
		$this->require_perm('stok.manage');
		$this->require_post();
		if ( ! $this->validate($this->_adjust_rules())) return;
		$change = array('jenis' => Stock_model::ADJUST) + $this->input->post(array('store_id', 'produk_id', 'jumlah', 'catatan'));
		$result = $this->stock_ledger_model->adjust($change, $this->user['id']);
		$this->json_ok($this->_adjust_message($result), $this->_fragments($change['store_id'], $change['produk_id']));
	}

	public function riwayat()
	{
		$this->require_perm('stok.view');
		$store_id = (int) $this->input->get('toko');
		if ( ! $this->stock_stores->has($store_id)) return $this->json_error('Toko tidak ditemukan.', array(), 404);
		$moves = $this->_moves($store_id, (int) $this->input->get('sebelum'));
		$this->json_ok('', array('html' => $this->load->view('stok/_movement_rows', $moves, TRUE), 'more' => $moves['more']));
	}

	/** @return array movements (maks. MOVES_PAGE), more (masih ada yang lebih lama), store_id */
	protected function _moves($store_id, $before = 0)
	{
		$rows = $this->stock_model->movements($store_id, Stock_model::MOVES_PAGE + 1, $before);
		return array('movements' => array_slice($rows, 0, Stock_model::MOVES_PAGE), 'more' => count($rows) > Stock_model::MOVES_PAGE, 'store_id' => (int) $store_id);
	}

	public function kondisi_tester()
	{
		$this->require_perm('stok.kondisi_tester');
		$this->require_post();
		if ( ! $this->validate($this->_tester_rules())) return;
		$record = array('store_id' => $this->_tester_store_id()) + $this->input->post(array('produk_id', 'isi', 'wadah', 'kualitas', 'catatan'));
		$result = $this->tester_condition_model->save($record, $this->user['id'], $this->is_role(Role::BA) ? 'Cek' : Stock_model::ADJUST);
		$this->json_ok($this->_tester_message($result), $this->_fragments($record['store_id'], $record['produk_id']));
	}

	protected function _store_page(array $stores)
	{
		$store_id = $this->stock_stores->selected($this->input->get('toko'));
		$items    = Stock_presenter::sort_by_attention($this->stock_model->store_items($store_id));
		$tab      = $this->is_role(Role::BA) && $this->can('stok.kondisi_tester') ? 'Tester' : 'Jual';
		$filled   = $this->stock_model->filled_store_ids(array_keys($stores));   // "stok awal belum diisi" di pilihan toko
		return array_merge(
			$this->_stock_data($stores, $store_id, $items),
			$this->_row_options(),
			array('jenis_default' => $tab, 'filter' => $this->_list_filter($tab), 'filled' => $filled)
		);
	}

	protected function _stock_data(array $stores, $store_id, array $items)
	{
		return array(
			'stores'    => $stores,
			'store'     => $stores[$store_id],
			'items'     => $items,
			'summary'   => Stock_presenter::summarize($items),
			'moves'     => $this->_moves($store_id),
			'others'    => $this->stock_model->low_stock(array_diff(array_keys($stores), array($store_id)), 8),
			'restock'   => $this->can('permohonan.create') ? array('Jual' => count(Stock_model::restock($items, 'Jual')), 'Sample' => count(Stock_model::restock($items, 'Sample'))) : array(),   // tombol "Ajukan surat" (BA)
		);
	}

	protected function _row_options()
	{
		return array(
			'can_adjust'     => $this->can('stok.manage'),
			'can_tester'     => $this->can('stok.kondisi_tester'),
			'tester_adjust'  => ! $this->is_role(Role::BA),   // Admin: kondisi tester = penyesuaian, alasan wajib
			'can_opname'     => $this->can('stok.opname'),
			'tester_options' => Tester_condition_model::OPTIONS,
		);
	}

	protected function _list_filter($default_tab)
	{
		$jenis  = $this->input->get('jenis');
		$status = $this->input->get('status');
		return array(
			'jenis'  => in_array($jenis, array('Tester', 'Jual', 'Sample'), TRUE) ? $jenis : $default_tab,
			'status' => in_array($status, self::FILTER_STATUSES, TRUE) ? self::LEGACY_STATUSES[$status] ?? $status : ($this->input->get('perhatian') === '1' ? 'perhatian' : ''),
			'q'      => mb_substr(trim(input_str($this->input->get('q'))), 0, 60),
		);
	}

	protected function _adjust_rules()
	{
		return array(
			'store_id'  => array('Toko', 'required|is_natural_no_zero'),
			'produk_id' => array('Produk', 'required|is_natural_no_zero'),
			'jumlah'    => array('Stok sebenarnya', 'required|integer|greater_than[-1]|less_than[100000]'),
			'catatan'   => array('Alasan penyesuaian', self::REASON_RULE),
		);
	}

	protected function _adjust_message(array $result)
	{
		$diff = $result['selisih'] ? ' (selisih '.($result['selisih'] > 0 ? '+' : '').$result['selisih'].' disesuaikan)' : ' — sudah sesuai, tidak ada selisih';
		return 'Stok '.$result['produk'].' di '.$result['toko'].' sekarang '.$result['stok'].' '.$result['satuan'].$diff.'.';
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
		foreach ($labels as $aspect => $label){
			$rules[$aspect] = array($label, 'required|in_list['.implode(',', array_keys(Tester_condition_model::OPTIONS[$aspect])).']');
		}
		$rules['catatan']  = $this->is_role(Role::BA) ? array('Catatan', 'trim|max_length[255]')
			: array('Alasan penyesuaian', 'trim|required|min_length[5]|max_length[255]');   // Admin: penyesuaian (migrasi 048)
		$rules['store_id'] = array('Toko', 'required|is_natural_no_zero');
		return $rules;
	}

	protected function _tester_store_id()
	{
		$store_id = (int) $this->input->post('store_id');
		if ($this->is_role(Role::BA) && ! $this->stock_stores->has($store_id)){
			throw new Domain_exception('Kondisi tester hanya bisa dicatat di toko aktif di kotamu.', array(), array(), 409);
		}
		return $store_id;
	}

	protected function _fragments($store_id, $produk_id)
	{
		$items = (int) $this->input->post('view_store') === (int) $store_id ? $this->stock_model->store_items($store_id) : array();
		$row   = current(array_filter($items, function ($p) use ($produk_id) { return $p['id'] === (int) $produk_id; }));
		if ( ! $row){
			return array('reload' => TRUE);
		}
		return array('fragments' => array(
			'produk_id' => (int) $produk_id,
			'row'       => $this->load->view('stok/_row', array('p' => $row, 'store' => array('id' => (int) $store_id)) + $this->_row_options(), TRUE),
			'summary'   => $this->load->view('stok/_summary', array('summary' => Stock_presenter::summarize($items)), TRUE),
			'movements' => $this->load->view('stok/_movements', $this->_moves($store_id), TRUE),
		));
	}
}

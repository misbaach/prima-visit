<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * @property Master_model           $master_model
 * @property Tester_condition_model $tester_condition_model
 * @property Stock_request_model    $stock_request_model
 * @property Stock_recap_model      $stock_recap_model
 */
class Stok extends MY_Controller {

	const FILTER_STATUSES = array('perhatian', 'Aman', 'Menipis', 'Habis', 'Belum diisi', 'Baik', 'Kurang baik', 'Belum dicek');
	const LEGACY_STATUSES = array('Menipis' => 'perhatian', 'Habis' => 'perhatian', 'Kurang baik' => 'perhatian', 'Belum diisi' => '');
	const BATCH_TITLES = array('Penambahan Manual' => 'Barang Masuk', 'Stok Opname' => 'Stok Opname');
	const BATCH_RULES = array(
		'store_id'   => array('Toko', 'required|is_natural_no_zero'),
		'jenis'      => array('Jenis', 'required|in_list[Penambahan Manual,Stok Opname]'),
		'catatan'    => array('Catatan', 'trim|max_length[200]'),
		'request_id' => array('Surat permohonan', 'is_natural'),
	);
	const RECAP_FIELDS = array('Stok Awal', 'Masuk', 'Terjual', 'Penyesuaian Opname', 'Stok Akhir');
	const STOCK_EXPORT_HEADER = array('Toko', 'Kota', 'Retailer', 'Kode Barang', 'Produk', 'Satuan', 'Stok', 'Batas Minimum', 'Status');
	const MOVES_EXPORT_HEADER = array('Waktu', 'Toko', 'Kota', 'Kode Barang', 'Produk', 'Jenis', 'Masuk', 'Keluar', 'Rujukan', 'Dicatat Oleh', 'Catatan');
	const RECAP_MONTHS = 24;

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

	public function simpan()
	{
		$this->require_perm('stok.manage');
		$this->require_post();
		if ( ! $this->validate($this->_adjust_rules())) return;
		$change = $this->input->post(array('store_id', 'produk_id', 'jenis', 'jumlah', 'catatan'));
		$result = $this->stock_model->adjust($change, $this->user['id']);
		$this->json_ok($this->_adjust_message($result, $change['jenis']), $this->_fragments($change['store_id'], $change['produk_id']));
	}

	public function riwayat()
	{
		$this->require_perm('stok.view');
		$store_id = (int) $this->input->get('toko');
		if ( ! isset($this->_allowed_stores()[$store_id])) return $this->json_error('Toko tidak ditemukan.', array(), 404);
		$moves = $this->_moves($store_id, (int) $this->input->get('sebelum'));
		$this->json_ok('', array('html' => $this->load->view('stok/_movement_rows', $moves, TRUE), 'more' => $moves['more']));
	}

	/** @return array movements (maks. MOVES_PAGE), more (masih ada yang lebih lama), store_id */
	protected function _moves($store_id, $before = 0)
	{
		$rows = $this->stock_model->movements($store_id, Stock_model::MOVES_PAGE + 1, $before);
		return array('movements' => array_slice($rows, 0, Stock_model::MOVES_PAGE), 'more' => count($rows) > Stock_model::MOVES_PAGE, 'store_id' => (int) $store_id);
	}

	public function masuk()
	{
		$this->_batch_page(Stock_model::INBOUND);
	}

	public function opname()
	{
		$this->_batch_page(Stock_model::STOCK_TAKE);
	}

	public function simpan_massal()
	{
		$this->require_perm('stok.manage');
		$this->require_post();
		if ( ! $this->validate(self::BATCH_RULES)) return;
		$batch  = $this->input->post(array('store_id', 'jenis', 'catatan', 'request_id')) + array('lines' => (array) $this->input->post('jumlah'));
		$result = $this->stock_model->adjust_many($batch, $this->user['id']);
		$this->json_ok($this->_batch_message($result, $batch['jenis']), array('redirect' => site_url('stok').'?toko='.(int) $batch['store_id'].'&jenis=Jual'));
	}

	public function rekap()
	{
		$this->require_perm('stok.view');
		$this->load->model('stock_recap_model');
		$f      = $this->_recap_filter();
		$stores = $this->_allowed_stores();
		$data   = $this->stock_recap_model->recap($f, array_keys($stores));
		$this->render('stok/rekap', $data + array('f' => $f) + $this->_recap_options($stores, $f), array('title' => 'Rekap Stok', 'active' => 'stok',
			'breadcrumbs' => array('Stok Toko' => 'stok', 'Rekap Stok' => NULL)));
	}

	public function rekap_export()
	{
		$this->require_perm('stok.view');
		$this->load->model('stock_recap_model');
		$f    = $this->_recap_filter();
		$data = $this->stock_recap_model->recap($f, array_keys($this->_allowed_stores()));
		$rows = array_map(function ($r) use ($f) { return $this->_recap_row($r, $f['group']); }, $data['rows']);
		$rows[] = $this->_recap_row(array('label' => 'Total', 'sub' => '') + $data['total'], $f['group']);
		$this->xlsx('rekap_stok_'.$f['group'].'_'.$f['bulan'], $this->_recap_header($f['group']), $rows, 'Rekap Stok');
	}

	/** Stok Produk Jual saat ini per toko & produk — mengikuti filter kota/toko/produk halaman Rekap */
	public function stok_export()
	{
		$this->require_perm('stok.view');
		$f = $this->_recap_filter();
		$rows = array_map(array($this, '_stock_row'), $this->stock_model->stock_table($this->_export_store_ids($f), $f['produk']));
		$this->xlsx('stok_'.date('Y-m-d'), self::STOCK_EXPORT_HEADER, $rows, 'Stok Toko');
	}

	/** Riwayat pergerakan stok bulan yang dipilih di Rekap (ekspor bertahap) */
	public function riwayat_export()
	{
		$this->require_perm('stok.view');
		$f = $this->_recap_filter();
		$q = array('stores' => $this->_export_store_ids($f), 'dari' => $f['bulan'].'-01', 'sampai' => date('Y-m-t', strtotime($f['bulan'].'-01')), 'produk' => $f['produk']);
		$after = NULL;   // lanjut dari baris terakhir (bukan OFFSET)
		$this->stream_xlsx(array('file' => 'riwayat_stok_'.$f['bulan'], 'header' => self::MOVES_EXPORT_HEADER, 'title' => 'Riwayat Stok', 'total' => $this->stock_model->movement_count($q)), function ($limit) use ($q, &$after) {
			$rows  = $this->stock_model->movement_page($q, $limit, $after);
			$after = $rows ? array(end($rows)['waktu'], end($rows)['id']) : $after;
			return array_map(array($this, '_move_row'), $rows);
		});
	}

	/** Toko dalam wilayah, disaring kota / toko dari filter Rekap */
	protected function _export_store_ids(array $f)
	{
		$stores = array_filter($this->_allowed_stores(), function ($s) use ($f) {
			return ( ! $f['kota'] || (int) $s['kota_id'] === $f['kota']) && ( ! $f['toko'] || (int) $s['id'] === $f['toko']);
		});
		return array_keys($stores);
	}

	protected function _stock_row(array $s)
	{
		$status = (int) $s['stok'] <= 0 ? 'Habis' : ((int) $s['stok'] <= (int) $s['minimum'] ? 'Menipis' : 'Aman');
		return array($s['nama_toko'], $s['nama_kota'], $s['nama_retailer'], $s['kode_barang'], $s['nama_produk'], $s['satuan'], (int) $s['stok'], (int) $s['minimum'], $status);
	}

	protected function _move_row(array $m)
	{
		$in  = $m['jenis_pergerakan'] === 'Masuk';
		$ref = $m['sumber'] === 'LogBook' ? 'LogBook #'.$m['referensi_id'] : ($m['surat_nomor'] ? 'Surat '.$m['surat_nomor'] : '');
		return array(substr($m['waktu'], 0, 16), $m['nama_toko'], $m['nama_kota'], $m['kode_barang'], $m['nama_produk'], Stock_model::MOVEMENT_LABELS[$m['sumber']],
			$in ? (int) $m['jumlah'] : '', $in ? '' : (int) $m['jumlah'], $ref, $m['oleh'], (string) $m['catatan']);
	}

	public function kondisi_tester()
	{
		$this->require_perm('stok.kondisi_tester');
		$this->require_post();
		if ( ! $this->validate($this->_tester_rules())) return;
		$record = array('store_id' => $this->_tester_store_id()) + $this->input->post(array('produk_id', 'isi', 'wadah', 'kualitas', 'catatan'));
		$result = $this->tester_condition_model->save($record, $this->user['id']);
		$this->json_ok($this->_tester_message($result), $this->_fragments($record['store_id'], $record['produk_id']));
	}

	protected function _batch_page($jenis)
	{
		$this->require_perm('stok.manage');
		$stores = $this->_allowed_stores();
		if ( ! $stores) show_404();
		$store_id = isset($stores[(int) $this->input->get('toko')]) ? (int) $this->input->get('toko') : (int) key($stores);
		$title    = self::BATCH_TITLES[$jenis];
		$this->render('stok/massal', $this->_batch_data($jenis, $stores, $store_id), array('title' => $title.' — '.$stores[$store_id]['nama_toko'], 'active' => 'stok',
			'breadcrumbs' => array('Stok Toko' => 'stok?toko='.$store_id.'&jenis=Jual', $title => NULL)));
	}

	protected function _batch_data($jenis, array $stores, $store_id)
	{
		$this->load->model('stock_request_model');
		$letters = $jenis === Stock_model::INBOUND ? $this->stock_request_model->receivable($store_id) : array();
		$pick    = (int) $this->input->get('surat');
		return array('jenis' => $jenis, 'judul' => self::BATCH_TITLES[$jenis], 'stores' => $stores, 'store' => $stores[$store_id],
			'items' => $this->stock_model->store_items($store_id, array(Stock_model::STOCKED_TYPE)), 'surat' => $letters,
			'pilih_surat' => in_array($pick, array_column($letters, 'id'), TRUE) ? $pick : 0);
	}

	protected function _batch_message(array $result, $jenis)
	{
		if ($jenis === Stock_model::INBOUND){
			return 'Barang masuk di '.$result['toko'].' tercatat: '.$result['produk'].' produk, '.number_format($result['masuk'], 0, ',', '.').' unit.'.($result['surat'] ? ' Surat '.$result['surat'].' ditandai sudah diterima.' : '');
		}
		$fixed = $result['disesuaikan'] ? $result['disesuaikan'].' produk disesuaikan dengan hasil hitung' : 'semua sesuai, tidak ada selisih';
		return 'Stok opname '.$result['produk'].' produk di '.$result['toko'].' tersimpan — '.$fixed.'.';
	}

	protected function _recap_filter()
	{
		$this->load->model('stock_recap_model');   // GROUPS — juga dipakai ekspor stok/riwayat
		$bulan = (string) $this->input->get('bulan');
		$group = (string) $this->input->get('per');
		$valid = preg_match('/^\d{4}-\d{2}$/', $bulan) && $bulan <= date('Y-m') && $bulan >= date('Y-m', strtotime('first day of -'.(self::RECAP_MONTHS - 1).' months'));
		return array('bulan' => $valid ? $bulan : date('Y-m'), 'group' => isset(Stock_recap_model::GROUPS[$group]) ? $group : 'toko',
			'kota' => (int) $this->input->get('kota'), 'toko' => (int) $this->input->get('toko'), 'produk' => (int) $this->input->get('produk'));
	}

	protected function _recap_options(array $stores, array $f)
	{
		$months = array();
		for ($i = 0; $i < self::RECAP_MONTHS; $i++) $months[] = date('Y-m', strtotime('first day of -'.$i.' months'));
		$cities = array_unique(array_column($stores, 'nama_kota', 'kota_id'));
		$in_city = $f['kota'] ? array_filter($stores, function ($s) use ($f) { return (int) $s['kota_id'] === $f['kota']; }) : $stores;
		return array('months_opt' => $months, 'cities' => $cities, 'stores' => $in_city, 'products' => $this->master_model->products(Stock_model::STOCKED_TYPE));
	}

	protected function _recap_header($group)
	{
		$first = array('toko' => array('Toko', 'Kota'), 'produk' => array('Produk', 'Kode · Satuan'), 'kota' => array('Kota'), 'bulan' => array('Bulan'))[$group];
		return array_merge($first, self::RECAP_FIELDS);
	}

	protected function _recap_row(array $r, $group)
	{
		$first = in_array($group, array('toko', 'produk'), TRUE) ? array($r['label'], $r['sub']) : array($r['label']);
		return array_merge($first, array_map('intval', array($r['awal'], $r['masuk'], $r['terjual'], $r['opname'], $r['akhir'])));
	}

	protected function _store_page(array $stores)
	{
		$store_id = $this->_selected_store_id($stores);
		$items    = $this->stock_model->sort_by_attention($this->stock_model->store_items($store_id));
		$tab      = $this->is_role('ba') && $this->_can_tester() ? 'Tester' : 'Jual'; 
		return array_merge(
			$this->_stock_data($stores, $store_id, $items),
			$this->_form_data(),
			array('jenis_default' => $tab, 'filter' => $this->_list_filter($tab))
		);
	}

	protected function _stock_data(array $stores, $store_id, array $items)
	{
		return array(
			'stores'    => $stores,
			'store'     => $stores[$store_id],
			'items'     => $items,
			'summary'   => $this->stock_model->summarize($items),
			'moves'     => $this->_moves($store_id),
			'others'    => $this->stock_model->low_stock(array_diff(array_keys($stores), array($store_id)), 8),
		);
	}

	protected function _form_data()
	{
		return $this->_row_options();
	}

	protected function _row_options()
	{
		return array(
			'can_adjust'     => $this->can('stok.manage'),
			'can_tester'     => $this->_can_tester(),
			'tester_options' => Tester_condition_model::OPTIONS,
		);
	}

	protected function _selected_store_id(array $stores)
	{
		$store_id = (int) $this->input->get('toko');
		if ($this->is_role('ba')) return $this->_ba_store_id($stores, $store_id);
		if ( ! isset($stores[$store_id]) && $this->is_role('tl')) $store_id = $this->_tl_visit_store();
		return isset($stores[$store_id]) ? $store_id : (int) key($stores);
	}

	protected function _tl_visit_store()
	{
		$this->load->model('tl_visit_model');
		return $this->tl_visit_model->today_store_id($this->user['id']);
	}

	protected function _ba_store_id(array $stores, $store_id)
	{
		if (isset($stores[$store_id])) $this->visit_model->remember_store($this->user['id'], $store_id);
		else $store_id = $this->visit_model->active_store_id($this->user['id']);
		return isset($stores[$store_id]) ? $store_id : (int) key($stores);
	}

	protected function _list_filter($default_tab)
	{
		$jenis  = $this->input->get('jenis');
		$status = $this->input->get('status');
		return array(
			'jenis'  => in_array($jenis, array('Tester', 'Jual'), TRUE) ? $jenis : $default_tab,
			'status' => in_array($status, self::FILTER_STATUSES, TRUE) ? self::LEGACY_STATUSES[$status] ?? $status : ($this->input->get('perhatian') === '1' ? 'perhatian' : ''),
			'q'      => mb_substr(trim((string) $this->input->get('q')), 0, 60),
		);
	}

	protected function _allowed_stores()
	{
		if ( ! $this->is_role('ba')){
			return $this->master_model->stores(TRUE);
		}
		return $this->user['kota_id'] ? $this->master_model->stores(TRUE, $this->user['kota_id']) : array();
	}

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
		if ($jenis === Stock_model::STOCK_TAKE){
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
		foreach ($labels as $aspect => $label){
			$rules[$aspect] = array($label, 'required|in_list['.implode(',', array_keys(Tester_condition_model::OPTIONS[$aspect])).']');
		}
		$rules['catatan']  = array('Catatan', 'trim|max_length[255]');
		$rules['store_id'] = array('Toko', 'required|is_natural_no_zero');
		return $rules;
	}

	protected function _tester_store_id()
	{
		$store_id = (int) $this->input->post('store_id');
		if ($this->is_role('ba') && ! isset($this->_allowed_stores()[$store_id])){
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
			'summary'   => $this->load->view('stok/_summary', array('summary' => $this->stock_model->summarize($items)), TRUE),
			'movements' => $this->load->view('stok/_movements', $this->_moves($store_id), TRUE),
		));
	}

	protected function _can_tester()
	{
		return $this->can('stok.kondisi_tester');
	}
}

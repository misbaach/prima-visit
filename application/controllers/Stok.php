<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * @property Master_model           $master_model
 * @property Tester_condition_model $tester_condition_model
 * @property Stock_request_model    $stock_request_model
 * @property Stock_recap_model      $stock_recap_model
 * @property Stock_discrepancy_model $stock_discrepancy_model
 * @property Photo_upload           $photo_upload
 */
class Stok extends MY_Controller {

	const FILTER_STATUSES = array('perhatian', 'Aman', 'Menipis', 'Habis', 'Belum diisi', 'Baik', 'Kurang baik', 'Belum dicek');
	const LEGACY_STATUSES = array('Menipis' => 'perhatian', 'Habis' => 'perhatian', 'Kurang baik' => 'perhatian', 'Belum diisi' => '');
	const ADJUST_TITLE = 'Penyesuaian Stok';
	/** Halaman isian banyak produk: penyesuaian Admin (Produk Jual & Sample, migrasi 048) / stok opname BA (Produk Jual saja, migrasi 049) */
	const BATCH_PAGES = array(
		'penyesuaian' => array('title' => self::ADJUST_TITLE, 'perm' => 'stok.manage', 'types' => array('Jual', 'Sample')),
		'opname'      => array('title' => 'Stok Opname', 'perm' => 'stok.opname', 'types' => array('Jual')),
	);
	const OPNAME_RULES = array(
		'store_id' => array('Toko', 'required|is_natural_no_zero'),
		'catatan'  => array('Catatan', 'trim|max_length[200]'),
	);
	const REASON_RULE  = 'trim|required|min_length[5]|max_length[200]';
	const BATCH_RULES = array(
		'store_id'   => array('Toko', 'required|is_natural_no_zero'),
		'catatan'    => array('Alasan penyesuaian', self::REASON_RULE),
	);
	const RECAP_FIELDS = array('Stok Awal', 'Masuk', 'Terjual', 'Penyesuaian', 'Stok Akhir');
	const STOCK_EXPORT_HEADER = array('Toko', 'Kota', 'Retailer', 'Jenis', 'Kode Barang', 'Produk', 'Satuan', 'Stok', 'Batas Minimum', 'Status');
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
		$change = array('jenis' => Stock_model::ADJUST) + $this->input->post(array('store_id', 'produk_id', 'jumlah', 'catatan'));
		$result = $this->stock_model->adjust($change, $this->user['id']);
		$this->json_ok($this->_adjust_message($result), $this->_fragments($change['store_id'], $change['produk_id']));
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

	/** Penyesuaian stok Admin (migrasi 048): isi stok sebenarnya Produk Jual & Sample sekaligus, alasan wajib */
	public function penyesuaian()
	{
		$this->_batch_page('penyesuaian');
	}

	/** Alamat lama Barang masuk → Penyesuaian stok */
	public function masuk()
	{
		redirect('stok/penyesuaian'.($this->input->get('toko') ? '?toko='.(int) $this->input->get('toko') : ''));
	}

	/** Stok opname Produk Jual oleh BA (migrasi 049) di toko aktif kotanya; Admin (tanpa izin opname) → Penyesuaian stok */
	public function opname()
	{
		if ( ! $this->can('stok.opname') && $this->can('stok.manage')) return $this->masuk();
		$this->_batch_page('opname');
	}

	/** Simpan stok opname BA: hasil hitung fisik Produk Jual → selisih tercatat "Stok opname" */
	public function simpan_opname()
	{
		$this->require_perm('stok.opname');
		$this->require_post();
		if ( ! $this->validate(self::OPNAME_RULES)) return;
		if ( ! isset($this->_allowed_stores()[(int) $this->input->post('store_id')])) return $this->json_error('Stok opname hanya untuk toko aktif di kotamu.', array(), 409);
		$lines  = (array) $this->input->post('jumlah');
		$batch  = array('jenis' => Stock_model::STOCK_TAKE, 'types' => array('Jual'), 'lines' => $lines)
			+ $this->input->post(array('store_id', 'catatan'));
		$batch['meta'] = $this->_shortage_meta((int) $batch['store_id'], $lines);   // selisih kurang: alasan + foto (migrasi 067)
		$result = $this->photo_upload->rollback_on_failure(array_column($batch['meta'], 'foto'), function () use ($batch) {
			return $this->stock_model->adjust_many($batch, $this->user['id']);
		});
		$this->json_ok($this->_opname_message($result), array('redirect' => site_url('stok').'?toko='.(int) $batch['store_id'].'&jenis=Jual'));
	}

	/** Produk yang fisiknya kurang dari sistem: alasan wajib, Rusak / Kedaluwarsa wajib foto. @return array produk_id => alasan, foto */
	protected function _shortage_meta($store_id, array $lines)
	{
		$this->load->model('stock_discrepancy_model');
		$this->load->library('photo_upload');
		$short  = $this->stock_discrepancy_model->shortages($store_id, $lines, array('Jual'));   // opname BA: Produk Jual saja
		$alasan = Stock_discrepancy_model::reasons($short, (array) $this->input->post('alasan'), function ($id) {
			return (bool) $this->photo_upload->posted('foto_'.$id);
		});
		return $this->_shortage_photos($alasan);
	}

	/** Simpan foto bukti; bila satu gagal, foto yang sudah tersimpan dihapus lagi */
	protected function _shortage_photos(array $alasan)
	{
		$meta = array();
		try{
			foreach ($alasan as $id => $a){
				$file = in_array($a, Stock_discrepancy_model::NEED_PHOTO, TRUE) ? $this->photo_upload->posted('foto_'.$id) : NULL;
				$save = function () use ($file) { return $this->photo_upload->save($file, 'stok', 'Foto bukti selisih'); };
				$foto = $file ? $this->_for_field('foto_'.$id, $save) : NULL;
				$meta[$id] = array('alasan' => $a, 'foto' => $foto);
			}
		}
		catch (Throwable $e){
			array_map(array($this->photo_upload, 'delete'), array_filter(array_column($meta, 'foto')));
			throw $e;
		}
		return $meta;
	}

	/** Selisih kurang stok opname BA yang perlu dicek fisiknya (TL wilayahnya; kota tanpa TL: MR; Admin) — migrasi 067 */
	public function selisih()
	{
		$this->require_perm('stok.verifikasi_selisih');
		$this->load->model('stock_discrepancy_model');
		$m      = $this->stock_discrepancy_model;
		$status = (string) $this->input->get('status');
		$known  = in_array($status, Stock_discrepancy_model::VERDICTS, TRUE) ? $status : Stock_discrepancy_model::PENDING;
		$f      = array('status' => $status === 'semua' ? '' : $known, 'toko' => (int) $this->input->get('toko'));
		$total  = $m->filtered_total($f);
		$paging = $this->paginate($total, Stock_discrepancy_model::PER_PAGE);
		$data   = array('rows' => $m->search($f, $paging['offset']), 'f' => $f, 'total' => $total, 'pending' => $m->count_pending());
		$this->render('stok/selisih', $data + $paging, array('title' => 'Selisih Stok Opname', 'active' => 'selisih'));
	}

	public function verifikasi_selisih()
	{
		$this->require_perm('stok.verifikasi_selisih');
		$this->require_post();
		$this->load->model('stock_discrepancy_model');
		$input = $this->input->post(array('hasil', 'catatan'));
		$row   = $this->stock_discrepancy_model->verify((int) $this->input->post('id'), $input, $this->user['id']);
		$this->json_ok('Selisih '.nama_ringkas($row['nama_produk']).' di '.$row['nama_toko'].' ditandai '.$row['status'].'.');
	}

	public function foto_selisih($id = 0)
	{
		$this->require_perm('stok.verifikasi_selisih');
		$this->load->model('stock_discrepancy_model');
		$this->load->library('photo_upload');
		$file = $this->photo_upload->path($this->stock_discrepancy_model->photo_of($id));
		if ( ! $file) return $this->_not_found();
		$this->photo_upload->send($file);
	}

	protected function _batch_page($mode)
	{
		$page = self::BATCH_PAGES[$mode];
		$this->require_perm($page['perm']);
		$stores = $this->_allowed_stores();
		if ( ! $stores) show_404();
		$store_id = $this->_selected_store_id($stores);
		$this->render('stok/massal', array('mode' => $mode, 'stores' => $stores, 'store' => $stores[$store_id], 'items' => $this->stock_model->store_items($store_id, $page['types'])),
			array('title' => $page['title'].' — '.$stores[$store_id]['nama_toko'], 'active' => 'stok', 'breadcrumbs' => array('Stok Toko' => 'stok?toko='.$store_id.'&jenis=Jual', $page['title'] => NULL)));
	}

	protected function _opname_message(array $result)
	{
		$fixed = $result['disesuaikan'] ? $result['disesuaikan'].' produk ada selisih dan disesuaikan' : 'semua sesuai dengan sistem';
		return 'Stok opname '.$result['produk'].' produk di '.$result['toko'].' tersimpan — '.$fixed.'.';
	}

	public function simpan_massal()
	{
		$this->require_perm('stok.manage');
		$this->require_post();
		if ( ! $this->validate(self::BATCH_RULES)) return;
		$batch  = array('jenis' => Stock_model::ADJUST) + $this->input->post(array('store_id', 'catatan')) + array('lines' => (array) $this->input->post('jumlah'));
		$result = $this->stock_model->adjust_many($batch, $this->user['id']);
		$this->json_ok($this->_batch_message($result), array('redirect' => site_url('stok').'?toko='.(int) $batch['store_id'].'&jenis=Jual'));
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

	/** Stok Produk Jual & Sample saat ini per toko & produk — mengikuti filter kota/toko/produk halaman Rekap */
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
		return array($s['nama_toko'], $s['nama_kota'], $s['nama_retailer'], $s['jenis'] === 'Jual' ? 'Produk Jual' : $s['jenis'], $s['kode_barang'], $s['nama_produk'], $s['satuan'], (int) $s['stok'], (int) $s['minimum'], $status);
	}

	protected function _move_row(array $m)
	{
		$in  = $m['jenis_pergerakan'] === 'Masuk';
		$ref = $m['sumber'] === 'LogBook' ? 'LogBook #'.$m['referensi_id'] : ($m['surat_nomor'] ? 'Surat '.$m['surat_nomor'] : '');
		return array(substr($m['waktu'], 0, 16), $m['nama_toko'], $m['nama_kota'], $m['kode_barang'], $m['nama_produk'], Stock_model::movement_label($m['sumber'], $m['jenis']),
			$in ? (int) $m['jumlah'] : '', $in ? '' : (int) $m['jumlah'], $ref, $m['oleh'], (string) $m['catatan']);
	}

	public function kondisi_tester()
	{
		$this->require_perm('stok.kondisi_tester');
		$this->require_post();
		if ( ! $this->validate($this->_tester_rules())) return;
		$record = array('store_id' => $this->_tester_store_id()) + $this->input->post(array('produk_id', 'isi', 'wadah', 'kualitas', 'catatan'));
		$result = $this->tester_condition_model->save($record, $this->user['id'], $this->is_role('ba') ? 'Cek' : Stock_model::ADJUST);
		$this->json_ok($this->_tester_message($result), $this->_fragments($record['store_id'], $record['produk_id']));
	}

	protected function _batch_message(array $result)
	{
		$fixed = $result['disesuaikan'] ? $result['disesuaikan'].' produk disesuaikan' : 'semua sudah sesuai, tidak ada yang berubah';
		return 'Penyesuaian stok '.$result['produk'].' produk di '.$result['toko'].' tersimpan — '.$fixed.'.';
	}

	protected function _recap_filter()
	{
		$this->load->model('stock_recap_model');   // GROUPS — juga dipakai ekspor stok/riwayat
		$bulan = input_str($this->input->get('bulan'));
		$group = input_str($this->input->get('per'));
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
			'restock'   => $this->can('permohonan.create') ? array('Jual' => count(Stock_model::restock($items, 'Jual')), 'Sample' => count(Stock_model::restock($items, 'Sample'))) : array(),   // tombol "Ajukan surat" (BA)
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
			'tester_adjust'  => ! $this->is_role('ba'),   // Admin: kondisi tester = penyesuaian, alasan wajib
			'can_opname'     => $this->can('stok.opname'),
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
			'jenis'  => in_array($jenis, array('Tester', 'Jual', 'Sample'), TRUE) ? $jenis : $default_tab,
			'status' => in_array($status, self::FILTER_STATUSES, TRUE) ? self::LEGACY_STATUSES[$status] ?? $status : ($this->input->get('perhatian') === '1' ? 'perhatian' : ''),
			'q'      => mb_substr(trim(input_str($this->input->get('q'))), 0, 60),
		);
	}

	protected function _allowed_stores()
	{
		if ( ! $this->is_role('ba')){
			return $this->master_model->stores(TRUE);
		}
		$this->load->model('daily_store_model');
		return $this->daily_store_model->stores_for($this->user);   // toko aktif yang ditugaskan ke BA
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
		$rules['catatan']  = $this->is_role('ba') ? array('Catatan', 'trim|max_length[255]') : array('Alasan penyesuaian', 'trim|required|min_length[5]|max_length[255]');   // Admin: penyesuaian (migrasi 048)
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

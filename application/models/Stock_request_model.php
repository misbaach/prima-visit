<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * @property Request_approval_model $request_approval_model
 * @property Master_model           $master_model
 * @property Tester_condition_model $tester_condition_model
 */
class Stock_request_model extends MY_Model {

	const MAX_ITEMS = 50;
	const MAX_QTY   = 9999;
	const STATUSES = array('Menunggu', 'Disetujui', 'Ditolak');
	/** Lampiran wajib: field → judul. Surat manual bila ada Produk Jual; satu foto kondisi bila ada Sample (surat lama: juga Tester) */
	const ATTACHMENTS = array('lampiran_surat' => 'Foto surat permohonan manual', 'lampiran_kondisi' => 'Foto kondisi sample');
	const ATTACHMENT_KINDS = array('surat' => 'lampiran_surat', 'kondisi' => 'lampiran_kondisi');
	/** Alasan per item Tester (migrasi 041); selain "Baru" wajib foto wadah tester lamanya (field foto_item_<indeks baris>) */
	const TESTER_REASONS = array('Habis' => 'Tester lama habis', 'Rusak' => 'Tester lama rusak', 'Baru' => 'Belum pernah ada di toko');
	const ITEM_PHOTO = 'foto_item_';

	public function __construct()
	{
		parent::__construct();
		$this->load->model('request_approval_model');
	}

	public static function store_location($alamat, $kota)
	{
		$alamat = trim((string) $alamat);
		if ($alamat === '') return (string) $kota;
		return $kota !== '' && mb_stripos($alamat, $kota) === FALSE ? $alamat.', '.$kota : $alamat;
	}

	public function product_options()
	{
		$this->load->model('master_model');
		$options = array('Tester' => array(), 'Sample' => array(), 'Jual' => array());
		foreach ($this->master_model->products(NULL, TRUE) as $p){
			$options[$p['jenis']][] = array('id' => (int) $p['id'], 'kode' => $p['jenis'] === 'Jual' ? $p['kode_barang'] : '', 'nama' => $p['nama_produk'], 'satuan' => $p['satuan']);
		}
		return $options;
	}

	/**
	 * @param array $ba     
	 * @param array $letter 
	 * @param array $items  
	 * @return int
	 */
	public function create(array $ba, array $letter, array $items)
	{
		if (empty($ba['tanda_tangan_url'])) throw new Domain_exception('Buat tanda tangan Anda terlebih dahulu — tanda tangan pemohon wajib ada di surat.');
		$store = $this->_store_of_ba($letter['store_id'], $ba);
		$files = $this->_attachments_of($letter, $lines = $this->_clean_items($items));
		$lines['items'] = $this->_tester_lines($lines['items'], $store['id'], $letter);
		return $this->_transaction(function () use ($ba, $store, $letter, $lines, $files) {
			$id = $this->_insert_request($ba, $store, $files + array('keperluan' => $letter['keperluan'], 'jalur' => $lines['jual'] ? 'jual' : 'standar',
				'tahap' => $this->request_approval_model->first_step($store['kota_id'])));
			$this->db->insert_batch('stock_request_items', array_map(function ($row) use ($id) { return $row + array('request_id' => $id); }, array_values($lines['items'])));
			return $id;
		}, 'Gagal menyimpan surat permohonan.');
	}

	protected function _store_of_ba($store_id, array $ba)
	{
		$store = $this->db->select('s.*, c.kode_kota')->from('stores s')->join('cities c', 'c.id = s.kota_id')
			->where('s.id', (int) $store_id)->where('s.status_aktif', 1)->get()->row_array();
		if ( ! $store || (int) $store['kota_id'] !== (int) $ba['kota_id']){
			throw new Domain_exception('Toko tidak ditemukan atau tidak berada di kota tugas Anda.');
		}
		return $store;
	}

	/**
	 * Lampiran yang wajib untuk daftar produk ini (field => judul): surat manual, foto kondisi sample, foto wadah tester lama per item; juga memvalidasi produknya
	 * @param array $items items[] dari form
	 */
	public function attachment_needs(array $items)
	{
		$lines = $this->_clean_items($items);
		$needs = array_intersect_key(self::ATTACHMENTS, array_filter(array('lampiran_surat' => $lines['jual'], 'lampiran_kondisi' => $lines['sample'])));
		foreach ($lines['items'] as $line) if ($line['alasan'] && $line['alasan'] !== 'Baru') $needs[self::ITEM_PHOTO.$line['index']] = 'Foto tester lama '.$line['nama'];
		return $needs;
	}

	/** Path foto lampiran yang wajib (sudah disimpan controller); yang tidak wajib diabaikan */
	protected function _attachments_of(array $letter, array $lines)
	{
		$files = array();
		foreach (array('lampiran_surat' => $lines['jual'], 'lampiran_kondisi' => $lines['sample']) as $field => $needed){
			if ( ! $needed) continue;
			if (empty($letter[$field])) throw new Domain_exception(self::ATTACHMENTS[$field].' wajib dilampirkan.', array($field => self::ATTACHMENTS[$field].' wajib dilampirkan.'));
			$files[$field] = $letter[$field];
		}
		return $files;
	}

	/**
	 * Item Tester: foto wadah lama (sudah disimpan controller) wajib kecuali "Baru" — dan "Baru" hanya bila toko memang belum
	 * pernah punya tester itu (belum ada catatan kondisi / surat lain yang disetujui)
	 */
	protected function _tester_lines(array $items, $store_id, array $letter)
	{
		foreach ($items as $id => $line){
			if ($line['alasan'] === 'Baru' && $this->_store_had_tester($store_id, $id)){
				throw new Domain_exception('Toko ini sudah pernah punya tester '.$line['nama'].' — pilih alasan Habis atau Rusak dan foto wadah lamanya.', array('items['.$line['index'].'][alasan]' => 'Toko ini sudah pernah punya tester ini.'));
			}
			$photo = self::ITEM_PHOTO.$line['index'];
			$items[$id]['foto'] = $line['alasan'] && $line['alasan'] !== 'Baru' && ! empty($letter[$photo]) ? $letter[$photo] : NULL;
			unset($items[$id]['index'], $items[$id]['nama']);
		}
		return $items;
	}

	protected function _store_had_tester($store_id, $produk_id)
	{
		$where = array('store_id' => (int) $store_id, 'produk_id' => (int) $produk_id);
		if ($this->db->where($where)->count_all_results('tester_conditions')) return TRUE;
		return $this->db->from('stock_requests r')->join('stock_request_items i', 'i.request_id = r.id')
			->where(array('r.store_id' => (int) $store_id, 'i.produk_id' => (int) $produk_id, 'r.status' => 'Disetujui'))->count_all_results() > 0;
	}

	/** Lampiran yang ada pada surat → [jenis, judul, url] (+ foto wadah tester lama per item); surat lama tanpa lampiran → array kosong */
	public static function attachments(array $request)
	{
		$list = array();
		foreach (self::ATTACHMENT_KINDS as $kind => $field){
			if ( ! empty($request[$field])) $list[] = array('jenis' => $kind, 'judul' => self::ATTACHMENTS[$field], 'url' => site_url('permohonan/lampiran/'.$request['id'].'/'.$kind));
		}
		foreach (isset($request['items']) ? $request['items'] : array() as $i){
			if ( ! empty($i['foto'])) $list[] = array('jenis' => 'tester'.$i['id'], 'judul' => 'Foto tester lama '.$i['nama_produk'], 'url' => site_url('permohonan/lampiran/'.$request['id'].'/tester'.$i['id']));
		}
		return $list;
	}

	/** Path file lampiran: surat / kondisi, atau tester<id item> (foto wadah tester lama) */
	public function attachment_path($request_id, $kind)
	{
		if (isset(self::ATTACHMENT_KINDS[$kind])) return $this->db->select(self::ATTACHMENT_KINDS[$kind].' AS f')->where('id', (int) $request_id)->get('stock_requests')->row('f');
		if ( ! preg_match('/^tester(\d+)$/', (string) $kind, $m)) return NULL;
		return $this->db->select('foto')->where(array('id' => (int) $m[1], 'request_id' => (int) $request_id))->get('stock_request_items')->row('foto');
	}

	/**
	 * @return array
	 */
	protected function _clean_items(array $items)
	{
		$this->load->model('master_model');
		$products = $this->master_model->products(NULL, TRUE);
		$lines    = array('items' => array(), 'jual' => FALSE, 'sample' => FALSE);
		foreach ($items as $index => $item){
			$line = $this->_clean_item((array) $item, $products);
			if ( ! $line) continue;
			if (($jenis = $products[$line['produk_id']]['jenis']) !== 'Tester') $lines[$jenis === 'Jual' ? 'jual' : 'sample'] = TRUE;
			$lines['items'] = $this->_merge_item($lines['items'], $line + array('index' => (int) $index));
		}
		$this->_validate_item_count(count($lines['items']));
		return $lines;
	}

	protected function _clean_item(array $item, array $products)
	{
		$produk_id = isset($item['produk_id']) ? (int) $item['produk_id'] : 0;
		$qty       = isset($item['jumlah']) ? trim((string) $item['jumlah']) : '';
		$note      = isset($item['catatan']) ? trim((string) $item['catatan']) : '';
		if ( ! $produk_id) return NULL;
		if ( ! isset($products[$produk_id])) throw new Domain_exception('Produk tidak ditemukan atau nonaktif. Muat ulang halaman lalu coba lagi.');
		if ( ! ctype_digit($qty) || (int) $qty < 1 || (int) $qty > self::MAX_QTY) throw new Domain_exception('Jumlah '.$products[$produk_id]['nama_produk'].' harus 1–'.self::MAX_QTY.'.');
		return array('produk_id' => $produk_id, 'jumlah' => (int) $qty, 'catatan' => $note !== '' ? mb_substr($note, 0, 255) : NULL,
			'nama' => $products[$produk_id]['nama_produk'], 'alasan' => $this->_tester_reason($item, $products[$produk_id]));
	}

	protected function _tester_reason(array $item, array $product)
	{
		if ($product['jenis'] !== 'Tester') return NULL;
		$reason = isset($item['alasan']) ? (string) $item['alasan'] : '';
		if ( ! isset(self::TESTER_REASONS[$reason])) throw new Domain_exception('Pilih alasan permintaan tester '.$product['nama_produk'].'.');
		return $reason;
	}

	protected function _merge_item(array $items, array $line)
	{
		$produk_id = $line['produk_id'];
		if (isset($items[$produk_id])) $items[$produk_id]['jumlah'] += $line['jumlah'];
		else $items[$produk_id] = $line;
		return $items;
	}

	protected function _validate_item_count($count)
	{
		if ( ! $count) throw new Domain_exception('Tambahkan minimal satu produk yang diminta.');
		if ($count > self::MAX_ITEMS) throw new Domain_exception('Maksimal '.self::MAX_ITEMS.' produk per surat.');
	}

	/**
	 * @param array
	 */
	protected function _insert_request(array $ba, array $store, array $letter)
	{
		$this->db->insert('stock_requests', array(
			'ba_id' => (int) $ba['id'], 'store_id' => (int) $store['id'], 'keperluan' => trim($letter['keperluan']), 'ttd_pemohon_file' => $ba['tanda_tangan_url'],
			'lampiran_surat' => isset($letter['lampiran_surat']) ? $letter['lampiran_surat'] : NULL, 'lampiran_kondisi' => isset($letter['lampiran_kondisi']) ? $letter['lampiran_kondisi'] : NULL,
			'jalur' => $letter['jalur'], 'tanpa_tl' => (int) ($letter['tahap'] !== 'TL'), 'status' => 'Menunggu', 'tahap' => $letter['tahap'],
			'dibuat_pada' => date('Y-m-d H:i:s'),
		));
		$id = (int) $this->db->insert_id();
		$this->db->where('id', $id)->update('stock_requests', array('nomor' => sprintf('PMH/%s/%s/%04d', $store['kode_kota'], date('Y/m'), $id)));
		return $id;
	}

	/**
	 * @param array $query
	 */
	public function search(array $query)
	{
		$query = $this->_query($query);
		$this->_base($query);
		$this->db->select('r.*, u.nama_lengkap AS ba_nama, s.nama_toko, c.nama_kota, d.nama_lengkap AS pemutus')->join('users d', 'd.id = r.diputuskan_oleh', 'left');
		if ($query['actions']) $this->db->select("(r.status = 'Menunggu' AND r.tahap IN (".$this->_sql_list($query['actions']).')) AS perlu_aksi', FALSE);
		$rows   = $this->db->order_by("FIELD(r.status, 'Menunggu', 'Disetujui', 'Ditolak'), r.dibuat_pada DESC, r.id DESC", '', FALSE)->limit($query['limit'], $query['offset'])->get()->result_array();
		list($totals, $photos) = array($this->_item_totals($ids = array_column($rows, 'id')), $this->_item_photos($ids));   // foto wadah tester lama → modal lampiran
		return array_map(function ($r) use ($totals, $photos) {
			return array_merge($r, isset($totals[$r['id']]) ? $totals[$r['id']] : array('n_item' => 0, 'total_qty' => 0), array('label' => Request_approval_model::status_label($r), 'perlu_aksi' => ! empty($r['perlu_aksi']),
				'items' => isset($photos[$r['id']]) ? $photos[$r['id']] : array()));
		}, $rows);
	}

	/** Ekspor: satu baris per produk di surat (data surat diulang) — urutan & filter sama dengan daftar; + keputusan per tahap */
	public function export_rows(array $query)
	{
		$requests = $this->search($query);
		if ( ! $requests) return array();
		list($items, $decided) = $this->_export_details(array_column($requests, 'id'));
		$rows = array();
		foreach ($requests as $r){
			$surat = $r + array('keputusan' => isset($decided[$r['id']]) ? $decided[$r['id']] : array());
			foreach (isset($items[$r['id']]) ? $items[$r['id']] : array(NULL) as $it) $rows[] = array('surat' => $surat, 'item' => $it);
		}
		return $rows;
	}

	/** @return array [request_id => item[]], [request_id => tahap => keputusan] */
	protected function _export_details(array $ids)
	{
		$items = $this->_where_ids('i.request_id', $ids)->select('i.request_id, i.jumlah, i.alasan, i.catatan, p.kode_barang, p.nama_produk, p.jenis, p.satuan')
			->from('stock_request_items i')->join('products p', 'p.id = i.produk_id')->order_by("i.request_id, FIELD(p.jenis, 'Tester', 'Sample', 'Jual'), p.nama_produk", '', FALSE)->get()->result_array();
		$steps = $this->_where_ids('a.request_id', $ids)->select('a.request_id, a.tahap, a.keputusan, a.waktu, u.nama_lengkap')->from('stock_request_approvals a')
			->join('users u', 'u.id = a.user_id')->get()->result_array();
		$by_request = array();
		foreach ($items as $it) $by_request[$it['request_id']][] = $it;
		$decided = array();
		foreach ($steps as $a) $decided[$a['request_id']][$a['tahap']] = $a;
		return array($by_request, $decided);
	}

	/** @return array request_id => [id, foto, nama_produk] — hanya item yang punya foto */
	protected function _item_photos(array $ids)
	{
		if ( ! $ids) return array();
		$rows = $this->_where_ids('i.request_id', $ids)->select('i.id, i.request_id, i.foto, p.nama_produk')->from('stock_request_items i')->join('products p', 'p.id = i.produk_id')
			->where('i.foto IS NOT NULL', NULL, FALSE)->order_by('i.id')->get()->result_array();
		$by_request = array();
		foreach ($rows as $r) $by_request[$r['request_id']][] = $r;
		return $by_request;
	}

	/** Jumlah baris & qty item hanya untuk surat yang tampil (bukan dihitung untuk semua surat sebelum diurutkan) */
	protected function _item_totals(array $ids)
	{
		if ( ! $ids) return array();
		$rows = $this->db->select('request_id, COUNT(*) AS n_item, COALESCE(SUM(jumlah), 0) AS total_qty', FALSE)->where_in('request_id', array_map('intval', $ids))
			->group_by('request_id')->get('stock_request_items')->result_array();
		return array_column(array_map(function ($r) { return array('id' => $r['request_id'], 'n_item' => (int) $r['n_item'], 'total_qty' => (int) $r['total_qty']); }, $rows), NULL, 'id');
	}

	public function search_count(array $query)
	{
		$this->_base($this->_query($query));
		return $this->db->count_all_results();
	}

	public function status_counts(array $query)
	{
		$query = $this->_query(array('status' => '') + $query);
		$this->_base($query);
		$counts = array_fill_keys(self::STATUSES, 0);
		foreach ($this->db->select('r.status, COUNT(*) n')->group_by('r.status')->get()->result_array() as $row){
			$counts[$row['status']] = (int) $row['n'];
		}
		$counts['aksi'] = $query['actions'] ? $this->search_count(array('status' => 'aksi') + $query) : 0;
		return $counts;
	}

	protected function _query(array $query)
	{
		return $query + array('status' => '', 'q' => '', 'scope_ba' => NULL, 'actions' => array(), 'limit' => 15, 'offset' => 0);
	}

	protected function _base(array $query)
	{
		$this->db->from('stock_requests r')->join('users u', 'u.id = r.ba_id')->join('stores s', 's.id = r.store_id')->join('cities c', 'c.id = s.kota_id');
		$this->where_kota('s.kota_id');
		if ($query['scope_ba']) $this->db->where('r.ba_id', (int) $query['scope_ba']);
		if ($query['status'] !== '') $this->_filter_status($query['status'], $query['actions']);
		if ($query['q'] !== ''){
			$this->db->group_start()->like('r.nomor', $query['q'])->or_like('u.nama_lengkap', $query['q'])->or_like('s.nama_toko', $query['q'])->group_end();
		}
	}

	protected function _filter_status($status, array $actions)
	{
		if ($status !== 'aksi'){
			$this->db->where('r.status', $status);
			return;
		}
		$this->db->where('r.status', 'Menunggu')->where_in('r.tahap', $actions ?: array('-'));
	}

	protected function _sql_list(array $values)
	{
		return implode(', ', array_map(array($this->db, 'escape'), $values));
	}

	public function find($id, $scope_ba = NULL)
	{
		$request = $this->_find_row($id, $scope_ba);
		if ( ! $request) return NULL;
		$request = array_merge($request, array(
			'id' => (int) $request['id'], 'ba_id' => (int) $request['ba_id'], 'kota_id' => (int) $request['kota_id'],
			'label' => Request_approval_model::status_label($request), 'steps' => Request_approval_model::steps_of($request),
			'lokasi' => self::store_location($request['toko_alamat'], $request['nama_kota']),
			'items' => $this->_items($request['id']), 'approvals' => $this->_approvals($request['id']),
			'penanggung' => $this->request_approval_model->approvers($request['kota_id']),
		));
		// foto_item: foto wadah tester lama (ikut diperiksa tahap pertama)
		return $request + array('kepada' => $this->request_approval_model->addressees($request), 'emails' => $this->_email_log($request['id']), 'foto_item' => count(array_filter(array_column($request['items'], 'foto'))));
	}

	protected function _find_row($id, $scope_ba)
	{
		$this->_base($this->_query(array('scope_ba' => $scope_ba)));
		return $this->db->select('r.*, u.nama_lengkap AS ba_nama, u.no_hp AS ba_hp, s.nama_toko, s.alamat AS toko_alamat, s.kota_id, c.nama_kota, c.email_distributor,
				c.provinsi_kode, wp.nama AS nama_provinsi, d.nama_lengkap AS pemutus, t.nama_lengkap AS penerima_barang')
			->join('users d', 'd.id = r.diputuskan_oleh', 'left')->join('users t', 't.id = r.diterima_oleh', 'left')->join('wil_provinsi wp', 'wp.kode = c.provinsi_kode', 'left')
			->where('r.id', (int) $id)->get()->row_array();
	}

	protected function _items($request_id)
	{
		return $this->db->select('i.*, p.kode_barang, p.nama_produk, p.jenis, p.satuan')->from('stock_request_items i')->join('products p', 'p.id = i.produk_id')
			->where('i.request_id', (int) $request_id)->order_by("FIELD(p.jenis, 'Tester', 'Sample', 'Jual'), p.nama_produk", '', FALSE)->get()->result_array();
	}

	protected function _approvals($request_id)
	{
		$rows = $this->db->select('a.*, u.nama_lengkap, ro.nama_role')->from('stock_request_approvals a')
			->join('users u', 'u.id = a.user_id')->join('roles ro', 'ro.id = u.role_id')->where('a.request_id', (int) $request_id)->get()->result_array();
		return array_column($rows, NULL, 'tahap');
	}

	protected function _email_log($request_id)
	{
		return $this->db->select('e.*, u.nama_lengkap AS pengirim')->from('email_log e')->join('users u', 'u.id = e.dikirim_oleh', 'left')
			->where('e.request_id', (int) $request_id)->order_by('e.id DESC')->get()->result_array();
	}

	/**
	 * @param array $log
	 */
	public function log_email(array $log)
	{
		$this->db->insert('email_log', array(
			'request_id' => (int) $log['request_id'], 'penerima' => mb_substr($log['penerima'], 0, 1000), 'subjek' => mb_substr($log['subjek'], 0, 255),
			'status' => $log['status'], 'keterangan' => $log['keterangan'] !== NULL ? mb_substr($log['keterangan'], 0, 500) : NULL,
			'dikirim_oleh' => $log['dikirim_oleh'] ? (int) $log['dikirim_oleh'] : NULL, 'dibuat_pada' => date('Y-m-d H:i:s'),
		));
	}

	/** Surat Produk Jual yang sudah disetujui & barangnya belum diterima di toko ini + jumlah Produk Jual-nya (isi otomatis Barang masuk) */
	public function receivable($store_id)
	{
		$rows = $this->db->select('id, nomor, diputuskan_pada')->where(array('store_id' => (int) $store_id, 'status' => 'Disetujui', 'jalur' => 'jual'))
			->where('diterima_pada IS NULL', NULL, FALSE)->order_by('diputuskan_pada DESC, id DESC')->limit(20)->get('stock_requests')->result_array();
		if ( ! $rows) return array();
		$items = $this->db->select('i.request_id, i.produk_id, i.jumlah')->from('stock_request_items i')->join('products p', 'p.id = i.produk_id')
			->where('p.jenis', 'Jual')->where_in('i.request_id', array_column($rows, 'id'))->get()->result_array();
		return array_map(function ($r) use ($items) {
			$own = array_filter($items, function ($i) use ($r) { return $i['request_id'] === $r['id']; });
			return array('id' => (int) $r['id'], 'nomor' => $r['nomor'], 'tanggal' => substr((string) $r['diputuskan_pada'], 0, 10), 'items' => array_map('intval', array_column($own, 'jumlah', 'produk_id')));
		}, $rows);
	}

	/** Tandai barang surat sudah diterima di toko (sekali). Dipanggil di dalam transaksi Stock_model::adjust_many. */
	public function mark_received($id, $store_id, $user_id)
	{
		$this->db->select('id, nomor, store_id, status, jalur, diterima_pada')->where('id', (int) $id);
		$r = $this->_get_for_update('stock_requests');
		if ( ! $r || (int) $r['store_id'] !== (int) $store_id || $r['status'] !== 'Disetujui' || $r['jalur'] !== 'jual'){
			throw new Domain_exception('Surat ini tidak bisa diterima di toko ini — hanya surat Produk Jual yang sudah selesai disetujui.', array(), array(), 409);
		}
		if ($r['diterima_pada']) throw new Domain_exception('Barang surat '.$r['nomor'].' sudah dicatat diterima sebelumnya.', array(), array(), 409);
		$this->_received($r, $user_id);
		return $r;
	}

	/**
	 * Tester/Sample dari surat jalur standar yang sudah disetujui sudah sampai di toko (BA pemohon / pencatat kondisi tester);
	 * tester di surat ini tercatat baru (Tester_condition_model::install). Hak pengguna atas surat dicek controller.
	 */
	public function mark_tester_received($id, $user_id)
	{
		return $this->_transaction(function () use ($id, $user_id) {
			$this->db->select('id, nomor, store_id, status, jalur, diterima_pada')->where('id', (int) $id);
			$r = $this->_get_for_update('stock_requests');
			if ( ! $r || $r['status'] !== 'Disetujui' || $r['jalur'] !== 'standar'){
				throw new Domain_exception('Surat ini tidak bisa dicatat diterima — hanya surat Tester/Sample yang sudah disetujui.', array(), array(), 409);
			}
			if ($r['diterima_pada']) throw new Domain_exception('Tester/sample surat '.$r['nomor'].' sudah dicatat diterima sebelumnya.', array(), array(), 409);
			return $this->_received($r, $user_id);
		}, 'Gagal mencatat penerimaan.');
	}

	/** Catat diterima + tester di surat menjadi tester baru di toko; @return int jumlah tester */
	protected function _received(array $r, $user_id)
	{
		$this->db->where('id', (int) $r['id'])->update('stock_requests', array('diterima_pada' => date('Y-m-d H:i:s'), 'diterima_oleh' => (int) $user_id));
		$testers = array_column($this->db->select('i.produk_id')->from('stock_request_items i')->join('products p', 'p.id = i.produk_id')
			->where(array('i.request_id' => (int) $r['id'], 'p.jenis' => 'Tester'))->get()->result_array(), 'produk_id');
		$this->load->model('tester_condition_model');
		$this->tester_condition_model->install($r, $testers, $user_id);
		return count($testers);
	}

	public function count_waiting(array $actions, $ba_id = NULL)
	{
		if ( ! $actions && ! $ba_id) return 0;
		$this->_waiting($actions, $ba_id);
		return $this->db->count_all_results();
	}

	public function max_waiting_id(array $actions, $ba_id = NULL)
	{
		if ( ! $actions && ! $ba_id) return 0;
		$this->_waiting($actions, $ba_id);
		return (int) $this->db->select_max('r.id', 'm')->get()->row()->m;
	}

	public function recent_decisions($ba_id, $days = 14, $limit = 3)
	{
		return $this->db->select('r.id, r.nomor, r.status, r.alasan_penolakan, d.nama_lengkap AS pemutus')
			->from('stock_requests r')->join('users d', 'd.id = r.diputuskan_oleh', 'left')
			->where('r.ba_id', (int) $ba_id)->where('r.status !=', 'Menunggu')
			->where('r.diputuskan_pada >=', date('Y-m-d H:i:s', strtotime('-'.(int) $days.' days')))
			->order_by('r.diputuskan_pada DESC, r.id DESC')->limit($limit)->get()->result_array();
	}

	protected function _waiting(array $actions, $ba_id)
	{
		$this->db->from('stock_requests r')->join('stores s', 's.id = r.store_id')->where('r.status', 'Menunggu');
		if ($ba_id){
			$this->db->where('r.ba_id', (int) $ba_id)->where('r.tahap', 'TOKO');
			return;
		}
		$this->db->where_in('r.tahap', $actions ?: array('-'));
		$this->where_kota('s.kota_id');
	}
}

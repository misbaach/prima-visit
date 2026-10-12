<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Surat permohonan produk (tester, sample, produk jual) yang dibuat BA untuk toko di kota tugasnya.
 * Alur persetujuan: Request_approval_model. status: Menunggu (tahap = tahap berjalan) | Disetujui | Ditolak.
 * Batas wilayah (TL, Admin Wilayah, Manager Retail berkota) lewat MY_Model; BA hanya suratnya sendiri.
 *
 * @property Request_approval_model $request_approval_model
 * @property Master_model           $master_model
 */
class Stock_request_model extends MY_Model {

	const MAX_ITEMS = 50;
	const MAX_QTY   = 9999;

	const STATUSES = array('Menunggu', 'Disetujui', 'Ditolak');

	public function __construct()
	{
		parent::__construct();
		$this->load->model('request_approval_model');
	}

	/** Lokasi toko untuk surat: alamat toko (+ kota bila belum disebut), atau kota saja */
	public static function store_location($alamat, $kota)
	{
		$alamat = trim((string) $alamat);
		if ($alamat === '') return (string) $kota;
		return $kota !== '' && mb_stripos($alamat, $kota) === FALSE ? $alamat.', '.$kota : $alamat;
	}

	/* ------------------------------------------------------------------
	 * Buat surat
	 * ------------------------------------------------------------------ */

	/** Produk aktif per jenis untuk form; sample (sachet) tanpa kode barang di surat, tester & produk jual dengan kode */
	public function product_options()
	{
		$this->load->model('master_model');
		$options = array('Tester' => array(), 'Sample' => array(), 'Jual' => array());
		foreach ($this->master_model->products(NULL, TRUE) as $p)
		{
			$options[$p['jenis']][] = array('id' => (int) $p['id'], 'kode' => $p['jenis'] === 'Sample' ? '' : $p['kode_barang'], 'nama' => $p['nama_produk'], 'satuan' => $p['satuan']);
		}
		return $options;
	}

	/**
	 * Tanda tangan BA (pemohon) wajib; disalin ke surat (ttd_pemohon_file) agar surat lama tidak berubah bila diganti.
	 *
	 * @param array $ba     akun BA (id, kota_id, ttd_file)
	 * @param array $letter store_id, keperluan
	 * @param array $items  array(array(produk_id, jumlah, catatan), ...)
	 * @return int id surat
	 */
	public function create(array $ba, array $letter, array $items)
	{
		if (empty($ba['ttd_file'])) throw new Domain_exception('Buat tanda tangan Anda terlebih dahulu — tanda tangan pemohon wajib ada di surat.');
		$store = $this->_store_of_ba($letter['store_id'], $ba);
		$lines = $this->_clean_items($items);
		return $this->_transaction(function () use ($ba, $store, $letter, $lines) {
			$id = $this->_insert_request($ba, $store, array('keperluan' => $letter['keperluan'], 'jalur' => $lines['jual'] ? 'jual' : 'standar'));
			$this->db->insert_batch('stock_request_items', array_map(function ($row) use ($id) { return $row + array('request_id' => $id); }, array_values($lines['items'])));
			return $id;
		}, 'Gagal menyimpan surat permohonan.');
	}

	protected function _store_of_ba($store_id, array $ba)
	{
		$store = $this->db->select('s.*, c.kode_kota')->from('stores s')->join('cities c', 'c.id = s.kota_id')
			->where('s.id', (int) $store_id)->where('s.status_aktif', 1)->get()->row_array();
		if ( ! $store || (int) $store['kota_id'] !== (int) $ba['kota_id'])
		{
			throw new Domain_exception('Toko tidak ditemukan atau tidak berada di kota tugas Anda.');
		}
		return $store;
	}

	/**
	 * Produk aktif dengan jumlah 1..MAX_QTY; produk sama digabung.
	 *
	 * @return array items (produk_id => baris item), jual (ada Produk Jual → jalur "jual")
	 */
	protected function _clean_items(array $items)
	{
		$this->load->model('master_model');
		$products = $this->master_model->products(NULL, TRUE);
		$lines    = array('items' => array(), 'jual' => FALSE);
		foreach ($items as $item)
		{
			$line = $this->_clean_item($item, $products);
			if ( ! $line) continue;
			$lines['jual']  = $lines['jual'] || $products[$line['produk_id']]['jenis'] === 'Jual';
			$lines['items'] = $this->_merge_item($lines['items'], $line);
		}
		$this->_validate_item_count(count($lines['items']));
		return $lines;
	}

	/** Satu baris item yang valid; NULL bila baris kosong */
	protected function _clean_item(array $item, array $products)
	{
		$produk_id = isset($item['produk_id']) ? (int) $item['produk_id'] : 0;
		$qty       = isset($item['jumlah']) ? trim((string) $item['jumlah']) : '';
		$note      = isset($item['catatan']) ? trim((string) $item['catatan']) : '';
		if ( ! $produk_id) return NULL;
		if ( ! isset($products[$produk_id])) throw new Domain_exception('Produk tidak ditemukan atau nonaktif. Muat ulang halaman lalu coba lagi.');
		if ( ! ctype_digit($qty) || (int) $qty < 1 || (int) $qty > self::MAX_QTY) throw new Domain_exception('Jumlah '.$products[$produk_id]['nama_produk'].' harus 1–'.self::MAX_QTY.'.');
		return array('produk_id' => $produk_id, 'jumlah' => (int) $qty, 'catatan' => $note !== '' ? mb_substr($note, 0, 255) : NULL);
	}

	/** Produk yang sama digabung jumlahnya (catatan baris pertama dipakai) */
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
	 * Simpan surat (tahap pertama: Team Leader) + nomor PMH/<kode kota>/<tahun>/<bulan>/<id>
	 *
	 * @param array $letter keperluan, jalur (jual | standar)
	 */
	protected function _insert_request(array $ba, array $store, array $letter)
	{
		$this->db->insert('stock_requests', array(
			'ba_id' => (int) $ba['id'], 'store_id' => (int) $store['id'], 'keperluan' => trim($letter['keperluan']), 'ttd_pemohon_file' => $ba['ttd_file'],
			'jalur' => $letter['jalur'], 'status' => 'Menunggu', 'tahap' => 'TL', 'dibuat_pada' => date('Y-m-d H:i:s'),
		));
		$id = (int) $this->db->insert_id();
		$this->db->where('id', $id)->update('stock_requests', array('nomor' => sprintf('PMH/%s/%s/%04d', $store['kode_kota'], date('Y/m'), $id)));
		return $id;
	}

	/* ------------------------------------------------------------------
	 * Daftar
	 * ------------------------------------------------------------------ */

	/**
	 * Daftar surat terbaru (yang menunggu dulu).
	 *
	 * @param array $query status ('' | Menunggu | Disetujui | Ditolak | aksi), q, scope_ba (hanya surat BA ini),
	 *                     actions (tahap yang menunggu tindakan pengguna), limit, offset — lihat _query()
	 */
	public function search(array $query)
	{
		$query = $this->_query($query);
		$this->_base($query);
		$this->db->select('r.*, u.nama_lengkap AS ba_nama, s.nama_toko, c.nama_kota, d.nama_lengkap AS pemutus,
			(SELECT COUNT(*) FROM stock_request_items i WHERE i.request_id = r.id) AS n_item,
			(SELECT COALESCE(SUM(i.jumlah), 0) FROM stock_request_items i WHERE i.request_id = r.id) AS total_qty', FALSE)
			->join('users d', 'd.id = r.diputuskan_oleh', 'left');
		if ($query['actions']) $this->db->select("(r.status = 'Menunggu' AND r.tahap IN (".$this->_sql_list($query['actions']).')) AS perlu_aksi', FALSE);
		$rows = $this->db->order_by("FIELD(r.status, 'Menunggu', 'Disetujui', 'Ditolak'), r.dibuat_pada DESC, r.id DESC", '', FALSE)->limit($query['limit'], $query['offset'])->get()->result_array();
		return array_map(function ($r) { return array_merge($r, array('label' => Request_approval_model::status_label($r), 'perlu_aksi' => ! empty($r['perlu_aksi']))); }, $rows);
	}

	public function search_count(array $query)
	{
		$this->_base($this->_query($query));
		return $this->db->count_all_results();
	}

	/** array(status => jumlah, 'aksi' => jumlah perlu tindakan) untuk filter yang sama tanpa filter status */
	public function status_counts(array $query)
	{
		$query = $this->_query(array('status' => '') + $query);
		$this->_base($query);
		$counts = array_fill_keys(self::STATUSES, 0);
		foreach ($this->db->select('r.status, COUNT(*) n')->group_by('r.status')->get()->result_array() as $row)
		{
			$counts[$row['status']] = (int) $row['n'];
		}
		$counts['aksi'] = $query['actions'] ? $this->search_count(array('status' => 'aksi') + $query) : 0;
		return $counts;
	}

	/** Lengkapi parameter daftar dengan nilai bawaan */
	protected function _query(array $query)
	{
		return $query + array('status' => '', 'q' => '', 'scope_ba' => NULL, 'actions' => array(), 'limit' => 15, 'offset' => 0);
	}

	/** Query dasar daftar surat: wilayah pengguna, BA, status & kata kunci ($query sudah lewat _query) */
	protected function _base(array $query)
	{
		$this->db->from('stock_requests r')->join('users u', 'u.id = r.ba_id')->join('stores s', 's.id = r.store_id')->join('cities c', 'c.id = s.kota_id');
		$this->where_kota('s.kota_id');
		if ($query['scope_ba']) $this->db->where('r.ba_id', (int) $query['scope_ba']);
		if ($query['status'] !== '') $this->_filter_status($query['status'], $query['actions']);
		if ($query['q'] !== '')
		{
			$this->db->group_start()->like('r.nomor', $query['q'])->or_like('u.nama_lengkap', $query['q'])->or_like('s.nama_toko', $query['q'])->group_end();
		}
	}

	/** Status surat, atau "aksi" = menunggu di tahap pengguna */
	protected function _filter_status($status, array $actions)
	{
		if ($status !== 'aksi')
		{
			$this->db->where('r.status', $status);
			return;
		}
		$this->db->where('r.status', 'Menunggu')->where_in('r.tahap', $actions ?: array('-'));
	}

	/** Daftar nilai teks ter-escape untuk "IN (...)" di dalam SELECT */
	protected function _sql_list(array $values)
	{
		return implode(', ', array_map(array($this->db, 'escape'), $values));
	}

	/* ------------------------------------------------------------------
	 * Detail
	 * ------------------------------------------------------------------ */

	/** Satu surat lengkap (item, riwayat tahap, penanggung jawab, log email); NULL bila tidak ada / di luar wilayah / bukan milik BA */
	public function find($id, $scope_ba = NULL)
	{
		$request = $this->_find_row($id, $scope_ba);
		if ( ! $request) return NULL;
		$request = array_merge($request, array(
			'id' => (int) $request['id'], 'ba_id' => (int) $request['ba_id'], 'kota_id' => (int) $request['kota_id'],
			'label' => Request_approval_model::status_label($request), 'steps' => Request_approval_model::STEPS[$request['jalur']],
			'lokasi' => self::store_location($request['toko_alamat'], $request['nama_kota']),
			'items' => $this->_items($request['id']), 'approvals' => $this->_approvals($request['id']),
			'penanggung' => $this->request_approval_model->approvers($request['kota_id']),
		));
		return $request + array('kepada' => $this->request_approval_model->addressees($request), 'emails' => $this->_email_log($request['id']));
	}

	protected function _find_row($id, $scope_ba)
	{
		$this->_base($this->_query(array('scope_ba' => $scope_ba)));
		return $this->db->select('r.*, u.nama_lengkap AS ba_nama, u.no_hp AS ba_hp, s.nama_toko, s.alamat AS toko_alamat, s.kota_id, c.nama_kota, c.email_distributor,
				c.provinsi_kode, wp.nama AS nama_provinsi, d.nama_lengkap AS pemutus')
			->join('users d', 'd.id = r.diputuskan_oleh', 'left')->join('wil_provinsi wp', 'wp.kode = c.provinsi_kode', 'left')
			->where('r.id', (int) $id)->get()->row_array();
	}

	protected function _items($request_id)
	{
		return $this->db->select('i.*, p.kode_barang, p.nama_produk, p.jenis, p.satuan')->from('stock_request_items i')->join('products p', 'p.id = i.produk_id')
			->where('i.request_id', (int) $request_id)->order_by("FIELD(p.jenis, 'Tester', 'Sample', 'Jual'), p.nama_produk", '', FALSE)->get()->result_array();
	}

	/** Keputusan per tahap: tahap => baris persetujuan (nama & role pemutus) */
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
	 * Catat hasil pengiriman email surat.
	 *
	 * @param array $log request_id, penerima, subjek, status (Terkirim|Disimpan|Gagal), keterangan, dikirim_oleh
	 */
	public function log_email(array $log)
	{
		$this->db->insert('email_log', array(
			'request_id' => (int) $log['request_id'], 'penerima' => mb_substr($log['penerima'], 0, 1000), 'subjek' => mb_substr($log['subjek'], 0, 255),
			'status' => $log['status'], 'keterangan' => $log['keterangan'] !== NULL ? mb_substr($log['keterangan'], 0, 500) : NULL,
			'dikirim_oleh' => $log['dikirim_oleh'] ? (int) $log['dikirim_oleh'] : NULL, 'dibuat_pada' => date('Y-m-d H:i:s'),
		));
	}

	/* ------------------------------------------------------------------
	 * Notifikasi & badge
	 * ------------------------------------------------------------------ */

	/** Jumlah surat yang menunggu tindakan: tahap $actions (penyetuju, dalam wilayahnya) atau TTD toko milik $ba_id */
	public function count_waiting(array $actions, $ba_id = NULL)
	{
		if ( ! $actions && ! $ba_id) return 0;
		$this->_waiting($actions, $ba_id);
		return $this->db->count_all_results();
	}

	/** Id surat menunggu terbaru — kunci notifikasi berubah saat ada surat baru */
	public function max_waiting_id(array $actions, $ba_id = NULL)
	{
		if ( ! $actions && ! $ba_id) return 0;
		$this->_waiting($actions, $ba_id);
		return (int) $this->db->select_max('r.id', 'm')->get()->row()->m;
	}

	/** Surat milik BA yang selesai (disetujui/ditolak) dalam N hari terakhir (terbaru dulu) */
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
		if ($ba_id)
		{
			$this->db->where('r.ba_id', (int) $ba_id)->where('r.tahap', 'TOKO');
			return;
		}
		$this->db->where_in('r.tahap', $actions ?: array('-'));
		$this->where_kota('s.kota_id');
	}
}

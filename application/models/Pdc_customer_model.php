<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Rfm_segment.php';

/**
 * Pelanggan Primaderma Center (migrasi 074; sejak 16 Des 2026 tampil di Data Customer — daftar "Pembeli Primaderma Center" &
 * kartu PDC di profil): pembeli POS Jubelio bernomor valid (jubelio_orders.customer_id) + customer yang pernah tercatat di toko
 * PDC tanpa belanja — Analisis Kulit PDC, Tambah customer (customer_toko; perbaikan 23 Des 2026) → segmen "Belum belanja".
 * Angka belanja dihitung langsung dari jubelio_orders (sumber kebenaran; hari belanja = tanggal berbeda) dan segmen RFM
 * dari Rfm_segment. Catatan & status kontak (persetujuan WA, jangan dihubungi) milik modul PDC.
 * Lengkapi data (migrasi 077): peran PDC mengisi tanggal lahir / gender yang MASIH KOSONG (jejak di pdc_customer_fills);
 * data lengkap = tanggal lahir, gender & status WhatsApp (setuju atau jangan dihubungi) tercatat.
 *
 * @property Customer_model $customer_model
 */
class Pdc_customer_model extends MY_Model {

	const PER_PAGE    = 20;
	const ORDERS_PAGE = 20;
	/** Periode filter tab Riwayat belanja (revisi UI 17 Des 2026): jumlah hari ke belakang => label; '' = semua */
	const ORDER_PERIODS = array('' => 'Semua waktu', '30' => '30 hari terakhir', '90' => '3 bulan terakhir', '180' => '6 bulan terakhir',
		'365' => '12 bulan terakhir');
	const ORDERS_MAX  = 500;   // batas "Tampilkan transaksi lainnya" per halaman
	const TOP_ITEMS   = 5;
	const NOTE_MAX    = 500;
	/** Peran yang boleh menghapus catatan siapa pun (selain penulisnya) */
	const NOTE_MODERATORS = array(Role::ADMIN, Role::ADMIN_PDC);
	/** Status kontak (keputusan 17 Des 2026): Setuju = boleh di-WA; Tidak = jangan dihubungi (follow up & tugas diblokir) */
	const CONTACT     = array('setuju' => 'Setuju', 'tidak' => 'Tidak');
	const NO_PURCHASE = 'belum_belanja';
	/** Segmen daftar Pembeli PDC: segmen RFM + customer PDC yang belum pernah belanja di kasir */
	const SEGMENTS    = Rfm_segment::SEGMENTS + array(self::NO_PURCHASE => array('Belum belanja',
		'Pernah tercatat di PDC (analisis kulit, ditambah manual) tapi belum belanja di kasir'));
	/** Kedatangan terakhir per customer di toko unit PDC (Jubelio, Analisis Kulit PDC, Tambah customer) */
	const VISIT_SQL   = "(SELECT ct.customer_id, MAX(ct.terakhir_datang) datang FROM customer_toko ct
		JOIN stores st ON st.id = ct.store_id AND st.unit = '".self::UNIT_PDC."' GROUP BY ct.customer_id)";
	const STATS_SQL   = '(SELECT customer_id, COUNT(DISTINCT DATE(tanggal)) hari, COUNT(*) transaksi, SUM(grand_total) belanja,
		MIN(tanggal) pertama, MAX(tanggal) terakhir FROM jubelio_orders WHERE customer_id IS NOT NULL GROUP BY customer_id)';
	const SINCE_SQL   = 'DATEDIFF(CURDATE(), DATE(s.terakhir))';
	/** butuh alias c (customers) & k (pdc_customer_contact, LEFT JOIN) */
	const INCOMPLETE_SQL = '(c.tanggal_lahir IS NULL OR c.gender IS NULL OR (k.wa_setuju_pada IS NULL AND k.jangan_hubungi_pada IS NULL))';
	const FILLABLE    = array('tanggal_lahir' => 'tanggal lahir', 'gender' => 'gender');
	const GENDERS     = array('Perempuan', 'Laki-laki');

	public function __construct()
	{
		parent::__construct();
		$this->load->model('customer_model');   // pencarian nama/HP/kode sama dengan Data Customer
	}

	/**
	 * @param array $f q (cari nama / HP / kode), segmen (kode Rfm_segment atau ''), kurang (1 = data belum lengkap), offset
	 * @return array id, kode, nama_customer, no_hp, hari, transaksi, belanja, pertama, terakhir, segmen,
	 *               wa_setuju_pada, jangan_hubungi_pada
	 */
	public function search(array $f)
	{
		$this->_list($f)->select('c.id, c.kode, c.nama_customer, c.no_hp, c.tanggal_lahir, c.gender, s.hari, s.transaksi, s.belanja,
			s.pertama, s.terakhir, v.datang, k.wa_setuju_pada, k.jangan_hubungi_pada');
		return $this->db->order_by('COALESCE(s.terakhir, v.datang) DESC, c.id DESC', '', FALSE)   // belum belanja: tanggal datang
			->limit(self::PER_PAGE, (int) $f['offset'])->get()->result_array();
	}

	public function search_count(array $f)
	{
		return $this->_list($f)->count_all_results();
	}

	/** @return array<string, int> jumlah pelanggan per segmen (pencarian & filter data kurang ikut, segmen tidak) + '' = semua */
	public function segment_counts($q, $kurang = '')
	{
		$rows = $this->_list(array('q' => $q, 'segmen' => '', 'kurang' => $kurang))->select('COUNT(*) n', FALSE)->group_by('segmen')
			->get()->result_array();
		$counts = array_merge(array_fill_keys(array_keys(self::SEGMENTS), 0),
			array_map('intval', array_column($rows, 'n', 'segmen')));
		return array('' => array_sum($counts)) + $counts;
	}

	/** Query builder daftar: customer × ringkasan belanja POS, kolom segmen, pencarian & filter segmen */
	protected function _list(array $f)
	{
		$segment = "CASE WHEN s.customer_id IS NULL THEN '".self::NO_PURCHASE."' ELSE "
			.Rfm_segment::sql('s.hari', self::SINCE_SQL).' END';
		$this->db->select($segment.' segmen', FALSE)->from('customers c')
			->join(self::STATS_SQL.' s', 's.customer_id = c.id', 'left', FALSE)
			->join(self::VISIT_SQL.' v', 'v.customer_id = c.id', 'left', FALSE)
			->join('pdc_customer_contact k', 'k.customer_id = c.id', 'left')
			->where('(s.customer_id IS NOT NULL OR v.customer_id IS NOT NULL)', NULL, FALSE);
		if ($f['q'] !== '') $this->customer_model->filter_keyword($f['q']);
		if ( ! empty($f['kurang'])) $this->db->where(self::INCOMPLETE_SQL, NULL, FALSE);
		if ($f['segmen'] !== '') $this->db->where($segment.' = '.$this->db->escape($f['segmen']), NULL, FALSE);
		return $this->db;
	}

	/**
	 * Ringkasan belanja POS satu customer (nol bila belum pernah belanja di PDC) + segmen & rata-rata per transaksi.
	 * @return array hari, transaksi, belanja, pertama, terakhir, rata, segmen (kode; NULL bila belum pernah)
	 */
	public function summary($customer_id)
	{
		$s = $this->db->select('COUNT(DISTINCT DATE(tanggal)) hari, COUNT(*) transaksi, COALESCE(SUM(grand_total), 0) belanja,
			MIN(tanggal) pertama, MAX(tanggal) terakhir', FALSE)->where('customer_id', (int) $customer_id)
			->get('jubelio_orders')->row_array();
		$since = $s['terakhir'] ? (int) ((strtotime(date('Y-m-d')) - strtotime(substr($s['terakhir'], 0, 10))) / 86400) : NULL;
		return array_merge($s, array('hari' => (int) $s['hari'], 'transaksi' => (int) $s['transaksi'], 'belanja' => (float) $s['belanja'],
			'rata' => $s['transaksi'] ? $s['belanja'] / $s['transaksi'] : 0, 'sejak' => $since,
			'segmen' => $since === NULL ? NULL : Rfm_segment::of((int) $s['hari'], $since)));
	}

	/** @param array $f q (nama/kode barang), hari (kunci ORDER_PERIODS) @return int transaksi kasir yang cocok */
	public function order_count($customer_id, array $f)
	{
		$this->_order_filter($customer_id, $f);
		return $this->db->count_all_results('jubelio_orders');
	}

	/** @param array $f lihat order_count @return array salesorder_no, tanggal, grand_total, items[] — $limit terbaru dulu */
	public function orders($customer_id, array $f, $limit)
	{
		$this->_order_filter($customer_id, $f);
		$orders = $this->db->select('salesorder_id, salesorder_no, tanggal, grand_total')->order_by('tanggal DESC, salesorder_id DESC')
			->limit((int) $limit)->get('jubelio_orders')->result_array();
		return $orders ? $this->_with_items($orders) : array();
	}

	protected function _order_filter($customer_id, array $f)
	{
		$this->db->where('customer_id', (int) $customer_id);
		if ($f['hari'] !== '') $this->db->where('tanggal >=', date('Y-m-d', strtotime('-'.(int) $f['hari'].' days')));
		if ($f['q'] === '') return;
		$like = $this->db->escape('%'.$this->db->escape_like_str($f['q']).'%')." ESCAPE '!'";
		$this->db->where('EXISTS (SELECT 1 FROM jubelio_order_items i WHERE i.salesorder_id = jubelio_orders.salesorder_id'
			." AND (i.nama_barang LIKE $like OR i.kode_barang LIKE $like))", NULL, FALSE);
	}

	/** @return array transaksi + items[] (barang per transaksi, urutan input) */
	protected function _with_items(array $orders)
	{
		$items = $this->db->select('salesorder_id, kode_barang, nama_barang, qty, jumlah')->order_by('id')
			->where_in('salesorder_id', array_column($orders, 'salesorder_id'))->get('jubelio_order_items')->result_array();
		$by = array();
		foreach ($items as $i) $by[$i['salesorder_id']][] = $i;
		return array_map(function ($o) use ($by) {
			return $o + array('items' => isset($by[$o['salesorder_id']]) ? $by[$o['salesorder_id']] : array());
		}, $orders);
	}

	/**
	 * @param string|NULL $until tanggal Y-m-d — hanya belanja s.d. hari itu (barang yang dibeli sebelum pemeriksaan LineVu, migrasi 082)
	 * @return array kode, nama, qty, kali (transaksi), terakhir — barang PDC yang paling sering dibeli customer ini
	 */
	public function top_items($customer_id, $until = NULL)
	{
		if ($until) $this->db->where('o.tanggal <', date('Y-m-d', strtotime($until.' +1 day')));
		return $this->db->select("i.kode_barang kode, MAX(i.nama_barang) nama, SUM(i.qty) qty, COUNT(DISTINCT o.salesorder_id) kali,
			MAX(o.tanggal) terakhir", FALSE)->from('jubelio_orders o')->join('jubelio_order_items i', 'i.salesorder_id = o.salesorder_id')
			->where('o.customer_id', (int) $customer_id)->group_by("i.kode_barang, IF(i.kode_barang = '', i.nama_barang, '')", FALSE)
			->order_by('kali DESC, qty DESC, terakhir DESC')->limit(self::TOP_ITEMS)->get()->result_array();
	}

	/** @return array wa_setuju_pada, wa_oleh, jangan_hubungi_pada, jangan_oleh (nama akun) — kosong bila belum pernah diatur */
	public function contact($customer_id)
	{
		$row = $this->db->select('k.wa_setuju_pada, w.nama_lengkap wa_oleh, k.jangan_hubungi_pada, j.nama_lengkap jangan_oleh')
			->from('pdc_customer_contact k')->join('users w', 'w.id = k.wa_setuju_oleh', 'left')
			->join('users j', 'j.id = k.jangan_hubungi_oleh', 'left')->where('k.customer_id', (int) $customer_id)->get()->row_array();
		return $row ?: array_fill_keys(array('wa_setuju_pada', 'wa_oleh', 'jangan_hubungi_pada', 'jangan_oleh'), NULL);
	}

	/**
	 * Satu status kontak: setuju → persetujuan WA dicatat & tanda jangan dihubungi dihapus; tidak → sebaliknya. Waktu & akun dicatat.
	 * @param string $status kunci CONTACT (setuju | tidak)
	 */
	public function set_contact($customer_id, $status, $user_id)
	{
		$on  = array('wa_setuju' => $status === 'setuju', 'jangan_hubungi' => $status === 'tidak');
		$row = array('customer_id' => (int) $customer_id);
		foreach ($on as $col => $yes) {
			$row += array($col.'_pada' => $yes ? date('Y-m-d H:i:s') : NULL, $col.'_oleh' => $yes ? (int) $user_id : NULL);
		}
		$cols = array_map(function ($k) { return "$k = VALUES($k)"; }, array_slice(array_keys($row), 1));
		$this->db->query($this->db->insert_string('pdc_customer_contact', $row).' ON DUPLICATE KEY UPDATE '.implode(', ', $cols));
	}

	/** @return string|NULL setuju | tidak | NULL (belum dicatat) — "tidak" didahulukan bila data lama memuat keduanya */
	public static function contact_status(array $contact)
	{
		return $contact['jangan_hubungi_pada'] ? 'tidak' : ($contact['wa_setuju_pada'] ? 'setuju' : NULL);
	}

	/** @return array id, isi, dibuat_pada, dibuat_oleh, penulis — terbaru dulu */
	public function notes($customer_id)
	{
		return $this->db->select('n.id, n.isi, n.dibuat_pada, n.dibuat_oleh, u.nama_lengkap penulis')->from('pdc_customer_notes n')
			->join('users u', 'u.id = n.dibuat_oleh')->where('n.customer_id', (int) $customer_id)
			->order_by('n.dibuat_pada DESC, n.id DESC')->get()->result_array();
	}

	public function note($id)
	{
		return $this->db->get_where('pdc_customer_notes', array('id' => (int) $id))->row_array() ?: NULL;
	}

	public function add_note($customer_id, $isi, $user_id)
	{
		$this->db->insert('pdc_customer_notes', array('customer_id' => (int) $customer_id,
			'isi' => mb_substr(trim($isi), 0, self::NOTE_MAX), 'dibuat_oleh' => (int) $user_id, 'dibuat_pada' => date('Y-m-d H:i:s')));
	}

	public function delete_note($id)
	{
		$this->db->delete('pdc_customer_notes', array('id' => (int) $id));
	}

	/** @return string[] yang belum tercatat (tanggal lahir, gender, persetujuan WhatsApp) — kosong = data lengkap */
	public static function missing(array $c, array $contact)
	{
		$miss = array();
		foreach (self::FILLABLE as $k => $label) if (empty($c[$k])) $miss[] = $label;
		if ( ! $contact['wa_setuju_pada'] && ! $contact['jangan_hubungi_pada']) $miss[] = 'persetujuan WhatsApp';
		return $miss;
	}

	/**
	 * Isi kolom identitas yang MASIH KOSONG (peran PDC; mengubah yang terisi tetap Admin di Data Customer).
	 * @param array $d tanggal_lahir / gender (yang diisi saja) @return string[] kolom yang benar-benar terisi
	 */
	public function fill($customer_id, array $d, $user_id)
	{
		return $this->_transaction(function () use ($customer_id, $d, $user_id) {
			$done = array();
			foreach (array_intersect_key($d, self::FILLABLE) as $col => $val) {
				$this->db->where('id', (int) $customer_id)->where($col.' IS NULL', NULL, FALSE)->update('customers', array($col => $val));
				if ( ! $this->db->affected_rows()) continue;
				$this->db->insert('pdc_customer_fills', array('customer_id' => (int) $customer_id, 'kolom' => $col, 'nilai' => $val,
					'oleh' => (int) $user_id, 'pada' => date('Y-m-d H:i:s')));
				$done[] = $col;
			}
			return $done;
		}, 'Gagal menyimpan data pelanggan.');
	}

	/** @return array kolom, nilai, pada, oleh (nama) — jejak isian, terbaru dulu */
	public function fills($customer_id)
	{
		return $this->db->select('f.kolom, f.nilai, f.pada, u.nama_lengkap oleh')->from('pdc_customer_fills f')
			->join('users u', 'u.id = f.oleh', 'left')->where('f.customer_id', (int) $customer_id)->order_by('f.id DESC')
			->get()->result_array();
	}
}

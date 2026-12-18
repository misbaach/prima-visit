<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Antrean "Pembeli tanpa nomor" Primaderma Center (migrasi 077, keputusan 16 Des 2026): order POS yang belum punya pelanggan
 * karena nomor HP pembelinya tersamar / tidak valid. Dikelompokkan per kontak Jubelio (kunci "k<contact_id>") — kaitan berlaku
 * untuk order lama & berikutnya dari kontak itu — atau per order bila tanpa kontak (kunci "o<salesorder_id>").
 * Tindakan: kaitkan ke pelanggan, buat pelanggan baru (nomor asli), tandai pembeli umum; batalkan oleh Admin / Admin PDC.
 *
 * @property Jubelio_order_model $jubelio_order_model
 * @property Customer_model      $customer_model
 */
class Pdc_buyer_model extends MY_Model {

	const PER_PAGE = 20;
	const KEY_SQL  = "IF(o.contact_id IS NULL, CONCAT('o', o.salesorder_id), CONCAT('k', o.contact_id))";
	const TABS     = array('antrean' => 'Belum dikaitkan', 'diproses' => 'Sudah diproses');
	/** urutan antrean (revisi UI 17 Des 2026): kode => [label, ORDER BY]; tab Sudah diproses selalu terbaru diproses */
	const SORTS    = array('belanja' => array('Total belanja terbesar', 'belanja DESC, terakhir DESC'),
		'terakhir' => array('Terakhir belanja terbaru', 'terakhir DESC'),
		'transaksi' => array('Transaksi terbanyak', 'transaksi DESC, belanja DESC'), 'nama' => array('Nama A–Z', 'nama, terakhir DESC'));

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('jubelio_order_model', 'customer_model'));
	}

	/**
	 * @param array $f q (nama di kasir), urut (kunci SORTS; antrean saja)
	 * @return array kunci, nama, transaksi, belanja, pertama, terakhir, kaitan, customer_id, nama_customer, kode, oleh, pada
	 */
	public function search($tab, $offset, array $f = array())
	{
		$sort = isset($f['urut'], self::SORTS[$f['urut']]) ? $f['urut'] : 'belanja';
		$this->_list($tab, $f)->order_by($tab === 'diproses' ? 'pada DESC' : self::SORTS[$sort][1], '', FALSE);
		return $this->db->limit(self::PER_PAGE, (int) $offset)->get()->result_array();
	}

	public function count($tab, array $f = array())
	{
		return (int) $this->db->query('SELECT COUNT(*) n FROM ('.$this->_list($tab, $f)->get_compiled_select().') x')->row('n');
	}

	/** Query builder kelompok pembeli: antrean = belum ada pelanggan & belum ditandai; diproses = punya kaitan manual; lain = semua */
	protected function _list($tab, array $f = array())
	{
		if ( ! empty($f['q'])) $this->db->where('COALESCE(jc.nama, o.nama_pembeli) LIKE '
			.$this->db->escape('%'.$this->db->escape_like_str($f['q']).'%')." ESCAPE '!'", NULL, FALSE);
		$this->db->select(self::KEY_SQL." kunci, MAX(COALESCE(jc.nama, o.nama_pembeli)) nama, COUNT(*) transaksi,
			SUM(o.grand_total) belanja, MIN(o.tanggal) pertama, MAX(o.tanggal) terakhir, MAX(COALESCE(jc.kaitan, o.kaitan)) kaitan,
			MAX(o.customer_id) customer_id, MAX(c.nama_customer) nama_customer, MAX(c.kode) kode,
			MAX(u.nama_lengkap) oleh, MAX(COALESCE(jc.kaitan_pada, o.kaitan_pada)) pada", FALSE)
			->from('jubelio_orders o')->join('jubelio_contacts jc', 'jc.contact_id = o.contact_id', 'left')
			->join('customers c', 'c.id = o.customer_id', 'left')
			->join('users u', 'u.id = COALESCE(jc.kaitan_oleh, o.kaitan_oleh)', 'left', FALSE)->group_by('kunci');
		if ($tab === 'diproses') return $this->db->where('o.kaitan IS NOT NULL', NULL, FALSE);
		if ($tab === 'antrean') return $this->db->where('o.customer_id IS NULL AND o.kaitan IS NULL', NULL, FALSE);
		return $this->db;
	}

	/** Lencana menu: jumlah kelompok pembeli di antrean */
	public function queue_count()
	{
		return $this->count('antrean');
	}

	/** @return array|NULL kelompok (search) + orders[] (salesorder_no, tanggal, grand_total, items[]) — untuk halaman Kaitkan */
	public function group($key)
	{
		list($col, $id) = self::parse($key);
		if ( ! $col) return NULL;
		$row = $this->_list('semua')->where('o.'.$col, $id)->get()->row_array();
		if ( ! $row) return NULL;
		$ids = array_column($this->db->select('salesorder_id')->where($col, $id)->order_by('tanggal DESC')->get('jubelio_orders')
			->result_array(), 'salesorder_id');
		return $row + array('orders' => $this->_orders($ids));
	}

	/** @return array [kolom (contact_id | salesorder_id), id] atau [NULL, 0] */
	public static function parse($key)
	{
		if ( ! preg_match('/^([ko])(\d+)$/', (string) $key, $m)) return array(NULL, 0);
		return array($m[1] === 'k' ? 'contact_id' : 'salesorder_id', (int) $m[2]);
	}

	protected function _orders(array $ids)
	{
		if ( ! $ids) return array();
		$orders = $this->db->select('salesorder_id, salesorder_no, tanggal, grand_total, customer_id')->where_in('salesorder_id', $ids)
			->order_by('tanggal DESC')->get('jubelio_orders')->result_array();
		$items  = $this->db->select('salesorder_id, nama_barang, qty')->where_in('salesorder_id', $ids)->order_by('id')
			->get('jubelio_order_items')->result_array();
		$by = array();
		foreach ($items as $i) $by[$i['salesorder_id']][] = $i;
		return array_map(function ($o) use ($by) {
			return $o + array('items' => isset($by[$o['salesorder_id']]) ? $by[$o['salesorder_id']] : array());
		}, $orders);
	}

	/** Kaitkan kelompok ke pelanggan: kontak diingat (order berikutnya ikut), order yang belum berpelanggan dihitung. @return int order */
	public function link($key, $customer_id, $user_id)
	{
		return $this->_transaction(function () use ($key, $customer_id, $user_id) {
			$mark = $this->_mark('pelanggan', $user_id);
			list($col, $id) = self::parse($key);
			if ($col === 'contact_id') $this->_mark_contact($id, $mark + array('customer_id' => (int) $customer_id));
			$n = 0;
			foreach ($this->_open_orders($col, $id) as $so) $n += (int) $this->jubelio_order_model->attach($so, $customer_id, $mark);
			return $n;
		}, 'Gagal mengaitkan pembeli.');
	}

	/** Buat pelanggan bernomor asli (nomor yang sudah terdaftar = pelanggan pemiliknya) lalu kaitkan. @return array id, baru */
	public function link_new($key, $no_hp, $nama, $user_id)
	{
		return $this->_transaction(function () use ($key, $no_hp, $nama, $user_id) {
			$c = $this->customer_model->save_from_jubelio(array('no_hp' => $no_hp, 'nama_customer' => nama_besar($nama)));
			$this->link($key, $c['id'], $user_id);
			return $c;
		}, 'Gagal membuat pelanggan.');
	}

	/** Tandai pembeli umum: kelompok keluar dari antrean, order berikutnya dari kontak itu juga. @return int order */
	public function mark_general($key, $user_id)
	{
		return $this->_transaction(function () use ($key, $user_id) {
			$mark = $this->_mark('umum', $user_id);
			list($col, $id) = self::parse($key);
			if ($col === 'contact_id') $this->_mark_contact($id, $mark + array('customer_id' => NULL));
			$ids = $this->_open_orders($col, $id);
			if ($ids) $this->db->where_in('salesorder_id', $ids)->update('jubelio_orders', $mark);
			return count($ids);
		}, 'Gagal menandai pembeli umum.');
	}

	/** Batalkan kaitan manual (Admin / Admin PDC): order kembali ke antrean, hitungan belanja dikurangi. @return int order */
	public function unlink($key)
	{
		return $this->_transaction(function () use ($key) {
			list($col, $id) = self::parse($key);
			if ($col === 'contact_id') $this->_mark_contact($id, array('kaitan' => NULL, 'kaitan_oleh' => NULL, 'kaitan_pada' => NULL,
				'customer_id' => NULL));
			$ids = array_column($this->db->select('salesorder_id')->where($col, $id)->where('kaitan IS NOT NULL', NULL, FALSE)
				->get('jubelio_orders')->result_array(), 'salesorder_id');
			return array_sum(array_map(array($this->jubelio_order_model, 'detach'), $ids));
		}, 'Gagal membatalkan kaitan.');
	}

	protected function _mark($kaitan, $user_id)
	{
		return array('kaitan' => $kaitan, 'kaitan_oleh' => (int) $user_id, 'kaitan_pada' => date('Y-m-d H:i:s'));
	}

	protected function _mark_contact($contact_id, array $set)
	{
		$this->db->where('contact_id', (int) $contact_id)->update('jubelio_contacts', $set);
	}

	/** @return int[] order kelompok ini yang belum berpelanggan & belum ditandai */
	protected function _open_orders($col, $id)
	{
		return array_column($this->db->select('salesorder_id')->where($col, (int) $id)->where('customer_id IS NULL', NULL, FALSE)
			->where('kaitan IS NULL', NULL, FALSE)->get('jubelio_orders')->result_array(), 'salesorder_id');
	}

	/** Calon pelanggan untuk dikaitkan: cari nama / HP / kode di buku customer bersama */
	public function candidates($q)
	{
		$this->db->select('c.id, c.kode, c.nama_customer, c.no_hp, c.terakhir_datang')->from('customers c');
		$this->customer_model->filter_keyword($q);
		return $this->db->order_by('c.terakhir_datang DESC, c.id DESC')->limit(10)->get()->result_array();
	}
}

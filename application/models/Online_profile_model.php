<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Online_buyer_filter.php';   // label platform di view

/**
 * Profil Pembeli Online PDC (/pdc/online/{id}, migrasi 110 — docs/keputusan/2026-12-25-pembeli-online-pdc.md §6.5–6.6): ringkasan,
 * riwayat pesanan & barangnya, produk yang paling sering dibeli, belanja per bulan, putusan reseller (migrasi 113), dan tautan ke
 * customer (siapa & kapan dicatat; satu pembeli → satu customer, satu customer boleh punya beberapa akun marketplace). Jarak biasanya
 * & status: Online_buyer_model::cycle. Bagian "Belanja online" di tab Riwayat belanja profil Data Customer memakai for_customer().
 */
class Online_profile_model extends MY_Model {

	const ORDERS_MAX = 200;   // pesanan yang tampil di profil (pembeli marketplace jarang lebih dari ini)
	const TOP_ITEMS  = 5;
	const RECENT     = 10;    // pesanan online terbaru di profil Data Customer

	/** @return string nama tampilan pembeli: username (Shopee), nama, atau "Pembeli #ID" */
	public static function name(array $b)
	{
		foreach (array('username', 'nama') as $k) if (isset($b[$k]) && (string) $b[$k] !== '') return $b[$k];
		return 'Pembeli #'.$b['buyer_id'];
	}

	/** @return array|NULL pembeli + customer_kode, customer_nama, penaut (yang menautkan), penilai (yang memutuskan reseller) */
	public function find($id)
	{
		return $this->db->select('b.*, c.kode customer_kode, c.nama_customer customer_nama, u.nama_lengkap penaut, r.nama_lengkap penilai')
			->from('online_buyers b')->join('customers c', 'c.id = b.customer_id', 'left')
			->join('users u', 'u.id = b.ditautkan_oleh', 'left')->join('users r', 'r.id = b.reseller_oleh', 'left')
			->where('b.id', (int) $id)->get()->row_array() ?: NULL;
	}

	/** @return array[] pesanan pembeli (terbaru dulu; $barang = hanya yang memuat kode barang itu) + items */
	public function orders($buyer_id, $barang = '', $limit = self::ORDERS_MAX)
	{
		$this->db->select('salesorder_id, salesorder_no, platform, toko, tanggal, nilai_barang, ongkir, grand_total, kurir, cod,
			kota, kecamatan')->where('online_buyer_id', (int) $buyer_id);
		if ($barang !== '') $this->db->where('salesorder_id IN (SELECT salesorder_id FROM online_order_items WHERE kode_barang = '
			.$this->db->escape($barang).')', NULL, FALSE);
		$orders = $this->db->order_by('tanggal DESC, salesorder_id DESC')->limit((int) $limit)->get('online_orders')->result_array();
		return $this->_with_items($orders);
	}

	/** @return array[] semua barang pembeli: kode_barang, nama, qty, pesanan — paling sering dibeli dulu */
	public function top_items($buyer_id)
	{
		return $this->db->select('i.kode_barang, MAX(i.nama_barang) nama, SUM(i.qty) qty, COUNT(DISTINCT i.salesorder_id) pesanan', FALSE)
			->from('online_order_items i')->join('online_orders o', 'o.salesorder_id = i.salesorder_id')
			->where('o.online_buyer_id', (int) $buyer_id)->where('i.kode_barang <>', '')->group_by('i.kode_barang')
			->order_by('pesanan DESC, qty DESC, nama')->get()->result_array();
	}

	/** @return array Y-m => belanja, pesanan — 12 bulan s.d. bulan ini (bulan tanpa belanja = 0) */
	public function monthly($buyer_id)
	{
		$start = date('Y-m-01', strtotime(date('Y-m-01').' -11 months'));
		$rows  = $this->db->select("DATE_FORMAT(tanggal, '%Y-%m') ym, SUM(nilai_barang) belanja, COUNT(*) pesanan", FALSE)
			->where('online_buyer_id', (int) $buyer_id)->where('tanggal >=', $start)->group_by('ym')->get('online_orders')->result_array();
		$out = array();
		for ($i = 0; $i < 12; $i++) $out[date('Y-m', strtotime($start.' +'.$i.' months'))] = array('belanja' => 0.0, 'pesanan' => 0);
		foreach ($rows as $r) $out[$r['ym']] = array('belanja' => (float) $r['belanja'], 'pesanan' => (int) $r['pesanan']);
		return $out;
	}

	/** Putusan reseller tim PDC ('ya' | 'bukan'), siapa & kapan dicatat */
	public function set_reseller($buyer_id, $putusan, $user_id)
	{
		$this->db->where('id', (int) $buyer_id)->update('online_buyers', array('reseller' => $putusan, 'reseller_oleh' => (int) $user_id,
			'reseller_pada' => date('Y-m-d H:i:s')));
	}

	/** Tautkan pembeli ke customer (menimpa tautan lama), siapa & kapan dicatat */
	public function link($buyer_id, $customer_id, $user_id)
	{
		$this->db->where('id', (int) $buyer_id)->update('online_buyers', array('customer_id' => (int) $customer_id,
			'ditautkan_oleh' => (int) $user_id, 'ditautkan_pada' => date('Y-m-d H:i:s')));
	}

	/** Lepas tautan; yang melepas & waktunya dicatat di kolom yang sama (customer_id kosong) */
	public function unlink($buyer_id, $user_id)
	{
		$this->db->where('id', (int) $buyer_id)->update('online_buyers', array('customer_id' => NULL,
			'ditautkan_oleh' => (int) $user_id, 'ditautkan_pada' => date('Y-m-d H:i:s')));
	}

	/** @return array buyers (akun marketplace yang tertaut ke customer), orders (pesanan online terbaru + items) */
	public function for_customer($customer_id)
	{
		$buyers = $this->db->select('id, platform, buyer_id, username, nama, jumlah_pesanan, total_belanja, pesanan_terakhir')
			->where('customer_id', (int) $customer_id)->order_by('pesanan_terakhir DESC')->get('online_buyers')->result_array();
		if ( ! $buyers) return array('buyers' => array(), 'orders' => array());
		$orders = $this->db->select('salesorder_id, salesorder_no, platform, toko, tanggal, nilai_barang, online_buyer_id')
			->where_in('online_buyer_id', array_column($buyers, 'id'))->order_by('tanggal DESC, salesorder_id DESC')
			->limit(self::RECENT)->get('online_orders')->result_array();
		return array('buyers' => $buyers, 'orders' => $this->_with_items($orders));
	}

	protected function _with_items(array $orders)
	{
		if ( ! $orders) return array();
		$items = array();
		$rows  = $this->db->select('salesorder_id, kode_barang, nama_barang, qty, jumlah')
			->where_in('salesorder_id', array_column($orders, 'salesorder_id'))->order_by('id')->get('online_order_items')->result_array();
		foreach ($rows as $r) $items[$r['salesorder_id']][] = $r;
		return array_map(function ($o) use ($items) {
			return $o + array('items' => isset($items[$o['salesorder_id']]) ? $items[$o['salesorder_id']] : array());
		}, $orders);
	}
}

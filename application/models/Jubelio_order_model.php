<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Jubelio_map.php';

/**
 * Penyimpan order POS Primaderma Center dari Jubelio (migrasi 069), dipanggil Jubelio_sync_model per order.
 * Satu order = satu transaksi DB: customer (C1–C5 lewat Customer_model::save_from_jubelio), baris jubelio_orders,
 * barangnya (kode & nama dari Jubelio — katalog PDC berbeda dari Master Produk retail), dan ringkasan belanja customer di
 * toko PDC (customer_toko). Angka kunjungan/belanja di customers milik retail dan tidak disentuh (keputusan 12 Des 2026,
 * migrasi 070). Idempoten: sinkron ulang mengurangi hitungan lama (kolom dihitung) lalu menghitung ulang.
 * Pembeli tanpa nomor valid (migrasi 077): kaitan manual di kontak (pelanggan | umum) atau di order tanpa kontak dipakai &
 * dipertahankan sinkron; attach()/detach() dipakai antrean Pembeli tanpa nomor (Pdc_buyer_model).
 * Penjual (migrasi 078): salesmen_id dari detail order + jubelio_salesmen; order lama disusul lewat set_salesman().
 *
 * @property Customer_model $customer_model
 */
class Jubelio_order_model extends MY_Model {

	/** @return array|NULL toko Primaderma Center (id, kota_id, nama_toko) */
	public function pdc_store()
	{
		$this->db->select('id, kota_id, nama_toko')->order_by('id')->limit(1);
		return $this->db->get_where('stores', array('unit' => self::UNIT_PDC))->row_array() ?: NULL;
	}

	/** Order sudah tersimpan dengan waktu ubah Jubelio yang sama → tidak perlu membaca detailnya lagi */
	public function unchanged($salesorder_id, $modified)
	{
		if ($modified === NULL) return FALSE;
		$where = array('salesorder_id' => (int) $salesorder_id, 'diubah_jubelio' => $modified);
		return (bool) $this->db->where($where)->count_all_results('jubelio_orders');
	}

	/** @return array|NULL kontak Jubelio yang sudah pernah diambil (nama, no_hp, diambil_pada) */
	public function contact($contact_id)
	{
		$this->db->select('nama, no_hp, diambil_pada');
		return $this->db->get_where('jubelio_contacts', array('contact_id' => (int) $contact_id))->row_array() ?: NULL;
	}

	/** Simpan kontak hasil API (no_hp NULL bila tersamar / tidak valid) agar tidak diambil ulang; customer & kaitan manual (077) tetap */
	public function remember_contact($contact_id, array $c)
	{
		$nama = isset($c['nama_customer']) ? mb_substr($c['nama_customer'], 0, 150) : NULL;
		$row  = array('contact_id' => (int) $contact_id, 'nama' => $nama, 'no_hp' => isset($c['no_hp']) ? $c['no_hp'] : NULL,
			'diambil_pada' => date('Y-m-d H:i:s'));
		$this->db->query($this->db->insert_string('jubelio_contacts', $row)
			.' ON DUPLICATE KEY UPDATE nama = VALUES(nama), no_hp = VALUES(no_hp), diambil_pada = VALUES(diambil_pada)');
	}

	/**
	 * @param array $detail detail order Jubelio; $buyer no_hp (bila valid), nama_customer, gender, tanggal_lahir; $store pdc_store()
	 * @return array status (baru | diubah), customer (baru | lama | NULL bila tanpa nomor valid)
	 */
	public function save(array $detail, array $buyer, array $store)
	{
		return $this->_transaction(function () use ($detail, $buyer, $store) {
			$order = Jubelio_map::order($detail) + array('store_id' => (int) $store['id'], 'disinkron_pada' => date('Y-m-d H:i:s'));
			$this->db->where('salesorder_id', $order['salesorder_id']);
			$old  = $this->_get_for_update('jubelio_orders');
			list($cust, $extra) = isset($buyer['no_hp']) ? array($this->_customer($buyer), array()) : $this->_linked($buyer, $old);
			$this->_remember_salesman(Jubelio_map::salesman($detail));
			$this->_store_order($order + array('customer_id' => $cust ? $cust['id'] : NULL) + $extra, $old);
			$this->_recount($order, $old, $cust ? $cust['id'] : NULL, $store);
			$this->_store_items($order['salesorder_id'], Jubelio_map::items($detail));
			return array('status' => $old ? 'diubah' : 'baru', 'customer' => $cust ? ($cust['baru'] ? 'baru' : 'lama') : NULL);
		}, 'Gagal menyimpan order Jubelio.');
	}

	/** @return int[] order yang penjualnya belum dibaca (tersimpan sebelum migrasi 078), terbaru dulu */
	public function unread_salesmen($limit)
	{
		$this->db->select('salesorder_id')->where('penjual_dibaca', 0)->order_by('tanggal DESC, salesorder_id DESC')->limit((int) $limit);
		return array_map('intval', array_column($this->db->get('jubelio_orders')->result_array(), 'salesorder_id'));
	}

	public function unread_salesmen_count()
	{
		return $this->db->where('penjual_dibaca', 0)->count_all_results('jubelio_orders');
	}

	/** Susul penjual satu order lama dari detailnya ($detail NULL = order sudah tidak ada di Jubelio → ditandai dibaca tanpa penjual) */
	public function set_salesman($salesorder_id, $detail)
	{
		$this->_transaction(function () use ($salesorder_id, $detail) {
			$sm = $detail ? Jubelio_map::salesman($detail) : NULL;
			$this->_remember_salesman($sm);
			$this->db->where('salesorder_id', (int) $salesorder_id)
				->update('jubelio_orders', array('salesmen_id' => $sm ? $sm['salesmen_id'] : NULL, 'penjual_dibaca' => 1));
		}, 'Gagal menyimpan penjual order Jubelio.');
	}

	/** Penjual dari detail order: nama diperbarui, tautan ke akun (diatur Admin / Admin PDC) tidak disentuh */
	protected function _remember_salesman($sm)
	{
		if ( ! $sm) return;
		$this->db->query($this->db->insert_string('jubelio_salesmen', $sm + array('dilihat_pada' => date('Y-m-d H:i:s')))
			.' ON DUPLICATE KEY UPDATE nama = VALUES(nama), dilihat_pada = GREATEST(dilihat_pada, VALUES(dilihat_pada))');
	}

	protected function _customer(array $buyer)
	{
		$this->load->model('customer_model');
		$cust = $this->customer_model->save_from_jubelio($buyer);
		if ( ! isset($buyer['contact_id'])) return $cust;
		$this->db->where('contact_id', (int) $buyer['contact_id'])->update('jubelio_contacts', array('customer_id' => $cust['id']));
		return $cust;
	}

	/**
	 * Pembeli tanpa nomor valid: kaitan manual kontak, atau kaitan order ini sendiri (order tanpa kontak) dipertahankan.
	 * @return array [customer (id, baru) | NULL, kolom tambahan order (kaitan diwarisi dari kontak agar ikut dibatalkan)]
	 */
	protected function _linked(array $buyer, $old)
	{
		$link = empty($buyer['contact_id']) ? NULL : $this->db->select('kaitan, customer_id')
			->get_where('jubelio_contacts', array('contact_id' => (int) $buyer['contact_id']))->row_array();
		$src  = $link && $link['kaitan'] ? $link : ($old && $old['kaitan'] ? $old : NULL);
		if ( ! $src || ($src['kaitan'] === 'pelanggan' && ! $src['customer_id'])) return array(NULL, array());
		$cust = $src['kaitan'] === 'pelanggan' ? array('id' => (int) $src['customer_id'], 'baru' => FALSE) : NULL;
		return array($cust, $old && $old['kaitan'] ? array() : array('kaitan' => $src['kaitan']));
	}

	/** Kaitkan satu order (customer_id masih kosong) ke pelanggan: hitung kunjungan & belanja PDC-nya seperti sinkron */
	public function attach($salesorder_id, $customer_id, array $link)
	{
		$this->db->where('salesorder_id', (int) $salesorder_id);
		$row = $this->_get_for_update('jubelio_orders');
		if ( ! $row || $row['customer_id']) return FALSE;
		$this->db->where('salesorder_id', $row['salesorder_id'])
			->update('jubelio_orders', array('customer_id' => (int) $customer_id) + $link);
		$this->_recount($row, NULL, (int) $customer_id, $this->_store_of($row));
		return TRUE;
	}

	/** Lepas kaitan manual satu order: hitungan belanja PDC dikurangi, order kembali tanpa pelanggan */
	public function detach($salesorder_id)
	{
		$this->db->where('salesorder_id', (int) $salesorder_id);
		$row = $this->_get_for_update('jubelio_orders');
		if ( ! $row || ! $row['kaitan']) return FALSE;
		if ($row['customer_id']) $this->_uncount($row);
		$this->db->where('salesorder_id', $row['salesorder_id'])->update('jubelio_orders', array('customer_id' => NULL, 'dihitung' => 0,
			'kaitan' => NULL, 'kaitan_oleh' => NULL, 'kaitan_pada' => NULL));
		return TRUE;
	}

	protected function _store_of(array $order)
	{
		$store = $this->db->select('id, kota_id')->get_where('stores', array('id' => (int) $order['store_id']))->row_array();
		return $store ?: $this->pdc_store();
	}

	protected function _store_order(array $order, $old)
	{
		if ($old) return $this->db->where('salesorder_id', $order['salesorder_id'])->update('jubelio_orders', $order);
		$this->db->insert('jubelio_orders', $order);
	}

	/** Hitungan lama dikurangi, lalu order dihitung lagi untuk customer sekarang (kunjungan +1 & belanja + total di toko PDC) */
	protected function _recount(array $order, $old, $customer_id, array $store)
	{
		$this->load->model('customer_model');
		if ($old && $old['customer_id']) $this->_uncount($old);
		$counted = $customer_id ? $order['grand_total'] : 0;
		$this->db->where('salesorder_id', $order['salesorder_id'])->update('jubelio_orders', array('dihitung' => $counted));
		if ( ! $customer_id) return;
		$tanggal = substr($order['tanggal'], 0, 10);
		$event   = array('via' => 'Jubelio', 'tanggal' => $tanggal, 'store_id' => (int) $store['id'], 'kota_id' => (int) $store['kota_id'],
			'ba_id' => NULL, 'nilai' => $order['grand_total']);
		$this->customer_model->record_activity($customer_id, $event);
		$this->db->query("UPDATE customers SET bergabung_pada = LEAST(bergabung_pada, ?) WHERE id = ? AND bergabung_via = 'Jubelio'",
			array($tanggal, (int) $customer_id));   // riwayat ditarik mundur: tanggal bergabung = transaksi POS pertama
	}

	protected function _uncount(array $old)
	{
		$this->db->query('UPDATE customer_toko SET kunjungan = GREATEST(CAST(kunjungan AS SIGNED) - 1, 0),
			total_belanja = GREATEST(total_belanja - ?, 0) WHERE customer_id = ? AND store_id = ?',
			array((int) $old['dihitung'], (int) $old['customer_id'], (int) $old['store_id']));
	}

	/**
	 * Riwayat belanja POS satu customer untuk halaman detail Data Customer (buku customer bersama, migrasi 071), terbaru dulu.
	 * @return array[] salesorder_no, tanggal, grand_total, items (kode_barang, nama_barang, qty)
	 */
	public function for_customer($customer_id, $limit)
	{
		$orders = $this->db->select('salesorder_id, salesorder_no, store_id, tanggal, grand_total')
			->where('customer_id', (int) $customer_id)
			->order_by('tanggal DESC, salesorder_id DESC')->limit((int) $limit)->get('jubelio_orders')->result_array();
		if ( ! $orders) return array();
		$items = $this->db->select('salesorder_id, kode_barang, nama_barang, qty')->order_by('id')
			->where_in('salesorder_id', array_column($orders, 'salesorder_id'))->get('jubelio_order_items')->result_array();
		$by = array();
		foreach ($items as $i) $by[$i['salesorder_id']][] = $i;
		return array_map(function ($o) use ($by) {
			return $o + array('items' => isset($by[$o['salesorder_id']]) ? $by[$o['salesorder_id']] : array());
		}, $orders);
	}

	/** Barang order diganti seluruhnya */
	protected function _store_items($salesorder_id, array $items)
	{
		$this->db->where('salesorder_id', (int) $salesorder_id)->delete('jubelio_order_items');
		if ( ! $items) return;
		$rows = array_map(function ($i) use ($salesorder_id) { return $i + array('salesorder_id' => (int) $salesorder_id); }, $items);
		$this->db->insert_batch('jubelio_order_items', $rows);
	}
}

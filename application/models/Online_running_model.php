<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Jubelio_map.php';

/**
 * Pesanan online yang masih berjalan (migrasi 116) — diisi Jubelio_online_sync_model dari daftar `sales/orders/` Jubelio, dibaca
 * grafik penanda Laporan (Online_marker_model) bersama pesanan Selesai. Status internal PROCESSING = sudah diproses (dibayar, atau
 * COD yang baru dibayar saat diterima) sampai siap kirim; SHIPPED = dikirim kurir, menunggu konfirmasi terima (cek API 27 Des 2026:
 * ±100 pesanan per 14 hari, terlewat sebelum perbaikan ini). PENDING (belum dibayar), batal & retur tidak disimpan.
 */
class Online_running_model extends MY_Model {

	const DAYS = 14;   // pesanan berjalan lebih lama dari ini jarang; grafik penanda hanya butuh hari-hari terakhir

	/** @param array $row baris daftar `sales/orders/` */
	public static function running(array $row)
	{
		return isset($row['internal_status']) && in_array($row['internal_status'], array('PROCESSING', 'SHIPPED'), TRUE)
			&& empty($row['is_canceled']);
	}

	/** @return bool detail tidak perlu dibaca: pesanan sudah Selesai, atau sudah tersimpan sebagai berjalan (statusnya diperbarui) */
	public function known($salesorder_id, $status)
	{
		$id = (int) $salesorder_id;
		if ($this->db->where('salesorder_id', $id)->count_all_results('online_orders')) return TRUE;
		if ( ! $this->db->where('salesorder_id', $id)->count_all_results('online_orders_berjalan')) return FALSE;
		$this->db->where('salesorder_id', $id)->update('online_orders_berjalan', array('status' => mb_substr($status, 0, 30)));
		return TRUE;
	}

	/** @param array $detail detail pesanan Jubelio (+ salesorder_id, transaction_date dari daftar) */
	public function save(array $detail, $platform, $status)
	{
		$order = Jubelio_map::online_order($detail);
		if ($order['tanggal'] === NULL) return;
		$row = array('salesorder_id' => $order['salesorder_id'], 'platform' => $platform, 'tanggal' => $order['tanggal'],
			'nilai_barang' => $order['nilai_barang'], 'status' => mb_substr($status, 0, 30), 'disinkron_pada' => date('Y-m-d H:i:s'));
		$this->_transaction(function () use ($row, $detail) {
			$this->db->insert('online_orders_berjalan', $row);
			foreach (Jubelio_map::online_items($detail) as $i) $this->db->insert('online_berjalan_items',
				array('salesorder_id' => $row['salesorder_id'], 'kode_barang' => $i['kode_barang'], 'qty' => $i['qty']));
		}, 'Gagal menyimpan pesanan online berjalan.');
	}

	/**
	 * Buang pesanan yang sudah Selesai atau lebih lama dari $from; bila daftar terbaca habis, juga yang tidak lagi berjalan (batal).
	 * @param int[] $seen pesanan berjalan di daftar @return int pesanan berjalan yang tersimpan
	 */
	public function prune(array $seen, $from, $complete)
	{
		$this->db->query('DELETE b FROM online_orders_berjalan b JOIN online_orders o ON o.salesorder_id = b.salesorder_id');
		$this->db->where('tanggal <', $from)->delete('online_orders_berjalan');
		if ($complete) {
			if ($seen) $this->db->where_not_in('salesorder_id', $seen);
			$this->db->where('tanggal >=', $from)->delete('online_orders_berjalan');
		}
		return $this->db->count_all('online_orders_berjalan');
	}
}

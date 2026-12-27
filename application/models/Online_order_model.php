<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Jubelio_map.php';
require_once APPPATH.'libraries/Region_match.php';

/**
 * Pesanan online Shopee & Tokopedia dari Jubelio (migrasi 110, docs/keputusan/2026-12-25-pembeli-online-pdc.md) — disimpan oleh
 * Jubelio_online_sync_model. Satu pembeli per platform + buyer_id; ringkasannya (pesanan pertama/terakhir, jumlah, total nilai barang
 * tanpa ongkir) dihitung ulang dari online_orders setiap pesanannya tersimpan; domisili pembeli = wilayah pesanan terakhirnya.
 * Data minimal: tanpa alamat lengkap, nama penerima, nomor HP (tersamar marketplace).
 */
class Online_order_model extends MY_Model {

	/** @var Region_match|NULL dibuat sekali per sinkron */
	protected $regions;

	/** @return bool pesanan sudah tersimpan dengan waktu ubah Jubelio yang sama (detail tidak perlu dibaca ulang) */
	public function unchanged($salesorder_id, $modified)
	{
		if ($modified === NULL) return FALSE;
		$where = array('salesorder_id' => (int) $salesorder_id, 'diubah_jubelio' => $modified);
		return (bool) $this->db->where($where)->count_all_results('online_orders');
	}

	/**
	 * Simpan satu pesanan (detail Jubelio) beserta pembeli & barangnya dalam satu transaksi.
	 * @return string baru | diubah
	 */
	public function save(array $detail, $platform, $toko)
	{
		$order = Jubelio_map::online_order($detail);
		if ($order['tanggal'] === NULL) throw new RuntimeException('Pesanan online '.$order['salesorder_id'].' tanpa tanggal transaksi.');
		$order += $this->_regions()->match($order['provinsi'], $order['kota'], $order['kecamatan'])
			+ array('platform' => $platform, 'toko' => mb_substr((string) $toko, 0, 100), 'disinkron_pada' => date('Y-m-d H:i:s'));
		return $this->_transaction(function () use ($order, $detail) {
			$buyer = $this->_buyer(Jubelio_map::online_buyer($detail), $order['platform']);
			$old   = $this->_store_order($order + array('online_buyer_id' => $buyer));
			$this->db->delete('online_order_items', array('salesorder_id' => $order['salesorder_id']));
			$items = Jubelio_map::online_items($detail);
			foreach ($items as $i) $this->db->insert('online_order_items', $i + array('salesorder_id' => $order['salesorder_id']));
			foreach (array_unique(array_filter(array($buyer, $old))) as $id) $this->_recount($id);
			return $old === FALSE ? 'baru' : 'diubah';
		}, 'Gagal menyimpan pesanan online.');
	}

	/** @return array order, pembeli, per_platform (platform => pesanan), terakhir (tanggal pesanan terbaru) */
	public function counts()
	{
		$rows = $this->db->select('platform, COUNT(*) AS n')->group_by('platform')->get('online_orders')->result_array();
		return array(
			'order'        => $this->db->count_all('online_orders'),
			'pembeli'      => $this->db->count_all('online_buyers'),
			'per_platform' => array_column($rows, 'n', 'platform'),
			'terakhir'     => $this->db->select_max('tanggal')->get('online_orders')->row('tanggal'),
		);
	}

	/** @return int|NULL id online_buyers (dibuat bila belum ada; username & nama diperbarui bila terisi) */
	protected function _buyer($buyer, $platform)
	{
		if ($buyer === NULL) return NULL;
		$key = array('platform' => $platform, 'buyer_id' => $buyer['buyer_id']);
		$id  = $this->db->select('id')->get_where('online_buyers', $key)->row('id');
		$set = array_filter(array('username' => $buyer['username'], 'nama' => $buyer['nama']));
		if ($id){
			if ($set) $this->db->where('id', $id)->update('online_buyers', $set);
			return (int) $id;
		}
		$this->db->insert('online_buyers', $key + $set + array('dibuat_pada' => date('Y-m-d H:i:s')));
		return (int) $this->db->insert_id();
	}

	/** @return int|NULL|FALSE pembeli lama pesanan itu (NULL = tanpa pembeli), FALSE bila pesanan baru */
	protected function _store_order(array $order)
	{
		$this->db->select('online_buyer_id')->where('salesorder_id', $order['salesorder_id']);
		$old = $this->_get_for_update('online_orders');
		if ( ! $old){
			$this->db->insert('online_orders', $order);
			return FALSE;
		}
		$this->db->where('salesorder_id', $order['salesorder_id'])->update('online_orders', $order);
		return $old['online_buyer_id'] === NULL ? NULL : (int) $old['online_buyer_id'];
	}

	/** Ringkasan belanja & domisili (pesanan terakhir) satu pembeli dari pesanannya */
	protected function _recount($buyer_id)
	{
		$sum = $this->db->query('SELECT MIN(tanggal) AS pesanan_pertama, MAX(tanggal) AS pesanan_terakhir, COUNT(*) AS jumlah_pesanan,
			COALESCE(SUM(nilai_barang), 0) AS total_belanja FROM online_orders WHERE online_buyer_id = ?', array($buyer_id))->row_array();
		$last = $this->db->select('provinsi, kota, kecamatan, kabupaten_kode, kecamatan_kode')->where('online_buyer_id', $buyer_id)
			->order_by('tanggal', 'DESC')->order_by('salesorder_id', 'DESC')->limit(1)->get('online_orders')->row_array();
		$this->db->where('id', $buyer_id)->update('online_buyers', $sum + ($last ?: array()));
	}

	/**
	 * Cocokkan ulang teks wilayah yang belum dikenali (kabupaten atau kecamatan kosong) dengan aturan Region_match terbaru — tiap
	 * sinkron online, jadi perbaikan aturan berlaku untuk data lama tanpa migrasi. Per kombinasi teks, bukan per pesanan.
	 * @return int pembeli yang wilayahnya kini dikenali (lebih lengkap)
	 */
	public function rematch()
	{
		$rows  = $this->db->distinct()->select('provinsi, kota, kecamatan')->where('kota IS NOT NULL', NULL, FALSE)
			->where('(kabupaten_kode IS NULL OR kecamatan_kode IS NULL)', NULL, FALSE)->get('online_orders')->result_array();
		$fixed = 0;
		foreach ($rows as $r) {
			$codes = $this->_regions()->match($r['provinsi'], $r['kota'], $r['kecamatan']);
			if ($codes['kabupaten_kode'] === NULL) continue;
			$this->_set_region('online_orders', $r, $codes);
			$fixed += $this->_set_region('online_buyers', $r, $codes);
		}
		return $fixed;
	}

	/** @return int baris berteks wilayah $text yang kodenya kini lebih lengkap (kecamatan hanya diisi bila kabupatennya sama) */
	protected function _set_region($table, array $text, array $codes)
	{
		list($kab, $kec) = array_values($codes);
		$this->db->query('UPDATE '.$table.' SET kabupaten_kode = ?, kecamatan_kode = ? WHERE provinsi <=> ? AND kota <=> ?
			AND kecamatan <=> ? AND (kabupaten_kode IS NULL OR (kabupaten_kode = ? AND kecamatan_kode IS NULL AND ? IS NOT NULL))',
			array_merge(array($kab, $kec), array_values($text), array($kab, $kec)));
		return $this->db->affected_rows();
	}

	/** @return Region_match data provinsi & kabupaten dibaca sekali, kecamatan per kabupaten saat dibutuhkan */
	protected function _regions()
	{
		if ($this->regions) return $this->regions;
		$db = $this->db;
		$this->regions = new Region_match($db->select('kode, nama')->get('wil_provinsi')->result_array(),
			$db->select('kode, provinsi_kode, nama')->get('wil_kabupaten')->result_array(), function ($kode) use ($db) {
				$rows = $db->select('kode, nama')->get_where('wil_kecamatan', array('kabupaten_kode' => $kode))->result_array();
				return array_column($rows, 'nama', 'kode');
			});
		return $this->regions;
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__.'/Stock_request_model.php';   // konstanta status surat

/**
 * Surat Sample & Tester lewat stok TL (jalur 'tl', migrasi 126, keputusan 2 Jan 2027 PR 3A): jumlahnya dipesan di stok TL saat
 * diajukan, dikurangi TL / MR saat menyetujui, dilepas saat ditolak / dibatalkan. reduce() & release() dipanggil di dalam
 * transaksi surat.
 *
 * @property Tl_stock_model $tl_stock_model
 */
class Tl_request_model extends MY_Model {

	const JALUR = 'tl';

	public function __construct()
	{
		parent::__construct();
		$this->load->model('tl_stock_model');
	}

	/** @return int|NULL TL aktif pemegang kota (id terkecil bila lebih dari satu) */
	public function leader($kota_id)
	{
		$id = $this->db->select('u.id')->from('users u')->join('roles ro', 'ro.id = u.role_id')->join('user_cities uc', 'uc.user_id = u.id')
			->where(array('ro.kode' => Role::TL, 'u.status_aktif' => 1, 'uc.kota_id' => (int) $kota_id))->order_by('u.id')->limit(1)
			->get()->row('id');
		return $id ? (int) $id : NULL;
	}

	/** Form BA: On Available TL. @param array $stores id => [kota_id]. @return array store_id => produk_id => tersedia */
	public function available(array $stores)
	{
		$by_kota = array();
		foreach (array_unique(array_column($stores, 'kota_id')) as $kota){
			if ($tl = $this->leader($kota)) $by_kota[$kota] = $this->_free($tl);
		}
		$out = array();
		foreach ($stores as $id => $s) if (isset($by_kota[$s['kota_id']])) $out[$id] = $by_kota[$s['kota_id']];
		return $out;
	}

	/**
	 * TL / MR mengurangi jumlah saat menyetujui; selisihnya dilepas dari pesanan.
	 * @param array $request id, tl_id. @param array $wanted item_id => jumlah baru (kosong / sama = tetap)
	 * @return string|NULL mis. "Jumlah dikurangi: Sunscreen 10 → 6"
	 */
	public function reduce(array $request, array $wanted)
	{
		$notes = $freed = array();
		foreach ($this->_items($request['id']) as $it){
			$qty = $this->_reduced_qty($it, isset($wanted[$it['id']]) ? trim((string) $wanted[$it['id']]) : '');
			if ($qty === NULL) continue;
			$this->db->set('jumlah_diminta', 'COALESCE(jumlah_diminta, jumlah)', FALSE)->set('jumlah', $qty)
				->where('id', (int) $it['id'])->update('stock_request_items');
			$freed[$it['produk_id']] = $it['jumlah'] - $qty;
			$notes[] = $it['nama_produk'].' '.$it['jumlah'].' → '.$qty;
		}
		$this->tl_stock_model->release($request['tl_id'], $freed);
		return $notes ? 'Jumlah dikurangi: '.implode(', ', $notes) : NULL;
	}

	/** Ditolak / dibatalkan: seluruh pesanan surat dilepas */
	public function release(array $request)
	{
		$this->tl_stock_model->release($request['tl_id'], array_column($this->_items($request['id']), 'jumlah', 'produk_id'));
	}

	/** BA membatalkan suratnya sebelum TL menyetujui; pesanan dilepas. @return string nomor surat */
	public function cancel($id, $ba_id)
	{
		return $this->_transaction(function () use ($id, $ba_id) {
			$this->db->select('id, nomor, status, tahap, tl_id')
				->where(array('id' => (int) $id, 'ba_id' => (int) $ba_id, 'jalur' => self::JALUR));
			$r = $this->_get_for_update('stock_requests');
			if ( ! $r || $r['status'] !== Stock_request_model::PENDING || $r['tahap'] !== 'TL'){
				throw new Domain_exception('Surat hanya bisa dibatalkan sebelum disetujui Team Leader.', array(), array(), 409);
			}
			$this->db->where('id', (int) $r['id'])->update('stock_requests', array('status' => Stock_request_model::CANCELLED,
				'tahap' => NULL, 'diputuskan_oleh' => (int) $ba_id, 'diputuskan_pada' => date('Y-m-d H:i:s')));
			$this->release($r);
			return $r['nomor'];
		}, 'Gagal membatalkan surat.');
	}

	/** @return int|NULL jumlah baru bila dikurangi; NULL = tetap */
	protected function _reduced_qty(array $it, $raw)
	{
		if ($raw === '' || $raw === (string) $it['jumlah']) return NULL;
		if ( ! ctype_digit($raw) || (int) $raw < 1 || (int) $raw > (int) $it['jumlah']){
			throw new Domain_exception('Jumlah '.$it['nama_produk'].' hanya bisa dikurangi: 1–'.$it['jumlah'].'.');
		}
		return (int) $raw;
	}

	protected function _items($request_id)
	{
		return $this->db->select('i.id, i.produk_id, i.jumlah, p.nama_produk')->from('stock_request_items i')
			->join('products p', 'p.id = i.produk_id')->where('i.request_id', (int) $request_id)->get()->result_array();
	}

	/** @return array produk_id => tersedia (On Hand − On Reserve, min. 0) */
	protected function _free($tl_id)
	{
		$rows = $this->db->select('produk_id, GREATEST(on_hand - reserved, 0) AS free', FALSE)->where('user_id', (int) $tl_id)
			->get('tl_stocks')->result_array();
		return array_map('intval', array_column($rows, 'free', 'produk_id'));
	}
}

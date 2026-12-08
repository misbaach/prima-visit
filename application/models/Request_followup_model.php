<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__.'/Request_receipt_model.php';   // konstanta kondisi terima

/**
 * Surat susulan otomatis (migrasi 054): dibuat dalam transaksi penerimaan bila ada produk Kurang / Rusak.
 * Isi: kekurangan per produk (Kurang: jumlah surat − diterima; Rusak: seluruh jumlah surat), pemohon, toko, jalur & tanda tangan
 * pemohon sama dengan surat asal; alasan & foto wadah tester lama ikut disalin. Foto kiriman surat asal menjadi lampirannya.
 * Persetujuan mulai dari tahap pertama kota toko saat ini (Team Leader, atau Manager Retail bila kota belum punya TL).
 * @property Request_approval_model $request_approval_model
 */
class Request_followup_model extends MY_Model {

	/**
	 * @param array $request id, nomor (surat asal yang sedang dicatat diterima)
	 * @param array $lines   item id => baris review (Request_receipt_model::lines)
	 * @return array|NULL id, nomor, tahap, produk (jumlah produk) — NULL bila semua sesuai
	 */
	public function create_for(array $request, array $lines)
	{
		$items = self::shortage($request['nomor'], $lines);
		if ( ! $items) return NULL;
		$origin = $this->_origin($request['id']);
		$id = $this->_insert($origin);
		$this->db->insert_batch('stock_request_items', array_map(function ($row) use ($id) { return $row + array('request_id' => $id); }, $items));
		return array('id' => $id, 'nomor' => $this->db->select('nomor')->where('id', $id)->get('stock_requests')->row('nomor'), 'tahap' => $origin['tahap'], 'produk' => count($items));
	}

	/** @return array baris stock_request_items untuk produk yang kurang / rusak */
	public static function shortage($nomor, array $lines)
	{
		$items = array();
		foreach ($lines as $l){
			if ($l['kondisi_terima'] === Request_receipt_model::OK) continue;
			$short = 'Kurang: diterima '.$l['jumlah_diterima'].' dari '.$l['jumlah_surat'];
			$note  = $l['kondisi_terima'] === Request_receipt_model::SHORT ? $short : 'Rusak / ditolak: '.$l['alasan_terima'];
			$items[] = array('produk_id' => $l['produk_id'], 'jumlah' => $l['jumlah_surat'] - $l['jumlah_diterima'], 'catatan' => mb_substr($note.' (surat '.$nomor.')', 0, 255),
				'alasan' => $l['alasan_tester'], 'foto' => $l['foto_tester']);
		}
		return $items;
	}

	/** Data surat asal + tahap pertama kota toko saat ini */
	protected function _origin($id)
	{
		$this->load->model('request_approval_model');
		$origin = $this->db->select('r.id, r.nomor, r.ba_id, r.store_id, r.jalur, r.ttd_pemohon_file, s.kota_id, c.kode_kota')->from('stock_requests r')
			->join('stores s', 's.id = r.store_id')->join('cities c', 'c.id = s.kota_id')->where('r.id', (int) $id)->get()->row_array();
		return $origin + array('tahap' => $this->request_approval_model->first_step($origin['kota_id']));
	}

	protected function _insert(array $o)
	{
		$this->db->insert('stock_requests', array('ba_id' => $o['ba_id'], 'store_id' => $o['store_id'], 'ttd_pemohon_file' => $o['ttd_pemohon_file'], 'jalur' => $o['jalur'], 'surat_asal_id' => $o['id'],
			'keperluan' => 'Surat susulan otomatis: produk yang kurang / rusak saat kiriman surat '.$o['nomor'].' diterima pada '.tanggal_indo(date('Y-m-d')).'.',
			'tanpa_tl' => (int) ($o['tahap'] !== 'TL'), 'status' => Stock_request_model::PENDING, 'tahap' => $o['tahap'], 'dibuat_pada' => date('Y-m-d H:i:s')));
		$id = (int) $this->db->insert_id();
		$this->db->where('id', $id)->update('stock_requests', array('nomor' => sprintf('PMH/%s/%s/%04d', $o['kode_kota'], date('Y/m'), $id)));
		return $id;
	}
}

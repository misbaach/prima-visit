<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Penerimaan kiriman surat permohonan yang sudah disetujui + review per produk (migrasi 046):
 * Sesuai (jumlah surat) / Kurang (jumlah diterima 0 … jumlah − 1) / Rusak (ditolak, alasan wajib, tidak menambah stok).
 * Produk Jual yang diterima menambah stok toko (Barang masuk merujuk surat); tester yang diterima tercatat tester baru.
 * Ada produk Kurang / Rusak → surat susulan berisi kekurangannya dibuat otomatis dalam transaksi yang sama (Request_followup_model, migrasi 054).
 * Hak pengguna atas surat dicek controller (Permohonan::_can_receive).
 * @property Stock_ledger_model     $stock_ledger_model
 * @property Request_followup_model $request_followup_model
 * @property Tester_condition_model $tester_condition_model
 */
class Request_receipt_model extends MY_Model {

	const OK      = 'Sesuai';
	const SHORT   = 'Kurang';
	const DAMAGED = 'Rusak';
	const KONDISI = array(self::OK, self::SHORT, self::DAMAGED);
	const NOTE_MAX = 500;

	/**
	 * Periksa isian review semua produk surat; semua kesalahan dilaporkan sekaligus per kolom.
	 * @param array $input item id => [kondisi, jumlah, alasan]
	 * @return array item id => [kondisi_terima, jumlah_diterima, alasan_terima, produk_id, jenis, nama]
	 */
	public function lines(array $request, array $input)
	{
		$lines = $errors = array();
		foreach ($request['items'] as $item){
			$in = isset($input[$item['id']]) && is_array($input[$item['id']]) ? $input[$item['id']] : array();
			try{ $lines[$item['id']] = $this->_line($item, $in); }
			catch (Domain_exception $e){ $errors += $e->errors; }
		}
		if ($errors) throw new Domain_exception(count($errors) > 1 ? 'Lengkapi kondisi '.count($errors).' produk yang ditandai.' : reset($errors), $errors);
		return $lines;
	}

	/** Foto kiriman wajib bila ada produk yang kurang / rusak */
	public static function needs_photo(array $lines)
	{
		return (bool) array_filter($lines, function ($l) { return $l['kondisi_terima'] !== self::OK; });
	}

	/**
	 * @param array $receipt lines (dari lines()), catatan, foto (path | NULL)
	 * @return array nomor, sesuai, kurang, rusak, masuk (unit Produk Jual masuk stok), tester (jumlah tester baru), susulan (Request_followup_model::create_for | NULL)
	 */
	public function receive($id, array $receipt, $user_id)
	{
		return $this->_transaction(function () use ($id, $receipt, $user_id) {
			$request = $this->_lock_waiting($id);
			$this->_save_lines($receipt['lines']);
			$this->db->where('id', $request['id'])->update('stock_requests', array('diterima_pada' => date('Y-m-d H:i:s'), 'diterima_oleh' => (int) $user_id,
				'catatan_terima' => $this->_note($receipt['catatan']), 'foto_terima' => $receipt['foto']));
			$this->load->model('request_followup_model');
			return array('nomor' => $request['nomor'], 'masuk' => $this->_stock_in($request, $receipt['lines'], $user_id), 'tester' => $this->_install_testers($request, $receipt['lines'], $user_id),
				'susulan' => $this->request_followup_model->create_for($request, $receipt['lines'])) + array_count_values(array_column($receipt['lines'], 'kondisi_terima')) + array_fill_keys(self::KONDISI, 0);
		}, 'Gagal mencatat penerimaan.');
	}

	protected function _line(array $item, array $in)
	{
		$item   += array('alasan' => NULL, 'foto' => NULL);   // kiriman TL (Tl_shipment_model) tanpa data tester surat
		$kondisi = isset($in['kondisi']) ? (string) $in['kondisi'] : '';
		$alasan  = trim(isset($in['alasan']) ? (string) $in['alasan'] : '');
		$name    = nama_ringkas($item['nama_produk']);
		$key     = 'items['.$item['id'].']';
		if ( ! in_array($kondisi, self::KONDISI, TRUE)) throw new Domain_exception('Pilih kondisi '.$name.'.', array($key.'[kondisi]' => 'Pilih kondisi '.$name.'.'));
		if ($kondisi === self::DAMAGED && mb_strlen($alasan) < 3){
			throw new Domain_exception('Tulis alasan '.$name.' rusak / ditolak.',
				array($key.'[alasan]' => 'Tulis alasan rusak / ditolak.'));
		}
		$asked = isset($in['jumlah']) ? (string) $in['jumlah'] : '';
		$qty   = $kondisi === self::OK ? (int) $item['jumlah'] : ($kondisi === self::DAMAGED ? 0 : $this->_short_qty($item, $asked, $key));
		return array('kondisi_terima' => $kondisi, 'jumlah_diterima' => $qty, 'alasan_terima' => $alasan !== '' ? mb_substr($alasan, 0, 255) : NULL, 'produk_id' => (int) $item['produk_id'],
			'jenis' => $item['jenis'], 'nama' => $item['nama_produk'], 'jumlah_surat' => (int) $item['jumlah'], 'alasan_tester' => $item['alasan'], 'foto_tester' => $item['foto']);
	}

	/** Kurang: jumlah yang benar-benar diterima, 0 … jumlah surat − 1 */
	protected function _short_qty(array $item, $qty, $key)
	{
		$max = (int) $item['jumlah'] - 1;
		if (ctype_digit(trim($qty)) && (int) $qty <= $max) return (int) $qty;
		$msg = 'Jumlah diterima '.nama_ringkas($item['nama_produk']).' harus 0–'.$max.' (kurang dari '.(int) $item['jumlah'].').';
		throw new Domain_exception($msg, array($key.'[jumlah]' => 'Isi 0–'.$max.'.'));
	}

	protected function _lock_waiting($id)
	{
		$this->db->select('id, nomor, store_id, status, diterima_pada')->where('id', (int) $id);
		$request = $this->_get_for_update('stock_requests');
		if ( ! $request || $request['status'] !== Stock_request_model::APPROVED) throw new Domain_exception('Hanya surat yang sudah disetujui yang bisa dicatat diterima.', array(), array(), 409);
		if ($request['diterima_pada']) throw new Domain_exception('Kiriman surat '.$request['nomor'].' sudah dicatat diterima sebelumnya.', array(), array(), 409);
		return array('id' => (int) $request['id'], 'nomor' => $request['nomor'], 'store_id' => (int) $request['store_id']);
	}

	protected function _save_lines(array $lines)
	{
		foreach ($lines as $item_id => $l){
			$this->db->where('id', (int) $item_id)->update('stock_request_items', array_intersect_key($l, array_flip(array('kondisi_terima', 'jumlah_diterima', 'alasan_terima'))));
		}
	}

	/** Produk Jual & Sample yang diterima → Barang masuk yang merujuk surat; @return int unit masuk */
	protected function _stock_in(array $request, array $lines, $user_id)
	{
		$this->load->model('stock_ledger_model');
		$in = array_filter($lines, function ($l) { return in_array($l['jenis'], Stock_model::STOCKED_TYPES, TRUE) && $l['jumlah_diterima'] > 0; });
		foreach ($in as $l){
			$this->stock_ledger_model->lock($request['store_id'], $l['produk_id']);
			$this->stock_ledger_model->record(array('store_id' => $request['store_id'], 'produk_id' => $l['produk_id'],
				'delta' => $l['jumlah_diterima'], 'sumber' => Stock_model::INBOUND,
				'user_id' => $user_id, 'catatan' => 'Surat '.$request['nomor'].' diterima ('.strtolower($l['kondisi_terima']).').', 'referensi_id' => $request['id']));
		}
		return array_sum(array_column($in, 'jumlah_diterima'));
	}

	/** Tester yang diterima (tidak rusak, jumlah > 0) tercatat tester baru di toko; @return int */
	protected function _install_testers(array $request, array $lines, $user_id)
	{
		$testers = array_filter($lines, function ($l) { return $l['jenis'] === 'Tester' && $l['jumlah_diterima'] > 0; });
		$this->load->model('tester_condition_model');
		$this->tester_condition_model->install($request, array_column($testers, 'produk_id'), $user_id);
		return count($testers);
	}

	protected function _note($note)
	{
		$note = trim((string) $note);
		return $note !== '' ? mb_substr($note, 0, self::NOTE_MAX) : NULL;
	}
}

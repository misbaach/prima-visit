<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__.'/Stock_model.php';

/**
 * Buku besar stok: SATU-SATUNYA penulis store_stocks & stock_movements — dipisah dari Stock_model (refactor Tahap 3, 8 Des 2026);
 * Stock_model kini hanya membaca. Pemakai: penyesuaian Admin & stok opname BA (Stok, Stok_massal), LogBook (terjual / sample
 * dibagikan, Logbook_model) dan penerimaan surat permohonan (Request_receipt_model). Selalu dipanggil di dalam transaksi:
 * kunci baris stok dulu (lock), baru catat pergerakan (record).
 *
 * @property Master_model            $master_model
 * @property Stock_discrepancy_model $stock_discrepancy_model
 */
class Stock_ledger_model extends MY_Model {

	/** Chip alasan Hitung ulang stok toko & Koreksi stok TL (revisi UI 25 Des 2026), disimpan di depan catatan: "Barang rusak — …" */
	const REASONS = array('Stok awal', 'Hitung ulang rutin', 'Barang rusak', 'Barang hilang', 'Lainnya');

	public function __construct()
	{
		parent::__construct();
		$this->load->model('master_model');
	}

	/** Kunci baris stok toko × produk (dibuat dengan stok 0 bila belum ada) sampai transaksi selesai. @return int stok saat ini */
	public function lock($store_id, $produk_id)
	{
		$key = array('store_id' => (int) $store_id, 'produk_id' => (int) $produk_id);
		$this->_insert_ignore('store_stocks', $key + array('stok' => 0));
		$this->db->select('stok')->where($key);
		$row = $this->_get_for_update('store_stocks');
		return (int) $row['stok'];
	}

	/** @param array $movement store_id, produk_id, delta (+ masuk / − keluar), sumber, user_id, referensi_id?, catatan? */
	public function record(array $movement)
	{
		$now = date('Y-m-d H:i:s');
		$this->db->set('stok', 'stok + '.(int) $movement['delta'], FALSE)->set('diperbarui_pada', $now)
			->where(array('store_id' => (int) $movement['store_id'], 'produk_id' => (int) $movement['produk_id']))->update('store_stocks');
		$this->db->insert('stock_movements', $this->_movement_row($movement, $now));
	}

	/**
	 * Isi stok sebenarnya satu produk (penyesuaian Admin).
	 * @param array $change store_id, produk_id, jenis (Stock_model::ADJUST | STOCK_TAKE), jumlah (stok sebenarnya), catatan
	 * @return array produk, satuan, toko, stok, selisih
	 */
	public function adjust(array $change, $user_id)
	{
		$this->_validate_change($change);
		$product = $this->master_model->active_product($change['produk_id']);
		$store   = $this->master_model->active_store($change['store_id']);
		$this->_validate_stocked($product, $store);
		$result = $this->_transaction(function () use ($change, $user_id) {
			return $this->_apply_change($change + array('meta' => NULL), $user_id);
		}, 'Gagal menyimpan perubahan stok.');
		return array('produk' => $product['nama_produk'], 'satuan' => $product['satuan'], 'toko' => $store['nama_toko']) + $result;
	}

	/**
	 * Isi stok sebenarnya banyak produk sekaligus. Kiriman dari surat permohonan dicatat lewat penerimaan surat (Request_receipt_model).
	 * @param array $batch store_id, jenis (ADJUST | STOCK_TAKE), catatan (alasan), lines (produk_id => stok sebenarnya; kosong = dilewati),
	 *                     types (opsional: jenis produk yang boleh, bawaan STOCKED_TYPES — opname BA hanya Produk Jual),
	 *                     meta (opname BA: produk_id => alasan, foto untuk selisih kurang — Stock_discrepancy_model, migrasi 067)
	 * @return array toko, produk (jumlah baris), disesuaikan (baris dengan selisih)
	 */
	public function adjust_many(array $batch, $user_id)
	{
		$store = $this->master_model->active_store($batch['store_id']);
		if ( ! $store) throw new Domain_exception('Toko tidak ditemukan / nonaktif.');
		$types  = isset($batch['types']) ? $batch['types'] : Stock_model::STOCKED_TYPES;
		$lines  = $this->batch_lines($batch['lines'], array_intersect($types, Stock_model::STOCKED_TYPES));
		$result = $this->_transaction(function () use ($batch, $lines, $user_id) {
			return $this->_apply_batch($batch, $lines, $user_id);
		}, 'Gagal menyimpan perubahan stok.');
		return array('toko' => $store['nama_toko']) + $result;
	}

	protected function _movement_row(array $movement, $now)
	{
		$note = isset($movement['catatan']) && $movement['catatan'] !== '' ? mb_substr($movement['catatan'], 0, 255) : NULL;
		return array(
			'produk_id' => (int) $movement['produk_id'], 'store_id' => (int) $movement['store_id'],
			'jenis_pergerakan' => $movement['delta'] > 0 ? 'Masuk' : 'Keluar', 'jumlah' => abs((int) $movement['delta']),
			'sumber' => $movement['sumber'], 'referensi_id' => isset($movement['referensi_id']) ? $movement['referensi_id'] : NULL,
			'catatan' => $note, 'dicatat_oleh' => (int) $movement['user_id'], 'waktu' => $now,
		);
	}

	/**
	 * Catatan dari chip alasan + catatan opsional: "Stok awal", "Barang rusak — 2 botol pecah"; "Lainnya" / tanpa chip = catatan saja
	 * (wajib, min. 5 karakter lewat aturan validasi pemanggil).
	 */
	public static function reason_note($reason, $note)
	{
		$note = trim((string) $note);
		if ( ! in_array($reason, self::REASONS, TRUE) || $reason === 'Lainnya') return $note;
		return $reason.($note !== '' ? ' — '.$note : '');
	}

	/** Isian jumlah per produk aktif berjenis $types (kosong = dilewati; juga Stok TL). @return array produk_id => jumlah 0–MAX_QTY */
	public function batch_lines(array $input, array $types)
	{
		$products = $this->master_model->products($types, TRUE);
		$lines    = array();
		foreach ($input as $id => $qty){
			$qty = trim((string) $qty);
			if ($qty === '') continue;
			if ( ! isset($products[(int) $id])){
				throw new Domain_exception('Produk tidak ditemukan atau nonaktif. Muat ulang halaman lalu coba lagi.');
			}
			$lines[(int) $id] = $this->_batch_qty($qty, $products[(int) $id]);
		}
		if ( ! $lines) throw new Domain_exception('Isi stok sebenarnya minimal satu produk.');
		return $lines;
	}

	protected function _batch_qty($qty, array $product)
	{
		if (ctype_digit($qty) && (int) $qty <= Stock_model::MAX_QTY) return (int) $qty;
		$msg = 'Stok '.nama_ringkas($product['nama_produk']).' harus 0–'.Stock_model::MAX_QTY.'.';
		throw new Domain_exception($msg, array('jumlah['.(int) $product['id'].']' => $msg));
	}

	protected function _apply_batch(array $batch, array $lines, $user_id)
	{
		$deltas = array();
		foreach ($lines as $id => $qty){
			$change = array('store_id' => (int) $batch['store_id'], 'produk_id' => $id, 'jenis' => $batch['jenis'], 'jumlah' => $qty,
				'catatan' => trim((string) $batch['catatan']), 'meta' => isset($batch['meta'][$id]) ? $batch['meta'][$id] : NULL);
			$deltas[] = $this->_apply_change($change, $user_id)['selisih'];
		}
		return array('produk' => count($lines), 'disesuaikan' => count(array_filter($deltas)));
	}

	protected function _validate_change(array $change)
	{
		$known = array(Stock_model::ADJUST, Stock_model::STOCK_TAKE);
		if ( ! in_array($change['jenis'], $known, TRUE)) $this->_reject_change('Jenis perubahan stok tidak dikenal.');
		if ((int) $change['jumlah'] < 0) $this->_reject_change('Stok sebenarnya tidak boleh minus.');
	}

	protected function _validate_stocked($product, $store)
	{
		if ( ! $product || ! $store) $this->_reject_change('Produk atau toko tidak ditemukan / nonaktif.');
		if ( ! in_array($product['jenis'], Stock_model::STOCKED_TYPES, TRUE)){
			$this->_reject_change('Stok hanya dicatat untuk Produk Jual dan Sample.');
		}
	}

	protected function _reject_change($message)
	{
		throw new Domain_exception($message, array('jumlah' => $message));
	}

	/** @return array stok (sesudah), selisih (stok sebenarnya − sistem) */
	protected function _apply_change(array $change, $user_id)
	{
		$current = $this->lock($change['store_id'], $change['produk_id']);
		$jumlah  = (int) $change['jumlah'];
		$admin   = $change['jenis'] === Stock_model::ADJUST;
		$delta   = $jumlah - $current;
		if ($delta !== 0){
			$why  = ! $admin && $delta < 0 ? $this->_shortage($change, $current, $user_id) : '';
			$head = ($admin ? 'Penyesuaian: stok sebenarnya ' : 'Stok opname: fisik ').$jumlah.', sistem '.$current.'. ';
			$note = $head.$why.trim((string) $change['catatan']);
			$this->record(array('store_id' => $change['store_id'], 'produk_id' => $change['produk_id'], 'delta' => $delta,
				'sumber' => $admin ? Stock_model::ADJUST : 'Penyesuaian', 'user_id' => $user_id, 'catatan' => trim($note)));
		}
		return array('stok' => $current + $delta, 'selisih' => $delta);
	}

	/**
	 * Stok opname BA dengan fisik < sistem: catat selisih yang menunggu verifikasi TL (migrasi 067). Alasan sudah diperiksa
	 * controller berdasarkan stok saat halaman dikirim; bila stok berubah di sela itu, BA diminta memuat ulang.
	 * @return string potongan catatan pergerakan, mis. "Alasan: Rusak. "
	 */
	protected function _shortage(array $change, $current, $user_id)
	{
		$meta = $change['meta'];
		if ( ! $meta || ! isset(Stock_discrepancy_model::ALASAN[$meta['alasan']])){
			$msg = 'Stok berubah sejak halaman dibuka. Muat ulang halaman, lalu isi alasan selisihnya.';
			$field = 'alasan['.(int) $change['produk_id'].']';
			throw new Domain_exception($msg, array($field => 'Pilih alasan selisih kurang.'), array(), 409);
		}
		$this->load->model('stock_discrepancy_model');
		$catatan = trim((string) $change['catatan']);
		$this->stock_discrepancy_model->record(array('store_id' => (int) $change['store_id'], 'produk_id' => (int) $change['produk_id'],
			'ba_id' => (int) $user_id, 'stok_sistem' => $current, 'stok_fisik' => (int) $change['jumlah'], 'alasan' => $meta['alasan'],
			'foto' => $meta['foto'], 'catatan' => $catatan !== '' ? mb_substr($catatan, 0, 200) : NULL));
		return 'Alasan: '.Stock_discrepancy_model::ALASAN[$meta['alasan']].'. ';
	}
}

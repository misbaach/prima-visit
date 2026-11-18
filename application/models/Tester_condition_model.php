<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Kondisi tester per toko: tester_conditions = kondisi terakhir (dipakai LogBook & Stok), tester_condition_logs = riwayatnya
 * (migrasi 041, dipakai Tester_audit_model) — tiap simpan menulis keduanya.
 */
class Tester_condition_model extends MY_Model {

	/** Kondisi tester baru yang dicatat saat tester dari surat permohonan diterima di toko */
	const NEW_TESTER = array('isi' => 'Masih banyak', 'wadah' => 'Baik', 'kualitas' => 'Baik');

	const UNCHECKED = array('kondisi' => NULL, 'masalah' => array(), 'belum_dicek' => TRUE, 'perhatian' => FALSE,
		'urgensi' => 0, 'tersedia' => TRUE, 'status' => 'Belum dicek');
	const OPTIONS = array(
		'isi'      => array('Masih banyak' => 0, 'Setengah' => 0, 'Hampir habis' => 2, 'Habis' => 3),
		'wadah'    => array('Baik' => 0, 'Kotor/kusam' => 1, 'Retak/rusak' => 2, 'Tutup/pump hilang' => 2),
		'kualitas' => array('Baik' => 0, 'Berubah warna/bau' => 3, 'Kedaluwarsa' => 3),
	);

	public static function problems(array $condition)
	{
		$problems = array();
		if (self::OPTIONS['isi'][$condition['isi']] > 0) $problems[] = 'Isi '.strtolower($condition['isi']);
		if (self::OPTIONS['wadah'][$condition['wadah']] > 0) $problems[] = 'Wadah '.strtolower($condition['wadah']);
		if (self::OPTIONS['kualitas'][$condition['kualitas']] > 0) $problems[] = $condition['kualitas'] === 'Kedaluwarsa' ? 'Kedaluwarsa' : 'Isi '.strtolower($condition['kualitas']);
		return $problems;
	}

	public static function score(array $condition)
	{
		$score = 0;
		foreach (self::OPTIONS as $aspect => $weights){
			$score += $weights[$condition[$aspect]];
		}
		return $score;
	}

	public static function assess(array $item)
	{
		$condition = self::_condition_of($item);
		return array_merge($item, $condition === NULL ? self::UNCHECKED : self::_assessment($condition));
	}

	protected static function _assessment(array $condition)
	{
		$problems = self::problems($condition);
		$score    = self::score($condition);
		return array('kondisi' => $condition, 'masalah' => $problems, 'belum_dicek' => FALSE, 'perhatian' => $score > 0,
			'urgensi' => $score, 'tersedia' => $condition['isi'] !== 'Habis', 'status' => $problems ? 'Kurang baik' : 'Baik');
	}

	protected static function _condition_of(array $item)
	{
		if ($item['isi'] === NULL) return NULL;
		return array('isi' => $item['isi'], 'wadah' => $item['wadah'], 'kualitas' => $item['kualitas'], 'catatan' => (string) $item['kondisi_catatan'],
			'dicatat_pada' => $item['kondisi_pada'], 'oleh' => (string) $item['kondisi_oleh']);
	}

	/**
	 * @param array $record
	 * @return array 
	 */
	public function save(array $record, $user_id, $sumber = 'Cek')
	{
		$this->_validate_options($record);
		$this->load->model('master_model');
		$product = $this->master_model->active_product($record['produk_id'], 'Tester');
		$store   = $this->master_model->active_store($record['store_id']);
		if ( ! $product || ! $store){
			throw new Domain_exception('Produk tester atau toko tidak ditemukan / nonaktif.');
		}
		$verified = array('store_id' => (int) $store['id'], 'produk_id' => (int) $product['id']);
		$this->_record($this->_condition_row($verified + $record, $user_id), array('sumber' => $sumber));   // 'Cek' (BA) / 'Penyesuaian Admin' (migrasi 048)
		return array('produk' => $product['nama_produk'], 'toko' => $store['nama_toko'], 'masalah' => self::problems($record));
	}

	/**
	 * Tester dari surat yang disetujui diterima di toko → kondisinya "Masih banyak / Baik" + riwayat sumber 'Tester baru'
	 * @param array $request id, nomor, store_id
	 * @param int[] $produk_ids produk tester di surat
	 */
	public function install(array $request, array $produk_ids, $user_id)
	{
		foreach ($produk_ids as $produk_id){
			$row = $this->_condition_row(self::NEW_TESTER + array('store_id' => (int) $request['store_id'], 'produk_id' => (int) $produk_id, 'catatan' => 'Tester baru dari surat '.$request['nomor']), $user_id);
			$this->_record($row, array('sumber' => 'Tester baru', 'request_id' => (int) $request['id']));
		}
	}

	protected function _record(array $row, array $log)
	{
		$this->db->replace('tester_conditions', $row);
		$this->db->insert('tester_condition_logs', $row + $log);
	}

	protected function _validate_options(array $record)
	{
		foreach (self::OPTIONS as $aspect => $weights){
			if ( ! isset($record[$aspect]) || ! array_key_exists($record[$aspect], $weights)){
				throw new Domain_exception('Pilihan kondisi tester tidak dikenal.');
			}
		}
	}

	protected function _condition_row(array $record, $user_id)
	{
		$note = trim((string) $record['catatan']);
		return array(
			'store_id' => $record['store_id'], 'produk_id' => $record['produk_id'],
			'isi' => $record['isi'], 'wadah' => $record['wadah'], 'kualitas' => $record['kualitas'], 'catatan' => $note !== '' ? $note : NULL,
			'dicatat_oleh' => (int) $user_id, 'dicatat_pada' => date('Y-m-d H:i:s'),
		);
	}
}

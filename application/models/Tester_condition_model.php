<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Kondisi tester di toko (isi, wadah, kualitas). Tester tidak punya stok — yang dicatat hanya kondisi terkininya,
 * satu catatan per toko × produk (tabel tester_conditions). Tester berisi "Habis" tidak bisa dicobakan di LogBook.
 */
class Tester_condition_model extends MY_Model {

	/** Pilihan tiap aspek => bobot masalah (0 = baik). Urutan = urutan tampil di form. */
	/** Hasil assess() untuk tester yang belum pernah dicek */
	const UNCHECKED = array('kondisi' => NULL, 'masalah' => array(), 'belum_dicek' => TRUE, 'perhatian' => FALSE,
		'urgensi' => 0, 'tersedia' => TRUE, 'status' => 'Belum dicek');

	const OPTIONS = array(
		'isi'      => array('Masih banyak' => 0, 'Setengah' => 0, 'Hampir habis' => 2, 'Habis' => 3),
		'wadah'    => array('Baik' => 0, 'Kotor/kusam' => 1, 'Retak/rusak' => 2, 'Tutup/pump hilang' => 2),
		'kualitas' => array('Baik' => 0, 'Berubah warna/bau' => 3, 'Kedaluwarsa' => 3),
	);

	/** Label masalah kondisi, mis. array('Isi hampir habis', 'Wadah retak/rusak') */
	public static function problems(array $condition)
	{
		$problems = array();
		if (self::OPTIONS['isi'][$condition['isi']] > 0) $problems[] = 'Isi '.strtolower($condition['isi']);
		if (self::OPTIONS['wadah'][$condition['wadah']] > 0) $problems[] = 'Wadah '.strtolower($condition['wadah']);
		if (self::OPTIONS['kualitas'][$condition['kualitas']] > 0) $problems[] = $condition['kualitas'] === 'Kedaluwarsa' ? 'Kedaluwarsa' : 'Isi '.strtolower($condition['kualitas']);
		return $problems;
	}

	/** Total bobot masalah; makin besar makin mendesak (0 = baik) */
	public static function score(array $condition)
	{
		$score = 0;
		foreach (self::OPTIONS as $aspect => $weights)
		{
			$score += $weights[$condition[$aspect]];
		}
		return $score;
	}

	/**
	 * Lengkapi baris tester dari Stock_model::store_items(): kondisi, masalah, status, perhatian & urgensi.
	 * Status: Belum dicek | Kurang baik (ada masalah) | Baik.
	 */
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

	/** Kondisi tercatat dari kolom hasil join (NULL bila belum pernah dicek) */
	protected static function _condition_of(array $item)
	{
		if ($item['isi'] === NULL) return NULL;
		return array('isi' => $item['isi'], 'wadah' => $item['wadah'], 'kualitas' => $item['kualitas'], 'catatan' => (string) $item['kondisi_catatan'],
			'dicatat_pada' => $item['kondisi_pada'], 'oleh' => (string) $item['kondisi_oleh']);
	}

	/**
	 * Simpan kondisi terkini satu tester di satu toko (menimpa catatan sebelumnya).
	 *
	 * @param array $record store_id, produk_id, isi, wadah, kualitas, catatan
	 * @return array array(produk, toko, masalah)
	 */
	public function save(array $record, $user_id)
	{
		$this->_validate_options($record);
		$this->load->model('master_model');
		$product = $this->master_model->active_product($record['produk_id'], 'Tester');
		$store   = $this->master_model->active_store($record['store_id']);
		if ( ! $product || ! $store)
		{
			throw new Domain_exception('Produk tester atau toko tidak ditemukan / nonaktif.');
		}
		$verified = array('store_id' => (int) $store['id'], 'produk_id' => (int) $product['id']);
		$this->db->replace('tester_conditions', $this->_condition_row($verified + $record, $user_id));
		return array('produk' => $product['nama_produk'], 'toko' => $store['nama_toko'], 'masalah' => self::problems($record));
	}

	protected function _validate_options(array $record)
	{
		foreach (self::OPTIONS as $aspect => $weights)
		{
			if ( ! isset($record[$aspect]) || ! array_key_exists($record[$aspect], $weights))
			{
				throw new Domain_exception('Pilihan kondisi tester tidak dikenal.');
			}
		}
	}

	/** Baris tester_conditions; store_id & produk_id sudah diverifikasi */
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

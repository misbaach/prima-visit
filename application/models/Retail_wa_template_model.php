<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Wa_message.php';

/**
 * Template WhatsApp follow up Retail (migrasi 094, keputusan 23 Des 2026): template bersama (pemilik_id NULL) dikelola Admin
 * (izin followup.template) dan dipakai semua BA; template pribadi milik satu BA (followup.manage) hanya terlihat olehnya.
 * Template bersama tidak dihapus, hanya dinonaktifkan; template pribadi boleh dihapus (follow up yang menunjuknya kehilangan template
 * dan meminta BA menyiapkan pesan sendiri).
 */
class Retail_wa_template_model extends MY_Model {

	const KINDS = array('umum' => 'Umum', 'sample' => 'Setelah sample', 'pembelian' => 'Setelah membeli', 'lama' => 'Lama tidak datang',
		'ultah' => 'Ulang tahun');

	/**
	 * Contoh isi template ("Tampilkan contoh isi" & pratinjau, revisi UI 25 Des 2026): customer & produk fiktif.
	 * @param string $toko toko BA ('' = contoh), @param string $ba {nama_ba} BA (Wa_message::sender; '' = contoh)
	 */
	public static function sample_vars($toko, $ba)
	{
		return array('nama' => 'Oline', 'produk' => 'Acne Serum 20 ml',
			'toko' => $toko !== '' ? mb_convert_case(mb_strtolower($toko), MB_CASE_TITLE) : 'Toko Contoh',
			'nama_ba' => $ba !== '' ? $ba : 'Dewi',
			'tanggal_kunjungan' => tanggal_indo(date('Y-m-d'), 'short').' '.date('Y'));
	}

	/** @return array template aktif yang bisa dipakai BA: pribadi dulu, lalu bersama */
	public function usable($user_id)
	{
		return $this->_mine_or_shared($user_id)->where('aktif', 1)->order_by('pemilik_id IS NULL', '', FALSE)
			->order_by('urutan, id')->get('retail_wa_templates')->result_array();
	}

	/** @return array semua template bersama (aktif & nonaktif) */
	public function shared()
	{
		return $this->db->where('pemilik_id IS NULL', NULL, FALSE)->order_by('urutan, id')->get('retail_wa_templates')->result_array();
	}

	/** @return array template pribadi satu BA */
	public function personal($user_id)
	{
		return $this->db->where('pemilik_id', (int) $user_id)->order_by('urutan, id')->get('retail_wa_templates')->result_array();
	}

	public function find($id)
	{
		return $this->db->get_where('retail_wa_templates', array('id' => (int) $id))->row_array() ?: NULL;
	}

	/** Template yang boleh dipakai akun ini (bersama atau pribadinya) — untuk validasi follow up */
	public function usable_one($id, $user_id)
	{
		return $this->_mine_or_shared($user_id)->where('id', (int) $id)->get('retail_wa_templates')->row_array() ?: NULL;
	}

	/**
	 * Template untuk follow up dari LogBook: jenis yang cocok dulu (pribadi lalu bersama), bila tidak ada jenis "umum".
	 * @param string $jenis kunci KINDS
	 * @return array|NULL
	 */
	public function pick($user_id, $jenis)
	{
		return $this->_mine_or_shared($user_id)->where('aktif', 1)->where_in('jenis', array_unique(array($jenis, 'umum')))
			->order_by('jenis <> '.$this->db->escape($jenis), '', FALSE)->order_by('pemilik_id IS NULL', '', FALSE)
			->order_by('urutan, id')->limit(1)->get('retail_wa_templates')->row_array() ?: NULL;
	}

	/**
	 * @param array    $t     nama, jenis, isi, aktif
	 * @param int|NULL $owner pemilik (NULL = template bersama); $id 0 = baru (urutan terakhir milik pemilik itu)
	 */
	public function save($id, array $t, $owner, $user_id)
	{
		$t += array('diubah_oleh' => (int) $user_id, 'diubah_pada' => date('Y-m-d H:i:s'));
		if ($id) return $this->db->where('id', (int) $id)->update('retail_wa_templates', $t);
		$this->_owner_scope($owner);
		$last = (int) $this->db->select_max('urutan')->get('retail_wa_templates')->row('urutan');
		$t += array('pemilik_id' => $owner, 'urutan' => $last + 1);
		$this->db->insert('retail_wa_templates', $t);
	}

	public function delete_personal($id, $user_id)
	{
		$this->db->where(array('id' => (int) $id, 'pemilik_id' => (int) $user_id))->delete('retail_wa_templates');
	}

	protected function _mine_or_shared($user_id)
	{
		return $this->db->group_start()->where('pemilik_id IS NULL', NULL, FALSE)->or_where('pemilik_id', (int) $user_id)->group_end();
	}

	protected function _owner_scope($owner)
	{
		if ($owner === NULL) return $this->db->where('pemilik_id IS NULL', NULL, FALSE);
		return $this->db->where('pemilik_id', (int) $owner);
	}
}

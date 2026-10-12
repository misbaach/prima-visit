<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Hari libur: nasional (kota_id NULL) atau per kota. Tanggal libur tidak dijadwalkan (rotasi bisa melewatinya)
 * dan BA tanpa jadwal di hari libur melihat keterangannya di kartu kunjungan.
 * TL / Admin Wilayah hanya mengelola libur kota di wilayahnya; libur nasional hanya oleh Admin.
 */
class Holiday_model extends MY_Model {

	/**
	 * Libur yang berlaku untuk kota tertentu: nasional + kota itu (libur nasional didahulukan bila tanggalnya sama).
	 *
	 * @param int|int[]|NULL $kota_id satu kota, daftar kota (wilayah Admin Wilayah), atau NULL = hanya nasional
	 * @return array tanggal => baris libur
	 */
	public function for_range($from, $to, $kota_id)
	{
		$cities = array_filter(array_map('intval', (array) $kota_id));
		$this->db->where('tanggal >=', $from)->where('tanggal <=', $to)->group_start()->where('kota_id IS NULL', NULL, FALSE);
		if ($cities) $this->db->or_where_in('kota_id', $cities);
		$this->db->group_end();
		$holidays = array();
		foreach ($this->db->order_by('tanggal, kota_id')->get('holidays')->result_array() as $holiday)
		{
			$holidays += array($holiday['tanggal'] => $holiday);
		}
		return $holidays;
	}

	public function is_holiday($date, $kota_id)
	{
		return (bool) $this->for_range($date, $date, $kota_id);
	}

	/** Daftar libur (nasional + wilayah pengguna) dengan nama kota & hak hapus */
	public function upcoming($from, $to)
	{
		$this->db->select('h.*, c.nama_kota')->from('holidays h')->join('cities c', 'c.id = h.kota_id', 'left')->where('h.tanggal >=', $from)->where('h.tanggal <=', $to);
		if (self::$wilayah !== NULL)
		{
			$this->db->group_start()->where('h.kota_id IS NULL', NULL, FALSE)->or_where_in('h.kota_id', self::$wilayah ?: array(0))->group_end();
		}
		$rows = $this->db->order_by('h.tanggal, h.kota_id')->get()->result_array();
		return array_map(function ($h) {
			$kota_id = $h['kota_id'] !== NULL ? (int) $h['kota_id'] : NULL;
			return array_merge($h, array('kota_id' => $kota_id, 'can_delete' => self::$wilayah === NULL || in_array($kota_id, self::$wilayah, TRUE)));
		}, $rows);
	}

	/** @return array kota_id (0 = nasional) => daftar tanggal */
	public function dates_by_city(array $holidays)
	{
		$dates = array();
		foreach ($holidays as $holiday)
		{
			$dates[(int) $holiday['kota_id']][] = $holiday['tanggal'];
		}
		return $dates;
	}

	/**
	 * @param array $holiday tanggal, keterangan, kota_id (NULL = nasional)
	 * @return int id
	 */
	public function add(array $holiday)
	{
		$kota_id = $holiday['kota_id'] ? (int) $holiday['kota_id'] : NULL;
		if (self::$wilayah !== NULL && ! in_array($kota_id, self::$wilayah, TRUE)) $this->_reject_date('Anda hanya bisa menambah hari libur untuk wilayah Anda sendiri.');
		$existing = $this->_existing($holiday['tanggal'], $kota_id);
		if ($existing) $this->_reject_date($existing['kota_id'] === NULL ? 'Tanggal ini sudah libur nasional.' : 'Tanggal ini sudah ditandai sebagai hari libur wilayah ini.');
		$this->db->insert('holidays', array('tanggal' => $holiday['tanggal'], 'keterangan' => trim($holiday['keterangan']), 'kota_id' => $kota_id));
		return (int) $this->db->insert_id();
	}

	/** Libur nasional atau libur kota ini di tanggal tersebut (nasional didahulukan) */
	protected function _existing($date, $kota_id)
	{
		$this->db->where('tanggal', $date)->group_start()->where('kota_id IS NULL', NULL, FALSE);
		if ($kota_id) $this->db->or_where('kota_id', $kota_id);
		return $this->db->group_end()->order_by('kota_id')->get('holidays')->row_array();
	}

	/** Kesalahan tanggal libur ditampilkan di field tanggal */
	protected function _reject_date($message)
	{
		throw new Domain_exception($message, array('tanggal' => $message));
	}

	public function delete($id)
	{
		$holiday = $this->db->get_where('holidays', array('id' => (int) $id))->row_array();
		$national = $holiday && $holiday['kota_id'] === NULL;
		if ( ! $holiday || (self::$wilayah !== NULL && ! $national && ! in_array((int) $holiday['kota_id'], self::$wilayah, TRUE)))
		{
			throw new Domain_exception('Hari libur tidak ditemukan.', array(), array(), 403);
		}
		if (self::$wilayah !== NULL && $national) throw new Domain_exception('Libur nasional hanya bisa dihapus oleh Admin.', array(), array(), 403);
		$this->db->where('id', (int) $id)->delete('holidays');
	}
}

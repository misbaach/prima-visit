<?php

defined('BASEPATH') OR exit('No direct script access allowed');

class Area_model extends CI_Model {

	/** @return array */
	public function provinces()
	{
		return array_column($this->db->order_by('nama')->get('wil_provinsi')->result_array(), 'nama', 'kode');
	}

	/** @return array */
	public function regencies($provinsi_kode)
	{
		return $this->db->select('kode, nama')->where('provinsi_kode', (string) $provinsi_kode)->order_by('nama')->get('wil_kabupaten')->result_array();
	}

	/** @return array */
	public function districts($kabupaten_kode)
	{
		return $this->db->select('kode, nama')->where('kabupaten_kode', (string) $kabupaten_kode)->order_by('nama')->get('wil_kecamatan')->result_array();
	}

	/**
	 * @return array|NULL 
	 */
	public function district($kecamatan_kode)
	{
		$row = $this->db->select('k.kode kecamatan_kode, k.nama kecamatan, b.kode kabupaten_kode, b.nama kabupaten, p.kode provinsi_kode, p.nama provinsi')
			->from('wil_kecamatan k')->join('wil_kabupaten b', 'b.kode = k.kabupaten_kode')->join('wil_provinsi p', 'p.kode = b.provinsi_kode')
			->where('k.kode', (string) $kecamatan_kode)->get()->row_array();
		return $row ?: NULL;
	}

	public static function label($kecamatan, $kabupaten, $provinsi)
	{
		return $kecamatan ? 'Kec. '.$kecamatan.', '.$kabupaten.', '.$provinsi : '';
	}
}

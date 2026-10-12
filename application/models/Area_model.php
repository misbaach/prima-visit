<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Wilayah administrasi Indonesia (Kepmendagri 2025): provinsi → kabupaten/kota → kecamatan.
 * Kode bertingkat: "35" → "35.71" → "35.71.01", jadi induk bisa diturunkan dari awalan kode.
 * (Bukan "wilayah data" pengguna — itu MY_Model::set_wilayah.)
 */
class Area_model extends CI_Model {

	/** @return array kode => nama provinsi, urut nama */
	public function provinces()
	{
		return array_column($this->db->order_by('nama')->get('wil_provinsi')->result_array(), 'nama', 'kode');
	}

	/** @return array list of array(kode, nama) */
	public function regencies($provinsi_kode)
	{
		return $this->db->select('kode, nama')->where('provinsi_kode', (string) $provinsi_kode)->order_by('nama')->get('wil_kabupaten')->result_array();
	}

	/** @return array list of array(kode, nama) */
	public function districts($kabupaten_kode)
	{
		return $this->db->select('kode, nama')->where('kabupaten_kode', (string) $kabupaten_kode)->order_by('nama')->get('wil_kecamatan')->result_array();
	}

	/**
	 * Kecamatan lengkap dengan kabupaten & provinsinya.
	 *
	 * @return array|NULL array(kecamatan_kode, kecamatan, kabupaten_kode, kabupaten, provinsi_kode, provinsi)
	 */
	public function district($kecamatan_kode)
	{
		$row = $this->db->select('k.kode kecamatan_kode, k.nama kecamatan, b.kode kabupaten_kode, b.nama kabupaten, p.kode provinsi_kode, p.nama provinsi')
			->from('wil_kecamatan k')->join('wil_kabupaten b', 'b.kode = k.kabupaten_kode')->join('wil_provinsi p', 'p.kode = b.provinsi_kode')
			->where('k.kode', (string) $kecamatan_kode)->get()->row_array();
		return $row ?: NULL;
	}

	/** "Kec. Mojoroto, Kota Kediri, Jawa Timur" */
	public static function label($kecamatan, $kabupaten, $provinsi)
	{
		return $kecamatan ? 'Kec. '.$kecamatan.', '.$kabupaten.', '.$provinsi : '';
	}
}

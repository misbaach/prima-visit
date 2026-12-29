<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__.'/Ufi_feed.php';

/**
 * Induk catatan per karyawan & toko dari API pabrik yang disimpan dengan kode pabrik lalu ditautkan belakangan
 * (absensi: Ufi_absensi_model, jadwal: Ufi_jadwal_model) — refactor Tahap 1, 8 Des 2026 (sebelumnya kode kembar di dua model).
 * Turunan mengisi TABLE & ENDPOINT, request_body(), sync() & summary(); tabelnya wajib punya kolom kunci (unik), kode_karyawan,
 * kode_toko, user_id, store_id, disinkron_pada.
 */
abstract class Ufi_record_model extends MY_Model implements Ufi_feed {

	/** tabel tujuan, mis. ufi_absensi */
	const TABLE = '';
	/** endpoint API pabrik, mis. visit_store */
	const ENDPOINT = '';

	public function endpoint()
	{
		return static::ENDPOINT;
	}

	/**
	 * Tautkan ulang semua catatan ke akun & toko: tautan Pengaturan → Kode pabrik (ufi_kode_tautan, migrasi 123) didahulukan,
	 * lalu users.kode_pabrik / stores.kode_pabrik. Semua baris dihitung ulang agar tautan yang diubah / dilepas ikut berlaku.
	 * @return int jumlah catatan yang tautannya berubah
	 */
	public function link()
	{
		$this->db->query('UPDATE '.static::TABLE." x LEFT JOIN ufi_kode_tautan t ON t.jenis = 'karyawan' AND t.kode = x.kode_karyawan
			LEFT JOIN users u ON u.kode_pabrik = x.kode_karyawan SET x.user_id = COALESCE(t.user_id, u.id)");
		$linked = $this->db->affected_rows();
		$this->db->query('UPDATE '.static::TABLE." x LEFT JOIN ufi_kode_tautan t ON t.jenis = 'toko' AND t.kode = x.kode_toko
			LEFT JOIN stores s ON s.kode_pabrik = x.kode_toko SET x.store_id = COALESCE(t.store_id, s.id)");
		return $linked + $this->db->affected_rows();
	}

	/**
	 * Simpan satu catatan menurut kuncinya: baru → tambah, berbeda → timpa (pabrik menang), sama → dibiarkan.
	 * @param array $sum hitungan 'baru' & 'diubah' ikut bertambah
	 */
	protected function _save_record(array $data, array &$sum)
	{
		$old = $this->db->get_where(static::TABLE, array('kunci' => $data['kunci']))->row_array();
		if ( ! $old){
			$this->db->insert(static::TABLE, $data + array('disinkron_pada' => date('Y-m-d H:i:s')));
			$sum['baru']++;
		}
		elseif (array_diff_assoc(array_map('strval', $data), array_map('strval', array_intersect_key($old, $data)))){
			$this->db->where('id', (int) $old['id'])->update(static::TABLE, $data + array('disinkron_pada' => date('Y-m-d H:i:s')));
			$sum['diubah']++;
		}
	}

	/** ISO 8601 (mis. 2026-11-11T09:58:00+07:00) → 'Y-m-d H:i:s' zona waktu aplikasi; NULL bila kosong / tidak terbaca */
	public static function local_time($iso)
	{
		if ($iso === '' || $iso === NULL) return NULL;
		try{
			return (new DateTime($iso))->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
		}
		catch (Exception $e){
			return NULL;
		}
	}
}

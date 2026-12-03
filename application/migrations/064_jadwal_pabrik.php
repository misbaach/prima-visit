<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Jadwal dari API pabrik (endpoint planning_store, 2 Des 2026). Vendor belum mengirim data & contoh jawaban, jadi kolom
 * dipetakan longgar (Ufi_jadwal_model::FIELDS) dan baris aslinya disimpan utuh di data_mentah.
 * - ufi_jadwal: satu baris per jadwal kunjungan (kode pabrik apa adanya + user_id/store_id bila sudah tertaut)
 * - indeks pencocokan jadwal ↔ absensi di ufi_absensi (kode karyawan, tanggal, kode toko)
 * - izin jadwal_pabrik.view untuk semua peran (halaman Jadwal & Kehadiran; cakupan dibatasi per peran di Ufi_jadwal_model)
 */
class Migration_Jadwal_pabrik extends CI_Migration {

	const PERM = 'jadwal_pabrik.view';

	public function up()
	{
		$this->db->query("CREATE TABLE ufi_jadwal (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			kunci VARCHAR(80) NOT NULL,
			kode_jadwal VARCHAR(40) NULL,
			kode_karyawan VARCHAR(30) NOT NULL,
			kode_toko VARCHAR(30) NOT NULL,
			tanggal DATE NOT NULL,
			jam_mulai TIME NULL,
			jam_selesai TIME NULL,
			status VARCHAR(30) NULL,
			data_mentah TEXT NULL,
			user_id BIGINT UNSIGNED NULL,
			store_id BIGINT UNSIGNED NULL,
			disinkron_pada DATETIME NOT NULL,
			UNIQUE KEY uq_jadwal_kunci (kunci),
			KEY idx_jadwal_tanggal (tanggal),
			KEY idx_jadwal_cocok (kode_karyawan, tanggal, kode_toko),
			CONSTRAINT fk_jadwal_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL,
			CONSTRAINT fk_jadwal_store FOREIGN KEY (store_id) REFERENCES stores (id) ON DELETE SET NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		$this->db->query('ALTER TABLE ufi_absensi ADD KEY idx_absensi_cocok (kode_karyawan, tanggal, kode_toko)');
		$this->_permission();
	}

	public function down()
	{
		$this->db->query('DROP TABLE IF EXISTS ufi_jadwal');
		$this->db->query('ALTER TABLE ufi_absensi DROP KEY idx_absensi_cocok');
		$this->db->query("DELETE FROM permissions WHERE kode_fitur = '".self::PERM."'");
	}

	protected function _permission()
	{
		if ($this->db->count_all('permissions') === 0) return;   // instalasi baru: diisi seeder (config/access.php)
		if ( ! $this->db->where('kode_fitur', self::PERM)->count_all_results('permissions')){
			$order = (int) $this->db->select('urutan')->where('kode_fitur', 'absensi_pabrik.view')->get('permissions')->row('urutan');
			$this->db->insert('permissions', array('kode_fitur' => self::PERM, 'nama_fitur' => 'Lihat jadwal & kehadiran dari sistem pabrik',
				'modul' => 'Laporan', 'urutan' => $order));
		}
		$this->db->query("INSERT IGNORE INTO role_permissions (role_id, permission_id)
			SELECT r.id, p.id FROM roles r JOIN permissions p ON p.kode_fitur = '".self::PERM."' WHERE r.kode IN ('admin', 'manager_retail', 'tl', 'ba')");
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Absensi dari API pabrik (2 Des 2026, keputusan pengguna: disimpan dulu, ditautkan saat kode karyawan & toko dari vendor seragam).
 * - ufi_absensi: satu baris per kunjungan/absensi pabrik (kode pabrik apa adanya + user_id/store_id bila sudah tertaut)
 * - izin absensi_pabrik.view untuk Admin & Manager Retail (halaman Absensi Pabrik; butuh juga wilayah.nasional)
 */
class Migration_Absensi_pabrik extends CI_Migration {

	public function up()
	{
		$this->db->query("CREATE TABLE ufi_absensi (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			kunci VARCHAR(80) NOT NULL,
			kode_kunjungan VARCHAR(40) NULL,
			kode_karyawan VARCHAR(30) NOT NULL,
			kode_toko VARCHAR(30) NOT NULL,
			tanggal DATE NOT NULL,
			jam_masuk DATETIME NULL,
			jam_pulang DATETIME NULL,
			validasi VARCHAR(20) NULL,
			status VARCHAR(30) NULL,
			diperbarui_pabrik DATETIME NULL,
			user_id BIGINT UNSIGNED NULL,
			store_id BIGINT UNSIGNED NULL,
			disinkron_pada DATETIME NOT NULL,
			UNIQUE KEY uq_absensi_kunci (kunci),
			KEY idx_absensi_tanggal (tanggal),
			KEY idx_absensi_karyawan (kode_karyawan),
			KEY idx_absensi_toko (kode_toko),
			CONSTRAINT fk_absensi_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL,
			CONSTRAINT fk_absensi_store FOREIGN KEY (store_id) REFERENCES stores (id) ON DELETE SET NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		$this->_permission();
	}

	public function down()
	{
		$this->db->query('DROP TABLE IF EXISTS ufi_absensi');
		$this->db->query("DELETE FROM permissions WHERE kode_fitur = 'absensi_pabrik.view'");
	}

	protected function _permission()
	{
		if ($this->db->count_all('permissions') === 0) return;   // instalasi baru: diisi seeder (config/access.php)
		if ( ! $this->db->where('kode_fitur', 'absensi_pabrik.view')->count_all_results('permissions')){
			$order = (int) $this->db->select('urutan')->where('kode_fitur', 'kunjungan_tl.view')->get('permissions')->row('urutan');
			$this->db->insert('permissions', array('kode_fitur' => 'absensi_pabrik.view', 'nama_fitur' => 'Lihat absensi dari sistem pabrik', 'modul' => 'Laporan', 'urutan' => $order));
		}
		$this->db->query("INSERT IGNORE INTO role_permissions (role_id, permission_id)
			SELECT r.id, p.id FROM roles r JOIN permissions p ON p.kode_fitur = 'absensi_pabrik.view' WHERE r.kode IN ('admin', 'manager_retail')");
	}
}

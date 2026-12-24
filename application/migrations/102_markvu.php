<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Analisis Kulit Mark-Vu Retail — Tahap 1 (keputusan 24 Des 2026, docs/keputusan/2026-12-24-markvu-retail.md).
 * - markvu_checks: satu baris per QR (cfxh unik); customer_id NULL = "Belum terhubung" (customer tanpa nomor HP);
 *   data = ringkasan laporan (JSON Markvu_report::normalize); tautan asli disimpan tetapi tidak pernah ditulis ke log/ekspor.
 * - izin markvu.scan (BA, TL, Admin), markvu.view (BA, TL, Manager Retail, Admin), markvu.delete (Admin).
 */
class Migration_Markvu extends CI_Migration {

	const GRANTS = array(
		'markvu.scan'   => array('admin', 'ba', 'tl'),
		'markvu.view'   => array('admin', 'ba', 'tl', 'manager_retail'),
		'markvu.delete' => array('admin'),
	);

	public function up()
	{
		$this->db->query("CREATE TABLE markvu_checks (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				cfxh CHAR(36) NOT NULL COMMENT 'Kode pemeriksaan Mark-Vu dari QR — satu QR satu hasil',
				jgbm CHAR(36) NOT NULL COMMENT 'Kode toko di sistem vendor',
				tautan VARCHAR(255) NOT NULL COMMENT 'Laporan asli; siapa pun pemegangnya bisa membuka — jangan ke log/ekspor/WA',
				customer_id BIGINT UNSIGNED NULL COMMENT 'NULL = Belum terhubung',
				store_id BIGINT UNSIGNED NOT NULL,
				kota_id BIGINT UNSIGNED NOT NULL,
				tanggal_pemeriksaan DATE NOT NULL,
				nomor_cek VARCHAR(30) NOT NULL,
				skor TINYINT UNSIGNED NULL COMMENT 'Skor total 0–100',
				usia_kulit TINYINT UNSIGNED NULL,
				masalah_utama VARCHAR(100) NULL,
				nama VARCHAR(150) NOT NULL COMMENT 'Nama customer saat disimpan (dipakai selama belum terhubung)',
				data MEDIUMTEXT NOT NULL COMMENT 'Ringkasan laporan (JSON)',
				dibuat_oleh BIGINT UNSIGNED NOT NULL,
				persetujuan_pada DATETIME NOT NULL COMMENT 'Customer setuju hasil & foto disimpan (UU PDP)',
				dibuat_pada DATETIME NOT NULL,
				UNIQUE KEY uq_mv_cfxh (cfxh),
				KEY idx_mv_customer (customer_id, tanggal_pemeriksaan),
				KEY idx_mv_store (store_id, tanggal_pemeriksaan),
				KEY idx_mv_kota (kota_id, tanggal_pemeriksaan),
				CONSTRAINT fk_mv_customer FOREIGN KEY (customer_id) REFERENCES customers(id),
				CONSTRAINT fk_mv_store FOREIGN KEY (store_id) REFERENCES stores(id),
				CONSTRAINT fk_mv_kota FOREIGN KEY (kota_id) REFERENCES cities(id),
				CONSTRAINT fk_mv_user FOREIGN KEY (dibuat_oleh) REFERENCES users(id)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		$this->_grants();
	}

	public function down()
	{
		$this->db->where_in('kode_fitur', array_keys(self::GRANTS))->delete('permissions');   // role_permissions ikut (FK CASCADE)
		$this->db->query('DROP TABLE markvu_checks');
	}

	protected function _grants()
	{
		if ($this->db->count_all('roles') === 0) return;   // instalasi baru: permission diisi seeder (config/access.php)
		$this->config->load('access', TRUE);
		$permissions = array_column($this->config->item('access')['permissions'], NULL, 'kode_fitur');
		foreach (self::GRANTS as $kode => $roles){
			if ( ! $this->db->where('kode_fitur', $kode)->count_all_results('permissions')){
				$order = (int) $this->db->select_max('urutan')->get('permissions')->row('urutan');
				$this->db->insert('permissions', $permissions[$kode] + array('urutan' => $order + 1));
			}
			$this->db->query('INSERT IGNORE INTO role_permissions (role_id, permission_id)
				SELECT r.id, p.id FROM roles r JOIN permissions p ON p.kode_fitur = ? WHERE r.kode IN ?', array($kode, $roles));
		}
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Tester Primaderma Center (keputusan 16 Des 2026 — docs/keputusan/2026-12-16-tester-pdc.md; membalik K5 soal tester):
 * - pdc_testers: tester fisik yang dipajang per barang Jubelio — exp, kondisi terakhir (isi/wadah/kualitas seperti tester
 *   retail), status dipajang/ditarik, siapa & kapan memajang, mengecek, menarik
 * - pdc_tester_logs: riwayat tiap pajang / cek / tarik
 * - izin pdc.tester: Admin & semua peran PDC
 */
class Migration_Pdc_tester extends CI_Migration {

	const GRANTS = array('pdc.tester' => array('admin', 'admin_pdc', 'supervisor_pdc', 'ba_pdc'));

	public function up()
	{
		$this->db->query("CREATE TABLE pdc_testers (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			kode_barang VARCHAR(60) NOT NULL,
			nama_barang VARCHAR(255) NOT NULL DEFAULT '',
			exp DATE NOT NULL COMMENT 'tanggal kedaluwarsa tester',
			status ENUM('dipajang','ditarik') NOT NULL DEFAULT 'dipajang',
			isi VARCHAR(30) NOT NULL, wadah VARCHAR(30) NOT NULL, kualitas VARCHAR(30) NOT NULL,
			catatan VARCHAR(255) NULL,
			dicek_oleh BIGINT UNSIGNED NULL, dicek_pada DATETIME NOT NULL,
			dipajang_oleh BIGINT UNSIGNED NULL, dipajang_pada DATETIME NOT NULL,
			ditarik_oleh BIGINT UNSIGNED NULL, ditarik_pada DATETIME NULL, alasan_tarik VARCHAR(255) NULL,
			KEY idx_pt_status (status, exp),
			KEY idx_pt_kode (kode_barang),
			CONSTRAINT fk_pt_check FOREIGN KEY (dicek_oleh) REFERENCES users(id) ON DELETE SET NULL,
			CONSTRAINT fk_pt_put FOREIGN KEY (dipajang_oleh) REFERENCES users(id) ON DELETE SET NULL,
			CONSTRAINT fk_pt_pull FOREIGN KEY (ditarik_oleh) REFERENCES users(id) ON DELETE SET NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		$this->db->query("CREATE TABLE pdc_tester_logs (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			tester_id BIGINT UNSIGNED NOT NULL,
			aksi ENUM('pajang','cek','tarik') NOT NULL,
			exp DATE NOT NULL,
			isi VARCHAR(30) NOT NULL, wadah VARCHAR(30) NOT NULL, kualitas VARCHAR(30) NOT NULL,
			catatan VARCHAR(255) NULL,
			oleh BIGINT UNSIGNED NULL,
			pada DATETIME NOT NULL,
			KEY idx_ptl_tester (tester_id, id),
			CONSTRAINT fk_ptl_tester FOREIGN KEY (tester_id) REFERENCES pdc_testers(id) ON DELETE CASCADE,
			CONSTRAINT fk_ptl_user FOREIGN KEY (oleh) REFERENCES users(id) ON DELETE SET NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		$this->_grants();
	}

	public function down()
	{
		$this->db->where_in('kode_fitur', array_keys(self::GRANTS))->delete('permissions');   // role_permissions ikut (FK CASCADE)
		$this->db->query('DROP TABLE IF EXISTS pdc_tester_logs');
		$this->db->query('DROP TABLE IF EXISTS pdc_testers');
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

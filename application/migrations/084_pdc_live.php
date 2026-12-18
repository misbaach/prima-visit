<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Live selling BA PDC — Tahap 1 laporan harian (rancangan 18 Des 2026 — docs/keputusan/2026-12-18-live-selling-pdc.md):
 * - pdc_live_accounts: akun live per platform (Shopee / TikTok), toko Primaderma Official atau mitra
 * - pdc_live_hosts: BA penanggung jawab akun, berlaku sejak tanggal tertentu (NULL = tanpa BA)
 * - pdc_live_targets: target durasi live per BA per hari, berlaku sejak tanggal tertentu (0 = tanpa target)
 * - pdc_live_sessions: laporan sesi dari BA — jam mulai, durasi, foto layar "Live Berakhir", omzet sementara
 * - izin pdc.live (Admin & semua peran PDC), pdc.live_verify (Admin, Admin & Supervisor PDC), pdc.live_settings (Admin & Admin PDC)
 */
class Migration_Pdc_live extends CI_Migration {

	const GRANTS = array(
		'pdc.live'          => array('admin', 'admin_pdc', 'supervisor_pdc', 'ba_pdc'),
		'pdc.live_verify'   => array('admin', 'admin_pdc', 'supervisor_pdc'),
		'pdc.live_settings' => array('admin', 'admin_pdc'),
	);
	const TABLES = array('pdc_live_sessions', 'pdc_live_targets', 'pdc_live_hosts', 'pdc_live_accounts');

	public function up()
	{
		$this->db->query("CREATE TABLE pdc_live_accounts (
			id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			platform ENUM('shopee','tiktok') NOT NULL,
			nama_toko VARCHAR(120) NOT NULL,
			pemilik ENUM('primaderma','mitra') NOT NULL DEFAULT 'primaderma',
			nama_mitra VARCHAR(120) NULL,
			shopee_user_id VARCHAR(30) NULL COMMENT 'User Id toko di ekspor Shopee (Tahap 2)',
			aktif TINYINT(1) NOT NULL DEFAULT 1,
			dibuat_oleh BIGINT UNSIGNED NULL, dibuat_pada DATETIME NOT NULL,
			UNIQUE KEY uq_pla_toko (platform, nama_toko),
			CONSTRAINT fk_pla_user FOREIGN KEY (dibuat_oleh) REFERENCES users(id) ON DELETE SET NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		$this->db->query("CREATE TABLE pdc_live_hosts (
			id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			akun_id INT UNSIGNED NOT NULL,
			user_id BIGINT UNSIGNED NULL COMMENT 'NULL = akun tanpa BA mulai tanggal ini',
			berlaku_sejak DATE NOT NULL,
			dibuat_oleh BIGINT UNSIGNED NULL, dibuat_pada DATETIME NOT NULL,
			UNIQUE KEY uq_plh_akun (akun_id, berlaku_sejak),
			KEY idx_plh_user (user_id),
			CONSTRAINT fk_plh_akun FOREIGN KEY (akun_id) REFERENCES pdc_live_accounts(id) ON DELETE CASCADE,
			CONSTRAINT fk_plh_ba FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
			CONSTRAINT fk_plh_user FOREIGN KEY (dibuat_oleh) REFERENCES users(id) ON DELETE SET NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		$this->db->query("CREATE TABLE pdc_live_targets (
			id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			user_id BIGINT UNSIGNED NOT NULL,
			menit_per_hari SMALLINT UNSIGNED NOT NULL COMMENT '0 = tanpa target',
			berlaku_sejak DATE NOT NULL,
			dibuat_oleh BIGINT UNSIGNED NULL, dibuat_pada DATETIME NOT NULL,
			UNIQUE KEY uq_plt_user (user_id, berlaku_sejak),
			CONSTRAINT fk_plt_ba FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
			CONSTRAINT fk_plt_user FOREIGN KEY (dibuat_oleh) REFERENCES users(id) ON DELETE SET NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		$this->_sessions();
		$this->_grants();
	}

	public function down()
	{
		$this->db->where_in('kode_fitur', array_keys(self::GRANTS))->delete('permissions');   // role_permissions ikut (FK CASCADE)
		foreach (self::TABLES as $table) $this->db->query('DROP TABLE IF EXISTS '.$table);
	}

	protected function _sessions()
	{
		$this->db->query("CREATE TABLE pdc_live_sessions (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			akun_id INT UNSIGNED NOT NULL,
			user_id BIGINT UNSIGNED NOT NULL COMMENT 'BA pelapor = penanggung jawab akun pada tanggal sesi',
			mulai DATETIME NOT NULL,
			durasi_detik INT UNSIGNED NOT NULL,
			foto VARCHAR(80) NOT NULL COMMENT 'live/<uuid>.webp — foto layar Live Berakhir',
			omzet_sementara BIGINT UNSIGNED NULL,
			catatan VARCHAR(255) NULL,
			dibuat_pada DATETIME NOT NULL, diubah_pada DATETIME NULL,
			KEY idx_pls_user (user_id, mulai),
			KEY idx_pls_akun (akun_id, mulai),
			CONSTRAINT fk_pls_akun FOREIGN KEY (akun_id) REFERENCES pdc_live_accounts(id),
			CONSTRAINT fk_pls_user FOREIGN KEY (user_id) REFERENCES users(id)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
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

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Keamanan login:
 * - login_attempts: percobaan gagal per email & per IP (pembatasan brute force tidak lagi di sesi,
 *   yang bisa dihindari penyerang dengan menghapus cookie).
 * - users.wajib_ganti_sandi: akun wajib mengganti kata sandi sebelum memakai aplikasi
 *   (otomatis bila masih memakai kata sandi bawaan / hasil reset Admin).
 */
class Migration_Keamanan_login extends CI_Migration {

	public function up()
	{
		$this->db->query("CREATE TABLE login_attempts (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				email VARCHAR(150) NOT NULL,
				ip VARCHAR(45) NOT NULL,
				dicoba_pada DATETIME NOT NULL,
				KEY idx_la_email (email, dicoba_pada),
				KEY idx_la_ip (ip, dicoba_pada)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		$this->db->query('ALTER TABLE users ADD COLUMN wajib_ganti_sandi TINYINT(1) NOT NULL DEFAULT 0 AFTER kata_sandi');
	}

	public function down()
	{
		$this->db->query('ALTER TABLE users DROP COLUMN wajib_ganti_sandi');
		$this->db->query('DROP TABLE login_attempts');
	}
}

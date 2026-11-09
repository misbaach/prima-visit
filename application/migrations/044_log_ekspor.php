<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Log ekspor: setiap unduhan Excel tercatat (siapa, data apa, filter, jumlah baris, IP, waktu) — dilihat Admin di
 * Akun & Akses → Log Ekspor (Export_log_model). Ekspor yang ditolak karena melebihi batas juga dicatat (ditolak = 1).
 */
class Migration_Log_ekspor extends CI_Migration {

	public function up()
	{
		$this->db->query('CREATE TABLE export_logs (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			user_id BIGINT UNSIGNED NULL, jenis VARCHAR(60) NOT NULL, judul VARCHAR(80) NOT NULL, filter VARCHAR(500) NOT NULL DEFAULT \'\',
			baris INT UNSIGNED NOT NULL DEFAULT 0, ditolak TINYINT(1) NOT NULL DEFAULT 0, ip VARCHAR(45) NOT NULL DEFAULT \'\', dibuat_pada DATETIME NOT NULL,
			KEY idx_export_waktu (dibuat_pada), KEY idx_export_user (user_id, dibuat_pada),
			CONSTRAINT fk_export_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
	}

	public function down()
	{
		$this->db->query('DROP TABLE export_logs');
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Live selling BA PDC — Tahap 2b verifikasi bulan (docs/keputusan/2026-12-18-live-selling-pdc.md §4.7):
 * pdc_live_reviews = riwayat verifikasi per BA per bulan (ajukan → setujui / kembalikan, buka kunci). Status bulan = aksi
 * terakhir; bulan "diajukan" atau "disetujui" terkunci untuk laporan harian & unggah ekspor. Izin memakai pdc.live (ajukan),
 * pdc.live_verify (setujui / kembalikan) dan pdc.live_settings (buka kunci) dari migrasi 084.
 */
class Migration_Pdc_live_verifikasi extends CI_Migration {

	public function up()
	{
		$this->db->query("CREATE TABLE pdc_live_reviews (
			id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			user_id BIGINT UNSIGNED NOT NULL COMMENT 'BA yang bulannya diverifikasi',
			bulan CHAR(7) NOT NULL COMMENT 'Y-m',
			aksi ENUM('ajukan','setujui','kembalikan','buka') NOT NULL,
			catatan VARCHAR(255) NULL,
			oleh BIGINT UNSIGNED NULL, pada DATETIME NOT NULL,
			KEY idx_plr_ba (user_id, bulan, id),
			KEY idx_plr_bulan (bulan),
			CONSTRAINT fk_plr_ba FOREIGN KEY (user_id) REFERENCES users(id),
			CONSTRAINT fk_plr_oleh FOREIGN KEY (oleh) REFERENCES users(id) ON DELETE SET NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	}

	public function down()
	{
		$this->db->query('DROP TABLE IF EXISTS pdc_live_reviews');
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Live selling BA PDC — Tahap 3 insentif (docs/keputusan/2026-12-18-live-selling-pdc.md §13).
 * pdc_live_incentive_rules = rumus insentif yang diatur Admin PDC, berlaku sejak bulan tertentu (rumus terbaru yang sudah
 * berlaku dipakai). pdc_live_incentives = angka insentif yang dibekukan saat bulan BA disetujui (rumus disalin utuh), dihapus
 * saat kunci dibuka — perubahan rumus tidak mengubah bulan yang sudah disetujui. Izin memakai pdc.live_settings (084).
 */
class Migration_Pdc_live_insentif extends CI_Migration {

	public function up()
	{
		$this->db->query("CREATE TABLE pdc_live_incentive_rules (
			id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			berlaku_sejak CHAR(7) NOT NULL COMMENT 'Y-m — dipakai untuk bulan ini dan sesudahnya sampai ada rumus yang lebih baru',
			persen_shopee DECIMAL(5,2) NOT NULL DEFAULT 0 COMMENT 'persen dari omzet final Shopee',
			persen_tiktok DECIMAL(5,2) NOT NULL DEFAULT 0 COMMENT 'persen dari omzet final TikTok',
			rp_per_jam INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'rupiah per jam live (0 = tidak dipakai)',
			tingkat VARCHAR(1000) NULL COMMENT 'JSON [{min, persen}]: bonus persen dari omzet final total bila total >= min',
			catatan VARCHAR(255) NULL,
			diubah_oleh BIGINT UNSIGNED NULL, diubah_pada DATETIME NOT NULL,
			UNIQUE KEY uq_plir_sejak (berlaku_sejak),
			CONSTRAINT fk_plir_oleh FOREIGN KEY (diubah_oleh) REFERENCES users(id) ON DELETE SET NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		$this->db->query("CREATE TABLE pdc_live_incentives (
			user_id BIGINT UNSIGNED NOT NULL COMMENT 'BA',
			bulan CHAR(7) NOT NULL COMMENT 'Y-m',
			aturan_id INT UNSIGNED NULL,
			aturan VARCHAR(1200) NULL COMMENT 'JSON salinan rumus saat disetujui; NULL = belum ada rumus',
			omzet_shopee BIGINT NOT NULL DEFAULT 0, omzet_tiktok BIGINT NOT NULL DEFAULT 0,
			detik INT UNSIGNED NOT NULL DEFAULT 0,
			insentif_omzet BIGINT NOT NULL DEFAULT 0, insentif_tingkat BIGINT NOT NULL DEFAULT 0,
			insentif_jam BIGINT NOT NULL DEFAULT 0, insentif_total BIGINT NOT NULL DEFAULT 0,
			dihitung_pada DATETIME NOT NULL,
			PRIMARY KEY (user_id, bulan),
			KEY idx_pli_bulan (bulan),
			CONSTRAINT fk_pli_ba FOREIGN KEY (user_id) REFERENCES users(id),
			CONSTRAINT fk_pli_aturan FOREIGN KEY (aturan_id) REFERENCES pdc_live_incentive_rules(id) ON DELETE SET NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	}

	public function down()
	{
		$this->db->query('DROP TABLE IF EXISTS pdc_live_incentives');
		$this->db->query('DROP TABLE IF EXISTS pdc_live_incentive_rules');
	}
}

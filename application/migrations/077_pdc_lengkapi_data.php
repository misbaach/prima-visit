<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Lengkapi data pelanggan & antrean pembeli tanpa nomor Primaderma Center (keputusan 16 Des 2026 —
 * docs/keputusan/2026-12-16-lengkapi-data-pdc.md):
 * - pdc_customer_fills: jejak isian tanggal lahir / gender oleh peran PDC (hanya kolom yang masih kosong)
 * - jubelio_contacts & jubelio_orders: kaitan manual (pelanggan | umum) + siapa & kapan — kontak bernomor tersamar dikaitkan
 *   ke pelanggan (order lama & berikutnya ikut), order tanpa kontak dikaitkan per order; sinkron tidak menghapus kaitan ini
 * - pdc_task_skips.jenis + 'lengkapi' (tugas "Lengkapi data" di Tugas Hari Ini)
 */
class Migration_Pdc_lengkapi_data extends CI_Migration {

	const LINK_TABLES = array('jubelio_contacts' => 'jc', 'jubelio_orders' => 'jo');
	const SKIP_TYPES  = "'ulang_tahun','baru','perhatian','aturan'";

	public function up()
	{
		$this->db->query("CREATE TABLE pdc_customer_fills (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			customer_id BIGINT UNSIGNED NOT NULL,
			kolom ENUM('tanggal_lahir','gender') NOT NULL,
			nilai VARCHAR(20) NOT NULL,
			oleh BIGINT UNSIGNED NULL,
			pada DATETIME NOT NULL,
			KEY idx_pcf_customer (customer_id, id),
			CONSTRAINT fk_pcf_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
			CONSTRAINT fk_pcf_user FOREIGN KEY (oleh) REFERENCES users(id) ON DELETE SET NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		foreach (self::LINK_TABLES as $table => $p) {
			$this->db->query("ALTER TABLE $table ADD kaitan ENUM('pelanggan','umum') NULL COMMENT 'kaitan manual pembeli tanpa nomor valid',
				ADD kaitan_oleh BIGINT UNSIGNED NULL, ADD kaitan_pada DATETIME NULL,
				ADD CONSTRAINT fk_{$p}_linker FOREIGN KEY (kaitan_oleh) REFERENCES users(id) ON DELETE SET NULL");
		}
		$this->db->query('ALTER TABLE pdc_task_skips MODIFY jenis ENUM('.self::SKIP_TYPES.",'lengkapi') NOT NULL");
	}

	public function down()
	{
		$this->db->query("DELETE FROM pdc_task_skips WHERE jenis = 'lengkapi'");
		$this->db->query('ALTER TABLE pdc_task_skips MODIFY jenis ENUM('.self::SKIP_TYPES.') NOT NULL');
		foreach (self::LINK_TABLES as $table => $p) {
			$this->db->query("ALTER TABLE $table DROP FOREIGN KEY fk_{$p}_linker");
			$this->db->query("ALTER TABLE $table DROP COLUMN kaitan, DROP COLUMN kaitan_oleh, DROP COLUMN kaitan_pada");
		}
		$this->db->query('DROP TABLE IF EXISTS pdc_customer_fills');
	}
}

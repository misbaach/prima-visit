<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Penanda Laporan Pembeli Online (26 Des 2026, docs/keputusan/2026-12-26-pembeli-online-v2.md §2 no. 8, PR 5): kenaikan harga,
 * promo, kampanye — tanggal mulai (+ selesai untuk promo / kampanye), boleh satu barang. Dipakai grafik harian sebelum / sesudah.
 */
class Migration_Penanda_online extends CI_Migration {

	public function up()
	{
		$this->db->query("CREATE TABLE IF NOT EXISTS online_markers (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			jenis ENUM('harga','promo','kampanye','lain') NOT NULL, judul VARCHAR(120) NOT NULL,
			mulai DATE NOT NULL, sampai DATE NULL COMMENT 'NULL = satu hari',
			kode_barang VARCHAR(60) NULL COMMENT 'kode barang Jubelio; NULL = semua barang',
			dibuat_oleh BIGINT UNSIGNED NULL, dibuat_pada DATETIME NOT NULL,
			KEY idx_om_mulai (mulai), KEY fk_om_user (dibuat_oleh),
			CONSTRAINT fk_om_user FOREIGN KEY (dibuat_oleh) REFERENCES users (id) ON DELETE SET NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	}

	public function down()
	{
		$this->db->query('DROP TABLE IF EXISTS online_markers');
	}
}

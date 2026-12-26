<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Usulan paket Pola produk Pembeli Online (26 Des 2026, docs/keputusan/2026-12-26-pembeli-online-v2.md §3 PR 3): pasangan barang
 * yang sering dibeli bersama dan diusulkan tim PDC jadi paket. kode_a < kode_b agar satu pasangan hanya tersimpan sekali.
 */
class Migration_Paket_online extends CI_Migration {

	public function up()
	{
		$this->db->query("CREATE TABLE IF NOT EXISTS online_bundles (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			kode_a VARCHAR(60) NOT NULL, kode_b VARCHAR(60) NOT NULL COMMENT 'kode barang Jubelio, kode_a < kode_b',
			diusulkan_oleh BIGINT UNSIGNED NULL, diusulkan_pada DATETIME NOT NULL,
			UNIQUE KEY uq_obd_pair (kode_a, kode_b), KEY fk_obd_user (diusulkan_oleh),
			CONSTRAINT fk_obd_user FOREIGN KEY (diusulkan_oleh) REFERENCES users (id) ON DELETE SET NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	}

	public function down()
	{
		$this->db->query('DROP TABLE IF EXISTS online_bundles');
	}
}

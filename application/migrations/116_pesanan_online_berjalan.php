<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Pesanan online yang masih berjalan (27 Des 2026, docs/keputusan/2026-12-26-pembeli-online-v2.md catatan PR pesanan berjalan):
 * pesanan Shopee & Tokopedia yang sudah diproses di Jubelio tetapi belum Selesai, 14 hari terakhir. Hanya untuk grafik penanda
 * Laporan agar hari-hari terakhir tidak tampak sepi; dihapus saat pesanannya Selesai (masuk online_orders) atau batal. Terpisah dari
 * online_orders supaya daftar pembeli, siklus belanja, dan laporan lain tetap hanya menghitung pesanan Selesai. Tanpa data pembeli.
 */
class Migration_Pesanan_online_berjalan extends CI_Migration {

	public function up()
	{
		$this->db->query("CREATE TABLE IF NOT EXISTS online_orders_berjalan (
			salesorder_id BIGINT UNSIGNED NOT NULL PRIMARY KEY COMMENT 'id Jubelio',
			platform ENUM('shopee','tokopedia') NOT NULL,
			tanggal DATETIME NOT NULL COMMENT 'waktu pesanan dibuat (WIB)',
			nilai_barang DECIMAL(14,0) NOT NULL DEFAULT 0 COMMENT 'jumlah baris barang (tanpa ongkir), sama dengan online_orders',
			status VARCHAR(30) NOT NULL DEFAULT '' COMMENT 'channel_status Jubelio, mis. Processing / Ready To Ship',
			disinkron_pada DATETIME NOT NULL,
			KEY idx_oob_tanggal (tanggal)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		$this->db->query("CREATE TABLE IF NOT EXISTS online_berjalan_items (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			salesorder_id BIGINT UNSIGNED NOT NULL,
			kode_barang VARCHAR(60) NOT NULL DEFAULT '', qty DECIMAL(12,2) NOT NULL DEFAULT 0,
			KEY fk_obi_order (salesorder_id),
			CONSTRAINT fk_obi_order FOREIGN KEY (salesorder_id) REFERENCES online_orders_berjalan (salesorder_id) ON DELETE CASCADE
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	}

	public function down()
	{
		$this->db->query('DROP TABLE IF EXISTS online_berjalan_items');
		$this->db->query('DROP TABLE IF EXISTS online_orders_berjalan');
	}
}

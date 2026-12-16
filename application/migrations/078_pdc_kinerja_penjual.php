<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Kinerja per penjual Primaderma Center (keputusan 16 Des 2026 — docs/keputusan/2026-12-16-kinerja-penjual-pdc.md):
 * - jubelio_salesmen: penjual/kasir dari detail order Jubelio (salesmen_id, salesmen_name) + tautan ke akun Prima Field
 *   (diatur Admin & Admin PDC, izin pdc.settings) — tautan menggabungkan angka penjualan dengan follow up akun itu
 * - jubelio_orders.salesmen_id: penjual order; penjual_dibaca = detail order sudah dibaca sejak migrasi ini. Order lama (0)
 *   disusul bertahap oleh sinkron (Jubelio_sync_model::_salesmen), terbaru dulu
 */
class Migration_Pdc_kinerja_penjual extends CI_Migration {

	public function up()
	{
		$this->db->query("CREATE TABLE jubelio_salesmen (
			salesmen_id INT UNSIGNED NOT NULL PRIMARY KEY,
			nama VARCHAR(150) NOT NULL,
			user_id BIGINT UNSIGNED NULL COMMENT 'akun Prima Field penjual ini',
			ditautkan_oleh BIGINT UNSIGNED NULL,
			ditautkan_pada DATETIME NULL,
			dilihat_pada DATETIME NOT NULL COMMENT 'terakhir muncul di detail order',
			KEY idx_js_user (user_id),
			CONSTRAINT fk_js_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
			CONSTRAINT fk_js_linker FOREIGN KEY (ditautkan_oleh) REFERENCES users(id) ON DELETE SET NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		$this->db->query("ALTER TABLE jubelio_orders ADD salesmen_id INT UNSIGNED NULL COMMENT 'penjual (jubelio_salesmen)',
			ADD penjual_dibaca TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = penjual sudah dibaca dari detail order',
			ADD KEY idx_jo_salesmen (salesmen_id, tanggal), ADD KEY idx_jo_penjual_dibaca (penjual_dibaca, tanggal)");
	}

	public function down()
	{
		$this->db->query('ALTER TABLE jubelio_orders DROP KEY idx_jo_salesmen, DROP KEY idx_jo_penjual_dibaca,
			DROP COLUMN salesmen_id, DROP COLUMN penjual_dibaca');
		$this->db->query('DROP TABLE IF EXISTS jubelio_salesmen');
	}
}

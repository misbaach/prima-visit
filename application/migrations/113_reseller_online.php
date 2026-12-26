<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Reseller Pembeli Online (26 Des 2026, docs/keputusan/2026-12-26-pembeli-online-v2.md §2.4): sistem hanya menandai "kemungkinan
 * reseller" (Online_buyer_model::RESELLER_SQL); putusan Ya / Bukan dari tim PDC disimpan di sini beserta siapa & kapan.
 */
class Migration_Reseller_online extends CI_Migration {

	public function up()
	{
		$this->db->query("ALTER TABLE online_buyers
			ADD COLUMN reseller ENUM('ya','bukan') NULL COMMENT 'putusan tim PDC; NULL = belum diputuskan' AFTER ditautkan_pada,
			ADD COLUMN reseller_oleh BIGINT UNSIGNED NULL AFTER reseller, ADD COLUMN reseller_pada DATETIME NULL AFTER reseller_oleh,
			ADD KEY fk_ob_reseller (reseller_oleh),
			ADD CONSTRAINT fk_ob_reseller FOREIGN KEY (reseller_oleh) REFERENCES users (id) ON DELETE SET NULL");
	}

	public function down()
	{
		$this->db->query('ALTER TABLE online_buyers DROP FOREIGN KEY fk_ob_reseller');
		$this->db->query('ALTER TABLE online_buyers DROP INDEX fk_ob_reseller, DROP COLUMN reseller_pada, DROP COLUMN reseller_oleh,
			DROP COLUMN reseller');
	}
}

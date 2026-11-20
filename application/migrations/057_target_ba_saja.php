<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Target hanya per BA (20 Nov 2026, keputusan pengguna): target per toko ditiadakan — selama ini hanya bisa diisi di
 * Target & KPI dan tidak dipakai dashboard, Performa BA, maupun "Perlu perhatian".
 * - baris target toko DIHAPUS (tidak bisa dibalik; keputusan pengguna)
 * - kolom store_id, scope_key (generated) & indeks/FK-nya dihapus; ba_id wajib; unik per (periode, ba_id)
 */
class Migration_Target_ba_saja extends CI_Migration {

	public function up()
	{
		$this->db->query('DELETE FROM kpi_targets WHERE store_id IS NOT NULL OR ba_id IS NULL');
		$this->db->query('ALTER TABLE kpi_targets DROP FOREIGN KEY fk_target_store');
		$this->db->query('ALTER TABLE kpi_targets DROP INDEX uq_target, DROP INDEX idx_target_store, DROP COLUMN scope_key, DROP COLUMN store_id,
			MODIFY ba_id BIGINT UNSIGNED NOT NULL, ADD UNIQUE KEY uq_target (periode, ba_id)');
	}

	/** Struktur kembali; target toko yang dihapus tidak kembali */
	public function down()
	{
		$this->db->query("ALTER TABLE kpi_targets DROP INDEX uq_target, MODIFY ba_id BIGINT UNSIGNED NULL,
			ADD COLUMN store_id BIGINT UNSIGNED NULL AFTER periode,
			ADD COLUMN scope_key VARCHAR(24) GENERATED ALWAYS AS (IF(store_id IS NOT NULL, CONCAT('toko:', store_id), CONCAT('ba:', ba_id))) STORED AFTER ba_id,
			ADD KEY idx_target_store (store_id), ADD UNIQUE KEY uq_target (periode, scope_key),
			ADD CONSTRAINT fk_target_store FOREIGN KEY (store_id) REFERENCES stores(id)");
	}
}

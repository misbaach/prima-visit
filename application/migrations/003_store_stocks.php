<?php

defined('BASEPATH') OR exit('No direct script access allowed');

class Migration_Store_stocks extends CI_Migration {

	public function up()
	{
		$this->db->query(
			"CREATE TABLE store_stocks (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				store_id BIGINT UNSIGNED NOT NULL,
				produk_id BIGINT UNSIGNED NOT NULL,
				stok INT NOT NULL DEFAULT 0,
				diperbarui_pada DATETIME NULL,
				UNIQUE KEY uq_store_produk (store_id, produk_id),
				KEY idx_ss_produk (produk_id),
				CONSTRAINT fk_ss_store FOREIGN KEY (store_id) REFERENCES stores(id) ON DELETE CASCADE,
				CONSTRAINT fk_ss_produk FOREIGN KEY (produk_id) REFERENCES products(id) ON DELETE CASCADE
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

		$this->db->query('ALTER TABLE stock_movements
			ADD COLUMN store_id BIGINT UNSIGNED NULL AFTER produk_id,
			ADD KEY idx_sm_store_waktu (store_id, waktu),
			ADD CONSTRAINT fk_sm_store FOREIGN KEY (store_id) REFERENCES stores(id)');

		$this->db->query("UPDATE stock_movements m
			JOIN logbooks l ON l.id = m.referensi_id
			JOIN visits v ON v.id = l.visit_id
			SET m.store_id = v.store_id
			WHERE m.sumber = 'LogBook'");

		$this->db->query('ALTER TABLE logbook_items MODIFY jumlah INT NULL');
		$this->db->query("UPDATE logbook_items SET jumlah = NULL WHERE jenis_item = 'Tester'");

		$this->db->query('ALTER TABLE products DROP COLUMN stok_saat_ini');
	}

	public function down()
	{
		$this->db->query('ALTER TABLE products ADD COLUMN stok_saat_ini INT NOT NULL DEFAULT 0 AFTER satuan');
		$this->db->query('UPDATE products p SET stok_saat_ini = (SELECT COALESCE(SUM(s.stok), 0) FROM store_stocks s WHERE s.produk_id = p.id)');
		$this->db->query("UPDATE logbook_items SET jumlah = 1 WHERE jumlah IS NULL");
		$this->db->query('ALTER TABLE logbook_items MODIFY jumlah INT NOT NULL');
		$this->db->query('ALTER TABLE stock_movements DROP FOREIGN KEY fk_sm_store, DROP KEY idx_sm_store_waktu, DROP COLUMN store_id');
		$this->db->query('DROP TABLE IF EXISTS store_stocks');
	}
}

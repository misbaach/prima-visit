<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Produk Primaderma yang sedang dipakai customer saat analisis kulit + tanggal pembeliannya (opsional, maks. 20 per pemeriksaan).
 * Dipakai untuk melihat perkembangan kulit terhadap produk yang dipakai. Ikut terhapus bila pemeriksaannya dihapus.
 */
class Migration_Analisis_produk extends CI_Migration {

	public function up()
	{
		$this->db->query('CREATE TABLE skin_analysis_products (
			analysis_id BIGINT UNSIGNED NOT NULL, produk_id BIGINT UNSIGNED NOT NULL, tanggal_beli DATE NOT NULL,
			PRIMARY KEY (analysis_id, produk_id), KEY idx_sap_produk (produk_id),
			CONSTRAINT fk_sap_analysis FOREIGN KEY (analysis_id) REFERENCES skin_analyses(id) ON DELETE CASCADE,
			CONSTRAINT fk_sap_produk FOREIGN KEY (produk_id) REFERENCES products(id)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
	}

	public function down()
	{
		$this->db->query('DROP TABLE skin_analysis_products');
	}
}

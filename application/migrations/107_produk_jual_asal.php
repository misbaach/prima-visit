<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Analitik Retail Tahap B (docs/keputusan/2026-12-24-analitik-retail.md, keputusan no. 2): produk Sample & Tester bisa ditautkan
 * ke produk Jual aslinya (Data Master → Produk, diisi Admin sekali) supaya analitik bisa menghitung "sample X berujung membeli X".
 * Kosong = belum ditautkan (data lama tetap sah). Produk Jual yang dihapus melepas tautannya (ON DELETE SET NULL).
 */
class Migration_Produk_jual_asal extends CI_Migration {

	public function up()
	{
		$this->db->query("ALTER TABLE products
			ADD COLUMN produk_jual_id BIGINT UNSIGNED NULL COMMENT 'Sample/Tester: produk Jual aslinya (analitik)' AFTER jenis,
			ADD CONSTRAINT fk_products_jual FOREIGN KEY (produk_jual_id) REFERENCES products(id) ON DELETE SET NULL");
	}

	public function down()
	{
		$this->db->query('ALTER TABLE products DROP FOREIGN KEY fk_products_jual, DROP COLUMN produk_jual_id');
	}
}

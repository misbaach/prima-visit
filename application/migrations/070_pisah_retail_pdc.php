<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Pemisahan data retail & Primaderma Center (keputusan 12 Des 2026, menggantikan C6 di docs/RANCANGAN-PDC.md):
 * satu identitas customer (nomor HP, nama, kode, Analisis Kulit) dipakai bersama, tetapi aktivitasnya terpisah.
 * - customers.kunjungan / total_belanja / terakhir_datang kini hanya aktivitas retail (LogBook & Analisis Kulit):
 *   transaksi POS Jubelio yang sudah terlanjur ditambahkan (migrasi 069) dikeluarkan. Belanja PDC tetap tercatat di
 *   jubelio_orders dan customer_toko (baris toko PDC).
 * - jubelio_order_items.product_id dihapus: katalog & kode barang PDC berbeda dari Master Produk retail, barang PDC
 *   cukup kode & nama dari Jubelio.
 */
class Migration_Pisah_retail_pdc extends CI_Migration {

	/** Per customer: jumlah order POS & nilai yang pernah ditambahkan ke angka customers (kolom dihitung), tanggal terakhir */
	const PDC_SUM = '(SELECT customer_id, COUNT(*) n, SUM(dihitung) t, MAX(DATE(tanggal)) d FROM jubelio_orders
		WHERE customer_id IS NOT NULL GROUP BY customer_id) j';

	public function up()
	{
		$this->db->query('UPDATE customers c JOIN '.self::PDC_SUM.' ON j.customer_id = c.id
			SET c.kunjungan = GREATEST(CAST(c.kunjungan AS SIGNED) - j.n, 0), c.total_belanja = GREATEST(c.total_belanja - j.t, 0),
			c.terakhir_datang = NULLIF(GREATEST(
				COALESCE((SELECT MAX(l.tanggal) FROM logbooks l WHERE l.customer_id = c.id), \'1000-01-01\'),
				COALESCE((SELECT MAX(a.tanggal_pemeriksaan) FROM skin_analyses a WHERE a.customer_id = c.id), \'1000-01-01\')), \'1000-01-01\')');
		$this->db->query('ALTER TABLE jubelio_order_items DROP FOREIGN KEY fk_joi_product');
		$this->db->query('ALTER TABLE jubelio_order_items DROP INDEX idx_joi_product, DROP COLUMN product_id');
	}

	/** Angka POS ditambahkan kembali ke customers (seperti 069); tautan barang ke produk tidak dipulihkan (kolom kosong) */
	public function down()
	{
		$this->db->query('UPDATE customers c JOIN '.self::PDC_SUM.' ON j.customer_id = c.id
			SET c.kunjungan = c.kunjungan + j.n, c.total_belanja = c.total_belanja + j.t,
			c.terakhir_datang = GREATEST(COALESCE(c.terakhir_datang, j.d), j.d)');
		$this->db->query("ALTER TABLE jubelio_order_items ADD COLUMN product_id BIGINT UNSIGNED NULL
			COMMENT 'produk Prima Field dengan kode barang yang sama' AFTER nama_barang, ADD KEY idx_joi_product (product_id),
			ADD CONSTRAINT fk_joi_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL");
	}
}

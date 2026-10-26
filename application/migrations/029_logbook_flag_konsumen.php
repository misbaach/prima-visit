<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Mempercepat KPI "Data konsumen" (±15×): tiap LogBook menyimpan sendiri apakah ia LogBook pertama customer
 * (pertama) dan apakah ada produk Jual yang dibeli (membeli). Aman disimpan karena LogBook tidak pernah diubah
 * atau dihapus setelah dibuat. Diisi oleh Logbook_model saat menyimpan; baris lama diisi di sini.
 * Indeks covering (visit_id, customer_id, pertama, membeli) → hitungan per bulan tanpa membuka baris tabel.
 * Sekalian: indeks tanggal_follow_up untuk kartu follow-up di dashboard BA (sebelumnya memindai semua LogBook BA).
 */
class Migration_Logbook_flag_konsumen extends CI_Migration {

	public function up()
	{
		$this->db->query('ALTER TABLE logbooks ADD COLUMN pertama TINYINT(1) NOT NULL DEFAULT 0 AFTER status_validasi, ADD COLUMN membeli TINYINT(1) NOT NULL DEFAULT 0 AFTER pertama');
		$this->db->query('UPDATE logbooks l JOIN (SELECT MIN(id) AS id FROM logbooks GROUP BY customer_id) f ON f.id = l.id SET l.pertama = 1');
		$this->db->query("UPDATE logbooks l JOIN (SELECT DISTINCT logbook_id FROM logbook_items WHERE jenis_item = 'Purchase') p ON p.logbook_id = l.id SET l.membeli = 1");
		$this->db->query('ALTER TABLE logbooks ADD INDEX idx_lb_visit_konsumen (visit_id, customer_id, pertama, membeli), ADD INDEX idx_lb_follow_up (tanggal_follow_up)');
	}

	public function down()
	{
		$this->db->query('ALTER TABLE logbooks DROP INDEX idx_lb_follow_up, DROP INDEX idx_lb_visit_konsumen, DROP COLUMN membeli, DROP COLUMN pertama');
	}
}

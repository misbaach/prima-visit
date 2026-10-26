<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Cakupan lihat analisis kulit per kota: BA (tanpa analisis_kulit.view_all) melihat semua analisis di kotanya
 * + yang diinputnya sendiri, agar customer yang datang lagi bisa dibandingkan walau dilayani BA lain.
 * skin_analyses.kota_id = kota toko kunjungan saat input, atau kota pembuat bila tanpa toko. Data lama diisi dengan aturan yang sama.
 */
class Migration_Analisis_kulit_kota extends CI_Migration {

	public function up()
	{
		$this->db->query("ALTER TABLE skin_analyses
			ADD COLUMN kota_id BIGINT UNSIGNED NULL COMMENT 'Kota toko kunjungan, atau kota pembuat bila tanpa toko' AFTER store_id,
			ADD KEY idx_sa_kota (kota_id, tanggal_pemeriksaan),
			ADD CONSTRAINT fk_sa_kota FOREIGN KEY (kota_id) REFERENCES cities(id) ON DELETE SET NULL");
		$this->db->query('UPDATE skin_analyses a LEFT JOIN stores s ON s.id = a.store_id JOIN users u ON u.id = a.dibuat_oleh
			SET a.kota_id = COALESCE(s.kota_id, u.kota_id)');
	}

	public function down()
	{
		$this->db->query('ALTER TABLE skin_analyses DROP FOREIGN KEY fk_sa_kota');
		$this->db->query('ALTER TABLE skin_analyses DROP KEY idx_sa_kota, DROP COLUMN kota_id');
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Toko hari ini (BA & Team Leader): saat pertama membuka aplikasi tiap hari, BA/TL memilih toko tempatnya bertugas;
 * pilihan itu dipakai otomatis di LogBook, Stok, Permohonan, Analisis Kulit & Kunjungan TL dan berlaku sampai ganti hari.
 * Satu baris per orang per tanggal — ganti toko di tengah hari menimpa baris itu (dipilih_pada = jam pilihan terakhir).
 * Menggantikan "toko aktif" yang dulu disimpan di session (Visit_model::ACTIVE_STORE).
 */
class Migration_Toko_hari_ini extends CI_Migration {

	public function up()
	{
		$this->db->query('CREATE TABLE daily_stores (
			user_id BIGINT UNSIGNED NOT NULL, tanggal DATE NOT NULL, store_id BIGINT UNSIGNED NOT NULL, dipilih_pada DATETIME NOT NULL,
			PRIMARY KEY (user_id, tanggal), KEY idx_daily_stores_tanggal (tanggal, store_id),
			CONSTRAINT fk_daily_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
			CONSTRAINT fk_daily_store FOREIGN KEY (store_id) REFERENCES stores(id) ON DELETE CASCADE
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
	}

	public function down()
	{
		$this->db->query('DROP TABLE daily_stores');
	}
}

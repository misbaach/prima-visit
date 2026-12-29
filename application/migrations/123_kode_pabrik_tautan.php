<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Tautan kode pabrik (29 Des 2026, keputusan pengguna: dicocokkan di sisi kita, tidak menunggu vendor). Absensi & jadwal pabrik
 * memakai kode toko STR-… (bukan code_internal OTL… dari API toko) dan kode karyawan yang tidak ada di API karyawan, jadi Admin
 * menautkannya sendiri di Pengaturan → Kode pabrik. Satu baris = satu kode → akun (karyawan) atau toko; tanpa baris = belum ditautkan.
 */
class Migration_Kode_pabrik_tautan extends CI_Migration {

	public function up()
	{
		$this->db->query("CREATE TABLE ufi_kode_tautan (
			jenis ENUM('karyawan','toko') NOT NULL,
			kode VARCHAR(30) NOT NULL,
			user_id BIGINT UNSIGNED NULL,
			store_id BIGINT UNSIGNED NULL,
			oleh BIGINT UNSIGNED NULL,
			pada DATETIME NOT NULL,
			PRIMARY KEY (jenis, kode),
			CONSTRAINT fk_kode_tautan_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
			CONSTRAINT fk_kode_tautan_store FOREIGN KEY (store_id) REFERENCES stores (id) ON DELETE CASCADE,
			CONSTRAINT fk_kode_tautan_oleh FOREIGN KEY (oleh) REFERENCES users (id) ON DELETE SET NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	}

	public function down()
	{
		$this->db->query('DROP TABLE IF EXISTS ufi_kode_tautan');
	}
}

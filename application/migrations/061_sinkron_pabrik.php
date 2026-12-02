<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Sinkron data pabrik (2 Des 2026, keputusan pengguna: data toko, karyawan, absensi diambil dari API pabrik; pabrik selalu menang).
 * - stores.kode_pabrik (kode toko di sistem pabrik, unik) + latitude/longitude dari API
 * - ufi_sync_runs: catatan setiap sinkron (jenis, waktu, berhasil/gagal, ringkasan) — tampil di Pengaturan
 */
class Migration_Sinkron_pabrik extends CI_Migration {

	public function up()
	{
		$this->db->query('ALTER TABLE stores ADD COLUMN kode_pabrik VARCHAR(20) NULL AFTER kode,
			ADD COLUMN latitude DECIMAL(10,7) NULL AFTER alamat, ADD COLUMN longitude DECIMAL(10,7) NULL AFTER latitude,
			ADD UNIQUE KEY uq_store_kode_pabrik (kode_pabrik)');
		$this->db->query("CREATE TABLE ufi_sync_runs (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			jenis VARCHAR(20) NOT NULL,
			mulai DATETIME NOT NULL,
			selesai DATETIME NOT NULL,
			status ENUM('berhasil','gagal') NOT NULL,
			ringkasan VARCHAR(500) NOT NULL DEFAULT '',
			KEY idx_sync_jenis (jenis, id)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	}

	public function down()
	{
		$this->db->query('DROP TABLE IF EXISTS ufi_sync_runs');
		$this->db->query('ALTER TABLE stores DROP INDEX uq_store_kode_pabrik, DROP COLUMN kode_pabrik, DROP COLUMN latitude, DROP COLUMN longitude');
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Analisis Kulit Mark-Vu Retail — Tahap 2B: "Menunggu data" (docs/keputusan/2026-12-24-markvu-retail.md).
 * Tablet yang tidak bisa mengambil laporan dari Mark-Vu (mis. wifi toko memblokir port 8871) tetap bisa menyimpan TAUTAN-nya:
 * status 'menunggu', isi laporan (tanggal, nomor cek, data) masih kosong & belum terhubung ke customer. "Ambil ulang" dari
 * perangkat lain melengkapi baris yang sama (status 'lengkap'). Hasil lama = 'lengkap'.
 */
class Migration_Markvu_menunggu extends CI_Migration {

	public function up()
	{
		$this->db->query("ALTER TABLE markvu_checks
			ADD COLUMN status VARCHAR(10) NOT NULL DEFAULT 'lengkap' COMMENT 'menunggu = tautan saja, laporan belum terambil' AFTER customer_id,
			MODIFY tanggal_pemeriksaan DATE NULL,
			MODIFY nomor_cek VARCHAR(30) NULL,
			MODIFY data MEDIUMTEXT NULL COMMENT 'Ringkasan laporan (JSON); NULL selama menunggu',
			ADD KEY idx_mv_status (status, dibuat_pada)");
	}

	public function down()
	{
		$this->db->query("DELETE FROM markvu_checks WHERE status = 'menunggu'");
		$this->db->query('ALTER TABLE markvu_checks DROP KEY idx_mv_status, DROP COLUMN status,
			MODIFY tanggal_pemeriksaan DATE NOT NULL, MODIFY nomor_cek VARCHAR(30) NOT NULL, MODIFY data MEDIUMTEXT NOT NULL');
	}
}

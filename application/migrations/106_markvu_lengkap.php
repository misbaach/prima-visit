<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Analisis Kulit Mark-Vu Retail — Tahap 3A: laporan lengkap 3 sisi wajah (docs/keputusan/2026-12-24-markvu-retail.md).
 * Satu cek kulit Mark-Vu memotret 3 sisi (depan, kiri, kanan), masing-masing dengan kode pemeriksaan (cfxh) sendiri; QR alat
 * menunjuk salah satunya. Tablet kini mengambil ketiganya (Markvu_full_report) → disimpan di data JSON hasil yang sama.
 * - markvu_check_sides: cfxh tiap sisi (unik) — QR sisi lain dari sesi yang sama dikenali "sudah disimpan".
 * - markvu_checks.lengkap_pada: kapan laporan lengkap tersimpan; NULL = hasil lama (bisa "Lengkapi laporan").
 * - markvu_photos: ukuran (sisi terpanjang salinan: foto wajah & cahaya 1200 px, gambar indikator 800 px), sisi, jenis
 *   (wajah | cahaya | indikator), kode (jenis cahaya / kode indikator) — untuk tampilan per sisi & kategori (Tahap 3B).
 */
class Migration_Markvu_lengkap extends CI_Migration {

	public function up()
	{
		$this->db->query("CREATE TABLE markvu_check_sides (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				check_id BIGINT UNSIGNED NOT NULL,
				sisi VARCHAR(5) NOT NULL COMMENT 'depan | kiri | kanan',
				cfxh CHAR(36) NOT NULL,
				UNIQUE KEY uq_mvs_cfxh (cfxh),
				UNIQUE KEY uq_mvs_sisi (check_id, sisi),
				CONSTRAINT fk_mvs_check FOREIGN KEY (check_id) REFERENCES markvu_checks(id) ON DELETE CASCADE
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		$this->db->query("ALTER TABLE markvu_checks
			ADD COLUMN lengkap_pada DATETIME NULL COMMENT 'Laporan lengkap 3 sisi tersimpan; NULL = ringkasan sisi QR saja' AFTER data");
		$this->db->query("ALTER TABLE markvu_photos
			ADD COLUMN ukuran SMALLINT UNSIGNED NOT NULL DEFAULT 1200 COMMENT 'Sisi terpanjang salinan (px)' AFTER sumber,
			ADD COLUMN sisi VARCHAR(5) NULL COMMENT 'depan | kiri | kanan; NULL = foto ringkasan lama' AFTER ukuran,
			ADD COLUMN jenis VARCHAR(10) NULL COMMENT 'wajah | cahaya | indikator' AFTER sisi,
			ADD COLUMN kode VARCHAR(10) NULL COMMENT 'Jenis cahaya / kode indikator' AFTER jenis");
	}

	public function down()
	{
		$this->db->query('ALTER TABLE markvu_photos DROP COLUMN kode, DROP COLUMN jenis, DROP COLUMN sisi, DROP COLUMN ukuran');
		$this->db->query('ALTER TABLE markvu_checks DROP COLUMN lengkap_pada');
		$this->db->query('DROP TABLE markvu_check_sides');
	}
}

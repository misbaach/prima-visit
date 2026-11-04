<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Checklist kunjungan Team Leader (fitur #7, definisi di Tl_checklist_model::SECTIONS):
 * - tl_visit_sections: jawaban satu bagian (JSON teks), catatan, foto (path WebP di <PF_UPLOAD_DIR>/kunjungan/) — disimpan per bagian
 *   selama kunjungan berjalan, jadi isian tidak hilang bila sinyal putus
 * - tl_visits: ringkasan yang diisi saat check-out — skor (% butir "Sesuai"), nilai keseluruhan, catatan untuk BA, tindak lanjut & tenggat
 * Kunjungan lama tetap tanpa checklist (hanya catatan).
 */
class Migration_Kunjungan_tl_checklist extends CI_Migration {

	public function up()
	{
		$this->db->query('CREATE TABLE tl_visit_sections (
			visit_id BIGINT UNSIGNED NOT NULL, bagian VARCHAR(20) NOT NULL, jawaban TEXT NOT NULL, catatan VARCHAR(500) NULL, foto VARCHAR(100) NULL,
			disimpan_pada DATETIME NOT NULL, PRIMARY KEY (visit_id, bagian),
			CONSTRAINT fk_tvs_visit FOREIGN KEY (visit_id) REFERENCES tl_visits(id) ON DELETE CASCADE
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
		$this->db->query("ALTER TABLE tl_visits ADD COLUMN skor TINYINT UNSIGNED NULL, ADD COLUMN nilai ENUM('Baik','Cukup','Kurang') NULL,
			ADD COLUMN catatan_ba VARCHAR(500) NULL, ADD COLUMN tindak_lanjut VARCHAR(255) NULL, ADD COLUMN tenggat DATE NULL");
	}

	public function down()
	{
		$this->db->query('ALTER TABLE tl_visits DROP COLUMN tenggat, DROP COLUMN tindak_lanjut, DROP COLUMN catatan_ba, DROP COLUMN nilai, DROP COLUMN skor');
		$this->db->query('DROP TABLE tl_visit_sections');
	}
}

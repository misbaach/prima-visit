<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Hasil analisis kulit dari mesin LineVu (PDF dibaca di browser; PDF tidak disimpan, hanya angka + foto WebP terkompres).
 * - skin_analyses: satu pemeriksaan per customer (ringkasan halaman 1–3 + persetujuan customer).
 * - skin_analysis_results: 11 analisis per pemeriksaan (pores … radiance): rata-rata, status, foto (nilai per zona wajah tidak disimpan).
 * - permission analisis_kulit.view_all (Admin): lihat semua hasil (cakupan BA tanpa izin ini: lihat migrasi 026).
 */
class Migration_Analisis_kulit extends CI_Migration {

	const PERMISSION = array('kode_fitur' => 'analisis_kulit.view_all', 'nama_fitur' => 'Lihat semua hasil analisis kulit', 'modul' => 'Analisis Kulit');

	public function up()
	{
		$opt = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
		$this->db->query("CREATE TABLE skin_analyses (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				customer_id BIGINT UNSIGNED NOT NULL,
				store_id BIGINT UNSIGNED NULL COMMENT 'Toko kunjungan BA yang sedang berjalan saat input',
				dibuat_oleh BIGINT UNSIGNED NOT NULL,
				tanggal_pemeriksaan DATE NOT NULL,
				usia_kulit TINYINT UNSIGNED NULL,
				tipe_kulit VARCHAR(20) NULL,
				kemerahan TINYINT UNSIGNED NULL COMMENT 'Skala 1–5',
				jerawat TINYINT UNSIGNED NULL COMMENT 'Skala 1–5',
				kelembapan_total TINYINT UNSIGNED NULL COMMENT 'Persen',
				kelembapan_t TINYINT UNSIGNED NULL,
				kelembapan_u TINYINT UNSIGNED NULL,
				fitzpatrick TINYINT UNSIGNED NULL COMMENT 'Skin tone, tipe Fitzpatrick 1–6 (I terang … VI gelap)',
				lingkar_hitam TINYINT UNSIGNED NULL COMMENT 'Dark circle, skala 1–4 (hijau … merah)',
				pdf_sha256 CHAR(64) NULL COMMENT 'Sidik PDF asli untuk mencegah impor ganda (PDF tidak disimpan)',
				persetujuan_pada DATETIME NOT NULL COMMENT 'Customer setuju foto & hasil disimpan (UU PDP)',
				dibuat_pada DATETIME NOT NULL,
				UNIQUE KEY uq_sa_pdf (pdf_sha256),
				KEY idx_sa_customer (customer_id, tanggal_pemeriksaan),
				KEY idx_sa_pembuat (dibuat_oleh, dibuat_pada),
				CONSTRAINT fk_sa_customer FOREIGN KEY (customer_id) REFERENCES customers(id),
				CONSTRAINT fk_sa_store FOREIGN KEY (store_id) REFERENCES stores(id) ON DELETE SET NULL,
				CONSTRAINT fk_sa_user FOREIGN KEY (dibuat_oleh) REFERENCES users(id)
			) $opt");
		$this->db->query("CREATE TABLE skin_analysis_results (
				analysis_id BIGINT UNSIGNED NOT NULL,
				metrik VARCHAR(30) NOT NULL,
				rata_rata SMALLINT UNSIGNED NULL,
				status VARCHAR(10) NULL,
				foto VARCHAR(100) NULL COMMENT 'Path relatif di folder unggahan, mis. skin/<uuid>.webp',
				PRIMARY KEY (analysis_id, metrik),
				CONSTRAINT fk_sar_analysis FOREIGN KEY (analysis_id) REFERENCES skin_analyses(id) ON DELETE CASCADE
			) $opt");
		if ($this->db->count_all('permissions') === 0){
			return; // instalasi baru: diisi seeder dari config/access.php
		}
		$this->_add_permission();
	}

	public function down()
	{
		$this->db->where('kode_fitur', self::PERMISSION['kode_fitur'])->delete('permissions');
		$this->db->query('DROP TABLE skin_analysis_results');
		$this->db->query('DROP TABLE skin_analyses');
	}

	protected function _add_permission()
	{
		if ( ! $this->db->where('kode_fitur', self::PERMISSION['kode_fitur'])->count_all_results('permissions')){
			$order = (int) $this->db->select_max('urutan')->get('permissions')->row('urutan');
			$this->db->insert('permissions', self::PERMISSION + array('urutan' => $order + 1));
		}
		$this->db->query("INSERT IGNORE INTO role_permissions (role_id, permission_id)
			SELECT r.id, p.id FROM roles r JOIN permissions p ON p.kode_fitur = ? WHERE r.kode = 'admin'", array(self::PERMISSION['kode_fitur']));
	}
}

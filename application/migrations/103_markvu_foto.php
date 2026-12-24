<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Analisis Kulit Mark-Vu Retail — Tahap 2A: foto (docs/keputusan/2026-12-24-markvu-retail.md).
 * markvu_photos: satu baris per foto laporan. sumber = alamat di server foto Mark-Vu (siapa pun pemegangnya bisa membuka —
 * jangan ditampilkan/ke log); foto = salinan di folder privat <PF_UPLOAD_DIR>/skin/ (seperti foto LineVu, disajikan lewat URL
 * bertanda tangan), NULL selama belum terunduh. Server mengunduh saat halaman hasil dibuka & lewat cron harian
 * (percobaan dibatasi, Markvu_photo_model). Hasil yang disimpan sebelum migrasi ini ikut diantrekan dari ringkasan laporannya.
 */
class Migration_Markvu_foto extends CI_Migration {

	public function up()
	{
		$this->db->query("CREATE TABLE markvu_photos (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				check_id BIGINT UNSIGNED NOT NULL,
				urutan TINYINT UNSIGNED NOT NULL,
				label VARCHAR(100) NOT NULL,
				sumber VARCHAR(300) NOT NULL COMMENT 'Alamat foto di server Mark-Vu — jangan ditampilkan / ke log',
				foto VARCHAR(64) NULL COMMENT 'skin/<uuid>.webp; NULL = belum terunduh',
				percobaan TINYINT UNSIGNED NOT NULL DEFAULT 0,
				dicoba_pada DATETIME NULL,
				UNIQUE KEY uq_mvp_urutan (check_id, urutan),
				KEY idx_mvp_antre (foto, percobaan),
				CONSTRAINT fk_mvp_check FOREIGN KEY (check_id) REFERENCES markvu_checks(id) ON DELETE CASCADE
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		foreach ($this->db->select('id, data')->get('markvu_checks')->result_array() as $row) $this->_queue($row);
	}

	public function down()
	{
		$this->db->query('DROP TABLE markvu_photos');   // salinan foto di skin/ tidak dihapus otomatis
	}

	/** Tahap 1 menyimpan foto sebagai daftar alamat saja (tanpa label) */
	protected function _queue(array $row)
	{
		$data = json_decode($row['data'], TRUE);
		$list = isset($data['foto']) && is_array($data['foto']) ? array_values($data['foto']) : array();
		foreach ($list as $i => $p){
			$url = is_array($p) ? (isset($p['url']) ? $p['url'] : '') : $p;
			if ( ! is_string($url) || $url === '' || strlen($url) > 300) continue;
			$label = is_array($p) && ! empty($p['label']) ? $p['label'] : 'Foto '.($i + 1);
			$this->db->insert('markvu_photos', array('check_id' => $row['id'], 'urutan' => $i + 1, 'label' => mb_substr($label, 0, 100),
				'sumber' => $url));
		}
	}
}

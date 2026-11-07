<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Team Leader boleh memegang lebih dari satu kota: tabel user_cities (satu baris per TL × kota). Wilayah TL (MY_Model::set_wilayah),
 * penanggung jawab tahap TL surat permohonan, dan "kota tanpa TL" kini dibaca dari tabel ini. users.kota_id TL tetap diisi kota
 * pertama yang dipilih (tampilan & kompatibilitas). Kota/akun dihapus → barisnya ikut terhapus.
 */
class Migration_Tl_multi_kota extends CI_Migration {

	public function up()
	{
		$this->db->query('CREATE TABLE user_cities (
			user_id BIGINT UNSIGNED NOT NULL, kota_id BIGINT UNSIGNED NOT NULL,
			PRIMARY KEY (user_id, kota_id), KEY idx_user_cities_kota (kota_id),
			CONSTRAINT fk_user_cities_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
			CONSTRAINT fk_user_cities_kota FOREIGN KEY (kota_id) REFERENCES cities(id) ON DELETE CASCADE
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
		$this->db->query(self::backfill());
	}

	public function down()
	{
		$this->db->query('DROP TABLE user_cities');
	}

	/** Kota tunggal TL yang sudah ada (users.kota_id) → user_cities; dipakai juga Migrate::demo */
	public static function backfill()
	{
		return "INSERT IGNORE INTO user_cities (user_id, kota_id) SELECT u.id, u.kota_id FROM users u JOIN roles r ON r.id = u.role_id
			WHERE r.kode = 'tl' AND u.kota_id IS NOT NULL";
	}
}

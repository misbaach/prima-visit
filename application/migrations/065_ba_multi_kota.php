<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Beauty Advisor boleh memegang beberapa kota (7 Des 2026, mis. Trenggalek & Tulungagung) — sama seperti Team Leader (migrasi 042):
 * kota BA disimpan di user_cities, users.kota_id tetap ada sebagai kota utama. Diatur manual per BA (Pengguna & Data Master BA).
 * Data yang tercatat per toko (LogBook, stok, permohonan) tetap mengikuti kota tokonya, jadi TL hanya melihat aktivitas BA lintas
 * wilayah di toko kotanya sendiri; BA tersebut muncul di daftar BA setiap TL yang memegang salah satu kotanya.
 */
class Migration_Ba_multi_kota extends CI_Migration {

	public function up()
	{
		$this->db->query(self::backfill());
	}

	public function down()
	{
		$this->db->query("DELETE uc FROM user_cities uc JOIN users u ON u.id = uc.user_id JOIN roles r ON r.id = u.role_id WHERE r.kode = 'ba'");
	}

	/** Kota tunggal BA yang sudah ada (users.kota_id) → user_cities; dipakai juga Migrate::demo */
	public static function backfill()
	{
		return "INSERT IGNORE INTO user_cities (user_id, kota_id) SELECT u.id, u.kota_id FROM users u JOIN roles r ON r.id = u.role_id
			WHERE r.kode = 'ba' AND u.kota_id IS NOT NULL";
	}
}

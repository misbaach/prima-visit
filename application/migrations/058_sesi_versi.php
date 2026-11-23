<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Keamanan sesi (23 Nov 2026): sesi yang sudah terbuka di perangkat lain otomatis keluar saat kata sandi diganti / direset.
 * - users.sesi_versi naik setiap kata sandi berubah (Password_model::set); MY_Controller mencocokkan versi di sesi tiap permintaan
 */
class Migration_Sesi_versi extends CI_Migration {

	public function up()
	{
		$this->db->query('ALTER TABLE users ADD COLUMN sesi_versi INT UNSIGNED NOT NULL DEFAULT 1 AFTER wajib_ganti_sandi');
	}

	public function down()
	{
		$this->db->query('ALTER TABLE users DROP COLUMN sesi_versi');
	}
}

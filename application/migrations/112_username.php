<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Username (26 Des 2026): BA keberatan nama depannya dipakai di pesan WhatsApp ({nama_ba}). Username opsional, diisi BA sendiri
 * (Akun → Username) atau Admin; dipakai sebagai {nama_ba} dan bisa untuk masuk selain email. Kosong = perilaku lama (kata pertama
 * nama lengkap). Unik; NULL boleh banyak.
 */
class Migration_Username extends CI_Migration {

	public function up()
	{
		$this->db->query("ALTER TABLE users
			ADD COLUMN username VARCHAR(20) NULL COMMENT 'huruf kecil a-z; {nama_ba} & login' AFTER nama_lengkap,
			ADD UNIQUE KEY uq_users_username (username)");
	}

	public function down()
	{
		$this->db->query('ALTER TABLE users DROP INDEX uq_users_username, DROP COLUMN username');
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

class Migration_Create_remember_tokens extends CI_Migration {

	public function up()
	{
		$this->db->query(
			"CREATE TABLE user_remember_tokens (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				user_id BIGINT UNSIGNED NOT NULL,
				selector CHAR(24) NOT NULL UNIQUE,
				token_hash CHAR(64) NOT NULL,
				expires_at DATETIME NOT NULL,
				dibuat_pada DATETIME NOT NULL,
				KEY idx_urt_user (user_id),
				CONSTRAINT fk_urt_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	}

	public function down()
	{
		$this->db->query('DROP TABLE IF EXISTS user_remember_tokens');
	}
}

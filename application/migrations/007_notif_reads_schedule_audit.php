<?php

defined('BASEPATH') OR exit('No direct script access allowed');

class Migration_Notif_reads_schedule_audit extends CI_Migration {

	public function up()
	{
		$this->db->query(
			"CREATE TABLE notification_reads (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				user_id BIGINT UNSIGNED NOT NULL,
				notif_key VARCHAR(120) NOT NULL,
				dibaca_pada DATETIME NOT NULL,
				UNIQUE KEY uq_notif_read (user_id, notif_key),
				KEY idx_notif_read_waktu (dibaca_pada),
				CONSTRAINT fk_notif_read_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

		$this->db->query('ALTER TABLE schedules
			ADD COLUMN diubah_oleh BIGINT UNSIGNED NULL AFTER dibuat_oleh,
			ADD COLUMN diubah_pada DATETIME NULL AFTER diubah_oleh,
			ADD CONSTRAINT fk_sch_editor FOREIGN KEY (diubah_oleh) REFERENCES users(id)');
	}

	public function down()
	{
		$this->db->query('ALTER TABLE schedules DROP FOREIGN KEY fk_sch_editor, DROP COLUMN diubah_oleh, DROP COLUMN diubah_pada');
		$this->db->query('DROP TABLE IF EXISTS notification_reads');
	}
}

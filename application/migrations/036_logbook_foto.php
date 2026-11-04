<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Foto BA bersama customer pada LogBook (opsional; data internal, tanpa centang persetujuan):
 * path relatif foto WebP di <PF_UPLOAD_DIR>/logbook/<uuid>.webp (Photo_upload), disajikan lewat logbook/foto/<id>.
 */
class Migration_Logbook_foto extends CI_Migration {

	public function up()
	{
		$this->db->query('ALTER TABLE logbooks ADD COLUMN foto VARCHAR(100) NULL AFTER catatan_follow_up');
	}

	public function down()
	{
		$this->db->query('ALTER TABLE logbooks DROP COLUMN foto');
	}
}

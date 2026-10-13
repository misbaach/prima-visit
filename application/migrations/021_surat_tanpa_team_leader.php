<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Surat permohonan dari kota yang belum punya Team Leader aktif langsung ke tahap Manager Retail.
 * stock_requests.tanpa_tl = 1 mencatat bahwa tahap Team Leader dilewati saat surat dibuat (tetap tercatat
 * walau kota itu kemudian mendapat Team Leader).
 */
class Migration_Surat_tanpa_team_leader extends CI_Migration {

	public function up()
	{
		$this->db->query("ALTER TABLE stock_requests ADD COLUMN tanpa_tl TINYINT(1) NOT NULL DEFAULT 0
			COMMENT '1 = kota belum punya Team Leader saat surat dibuat; langsung ke Manager Retail' AFTER jalur");
	}

	public function down()
	{
		$this->db->query('ALTER TABLE stock_requests DROP COLUMN tanpa_tl');
	}
}

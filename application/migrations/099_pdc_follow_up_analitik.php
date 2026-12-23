<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Follow up WhatsApp dari hasil filter Analitik Primaderma Center (Analitik tahap C, keputusan 23 Des 2026 —
 * docs/keputusan/2026-12-23-analitik-pdc.md): pdc_followups.sumber + 'analitik' (label "Dari analitik" di kartu follow up).
 * Turun: follow up 'analitik' menjadi 'manual'.
 */
class Migration_Pdc_follow_up_analitik extends CI_Migration {

	const SOURCES = "'manual','ulang_tahun','baru','perhatian','aturan','habis','cek_kulit'";

	public function up()
	{
		$this->_enum(",'analitik'");
	}

	public function down()
	{
		$this->db->query("UPDATE pdc_followups SET sumber = 'manual' WHERE sumber = 'analitik'");
		$this->_enum('');
	}

	protected function _enum($extra)
	{
		$this->db->query('ALTER TABLE pdc_followups MODIFY sumber ENUM('.self::SOURCES.$extra.") NOT NULL DEFAULT 'manual'");
	}
}

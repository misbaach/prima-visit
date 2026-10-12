<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Kebutuhan kulit lain (teks bebas dari BA) di samping pilihan kebutuhan kulit.
 * Per kunjungan (logbooks.kebutuhan_lain) dan kebutuhan terakhir di profil customer (customers.kebutuhan_lain).
 */
class Migration_Kebutuhan_lain extends CI_Migration {

	public function up()
	{
		$this->db->query('ALTER TABLE logbooks ADD COLUMN kebutuhan_lain VARCHAR(255) NULL AFTER kebutuhan_kulit');
		$this->db->query('ALTER TABLE customers ADD COLUMN kebutuhan_lain VARCHAR(255) NULL AFTER kebutuhan_kulit');
	}

	public function down()
	{
		$this->db->query('ALTER TABLE logbooks DROP COLUMN kebutuhan_lain');
		$this->db->query('ALTER TABLE customers DROP COLUMN kebutuhan_lain');
	}
}

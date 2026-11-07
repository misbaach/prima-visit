<?php

defined('BASEPATH') OR exit('No direct script access allowed');

class Migration_Target_data_konsumen extends CI_Migration {

	public function up()
	{
		$this->db->query('UPDATE kpi_targets SET konsumen = logbook WHERE konsumen IS NULL AND logbook IS NOT NULL');
	}

	public function down()
	{
		// tidak dibalik: target konsumen yang tadinya kosong tidak bisa dibedakan dari yang diisi sendiri
	}
}

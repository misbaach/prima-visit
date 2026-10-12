<?php

defined('BASEPATH') OR exit('No direct script access allowed');

class Migration_Nilai_penjualan extends CI_Migration {

	public function up()
	{
		$this->db->query('ALTER TABLE products ADD COLUMN harga DECIMAL(12,0) NULL AFTER satuan');
		$this->db->query('ALTER TABLE logbook_items ADD COLUMN harga_satuan DECIMAL(12,0) NULL AFTER jumlah');
		$this->db->query('ALTER TABLE kpi_targets ADD COLUMN penjualan DECIMAL(14,0) NULL AFTER terjual');
	}

	public function down()
	{
		$this->db->query('ALTER TABLE kpi_targets DROP COLUMN penjualan');
		$this->db->query('ALTER TABLE logbook_items DROP COLUMN harga_satuan');
		$this->db->query('ALTER TABLE products DROP COLUMN harga');
	}
}

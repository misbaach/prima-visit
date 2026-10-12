<?php

defined('BASEPATH') OR exit('No direct script access allowed');

class Migration_Libur_wilayah extends CI_Migration {

	public function up()
	{
		$this->db->query('ALTER TABLE holidays
			ADD COLUMN kota_id BIGINT UNSIGNED NULL AFTER keterangan,
			DROP INDEX tanggal,
			ADD INDEX idx_holidays_tanggal (tanggal),
			ADD CONSTRAINT fk_holidays_kota FOREIGN KEY (kota_id) REFERENCES cities(id) ON DELETE CASCADE');
	}

	public function down()
	{
		$this->db->query('DELETE FROM holidays WHERE kota_id IS NOT NULL');
		$this->db->query('ALTER TABLE holidays
			DROP FOREIGN KEY fk_holidays_kota,
			DROP COLUMN kota_id,
			DROP INDEX idx_holidays_tanggal,
			ADD UNIQUE KEY tanggal (tanggal)');
	}
}

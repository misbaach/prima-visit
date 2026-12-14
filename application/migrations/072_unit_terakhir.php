<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Pemilih unit kerja (keputusan 14 Des 2026, core/Work_unit.php): unit terakhir yang dibuka akun dengan akses dua unit
 * (Retail / Primaderma Center) — setelah login Admin masuk ke beranda unit itu, juga di perangkat lain.
 */
class Migration_Unit_terakhir extends CI_Migration {

	public function up()
	{
		$this->db->query("ALTER TABLE users ADD COLUMN unit_terakhir VARCHAR(10) NULL DEFAULT NULL
			COMMENT 'retail | pdc — unit kerja terakhir (Work_unit)' AFTER login_terakhir");
	}

	public function down()
	{
		$this->db->query('ALTER TABLE users DROP COLUMN unit_terakhir');
	}
}

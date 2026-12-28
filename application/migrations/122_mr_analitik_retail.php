<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Manager Retail hanya melihat Analitik Retail — tanpa Primaderma Center & Online (keputusan 28 Des 2026). Kanal Analitik mengikuti
 * izin (Sales_channel::CHANNELS), jadi cukup mencabut dua izin; penanda MR hanya bisa Semua kanal atau Offline.
 */
class Migration_Mr_analitik_retail extends CI_Migration {

	const PERMS = array('analitik.pdc', 'analitik.online');

	public function up()
	{
		$this->db->query('DELETE rp FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id
			WHERE r.kode = ? AND p.kode_fitur IN ?', array('manager_retail', self::PERMS));
	}

	public function down()
	{
		$this->db->query('INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT r.id, p.id FROM roles r
			JOIN permissions p ON p.kode_fitur IN ? WHERE r.kode = ?', array(self::PERMS, 'manager_retail'));
	}
}

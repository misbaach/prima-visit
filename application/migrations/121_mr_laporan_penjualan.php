<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Manager Retail membuka Laporan Penjualan (nasional) dan semua ekspor Excel — keputusan 28 Des 2026. laporan.export berlaku
 * global: juga ekspor LogBook, Performa, Permohonan, Kunjungan TL, Analitik & Data Customer (dipilih pengguna dengan sadar).
 */
class Migration_Mr_laporan_penjualan extends CI_Migration {

	const PERMS = array('laporan.penjualan', 'laporan.export');

	public function up()
	{
		$this->db->query('INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT r.id, p.id FROM roles r
			JOIN permissions p ON p.kode_fitur IN ? WHERE r.kode = ?', array(self::PERMS, 'manager_retail'));
	}

	public function down()
	{
		$this->db->query('DELETE rp FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id
			WHERE r.kode = ? AND p.kode_fitur IN ?', array('manager_retail', self::PERMS));
	}
}

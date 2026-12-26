<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Sembunyikan fitur yang belum diperlukan Manager Retail (keputusan 26 Des 2026, docs/keputusan/2026-12-26-mr-sembunyikan-fitur.md):
 * Analisis Kulit (markvu.view), Selisih Stok (stok.verifikasi_selisih — selisih kota tanpa TL kini dicek Admin), Data Master Kota &
 * Retailer (master.kota), Toko (master.toko), Penugasan BA (penugasan.ba). Hanya izin bawaan peran yang dicabut; izin per akun
 * (Permission) tidak disentuh, jadi Admin tetap bisa membukanya lagi untuk Manager Retail tertentu. Pola sama dengan migrasi 108 (TL).
 */
class Migration_Mr_sembunyikan_fitur extends CI_Migration {

	const ROLE  = 'manager_retail';
	const PERMS = array('markvu.view', 'stok.verifikasi_selisih', 'master.kota', 'master.toko', 'penugasan.ba');

	public function up()
	{
		$this->db->query('DELETE rp FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id
			WHERE r.kode = ? AND p.kode_fitur IN ?', array(self::ROLE, self::PERMS));
	}

	public function down()
	{
		$this->db->query('INSERT IGNORE INTO role_permissions (role_id, permission_id)
			SELECT r.id, p.id FROM roles r JOIN permissions p ON p.kode_fitur IN ? WHERE r.kode = ?', array(self::PERMS, self::ROLE));
	}
}

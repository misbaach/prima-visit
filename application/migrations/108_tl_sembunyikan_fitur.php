<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Sembunyikan fitur yang belum diperlukan Team Leader (keputusan 25 Des 2026, docs/keputusan/2026-12-25-tl-sembunyikan-fitur.md):
 * Analisis Kulit (markvu.view, markvu.scan), Selisih Stok (stok.verifikasi_selisih — selisih kota ber-TL dicek Admin),
 * Target & KPI (target.manage), Penugasan BA (penugasan.ba), Data Master Produk (master.produk). Hanya izin bawaan peran yang
 * dicabut; izin per akun (Permission) tidak disentuh, jadi Admin tetap bisa membukanya lagi untuk TL tertentu.
 */
class Migration_Tl_sembunyikan_fitur extends CI_Migration {

	const ROLE  = 'tl';
	const PERMS = array('markvu.view', 'markvu.scan', 'stok.verifikasi_selisih', 'target.manage', 'penugasan.ba', 'master.produk');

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

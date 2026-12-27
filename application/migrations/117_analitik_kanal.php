<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Analitik gabungan PR 1 (keputusan 27 Des 2026, docs/keputusan/2026-12-27-analitik-gabungan.md): izin kanal Laporan Analitik.
 * analitik.retail (penjualan LogBook BA, dalam wilayah akun), analitik.pdc (kasir Primaderma Center), analitik.online (Shopee &
 * Tokopedia). Manager Retail melihat ketiganya (hanya angka di Analitik; halaman kerja PDC tetap tertutup), TL hanya Retail,
 * Supervisor & Admin PDC: PDC + Online. Admin otomatis semua (config/access.php).
 */
class Migration_Analitik_kanal extends CI_Migration {

	const GRANTS = array(
		'analitik.retail' => array('admin', 'manager_retail', 'tl'),
		'analitik.pdc'    => array('admin', 'manager_retail', 'supervisor_pdc', 'admin_pdc'),
		'analitik.online' => array('admin', 'manager_retail', 'supervisor_pdc', 'admin_pdc'),
	);

	public function up()
	{
		if ($this->db->count_all('roles') === 0) return;   // instalasi baru: permission diisi seeder (config/access.php)
		$this->config->load('access', TRUE);
		$permissions = array_column($this->config->item('access')['permissions'], NULL, 'kode_fitur');
		foreach (self::GRANTS as $kode => $roles){
			if ( ! $this->db->where('kode_fitur', $kode)->count_all_results('permissions')){
				$order = (int) $this->db->select_max('urutan')->get('permissions')->row('urutan');
				$this->db->insert('permissions', $permissions[$kode] + array('urutan' => $order + 1));
			}
			$this->db->query('INSERT IGNORE INTO role_permissions (role_id, permission_id)
				SELECT r.id, p.id FROM roles r JOIN permissions p ON p.kode_fitur = ? WHERE r.kode IN ?', array($kode, $roles));
		}
	}

	public function down()
	{
		$this->db->where_in('kode_fitur', array_keys(self::GRANTS))->delete('permissions');   // role_permissions ikut (FK CASCADE)
	}
}

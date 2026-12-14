<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Halaman Penjualan Primaderma Center (/pdc/penjualan, keputusan 14 Des 2026 — docs/keputusan/2026-12-14-penjualan-pdc.md):
 * rekap transaksi POS Jubelio (jubelio_orders, migrasi 069). Hanya izin baru, tanpa tabel:
 * - pdc.sales  — lihat penjualan: Admin, Admin PDC, Supervisor PDC (BA PDC tidak)
 * - pdc.export — ekspor Excel penjualan (tercatat di Log Ekspor): Admin & Admin PDC
 */
class Migration_Pdc_penjualan extends CI_Migration {

	const GRANTS = array(
		'pdc.sales'  => array('admin', 'admin_pdc', 'supervisor_pdc'),
		'pdc.export' => array('admin', 'admin_pdc'),
	);

	public function up()
	{
		if ($this->db->count_all('roles') === 0) return;   // instalasi baru: permission diisi seeder (config/access.php)
		$this->config->load('access', TRUE);
		$permissions = array_column($this->config->item('access')['permissions'], NULL, 'kode_fitur');
		foreach (self::GRANTS as $kode => $roles) $this->_grant($permissions[$kode], $roles);
	}

	public function down()
	{
		$this->db->where_in('kode_fitur', array_keys(self::GRANTS))->delete('permissions');   // role_permissions ikut (FK CASCADE)
	}

	protected function _grant(array $perm, array $roles)
	{
		if ( ! $this->db->where('kode_fitur', $perm['kode_fitur'])->count_all_results('permissions')){
			$order = (int) $this->db->select_max('urutan')->get('permissions')->row('urutan');
			$this->db->insert('permissions', $perm + array('urutan' => $order + 1));
		}
		$this->db->query('INSERT IGNORE INTO role_permissions (role_id, permission_id)
			SELECT r.id, p.id FROM roles r JOIN permissions p ON p.kode_fitur = ? WHERE r.kode IN ?', array($perm['kode_fitur'], $roles));
	}
}

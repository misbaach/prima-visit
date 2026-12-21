<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Tambah customer manual (keputusan 20 Des 2026 — docs/keputusan/2026-12-20-tambah-customer-gabung-manual.md):
 * orang yang cek kulit di Primaderma Center tanpa belanja tetap bisa dicatat sebagai customer.
 * - izin customer.create: Admin & semua peran PDC
 * - customers.bergabung_via + 'Input manual' (kode SDA-PDC-…, asal bergabung toko Primaderma Center)
 */
class Migration_Customer_tambah_manual extends CI_Migration {

	const GRANTS = array('customer.create' => array('admin', 'admin_pdc', 'supervisor_pdc', 'ba_pdc'));

	public function up()
	{
		$this->db->query("ALTER TABLE customers MODIFY bergabung_via ENUM('LogBook','Analisis Kulit','Jubelio','Input manual') NULL");
		$this->_grants();
	}

	public function down()
	{
		$this->db->where_in('kode_fitur', array_keys(self::GRANTS))->delete('permissions');   // role_permissions ikut (FK CASCADE)
		$this->db->query("UPDATE customers SET bergabung_via = NULL WHERE bergabung_via = 'Input manual'");
		$this->db->query("ALTER TABLE customers MODIFY bergabung_via ENUM('LogBook','Analisis Kulit','Jubelio') NULL");
	}

	protected function _grants()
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
}

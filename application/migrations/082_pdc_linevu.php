<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Analisis Kulit (LineVu) Primaderma Center — Tahap 6 RANCANGAN-PDC (keputusan 16 Des 2026, docs/keputusan/2026-12-16-linevu-pdc.md).
 * Tanpa tabel baru: hasil tetap di skin_analyses (toko = toko PDC). Hanya izin:
 * - pdc.linevu: impor laporan LineVu & lihat hasil analisis kulit — Admin & semua peran PDC
 * - pdc.linevu_delete: hapus hasil — Admin & Admin PDC
 * Impor untuk toko lapangan tetap diarsipkan (Analisis_kulit::IMPORT_OPEN, migrasi 052).
 */
class Migration_Pdc_linevu extends CI_Migration {

	const GRANTS = array(
		'pdc.linevu'        => array('admin', 'admin_pdc', 'supervisor_pdc', 'ba_pdc'),
		'pdc.linevu_delete' => array('admin', 'admin_pdc'),
	);

	public function up()
	{
		$this->_grants();
	}

	public function down()
	{
		$this->db->where_in('kode_fitur', array_keys(self::GRANTS))->delete('permissions');   // role_permissions ikut (FK CASCADE)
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

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Fondasi Primaderma Center / PDC (11 Des 2026, Tahap 1 docs/RANCANGAN-PDC.md) — pengganti aplikasi Prima 360.
 * - stores.unit: 'lapangan' (toko retail) | 'pdc' (satu toko Primaderma Center). Daftar toko lapangan mengecualikan toko PDC.
 * - Peran terpisah ba_pdc, supervisor_pdc, admin_pdc (config/access.php): tidak melihat data lapangan (Region_scope).
 * - Permission pdc.toko (Admin): membuat & mengubah toko PDC (menu Primaderma Center).
 */
class Migration_Primaderma_center extends CI_Migration {

	const PERM  = 'pdc.toko';
	const ROLES = array('ba_pdc', 'supervisor_pdc', 'admin_pdc');

	public function up()
	{
		$this->db->query("ALTER TABLE stores ADD COLUMN unit ENUM('lapangan', 'pdc') NOT NULL DEFAULT 'lapangan'
			COMMENT 'lapangan = toko retail; pdc = Primaderma Center (migrasi 068)' AFTER aktif_pabrik, ADD KEY idx_stores_unit (unit)");
		if ($this->db->count_all('roles') === 0) return;   // instalasi baru: peran & permission diisi seeder (config/access.php)
		$this->config->load('access', TRUE);
		$access = $this->config->item('access');
		foreach (self::ROLES as $kode) $this->_add_role($kode, $access['roles'][$kode]);
		$this->_add_permission($access['permissions']);
	}

	/** Toko PDC yang sudah dibuat menjadi toko lapangan biasa; gagal bila masih ada akun berperan PDC (ubah perannya dulu) */
	/** Akun PDC dinonaktifkan & dijadikan BA (seperti migrasi 014), toko PDC dinonaktifkan agar tidak muncul sebagai toko lapangan */
	public function down()
	{
		$this->db->query('DELETE FROM permissions WHERE kode_fitur = ?', array(self::PERM));   // role_permissions ikut (FK CASCADE)
		$this->db->query("UPDATE users u JOIN roles r ON r.id = u.role_id SET u.status_aktif = 0,
			u.role_id = (SELECT id FROM (SELECT id FROM roles WHERE kode = 'ba') b) WHERE r.kode IN ?", array(self::ROLES));
		$this->db->query("UPDATE stores SET status_aktif = 0 WHERE unit = 'pdc'");
		$this->db->where_in('kode', self::ROLES)->delete('roles');
		$this->db->query('ALTER TABLE stores DROP KEY idx_stores_unit, DROP COLUMN unit');
	}

	/** Id dari config bila belum terpakai — sama dengan instalasi baru */
	protected function _add_role($kode, array $role)
	{
		if ($this->db->where('kode', $kode)->count_all_results('roles')) return;
		$row  = array('kode' => $kode, 'nama_role' => $role['nama_role'], 'deskripsi' => $role['deskripsi']);
		$free = ! $this->db->where('id', $role['id'])->count_all_results('roles');
		$this->db->insert('roles', $free ? $row + array('id' => $role['id']) : $row);
	}

	protected function _add_permission(array $permissions)
	{
		$perm = current(array_filter($permissions, function ($p) { return $p['kode_fitur'] === self::PERM; }));
		if ( ! $this->db->where('kode_fitur', self::PERM)->count_all_results('permissions')){
			$order = (int) $this->db->select_max('urutan')->get('permissions')->row('urutan');
			$this->db->insert('permissions', $perm + array('urutan' => $order + 1));
		}
		$this->db->query("INSERT IGNORE INTO role_permissions (role_id, permission_id)
			SELECT r.id, p.id FROM roles r JOIN permissions p ON p.kode_fitur = ? WHERE r.kode = 'admin'", array(self::PERM));
	}
}

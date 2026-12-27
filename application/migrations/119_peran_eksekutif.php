<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Analitik gabungan PR 4 (keputusan 27 Des 2026, docs/keputusan/2026-12-27-analitik-gabungan.md §3): peran Direktur, Manager PE, PE
 * (nasional, semua kanal Analitik + kartu dampak; penanda: Manager PE & PE) dan izin analitik.eksekutif (Laporan ringkas + Unduh PDF,
 * dibuka langsung setelah login: Direktur & Manager PE; Admin tidak — config/access.php). Halaman pantau PE menyusul di PR 5.
 */
class Migration_Peran_eksekutif extends CI_Migration {

	const PERM  = 'analitik.eksekutif';
	const ROLES = array('direktur', 'manager_pe', 'pe');

	public function up()
	{
		if ($this->db->count_all('roles') === 0) return;   // instalasi baru: peran & permission diisi seeder (config/access.php)
		$this->config->load('access', TRUE);
		$access = $this->config->item('access');
		if ( ! $this->db->where('kode_fitur', self::PERM)->count_all_results('permissions')){
			$order = (int) $this->db->select_max('urutan')->get('permissions')->row('urutan');
			$perm  = current(array_filter($access['permissions'], function ($p) { return $p['kode_fitur'] === self::PERM; }));
			$this->db->insert('permissions', $perm + array('urutan' => $order + 1));
		}
		foreach (self::ROLES as $kode){
			$this->_add_role($kode, $access['roles'][$kode]);
			$this->db->query('INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT r.id, p.id FROM roles r
				JOIN permissions p ON p.kode_fitur IN ? WHERE r.kode = ?', array($access['role_permissions'][$kode], $kode));
		}
	}

	/** Akun peran baru dinonaktifkan & dijadikan BA (seperti migrasi 068) */
	public function down()
	{
		$this->db->query("UPDATE users u JOIN roles r ON r.id = u.role_id SET u.status_aktif = 0,
			u.role_id = (SELECT id FROM (SELECT id FROM roles WHERE kode = 'ba') b) WHERE r.kode IN ?", array(self::ROLES));
		$this->db->where_in('kode', self::ROLES)->delete('roles');   // role_permissions ikut (FK CASCADE)
		$this->db->where('kode_fitur', self::PERM)->delete('permissions');
	}

	/** Id dari config bila belum terpakai — sama dengan instalasi baru */
	protected function _add_role($kode, array $role)
	{
		if ($this->db->where('kode', $kode)->count_all_results('roles')) return;
		$row  = array('kode' => $kode, 'nama_role' => $role['nama_role'], 'deskripsi' => $role['deskripsi']);
		$free = ! $this->db->where('id', $role['id'])->count_all_results('roles');
		$this->db->insert('roles', $free ? $row + array('id' => $role['id']) : $row);
	}
}

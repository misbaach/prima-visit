<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Analitik gabungan PR 5 (keputusan 27 Des 2026, docs/keputusan/2026-12-27-analitik-gabungan.md §3): PE memantau halaman TL &
 * Supervisor PDC, nasional, baca saja. Izin akses.pantau membuat server menolak semua simpan & ubah (MY_Controller), jadi izin
 * halaman yang sekaligus membuka tombol simpan (pdc.serve, pdc.tester, …) aman diberikan apa adanya — config/access.php.
 */
class Migration_Pe_pantau extends CI_Migration {

	const PERM = 'akses.pantau';
	const ROLE = 'pe';

	public function up()
	{
		if ($this->db->count_all('roles') === 0) return;   // instalasi baru: diisi seeder (config/access.php)
		$this->config->load('access', TRUE);
		$access = $this->config->item('access');
		if ( ! $this->db->where('kode_fitur', self::PERM)->count_all_results('permissions')){
			$order = (int) $this->db->select_max('urutan')->get('permissions')->row('urutan');
			$perm  = current(array_filter($access['permissions'], function ($p) { return $p['kode_fitur'] === self::PERM; }));
			$this->db->insert('permissions', $perm + array('urutan' => $order + 1));
		}
		$this->db->query('INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT r.id, p.id FROM roles r
			JOIN permissions p ON p.kode_fitur IN ? WHERE r.kode = ?', array($access['role_permissions'][self::ROLE], self::ROLE));
	}

	/** PE kembali ke izin migrasi 119 (hanya Analitik) */
	public function down()
	{
		$keep = array('wilayah.nasional', 'analitik.retail', 'analitik.pdc', 'analitik.online', 'analitik.dampak', 'analitik.penanda');
		$this->db->query('DELETE rp FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id
			WHERE r.kode = ? AND p.kode_fitur NOT IN ?', array(self::ROLE, $keep));
		$this->db->where('kode_fitur', self::PERM)->delete('permissions');   // role_permissions lain ikut (FK CASCADE)
	}
}

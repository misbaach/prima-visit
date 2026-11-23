<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Batas wilayah fail-closed (23 Nov 2026, Langkah 1 rencana refactor / temuan F1; keputusan D1: MR memegang semua kota).
 * Akses nasional kini permission eksplisit wilayah.nasional (Admin & Manager Retail), bukan lagi "kota tugas kosong = semua kota".
 * Akun tanpa wilayah.nasional dan tanpa kota tidak melihat data berwilayah apa pun (User_model::region_city_ids).
 * Admin dapat mencabutnya per akun di halaman Permission (mis. MR khusus satu kota).
 */
class Migration_Wilayah_nasional extends CI_Migration {

	public function up()
	{
		if ($this->db->count_all('permissions') === 0) return;   // instalasi baru: diisi seeder (config/access.php)
		if ( ! $this->db->where('kode_fitur', 'wilayah.nasional')->count_all_results('permissions')){
			$order = (int) $this->db->select('urutan')->where('kode_fitur', 'akses.permission')->get('permissions')->row('urutan');
			$this->db->insert('permissions', array('kode_fitur' => 'wilayah.nasional', 'nama_fitur' => 'Melihat data semua kota (nasional)', 'modul' => 'Akun & Akses', 'urutan' => $order));
		}
		$this->db->query("INSERT IGNORE INTO role_permissions (role_id, permission_id)
			SELECT r.id, p.id FROM roles r JOIN permissions p ON p.kode_fitur = 'wilayah.nasional' WHERE r.kode IN ('admin', 'manager_retail')");
	}

	public function down()
	{
		$this->db->query("DELETE FROM permissions WHERE kode_fitur = 'wilayah.nasional'");
	}
}

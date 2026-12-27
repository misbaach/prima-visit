<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Analitik gabungan PR 2A (keputusan 27 Des 2026, docs/keputusan/2026-12-27-analitik-gabungan.md): penanda berlaku untuk semua kanal,
 * Offline (Retail & Primaderma Center) atau Online — penanda lama dibuat di Laporan Pembeli Online, jadi Online. Izin analitik.dampak
 * (kartu "Apa yang terjadi setelah …?": Admin, Manager Retail, Supervisor PDC, TL versi tokonya; Admin PDC tidak) dan analitik.penanda
 * (tambah & hapus penanda: Admin, Manager Retail; Supervisor & Admin PDC tidak lagi). Admin otomatis semua (config/access.php).
 */
class Migration_Penanda_kanal extends CI_Migration {

	const GRANTS = array(
		'analitik.dampak'  => array('admin', 'manager_retail', 'supervisor_pdc', 'tl'),
		'analitik.penanda' => array('admin', 'manager_retail'),
	);

	public function up()
	{
		if ( ! $this->db->field_exists('berlaku', 'online_markers')) $this->db->query("ALTER TABLE online_markers
			ADD COLUMN berlaku ENUM('semua','offline','online') NOT NULL DEFAULT 'online' AFTER kode_barang");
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
		if ($this->db->field_exists('berlaku', 'online_markers')) $this->db->query('ALTER TABLE online_markers DROP COLUMN berlaku');
	}
}

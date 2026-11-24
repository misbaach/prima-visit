<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Admin lewat permission, bukan role (24 Nov 2026, Langkah 2 rencana refactor / temuan F2; keputusan D2).
 * Izin baru permohonan.receive_any: mencatat penerimaan kiriman surat BA mana pun (dulu hardcode role admin).
 * Pengecekan role admin lain di Request_policy dihapus karena Admin sudah memegang permohonan.approve / approve_mr.
 */
class Migration_Izin_terima_semua extends CI_Migration {

	public function up()
	{
		if ($this->db->count_all('permissions') === 0) return;   // instalasi baru: diisi seeder (config/access.php)
		if ( ! $this->db->where('kode_fitur', 'permohonan.receive_any')->count_all_results('permissions')){
			$order = (int) $this->db->select('urutan')->where('kode_fitur', 'permohonan.email')->get('permissions')->row('urutan');
			$this->db->insert('permissions', array('kode_fitur' => 'permohonan.receive_any', 'nama_fitur' => 'Catat penerimaan kiriman surat BA mana pun', 'modul' => 'Permohonan', 'urutan' => $order));
		}
		$this->db->query("INSERT IGNORE INTO role_permissions (role_id, permission_id)
			SELECT r.id, p.id FROM roles r JOIN permissions p ON p.kode_fitur = 'permohonan.receive_any' WHERE r.kode = 'admin'");
	}

	public function down()
	{
		$this->db->query("DELETE FROM permissions WHERE kode_fitur = 'permohonan.receive_any'");
	}
}

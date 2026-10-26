<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Permission analisis_kulit.delete: hapus hasil analisis kulit beserta fotonya (bawaan Admin; BA tidak).
 * Data customer tidak ikut terhapus (dipakai juga oleh LogBook).
 */
class Migration_Permission_hapus_analisis_kulit extends CI_Migration {

	const PERMISSION = array('kode_fitur' => 'analisis_kulit.delete', 'nama_fitur' => 'Hapus hasil analisis kulit', 'modul' => 'Analisis Kulit');

	public function up()
	{
		if ($this->db->count_all('permissions') === 0){
			return; // instalasi baru: diisi seeder dari config/access.php
		}
		if ( ! $this->db->where('kode_fitur', self::PERMISSION['kode_fitur'])->count_all_results('permissions')){
			$order = (int) $this->db->select_max('urutan')->get('permissions')->row('urutan');
			$this->db->insert('permissions', self::PERMISSION + array('urutan' => $order + 1));
		}
		$this->db->query("INSERT IGNORE INTO role_permissions (role_id, permission_id)
			SELECT r.id, p.id FROM roles r JOIN permissions p ON p.kode_fitur = ? WHERE r.kode = 'admin'", array(self::PERMISSION['kode_fitur']));
	}

	public function down()
	{
		// role_permissions & user_permissions ikut terhapus (FK ON DELETE CASCADE, 001_create_schema)
		$this->db->where('kode_fitur', self::PERMISSION['kode_fitur'])->delete('permissions');
	}
}

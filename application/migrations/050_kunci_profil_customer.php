<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Kunci profil customer (fitur 6, 18 Nov 2026): di form LogBook, nama, gender, tanggal lahir & alamat customer lama yang sudah terisi
 * tidak bisa diubah BA (server memakai data tersimpan); kebutuhan & tipe kulit tetap bisa diperbarui tiap kunjungan.
 * Salah ketik diperbaiki Admin di Data Customer → izin baru customer.edit (Admin).
 */
class Migration_Kunci_profil_customer extends CI_Migration {

	public function up()
	{
		if ($this->db->count_all('permissions') === 0) return;   // instalasi baru: diisi seeder (config/access.php)
		if ( ! $this->db->where('kode_fitur', 'customer.edit')->count_all_results('permissions')){
			$order = (int) $this->db->select('urutan')->where('kode_fitur', 'customer.view')->get('permissions')->row('urutan');
			$this->db->insert('permissions', array('kode_fitur' => 'customer.edit', 'nama_fitur' => 'Ubah data customer (nama, no HP, gender, tanggal lahir, alamat)', 'modul' => 'Customer', 'urutan' => $order));
		}
		$this->db->query("INSERT IGNORE INTO role_permissions (role_id, permission_id)
			SELECT r.id, p.id FROM roles r JOIN permissions p ON p.kode_fitur = 'customer.edit' WHERE r.kode = 'admin'");
	}

	public function down()
	{
		$this->db->query("DELETE FROM permissions WHERE kode_fitur = 'customer.edit'");
	}
}

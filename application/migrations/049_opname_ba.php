<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Stok opname Produk Jual oleh BA (sisa fitur 5, 18 Nov 2026): izin baru stok.opname untuk role BA — isi hasil hitung fisik
 * Produk Jual di toko aktif kotanya; selisih tercatat sumber 'Penyesuaian' (label "Stok opname"). Tanpa opname sample (keputusan 4a).
 * Admin tetap memakai Penyesuaian stok (stok.manage, alasan wajib).
 */
class Migration_Opname_ba extends CI_Migration {

	public function up()
	{
		if ($this->db->count_all('permissions') === 0) return;   // instalasi baru: diisi seeder (config/access.php)
		if ( ! $this->db->where('kode_fitur', 'stok.opname')->count_all_results('permissions')){
			$order = (int) $this->db->select('urutan')->where('kode_fitur', 'stok.kondisi_tester')->get('permissions')->row('urutan');
			$this->db->insert('permissions', array('kode_fitur' => 'stok.opname', 'nama_fitur' => 'Stok opname Produk Jual (BA: toko di kotanya)', 'modul' => 'Stok', 'urutan' => $order));
		}
		$this->db->query("INSERT IGNORE INTO role_permissions (role_id, permission_id)
			SELECT r.id, p.id FROM roles r JOIN permissions p ON p.kode_fitur = 'stok.opname' WHERE r.kode = 'ba'");
	}

	public function down()
	{
		$this->db->query("DELETE FROM permissions WHERE kode_fitur = 'stok.opname'");
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Foto produk (20 Nov 2026): satu foto per produk (Photo_upload folder 'produk', WebP ≤ 800 px) yang diunggah Admin di
 * Data Master → Produk dan tampil sebagai thumbnail di Data Master Produk, Stok Toko (daftar, opname, penyesuaian) dan
 * form Input LogBook, supaya produk yang namanya mirip tidak salah pilih.
 * - products.foto: path relatif foto (NULL = belum ada foto)
 * - izin baru produk.foto (unggah / ganti / hapus foto produk) untuk Admin saja
 */
class Migration_Foto_produk extends CI_Migration {

	public function up()
	{
		$this->db->query('ALTER TABLE products ADD COLUMN foto VARCHAR(100) NULL AFTER batas_stok_minimum');
		if ($this->db->count_all('permissions') === 0) return;   // instalasi baru: diisi seeder (config/access.php)
		if ( ! $this->db->where('kode_fitur', 'produk.foto')->count_all_results('permissions')){
			$order = (int) $this->db->select('urutan')->where('kode_fitur', 'master.produk')->get('permissions')->row('urutan');
			$this->db->insert('permissions', array('kode_fitur' => 'produk.foto', 'nama_fitur' => 'Unggah / ganti foto produk', 'modul' => 'Data Master', 'urutan' => $order));
		}
		$this->db->query("INSERT IGNORE INTO role_permissions (role_id, permission_id)
			SELECT r.id, p.id FROM roles r JOIN permissions p ON p.kode_fitur = 'produk.foto' WHERE r.kode = 'admin'");
	}

	public function down()
	{
		$this->db->query("DELETE FROM permissions WHERE kode_fitur = 'produk.foto'");
		$this->db->query('ALTER TABLE products DROP COLUMN foto');
	}
}

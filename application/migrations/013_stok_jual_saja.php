<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Stok hanya untuk Produk Jual (permintaan user: BA fokus jualan & LogBook, tanpa stock opname).
 * - Sample tidak lagi dicatat stoknya (jumlah sample tetap tercatat di LogBook): stok & riwayat sample dihapus.
 * - Kondisi tester dicatat BA (toko jadwal hari ini) — bukan lagi Admin Wilayah.
 * - Admin Wilayah: hanya penambahan & stok opname Produk Jual di wilayahnya.
 */
class Migration_Stok_jual_saja extends CI_Migration {

	public function up()
	{
		$this->db->query("DELETE m FROM stock_movements m JOIN products p ON p.id = m.produk_id WHERE p.jenis = 'Sample'");
		$this->db->query("DELETE s FROM store_stocks s JOIN products p ON p.id = s.produk_id WHERE p.jenis = 'Sample'");

		if ($this->db->count_all('permissions') === 0)
		{
			return; // instalasi baru: diisi seeder
		}
		$this->db->where('kode_fitur', 'stok.manage')->update('permissions', array('nama_fitur' => 'Tambah stok & stok opname Produk Jual'));
		$this->db->where('kode_fitur', 'stok.kondisi_tester')->update('permissions', array('nama_fitur' => 'Catat kondisi tester (BA: toko jadwal hari ini)'));
		$this->db->where('kode', 'admin_wilayah')->update('roles', array('deskripsi' => 'Menambah stok & stok opname Produk Jual di toko wilayahnya'));
		$this->_move('stok.kondisi_tester', 'admin_wilayah', 'ba');
	}

	public function down()
	{
		if ($this->db->count_all('permissions') === 0)
		{
			return;
		}
		$this->db->where('kode_fitur', 'stok.manage')->update('permissions', array('nama_fitur' => 'Tambah & sesuaikan stok Sample / Produk Jual'));
		$this->db->where('kode_fitur', 'stok.kondisi_tester')->update('permissions', array('nama_fitur' => 'Catat kondisi tester'));
		$this->db->where('kode', 'admin_wilayah')->update('roles', array('deskripsi' => 'Mengelola stok Sample & Produk Jual serta kondisi tester di toko wilayahnya'));
		$this->_move('stok.kondisi_tester', 'ba', 'admin_wilayah');
	}

	/** Pindahkan permission dari satu role ke role lain */
	protected function _move($kode, $from, $to)
	{
		$perm = $this->db->get_where('permissions', array('kode_fitur' => $kode))->row();
		$role = array_column($this->db->get('roles')->result_array(), 'id', 'kode');
		if ( ! $perm || ! isset($role[$from], $role[$to])) return;
		$this->db->where(array('role_id' => $role[$from], 'permission_id' => $perm->id))->delete('role_permissions');
		$row = array('role_id' => $role[$to], 'permission_id' => $perm->id);
		if ( ! $this->db->where($row)->count_all_results('role_permissions')) $this->db->insert('role_permissions', $row);
	}
}

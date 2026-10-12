<?php

defined('BASEPATH') OR exit('No direct script access allowed');

class Migration_Permission_stok_adjust_own extends CI_Migration {

	const KODE = 'stok.adjust_own';

	public function up()
	{
		if ($this->db->count_all('permissions') === 0)
		{
			return;
		}
		if ($this->db->where('kode_fitur', self::KODE)->count_all_results('permissions') > 0)
		{
			return;
		}

		$after = $this->db->get_where('permissions', array('kode_fitur' => 'stok.manage'))->row_array();
		$urutan = $after ? (int) $after['urutan'] + 1 : 999;
		$this->db->query('UPDATE permissions SET urutan = urutan + 1 WHERE urutan >= ?', array($urutan));
		$this->db->insert('permissions', array(
			'kode_fitur' => self::KODE,
			'nama_fitur' => 'Tambah & sesuaikan stok toko jadwal hari ini',
			'modul'      => 'Stok',
			'urutan'     => $urutan,
		));
		$perm_id = $this->db->insert_id();

		$ba = $this->db->get_where('roles', array('kode' => 'ba'))->row_array();
		if ($ba)
		{
			$this->db->insert('role_permissions', array('role_id' => $ba['id'], 'permission_id' => $perm_id));
		}
	}

	public function down()
	{
		$p = $this->db->get_where('permissions', array('kode_fitur' => self::KODE))->row_array();
		if ($p)
		{
			$this->db->where('id', $p['id'])->delete('permissions');
			$this->db->query('UPDATE permissions SET urutan = urutan - 1 WHERE urutan > ?', array((int) $p['urutan']));
		}
	}
}

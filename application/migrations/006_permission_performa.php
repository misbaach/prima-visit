<?php

defined('BASEPATH') OR exit('No direct script access allowed');

class Migration_Permission_performa extends CI_Migration {

	const KODE = 'performa.view';

	public function up()
	{
		if ($this->db->count_all('permissions') === 0 || $this->db->where('kode_fitur', self::KODE)->count_all_results('permissions') > 0)
		{
			return;
		}
		$first = $this->db->select_min('urutan')->where('modul', 'Laporan')->get('permissions')->row();
		$urutan = $first && $first->urutan ? (int) $first->urutan : 999;
		$this->db->query('UPDATE permissions SET urutan = urutan + 1 WHERE urutan >= ?', array($urutan));
		$this->db->insert('permissions', array('kode_fitur' => self::KODE, 'nama_fitur' => 'Lihat performa Beauty Advisor', 'modul' => 'Laporan', 'urutan' => $urutan));
		$pid = $this->db->insert_id();
		foreach (array('tl', 'admin') as $r)
		{
			$role = $this->db->get_where('roles', array('kode' => $r))->row_array();
			if ($role)
			{
				$this->db->insert('role_permissions', array('role_id' => $role['id'], 'permission_id' => $pid));
			}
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

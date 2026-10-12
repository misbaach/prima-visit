<?php

defined('BASEPATH') OR exit('No direct script access allowed');

class Migration_Create_kpi_targets extends CI_Migration {

	public function up()
	{
		$this->db->query(
			"CREATE TABLE kpi_targets (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				periode DATE NOT NULL,
				store_id BIGINT UNSIGNED NULL,
				ba_id BIGINT UNSIGNED NULL,
				scope_key VARCHAR(24) AS (IF(store_id IS NOT NULL, CONCAT('toko:', store_id), CONCAT('ba:', ba_id))) STORED,
				kunjungan INT NULL,
				logbook INT NULL,
				terjual INT NULL,
				konversi DECIMAL(5,2) NULL,
				diperbarui_oleh BIGINT UNSIGNED NOT NULL,
				diperbarui_pada DATETIME NOT NULL,
				UNIQUE KEY uq_target (periode, scope_key),
				KEY idx_target_store (store_id),
				KEY idx_target_ba (ba_id),
				CONSTRAINT fk_target_store FOREIGN KEY (store_id) REFERENCES stores(id),
				CONSTRAINT fk_target_ba FOREIGN KEY (ba_id) REFERENCES users(id),
				CONSTRAINT fk_target_user FOREIGN KEY (diperbarui_oleh) REFERENCES users(id)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

		if ($this->db->count_all('permissions') === 0)
		{
			return;
		}
		$this->_add_permission('target.manage', 'Atur target / KPI toko & BA', array('tl', 'admin'));
		$this->_add_permission('target.view_own', 'Lihat target & pencapaian sendiri', array('ba'));
	}

	public function down()
	{
		$this->db->query('DROP TABLE IF EXISTS kpi_targets');
		$this->db->where_in('kode_fitur', array('target.manage', 'target.view_own'))->delete('permissions');
	}

	protected function _add_permission($kode, $nama, array $roles)
	{
		if ($this->db->where('kode_fitur', $kode)->count_all_results('permissions') > 0)
		{
			return;
		}
		$before = $this->db->select_min('urutan')->where('modul', 'Laporan')->get('permissions')->row();
		$urutan = $before && $before->urutan ? (int) $before->urutan : 999;
		$this->db->query('UPDATE permissions SET urutan = urutan + 1 WHERE urutan >= ?', array($urutan));
		$this->db->insert('permissions', array('kode_fitur' => $kode, 'nama_fitur' => $nama, 'modul' => 'Target', 'urutan' => $urutan));
		$pid = $this->db->insert_id();
		foreach ($roles as $r)
		{
			$role = $this->db->get_where('roles', array('kode' => $r))->row_array();
			if ($role)
			{
				$this->db->insert('role_permissions', array('role_id' => $role['id'], 'permission_id' => $pid));
			}
		}
	}
}

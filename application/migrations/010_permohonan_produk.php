<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Surat permohonan produk (Tester / Sample / Jual) dari BA ke Team Leader & Admin.
 * users.ttd_file: tanda tangan aktif penyetuju; stock_requests.ttd_file: salinan saat surat disetujui.
 */
class Migration_Permohonan_produk extends CI_Migration {

	protected $perms = array(
		'permohonan.create'  => array('Buat surat permohonan produk', array('ba')),
		'permohonan.approve' => array('Setujui / tolak surat permohonan produk', array('tl', 'admin')),
	);

	public function up()
	{
		$opt = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

		$this->db->query('ALTER TABLE users ADD COLUMN ttd_file VARCHAR(100) NULL AFTER no_hp, ADD COLUMN ttd_diperbarui DATETIME NULL AFTER ttd_file');

		$this->db->query(
			"CREATE TABLE stock_requests (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				nomor VARCHAR(40) NULL UNIQUE,
				ba_id BIGINT UNSIGNED NOT NULL,
				store_id BIGINT UNSIGNED NOT NULL,
				keperluan VARCHAR(1000) NOT NULL,
				status ENUM('Menunggu','Disetujui','Ditolak') NOT NULL DEFAULT 'Menunggu',
				dibuat_pada DATETIME NOT NULL,
				diputuskan_oleh BIGINT UNSIGNED NULL,
				diputuskan_pada DATETIME NULL,
				alasan_penolakan VARCHAR(1000) NULL,
				ttd_file VARCHAR(100) NULL,
				KEY idx_sr_status (status),
				CONSTRAINT fk_sr_ba FOREIGN KEY (ba_id) REFERENCES users(id),
				CONSTRAINT fk_sr_store FOREIGN KEY (store_id) REFERENCES stores(id),
				CONSTRAINT fk_sr_decider FOREIGN KEY (diputuskan_oleh) REFERENCES users(id) ON DELETE SET NULL
			) $opt");

		$this->db->query(
			"CREATE TABLE stock_request_items (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				request_id BIGINT UNSIGNED NOT NULL,
				produk_id BIGINT UNSIGNED NOT NULL,
				jumlah INT UNSIGNED NOT NULL,
				catatan VARCHAR(255) NULL,
				CONSTRAINT fk_sri_request FOREIGN KEY (request_id) REFERENCES stock_requests(id) ON DELETE CASCADE,
				CONSTRAINT fk_sri_produk FOREIGN KEY (produk_id) REFERENCES products(id)
			) $opt");

		// Permission baru (instalasi baru diisi seeder)
		if ($this->db->count_all('permissions') === 0)
		{
			return;
		}
		$urutan = (int) $this->db->select_max('urutan', 'm')->get('permissions')->row()->m;
		foreach ($this->perms as $kode => $p)
		{
			if ($this->db->where('kode_fitur', $kode)->count_all_results('permissions') > 0) continue;
			$this->db->insert('permissions', array('kode_fitur' => $kode, 'nama_fitur' => $p[0], 'modul' => 'Permohonan', 'urutan' => ++$urutan));
			$pid = $this->db->insert_id();
			foreach ($p[1] as $r)
			{
				$role = $this->db->get_where('roles', array('kode' => $r))->row_array();
				if ($role) $this->db->insert('role_permissions', array('role_id' => $role['id'], 'permission_id' => $pid));
			}
		}
	}

	public function down()
	{
		$this->db->query('DROP TABLE IF EXISTS stock_request_items');
		$this->db->query('DROP TABLE IF EXISTS stock_requests');
		$this->db->query('ALTER TABLE users DROP COLUMN ttd_diperbarui, DROP COLUMN ttd_file');
		$this->db->where_in('kode_fitur', array_keys($this->perms))->delete('permissions');
	}
}

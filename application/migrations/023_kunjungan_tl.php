<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Kunjungan Team Leader ke toko + Manager Retail memantau TL, BA (kota tanpa TL), dan mengelola Data Master.
 * - tl_visits: TL check-in di toko wilayahnya, check-out dengan catatan hasil kunjungan.
 * - permission kunjungan_tl.record (TL) & kunjungan_tl.view (Manager Retail, Admin).
 * - Manager Retail: Data Master Kota/Retailer/Toko + pemantauan BA (cakupannya otomatis kota tanpa TL, lihat MY_Controller).
 */
class Migration_Kunjungan_tl extends CI_Migration {

	const PERMISSIONS = array(
		array('kode_fitur' => 'kunjungan_tl.record', 'nama_fitur' => 'Catat kunjungan Team Leader ke toko', 'modul' => 'Kunjungan'),
		array('kode_fitur' => 'kunjungan_tl.view',   'nama_fitur' => 'Pantau kunjungan Team Leader',       'modul' => 'Laporan'),
	);

	const GRANTS = array(
		'tl'             => array('kunjungan_tl.record'),
		'admin'          => array('kunjungan_tl.view'),
		'manager_retail' => array('kunjungan_tl.view', 'master.kota', 'master.toko', 'jadwal.view', 'jadwal.manage', 'jadwal.holiday',
			'target.manage', 'performa.view', 'logbook.view_all', 'laporan.kunjungan'),
	);

	public function up()
	{
		$this->db->query("CREATE TABLE tl_visits (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				tl_id BIGINT UNSIGNED NOT NULL,
				store_id BIGINT UNSIGNED NOT NULL,
				tanggal DATE NOT NULL,
				waktu_check_in DATETIME NOT NULL,
				waktu_check_out DATETIME NULL,
				catatan VARCHAR(1000) NULL COMMENT 'Hasil kunjungan, diisi saat check-out',
				status ENUM('Berjalan','Selesai','Ditutup Otomatis') NOT NULL DEFAULT 'Berjalan',
				KEY idx_tlv_tl_tanggal (tl_id, tanggal),
				KEY idx_tlv_store_tanggal (store_id, tanggal),
				KEY idx_tlv_status_tanggal (status, tanggal),
				CONSTRAINT fk_tlv_tl FOREIGN KEY (tl_id) REFERENCES users(id),
				CONSTRAINT fk_tlv_store FOREIGN KEY (store_id) REFERENCES stores(id)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		if ($this->db->count_all('permissions') === 0){
			return; // instalasi baru: diisi seeder dari config/access.php
		}
		$this->_add_permissions();
		$this->_grant();
	}

	public function down()
	{
		$codes = array_column(self::PERMISSIONS, 'kode_fitur');
		$ids   = array_column($this->db->select('id')->where_in('kode_fitur', array_merge($codes, array('master.kota', 'master.toko')))->get('permissions')->result_array(), 'id');
		$mr    = $this->db->select('id')->get_where('roles', array('kode' => 'manager_retail'))->row('id');
		if ($mr && $ids){
			$this->db->where('role_id', (int) $mr)->where_in('permission_id', $ids)->delete('role_permissions');
		}
		if ($codes){
			$this->db->where_in('kode_fitur', $codes)->delete('permissions');
		}
		$this->db->query('DROP TABLE tl_visits');
	}

	protected function _add_permissions()
	{
		$order = (int) $this->db->select_max('urutan')->get('permissions')->row('urutan');
		foreach (self::PERMISSIONS as $i => $permission){
			if ( ! $this->db->where('kode_fitur', $permission['kode_fitur'])->count_all_results('permissions')){
				$this->db->insert('permissions', $permission + array('urutan' => $order + $i + 1));
			}
		}
	}

	/** Hak bawaan per role; INSERT IGNORE agar izin yang sudah diberikan lewat menu Permission tidak berganda */
	protected function _grant()
	{
		foreach (self::GRANTS as $role => $codes){
			$this->db->query('INSERT IGNORE INTO role_permissions (role_id, permission_id)
				SELECT r.id, p.id FROM roles r JOIN permissions p ON p.kode_fitur IN ? WHERE r.kode = ?', array($codes, $role));
		}
	}
}

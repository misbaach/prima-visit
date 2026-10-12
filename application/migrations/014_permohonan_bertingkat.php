<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Surat permohonan bertingkat.
 * - Jalur "standar" (hanya Tester/Sample): BA → Team Leader → Manager Retail.
 * - Jalur "jual" (ada Produk Jual): BA → Team Leader → Manager Retail → Admin Wilayah → TTD Toko (kanvas),
 *   lalu surat dikirim ke email distributor (per kota) & Admin Wilayah.
 * - Role baru Manager Retail (sementara: hanya memvalidasi surat permohonan).
 * - Penyesuaian stok hanya Admin Wilayah (stok.manage dicabut dari Admin; bisa diaktifkan lagi di Permission).
 */
class Migration_Permohonan_bertingkat extends CI_Migration {

	protected $opt = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

	protected $perms = array(
		'permohonan.approve_mr' => array('Validasi surat permohonan — tahap Manager Retail', array('manager_retail', 'admin')),
		'permohonan.approve_aw' => array('Validasi surat permohonan produk jual — tahap Admin Wilayah', array('admin_wilayah', 'admin')),
	);

	public function up()
	{
		$this->db->query('ALTER TABLE cities ADD COLUMN email_distributor VARCHAR(255) NULL AFTER kode_kota');

		$this->db->query("ALTER TABLE stock_requests
			ADD COLUMN jalur ENUM('standar','jual') NOT NULL DEFAULT 'standar' AFTER keperluan,
			ADD COLUMN tahap ENUM('TL','MR','AW','TOKO') NULL AFTER status,
			ADD COLUMN ttd_toko_file VARCHAR(100) NULL AFTER ttd_file,
			ADD COLUMN ttd_toko_nama VARCHAR(100) NULL AFTER ttd_toko_file,
			ADD COLUMN ttd_toko_jabatan VARCHAR(100) NULL AFTER ttd_toko_nama,
			ADD COLUMN ttd_toko_pada DATETIME NULL AFTER ttd_toko_jabatan,
			ADD KEY idx_sr_tahap (status, tahap)");

		$this->db->query("CREATE TABLE stock_request_approvals (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				request_id BIGINT UNSIGNED NOT NULL,
				tahap ENUM('TL','MR','AW') NOT NULL,
				user_id BIGINT UNSIGNED NOT NULL,
				keputusan ENUM('Disetujui','Ditolak') NOT NULL,
				alasan VARCHAR(1000) NULL,
				ttd_file VARCHAR(100) NULL,
				waktu DATETIME NOT NULL,
				UNIQUE KEY uq_sra_tahap (request_id, tahap),
				CONSTRAINT fk_sra_request FOREIGN KEY (request_id) REFERENCES stock_requests(id) ON DELETE CASCADE,
				CONSTRAINT fk_sra_user FOREIGN KEY (user_id) REFERENCES users(id)
			) {$this->opt}");

		$this->db->query("CREATE TABLE email_log (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				request_id BIGINT UNSIGNED NULL,
				penerima VARCHAR(1000) NOT NULL,
				subjek VARCHAR(255) NOT NULL,
				status ENUM('Terkirim','Disimpan','Gagal') NOT NULL,
				keterangan VARCHAR(500) NULL,
				dikirim_oleh BIGINT UNSIGNED NULL,
				dibuat_pada DATETIME NOT NULL,
				KEY idx_el_request (request_id),
				CONSTRAINT fk_el_request FOREIGN KEY (request_id) REFERENCES stock_requests(id) ON DELETE CASCADE,
				CONSTRAINT fk_el_user FOREIGN KEY (dikirim_oleh) REFERENCES users(id) ON DELETE SET NULL
			) {$this->opt}");

		// Surat lama: jalur dari isi surat; keputusan Team Leader lama jadi riwayat tahap TL
		$this->db->query("UPDATE stock_requests r SET jalur = 'jual'
			WHERE EXISTS (SELECT 1 FROM stock_request_items i JOIN products p ON p.id = i.produk_id WHERE i.request_id = r.id AND p.jenis = 'Jual')");
		$this->db->query("UPDATE stock_requests SET tahap = 'TL' WHERE status = 'Menunggu'");
		$this->db->query("INSERT INTO stock_request_approvals (request_id, tahap, user_id, keputusan, alasan, ttd_file, waktu)
			SELECT id, 'TL', diputuskan_oleh, status, alasan_penolakan, ttd_file, diputuskan_pada
			FROM stock_requests WHERE status IN ('Disetujui','Ditolak') AND diputuskan_oleh IS NOT NULL AND diputuskan_pada IS NOT NULL");

		if ($this->db->count_all('permissions') === 0)
		{
			return; // instalasi baru: diisi seeder
		}
		if ( ! $this->db->where('kode', 'manager_retail')->count_all_results('roles'))
		{
			$this->db->insert('roles', array('kode' => 'manager_retail', 'nama_role' => 'Manager Retail', 'deskripsi' => 'Memvalidasi surat permohonan produk (tahap setelah Team Leader)'));
		}
		$this->db->where('kode_fitur', 'permohonan.approve')->update('permissions', array('nama_fitur' => 'Validasi surat permohonan — tahap Team Leader'));
		$role   = array_column($this->db->get('roles')->result_array(), 'id', 'kode');
		$urutan = (int) $this->db->select('urutan')->where('kode_fitur', 'permohonan.approve')->get('permissions')->row()->urutan;
		foreach ($this->perms as $kode => $p)
		{
			if ( ! $this->db->where('kode_fitur', $kode)->count_all_results('permissions'))
			{
				$this->db->insert('permissions', array('kode_fitur' => $kode, 'nama_fitur' => $p[0], 'modul' => 'Permohonan', 'urutan' => $urutan));
			}
			$pid = (int) $this->db->get_where('permissions', array('kode_fitur' => $kode))->row()->id;
			foreach ($p[1] as $r)
			{
				$row = array('role_id' => $role[$r], 'permission_id' => $pid);
				if ( ! $this->db->where($row)->count_all_results('role_permissions')) $this->db->insert('role_permissions', $row);
			}
		}
		// Penyesuaian stok hanya Admin Wilayah
		$sm = $this->db->get_where('permissions', array('kode_fitur' => 'stok.manage'))->row();
		if ($sm) $this->db->where(array('role_id' => $role['admin'], 'permission_id' => $sm->id))->delete('role_permissions');
	}

	public function down()
	{
		if ($this->db->count_all('permissions') > 0)
		{
			$role = array_column($this->db->get('roles')->result_array(), 'id', 'kode');
			$this->db->where_in('kode_fitur', array_keys($this->perms))->delete('permissions');
			$this->db->where('kode_fitur', 'permohonan.approve')->update('permissions', array('nama_fitur' => 'Setujui / tolak surat permohonan produk'));
			$sm = $this->db->get_where('permissions', array('kode_fitur' => 'stok.manage'))->row();
			if ($sm && ! $this->db->where(array('role_id' => $role['admin'], 'permission_id' => $sm->id))->count_all_results('role_permissions'))
			{
				$this->db->insert('role_permissions', array('role_id' => $role['admin'], 'permission_id' => $sm->id));
			}
			if (isset($role['manager_retail']))
			{
				$this->db->where('role_id', $role['manager_retail'])->update('users', array('role_id' => $role['tl']));
				$this->db->where('id', $role['manager_retail'])->delete('roles');
			}
		}
		// Surat yang belum selesai kembali ke status lama "Menunggu" satu tahap
		$this->db->query('DROP TABLE IF EXISTS email_log');
		$this->db->query('DROP TABLE IF EXISTS stock_request_approvals');
		$this->db->query('ALTER TABLE stock_requests DROP KEY idx_sr_tahap, DROP COLUMN ttd_toko_pada, DROP COLUMN ttd_toko_jabatan, DROP COLUMN ttd_toko_nama,
			DROP COLUMN ttd_toko_file, DROP COLUMN tahap, DROP COLUMN jalur');
		$this->db->query('ALTER TABLE cities DROP COLUMN email_distributor');
	}
}

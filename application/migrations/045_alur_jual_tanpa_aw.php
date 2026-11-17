<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Alur Produk Jual baru (16 Nov 2026): BA → TL → MR → email otomatis ke distributor. Tahap Admin Wilayah & tanda tangan toko
 * ditiadakan; role & akun Admin Wilayah dihapus (aplikasi belum dipakai — keputusan pengguna).
 * - app_settings: pengaturan yang diubah Admin (email distributor bawaan, email pabrik/gudang surat Tester & Sample)
 * - surat yang sedang menunggu AW / TTD toko → selesai Disetujui (email distributor bisa dikirim ulang Admin)
 * - riwayat yang dicatat akun AW dialihkan ke Admin pertama; persetujuan tahap AW dihapus; akun, izin & role AW dihapus
 * - izin baru permohonan.email (kirim ulang email surat) untuk Admin; stok.manage untuk Admin (sementara, sampai alur penerimaan BA)
 * Tidak bisa dibalik sepenuhnya: akun AW yang dihapus tidak kembali.
 */
class Migration_Alur_jual_tanpa_aw extends CI_Migration {

	public function up()
	{
		$this->db->query('CREATE TABLE app_settings (
			kunci VARCHAR(60) NOT NULL PRIMARY KEY, nilai TEXT NULL, diperbarui_oleh BIGINT UNSIGNED NULL, diperbarui_pada DATETIME NULL,
			CONSTRAINT fk_setting_user FOREIGN KEY (diperbarui_oleh) REFERENCES users(id) ON DELETE SET NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
		$this->_grant_admin();
		$this->_finish_pending_letters();
		$this->_remove_regional_admins();
	}

	public function down()
	{
		$this->db->query('DROP TABLE app_settings');
		$this->db->query("DELETE FROM permissions WHERE kode_fitur = 'permohonan.email'");
	}

	/** Izin baru "kirim ulang email surat" + kelola stok untuk Admin */
	protected function _grant_admin()
	{
		if ($this->db->count_all('permissions') === 0) return;   // instalasi baru: diisi seeder (config/access.php)
		if ( ! $this->db->where('kode_fitur', 'permohonan.email')->count_all_results('permissions')){
			$order = (int) $this->db->select_max('urutan')->get('permissions')->row('urutan');
			$this->db->insert('permissions', array('kode_fitur' => 'permohonan.email', 'nama_fitur' => 'Kirim ulang email surat permohonan', 'modul' => 'Permohonan', 'urutan' => $order + 1));
		}
		$this->db->query("INSERT IGNORE INTO role_permissions (role_id, permission_id)
			SELECT r.id, p.id FROM roles r JOIN permissions p ON p.kode_fitur IN ('permohonan.email', 'stok.manage') WHERE r.kode = 'admin'");
	}

	/** Surat di tahap AW / TOKO: semua tahap yang tersisa sudah ditiadakan → selesai Disetujui oleh penyetuju terakhir (MR) */
	protected function _finish_pending_letters()
	{
		$this->db->query("UPDATE stock_requests r SET r.status = 'Disetujui', r.tahap = NULL, r.diputuskan_pada = NOW(),
			r.diputuskan_oleh = (SELECT a.user_id FROM stock_request_approvals a WHERE a.request_id = r.id AND a.tahap = 'MR' ORDER BY a.id DESC LIMIT 1)
			WHERE r.status = 'Menunggu' AND r.tahap IN ('AW', 'TOKO')");
	}

	/** Riwayat akun AW → Admin pertama (stok, target, analisis); persetujuan tahap AW dihapus; lalu akun, izin & role AW */
	protected function _remove_regional_admins()
	{
		$admin = (int) $this->db->query("SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.kode = 'admin' ORDER BY u.id LIMIT 1")->row('id');
		$aw    = "(SELECT id FROM (SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.kode = 'admin_wilayah') x)";
		foreach (array('stock_movements' => 'dicatat_oleh', 'kpi_targets' => 'diperbarui_oleh', 'skin_analyses' => 'dibuat_oleh') as $table => $column){
			if ($admin) $this->db->query("UPDATE $table SET $column = $admin WHERE $column IN $aw");
		}
		$this->db->query("DELETE FROM stock_request_approvals WHERE tahap = 'AW' OR user_id IN $aw");
		$this->db->query("DELETE FROM users WHERE id IN $aw");
		$this->db->query("DELETE FROM permissions WHERE kode_fitur = 'permohonan.approve_aw'");
		$this->db->query("DELETE FROM role_permissions WHERE role_id IN (SELECT id FROM roles WHERE kode = 'admin_wilayah')");
		$this->db->query("DELETE FROM roles WHERE kode = 'admin_wilayah'");
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Arsip Analisis Kulit (fitur 8, 18 Nov 2026): alat LineVu belum siap → impor ditutup (Analisis_kulit::IMPORT_OPEN = FALSE) dan
 * semua tombol / menu impor hilang. Data lama tetap bisa dibaca Admin (izin analisis_kulit.view_all).
 * - izin analisis_kulit.import dicabut dari semua role & akun (baris izinnya tetap ada untuk dibuka kembali nanti)
 * - izin baca & hapus analisis hanya untuk Admin
 */
class Migration_Arsip_analisis_kulit extends CI_Migration {

	public function up()
	{
		$this->db->query("DELETE rp FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE p.kode_fitur = 'analisis_kulit.import'");
		$this->db->query("DELETE up FROM user_permissions up JOIN permissions p ON p.id = up.permission_id WHERE p.kode_fitur = 'analisis_kulit.import'");
		$this->db->query("DELETE rp FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id JOIN roles r ON r.id = rp.role_id
			WHERE p.kode_fitur IN ('analisis_kulit.view_all', 'analisis_kulit.delete') AND r.kode <> 'admin'");
		$this->db->query("UPDATE permissions SET nama_fitur = 'Impor laporan analisis kulit (LineVu) — diarsipkan' WHERE kode_fitur = 'analisis_kulit.import'");
	}

	public function down()
	{
		$this->db->query("UPDATE permissions SET nama_fitur = 'Impor laporan analisis kulit (LineVu)' WHERE kode_fitur = 'analisis_kulit.import'");
		$this->db->query("INSERT IGNORE INTO role_permissions (role_id, permission_id)
			SELECT r.id, p.id FROM roles r JOIN permissions p ON p.kode_fitur = 'analisis_kulit.import' WHERE r.kode = 'ba'");
	}
}

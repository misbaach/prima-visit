<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Sinkron karyawan pabrik → akun Prima Field (2 Des 2026, keputusan pengguna: akun dibuat & dinonaktifkan otomatis).
 * - users.dari_pabrik: akun ini tertaut ke data karyawan pabrik (dicocokkan lewat email kantor)
 * - users.kode_pabrik: kode karyawan di sistem pabrik (saat ini masih kosong dari vendor; dipakai menautkan absensi kelak)
 */
class Migration_Karyawan_pabrik extends CI_Migration {

	public function up()
	{
		$this->db->query('ALTER TABLE users ADD COLUMN kode_pabrik VARCHAR(30) NULL AFTER email,
			ADD COLUMN dari_pabrik TINYINT(1) NOT NULL DEFAULT 0 AFTER kode_pabrik, ADD UNIQUE KEY uq_user_kode_pabrik (kode_pabrik)');
	}

	public function down()
	{
		$this->db->query('ALTER TABLE users DROP INDEX uq_user_kode_pabrik, DROP COLUMN kode_pabrik, DROP COLUMN dari_pabrik');
	}
}

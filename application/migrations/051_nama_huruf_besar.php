<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Nama huruf besar (fitur 7, 18 Nov 2026): nama customer, nama pengguna & nama toko disimpan HURUF BESAR (helper nama_besar),
 * termasuk data lama — salinan nama customer di LogBook ikut. Tidak bisa dibalik (huruf asli tidak disimpan).
 */
class Migration_Nama_huruf_besar extends CI_Migration {

	public function up()
	{
		$this->db->query('UPDATE customers SET nama_customer = UPPER(TRIM(nama_customer))');
		$this->db->query('UPDATE logbooks SET nama_customer = UPPER(TRIM(nama_customer))');
		$this->db->query('UPDATE users SET nama_lengkap = UPPER(TRIM(nama_lengkap))');
		$this->db->query('UPDATE stores SET nama_toko = UPPER(TRIM(nama_toko))');
	}

	public function down()
	{
		// huruf asli tidak disimpan — tidak ada yang dikembalikan
	}
}

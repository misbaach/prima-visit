<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Penyesuaian oleh Admin (fitur 5 bagian Admin, 18 Nov 2026): Barang masuk & Stok opname Admin diganti satu halaman
 * "Penyesuaian stok" (Produk Jual & Sample: isi stok sebenarnya + alasan wajib). Kondisi tester yang diubah Admin juga wajib alasan.
 * Keduanya tercatat dengan sumber 'Penyesuaian Admin' di riwayat (stock_movements / tester_condition_logs), terpisah dari
 * stok opname ('Penyesuaian') dan cek kondisi BA ('Cek'). Kiriman masuk hanya lewat penerimaan surat permohonan.
 */
class Migration_Penyesuaian_admin extends CI_Migration {

	public function up()
	{
		$this->db->query("ALTER TABLE stock_movements MODIFY sumber ENUM('LogBook','Penambahan Manual','Penyesuaian','Penyesuaian Admin') NOT NULL");
		$this->db->query("ALTER TABLE tester_condition_logs MODIFY sumber ENUM('Cek','Tester baru','Penyesuaian Admin') NOT NULL DEFAULT 'Cek'");
		$this->db->query("UPDATE permissions SET nama_fitur = 'Penyesuaian stok Produk Jual & Sample' WHERE kode_fitur = 'stok.manage'");
	}

	public function down()
	{
		$this->db->query("UPDATE stock_movements SET sumber = 'Penyesuaian' WHERE sumber = 'Penyesuaian Admin'");
		$this->db->query("UPDATE tester_condition_logs SET sumber = 'Cek' WHERE sumber = 'Penyesuaian Admin'");
		$this->db->query("ALTER TABLE stock_movements MODIFY sumber ENUM('LogBook','Penambahan Manual','Penyesuaian') NOT NULL");
		$this->db->query("ALTER TABLE tester_condition_logs MODIFY sumber ENUM('Cek','Tester baru') NOT NULL DEFAULT 'Cek'");
	}
}

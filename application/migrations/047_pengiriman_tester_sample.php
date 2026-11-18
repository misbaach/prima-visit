<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Alur Tester & Sample baru (fitur 3, 18 Nov 2026): BA → TL → MR; saat menyetujui, Manager Retail memilih cara kirim:
 * - Pandu  : jasa ekspedisi (no. resi opsional, bisa diisi belakangan oleh MR / Admin)
 * - Antar  : diambil & diantar sendiri oleh Team Leader, Manager Retail, atau driver pabrik
 * Surat yang disetujui dikirim ke email pabrik / gudang (Pengaturan → email_gudang). Penerimaan memakai review per produk (046).
 * Surat lama tanpa cara kirim tetap NULL ("tidak tercatat").
 */
class Migration_Pengiriman_tester_sample extends CI_Migration {

	public function up()
	{
		$this->db->query("ALTER TABLE stock_requests ADD COLUMN cara_kirim ENUM('Pandu','Antar') NULL AFTER alasan_penolakan,
			ADD COLUMN pengantar ENUM('TL','MR','Driver') NULL AFTER cara_kirim, ADD COLUMN no_resi VARCHAR(40) NULL AFTER pengantar");
	}

	public function down()
	{
		$this->db->query('ALTER TABLE stock_requests DROP COLUMN no_resi, DROP COLUMN pengantar, DROP COLUMN cara_kirim');
	}
}

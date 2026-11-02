<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Lampiran wajib surat permohonan (path relatif foto WebP di <PF_UPLOAD_DIR>/permohonan/):
 * - lampiran_surat   : foto surat permohonan barang yang diisi manual — wajib bila ada Produk Jual
 * - lampiran_kondisi : satu foto kondisi tester/sample di toko — wajib bila ada Tester atau Sample
 * Diperiksa tahap persetujuan pertama (Team Leader; kota tanpa TL: Manager Retail). Tidak dicetak di surat/PDF.
 * Surat lama tetap tanpa lampiran (NULL).
 */
class Migration_Lampiran_permohonan extends CI_Migration {

	public function up()
	{
		$this->db->query('ALTER TABLE stock_requests ADD COLUMN lampiran_surat VARCHAR(100) NULL AFTER ttd_pemohon_file, ADD COLUMN lampiran_kondisi VARCHAR(100) NULL AFTER lampiran_surat');
	}

	public function down()
	{
		$this->db->query('ALTER TABLE stock_requests DROP COLUMN lampiran_kondisi, DROP COLUMN lampiran_surat');
	}
}

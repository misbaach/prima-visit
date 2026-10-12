<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Tanda tangan pemohon (BA) pada surat permohonan.
 * BA kini juga mengunggah / menggambar tanda tangan (menu Tanda Tangan) dan wajib punya tanda tangan untuk
 * mengirim surat. Tanda tangan disalin ke surat saat diajukan, jadi surat lama tidak berubah bila diganti.
 */
class Migration_Ttd_pemohon extends CI_Migration {

	public function up()
	{
		$this->db->query('ALTER TABLE stock_requests ADD COLUMN ttd_pemohon_file VARCHAR(100) NULL AFTER keperluan');
	}

	public function down()
	{
		$this->db->query('ALTER TABLE stock_requests DROP COLUMN ttd_pemohon_file');
	}
}

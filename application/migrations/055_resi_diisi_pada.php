<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Notifikasi v2 (20 Nov 2026): BA diberi tahu saat no. resi kiriman ekspedisi diisi / diubah setelah surat disetujui.
 * - stock_requests.resi_diisi_pada: waktu no. resi terakhir diisi lewat kartu Pengiriman (urutan & waktu notifikasi)
 */
class Migration_Resi_diisi_pada extends CI_Migration {

	public function up()
	{
		$this->db->query('ALTER TABLE stock_requests ADD COLUMN resi_diisi_pada DATETIME NULL AFTER no_resi');
	}

	public function down()
	{
		$this->db->query('ALTER TABLE stock_requests DROP COLUMN resi_diisi_pada');
	}
}

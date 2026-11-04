<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Barang dari surat permohonan Produk Jual yang sudah disetujui dicatat masuk ke stok toko (Stok → Barang masuk → Terima dari surat):
 * surat ditandai diterima (sekali saja) dan pergerakan stoknya merujuk ke surat itu (stock_movements.referensi_id).
 */
class Migration_Permohonan_diterima extends CI_Migration {

	public function up()
	{
		$this->db->query('ALTER TABLE stock_requests ADD COLUMN diterima_pada DATETIME NULL, ADD COLUMN diterima_oleh BIGINT UNSIGNED NULL,
			ADD CONSTRAINT fk_req_diterima_oleh FOREIGN KEY (diterima_oleh) REFERENCES users(id) ON DELETE SET NULL');
	}

	public function down()
	{
		$this->db->query('ALTER TABLE stock_requests DROP FOREIGN KEY fk_req_diterima_oleh');
		$this->db->query('ALTER TABLE stock_requests DROP COLUMN diterima_oleh, DROP COLUMN diterima_pada');
	}
}

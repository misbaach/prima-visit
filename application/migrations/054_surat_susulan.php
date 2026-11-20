<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Surat susulan otomatis (20 Nov 2026): saat penerimaan ada produk Kurang / Rusak, sistem langsung membuat surat baru
 * berisi kekurangannya (jalur & pemohon sama) yang mengikuti alur persetujuan biasa (TL → MR, kota tanpa TL: langsung MR).
 * - stock_requests.surat_asal_id: surat yang kirimannya kurang / rusak (unik — satu surat asal paling banyak satu susulan)
 */
class Migration_Surat_susulan extends CI_Migration {

	public function up()
	{
		$this->db->query('ALTER TABLE stock_requests ADD COLUMN surat_asal_id BIGINT UNSIGNED NULL AFTER jalur,
			ADD UNIQUE KEY uq_sr_surat_asal (surat_asal_id),
			ADD CONSTRAINT fk_sr_surat_asal FOREIGN KEY (surat_asal_id) REFERENCES stock_requests(id) ON DELETE SET NULL');
	}

	public function down()
	{
		$this->db->query('ALTER TABLE stock_requests DROP FOREIGN KEY fk_sr_surat_asal');
		$this->db->query('ALTER TABLE stock_requests DROP INDEX uq_sr_surat_asal, DROP COLUMN surat_asal_id');
	}
}

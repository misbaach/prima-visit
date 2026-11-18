<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Penerimaan & review per produk (fitur 2, 18 Nov 2026): kiriman surat yang sudah disetujui dicatat diterima oleh BA pemohon
 * (Admin bisa mewakili; surat Tester & Sample juga Team Leader) dengan kondisi per produk:
 * - Sesuai : diterima sesuai jumlah surat → stok Produk Jual bertambah sejumlah itu
 * - Kurang : diterima sebagian (0 … jumlah − 1) → stok bertambah sejumlah yang diterima
 * - Rusak  : ditolak / rusak → stok tidak bertambah, alasan wajib
 * Catatan + foto kiriman per surat (foto wajib bila ada yang kurang / rusak). Menggantikan "Terima dari surat" di Barang masuk.
 * Surat lama yang sudah diterima: produk dianggap Sesuai; Produk Jual memakai jumlah barang masuk yang merujuk surat itu.
 */
class Migration_Penerimaan_review extends CI_Migration {

	public function up()
	{
		$this->db->query("ALTER TABLE stock_request_items ADD COLUMN kondisi_terima ENUM('Sesuai','Kurang','Rusak') NULL,
			ADD COLUMN jumlah_diterima INT UNSIGNED NULL, ADD COLUMN alasan_terima VARCHAR(255) NULL");
		$this->db->query('ALTER TABLE stock_requests ADD COLUMN catatan_terima VARCHAR(500) NULL AFTER diterima_oleh, ADD COLUMN foto_terima VARCHAR(100) NULL AFTER catatan_terima');
		$this->_backfill();
	}

	public function down()
	{
		$this->db->query('ALTER TABLE stock_requests DROP COLUMN foto_terima, DROP COLUMN catatan_terima');
		$this->db->query('ALTER TABLE stock_request_items DROP COLUMN alasan_terima, DROP COLUMN jumlah_diterima, DROP COLUMN kondisi_terima');
	}

	protected function _backfill()
	{
		$moved = "(SELECT SUM(m.jumlah) FROM stock_movements m WHERE m.referensi_id = r.id AND m.sumber = 'Penambahan Manual' AND m.produk_id = i.produk_id)";
		$this->db->query("UPDATE stock_request_items i JOIN stock_requests r ON r.id = i.request_id JOIN products p ON p.id = i.produk_id
			SET i.jumlah_diterima = IF(p.jenis = 'Jual', LEAST(i.jumlah, COALESCE($moved, i.jumlah)), i.jumlah)
			WHERE r.diterima_pada IS NOT NULL");
		$this->db->query("UPDATE stock_request_items i JOIN stock_requests r ON r.id = i.request_id
			SET i.kondisi_terima = IF(i.jumlah_diterima >= i.jumlah, 'Sesuai', 'Kurang') WHERE r.diterima_pada IS NOT NULL");
	}
}

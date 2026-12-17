<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Tautan barang Jubelio ↔ Master Produk (keputusan 17 Des 2026, docs/keputusan/2026-12-17-perbaikan-ui-data-customer.md).
 * Kode barang Jubelio (katalog PDC) tidak sama dengan kode Master Produk retail, jadi Admin & Admin PDC (izin pdc.settings)
 * menautkannya sendiri di halaman barang Jubelio (/pdc/template/lama-pakai). Dipakai kartu "Produk yang sering dibeli" di
 * Data Customer: pembelian retail (LogBook) & kasir PDC dari produk yang sama dijadikan satu baris.
 * - pdc_item_durations.produk_id: NULL = belum ditautkan (baris juga menyimpan lama pakai, migrasi 080)
 */
class Migration_Tautan_produk_jubelio extends CI_Migration {

	public function up()
	{
		$this->db->query("ALTER TABLE pdc_item_durations
			ADD COLUMN produk_id BIGINT UNSIGNED NULL COMMENT 'produk Master yang sama; NULL = belum ditautkan' AFTER hari,
			ADD CONSTRAINT fk_pid_produk FOREIGN KEY (produk_id) REFERENCES products(id) ON DELETE SET NULL");
	}

	public function down()
	{
		$this->db->query('ALTER TABLE pdc_item_durations DROP FOREIGN KEY fk_pid_produk');
		$this->db->query('ALTER TABLE pdc_item_durations DROP COLUMN produk_id');
	}
}

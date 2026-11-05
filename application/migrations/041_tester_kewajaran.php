<?php

defined('BASEPATH') OR exit('No direct script access allowed');

class Migration_Tester_kewajaran extends CI_Migration {

	public function up()
	{
		$this->db->query("ALTER TABLE stock_request_items ADD COLUMN alasan ENUM('Habis','Rusak','Baru') NULL AFTER catatan, ADD COLUMN foto VARCHAR(100) NULL AFTER alasan");
		$this->db->query("CREATE TABLE tester_condition_logs (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, store_id BIGINT UNSIGNED NOT NULL, produk_id BIGINT UNSIGNED NOT NULL,
			isi ENUM('Masih banyak','Setengah','Hampir habis','Habis') NOT NULL, wadah ENUM('Baik','Kotor/kusam','Retak/rusak','Tutup/pump hilang') NOT NULL,
			kualitas ENUM('Baik','Berubah warna/bau','Kedaluwarsa') NOT NULL, catatan VARCHAR(255) NULL, sumber ENUM('Cek','Tester baru') NOT NULL DEFAULT 'Cek',
			request_id BIGINT UNSIGNED NULL, dicatat_oleh BIGINT UNSIGNED NULL, dicatat_pada DATETIME NOT NULL,
			KEY idx_tcl_store_produk (store_id, produk_id, dicatat_pada), KEY idx_tcl_request (request_id),
			CONSTRAINT fk_tcl_store FOREIGN KEY (store_id) REFERENCES stores(id) ON DELETE CASCADE,
			CONSTRAINT fk_tcl_produk FOREIGN KEY (produk_id) REFERENCES products(id) ON DELETE CASCADE,
			CONSTRAINT fk_tcl_user FOREIGN KEY (dicatat_oleh) REFERENCES users(id) ON DELETE SET NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		foreach (self::backfill() as $sql) $this->db->query($sql);
	}

	public static function backfill()
	{
		return array('INSERT INTO tester_condition_logs (store_id, produk_id, isi, wadah, kualitas, catatan, sumber, dicatat_oleh, dicatat_pada)
			SELECT store_id, produk_id, isi, wadah, kualitas, catatan, \'Cek\', dicatat_oleh, dicatat_pada FROM tester_conditions');
	}

	public function down()
	{
		$this->db->query('DROP TABLE tester_condition_logs');
		$this->db->query('ALTER TABLE stock_request_items DROP COLUMN foto, DROP COLUMN alasan');
	}
}

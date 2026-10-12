<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * 1. Alamat customer diisi manual (teks bebas) menggantikan pilihan kota.
 *    customers.kota_id / logbooks.kota_id dibiarkan (nullable, tidak diisi lagi); data lama disalin ke alamat.
 * 2. Kondisi tester per toko (isi, wadah, kualitas) — satu catatan terkini per toko & produk.
 */
class Migration_Alamat_kondisi_tester extends CI_Migration {

	public function up()
	{
		$this->db->query('ALTER TABLE customers ADD COLUMN alamat VARCHAR(255) NULL AFTER no_hp');
		$this->db->query('ALTER TABLE logbooks ADD COLUMN alamat VARCHAR(255) NULL AFTER no_hp');
		$this->db->query('UPDATE customers c JOIN cities k ON k.id = c.kota_id SET c.alamat = k.nama_kota WHERE c.alamat IS NULL');
		$this->db->query('UPDATE logbooks l JOIN cities k ON k.id = l.kota_id SET l.alamat = k.nama_kota WHERE l.alamat IS NULL');

		$this->db->query(
			"CREATE TABLE tester_conditions (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				store_id BIGINT UNSIGNED NOT NULL,
				produk_id BIGINT UNSIGNED NOT NULL,
				isi ENUM('Masih banyak','Setengah','Hampir habis','Habis') NOT NULL,
				wadah ENUM('Baik','Kotor/kusam','Retak/rusak','Tutup/pump hilang') NOT NULL,
				kualitas ENUM('Baik','Berubah warna/bau','Kedaluwarsa') NOT NULL,
				catatan VARCHAR(255) NULL,
				dicatat_oleh BIGINT UNSIGNED NULL,
				dicatat_pada DATETIME NOT NULL,
				UNIQUE KEY uq_tc_store_produk (store_id, produk_id),
				CONSTRAINT fk_tc_store FOREIGN KEY (store_id) REFERENCES stores(id) ON DELETE CASCADE,
				CONSTRAINT fk_tc_produk FOREIGN KEY (produk_id) REFERENCES products(id) ON DELETE CASCADE,
				CONSTRAINT fk_tc_user FOREIGN KEY (dicatat_oleh) REFERENCES users(id) ON DELETE SET NULL
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	}

	public function down()
	{
		$this->db->query('DROP TABLE IF EXISTS tester_conditions');
		$this->db->query('ALTER TABLE logbooks DROP COLUMN alamat');
		$this->db->query('ALTER TABLE customers DROP COLUMN alamat');
	}
}

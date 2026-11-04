<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Data Customer se-Indonesia: customer bisa belanja di beberapa toko (bahkan lintas kota), jadi setiap toko yang pernah
 * didatanginya diringkas di customer_toko (kunjungan & belanja dari LogBook; analisis kulit ikut mencatat tanggal datang).
 * Dipakai filter toko/kota Data Customer ("pernah datang", bukan hanya tempat bergabung) dan daftar toko di detail customer.
 * Ditulis oleh Customer_model::record_activity(); data lama diisi di sini dari LogBook & analisis kulit.
 */
class Migration_Customer_toko extends CI_Migration {

	public function up()
	{
		$this->db->query('CREATE TABLE customer_toko (
			customer_id BIGINT UNSIGNED NOT NULL, store_id BIGINT UNSIGNED NOT NULL, kota_id BIGINT UNSIGNED NOT NULL,
			kunjungan INT UNSIGNED NOT NULL DEFAULT 0, total_belanja DECIMAL(14,0) NOT NULL DEFAULT 0, pertama_datang DATE NOT NULL, terakhir_datang DATE NOT NULL,
			PRIMARY KEY (customer_id, store_id), KEY idx_ct_store (store_id, customer_id), KEY idx_ct_kota (kota_id, customer_id),
			CONSTRAINT fk_ct_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
			CONSTRAINT fk_ct_store FOREIGN KEY (store_id) REFERENCES stores(id) ON DELETE CASCADE,
			CONSTRAINT fk_ct_kota FOREIGN KEY (kota_id) REFERENCES cities(id) ON DELETE CASCADE
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
		foreach (self::backfill() as $sql) $this->db->query($sql);
	}

	/** Pengisian dari data yang ada (dipakai juga Migrate::demo) */
	public static function backfill()
	{
		return array(
			'DELETE FROM customer_toko',
			'INSERT INTO customer_toko (customer_id, store_id, kota_id, kunjungan, total_belanja, pertama_datang, terakhir_datang)
				SELECT l.customer_id, v.store_id, s.kota_id, COUNT(*), SUM(l.nilai), MIN(l.tanggal), MAX(l.tanggal)
				FROM logbooks l JOIN visits v ON v.id = l.visit_id JOIN stores s ON s.id = v.store_id GROUP BY l.customer_id, v.store_id, s.kota_id',
			'INSERT INTO customer_toko (customer_id, store_id, kota_id, kunjungan, total_belanja, pertama_datang, terakhir_datang)
				SELECT a.customer_id, a.store_id, s.kota_id, 0, 0, MIN(a.tanggal_pemeriksaan), MAX(a.tanggal_pemeriksaan)
				FROM skin_analyses a JOIN stores s ON s.id = a.store_id GROUP BY a.customer_id, a.store_id, s.kota_id
				ON DUPLICATE KEY UPDATE pertama_datang = LEAST(pertama_datang, VALUES(pertama_datang)), terakhir_datang = GREATEST(terakhir_datang, VALUES(terakhir_datang))',
		);
	}

	public function down()
	{
		$this->db->query('DROP TABLE customer_toko');
	}
}

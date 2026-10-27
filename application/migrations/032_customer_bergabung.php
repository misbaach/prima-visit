<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Data Customer: kode customer KOTA-KODETOKO-NOMOR (nomor urut per toko tempat bergabung, mis. KDR-ANGGUN-000123),
 * asal bergabung (tanggal, toko, kota, BA, lewat LogBook/Analisis Kulit) — dicatat sekali, tidak pernah berubah —
 * dan ringkasan aktivitas (kunjungan, total belanja, terakhir datang, toko & kotanya) yang diperbarui setiap LogBook/analisis.
 * Kota toko terakhir disimpan (terakhir_kota_id) agar daftar, hitungan status & cakupan wilayah cukup membaca tabel customers.
 * Ditulis oleh Customer_model::record_activity(); customer lama diisi di sini dari LogBook/analisis pertamanya
 * (tanpa keduanya: tanggal dibuat, kode KOTA-UMUM-…). Nomor berikutnya per toko/kota di tabel customer_urut.
 * Permission customer.view (menu Data Customer) untuk semua role.
 */
class Migration_Customer_bergabung extends CI_Migration {

	public function up()
	{
		$this->db->query('CREATE TABLE customer_urut (kunci VARCHAR(30) NOT NULL PRIMARY KEY, terakhir INT UNSIGNED NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
		$this->db->query("ALTER TABLE customers ADD COLUMN kode VARCHAR(40) NULL AFTER id, ADD COLUMN nomor INT UNSIGNED NULL AFTER kode,
			ADD COLUMN bergabung_pada DATE NULL, ADD COLUMN bergabung_via ENUM('LogBook','Analisis Kulit') NULL, ADD COLUMN bergabung_store_id BIGINT UNSIGNED NULL,
			ADD COLUMN bergabung_kota_id BIGINT UNSIGNED NULL, ADD COLUMN bergabung_ba_id BIGINT UNSIGNED NULL,
			ADD COLUMN kunjungan INT UNSIGNED NOT NULL DEFAULT 0, ADD COLUMN total_belanja DECIMAL(14,0) NOT NULL DEFAULT 0,
			ADD COLUMN terakhir_datang DATE NULL, ADD COLUMN terakhir_store_id BIGINT UNSIGNED NULL, ADD COLUMN terakhir_kota_id BIGINT UNSIGNED NULL,
			ADD UNIQUE KEY uq_customer_kode (kode), ADD INDEX idx_cust_bergabung (bergabung_kota_id, bergabung_pada), ADD INDEX idx_cust_terakhir (terakhir_datang),
			ADD INDEX idx_cust_status (bergabung_pada, terakhir_datang), ADD INDEX idx_cust_tkota (terakhir_kota_id, terakhir_datang),
			ADD CONSTRAINT fk_cust_join_store FOREIGN KEY (bergabung_store_id) REFERENCES stores(id) ON DELETE SET NULL,
			ADD CONSTRAINT fk_cust_join_kota FOREIGN KEY (bergabung_kota_id) REFERENCES cities(id) ON DELETE SET NULL,
			ADD CONSTRAINT fk_cust_join_ba FOREIGN KEY (bergabung_ba_id) REFERENCES users(id) ON DELETE SET NULL,
			ADD CONSTRAINT fk_cust_last_store FOREIGN KEY (terakhir_store_id) REFERENCES stores(id) ON DELETE SET NULL,
			ADD CONSTRAINT fk_cust_last_kota FOREIGN KEY (terakhir_kota_id) REFERENCES cities(id) ON DELETE SET NULL");
		foreach (self::backfill() as $sql) $this->db->query($sql);
		$this->_permission_up();
	}

	/** Pengisian dari data yang ada (dipakai juga Customer_model::rebuild_profiles untuk data demo) */
	public static function backfill()
	{
		return array(
			// asal bergabung: LogBook pertama, lalu analisis kulit bila lebih awal / belum pernah LogBook, lalu tanggal dibuat
			"UPDATE customers c JOIN logbooks l ON l.customer_id = c.id AND l.pertama = 1 JOIN visits v ON v.id = l.visit_id JOIN stores s ON s.id = v.store_id
				SET c.bergabung_pada = v.tanggal, c.bergabung_via = 'LogBook', c.bergabung_store_id = v.store_id, c.bergabung_kota_id = s.kota_id, c.bergabung_ba_id = v.ba_id",
			"UPDATE customers c JOIN skin_analyses a ON a.customer_id = c.id AND NOT EXISTS (SELECT 1 FROM skin_analyses b WHERE b.customer_id = a.customer_id
					AND (b.tanggal_pemeriksaan < a.tanggal_pemeriksaan OR (b.tanggal_pemeriksaan = a.tanggal_pemeriksaan AND b.id < a.id)))
				SET c.bergabung_pada = a.tanggal_pemeriksaan, c.bergabung_via = 'Analisis Kulit', c.bergabung_store_id = a.store_id, c.bergabung_kota_id = a.kota_id, c.bergabung_ba_id = a.dibuat_oleh
				WHERE c.bergabung_pada IS NULL OR a.tanggal_pemeriksaan < c.bergabung_pada",
			'UPDATE customers SET bergabung_pada = DATE(dibuat_pada), bergabung_kota_id = kota_id WHERE bergabung_pada IS NULL',
			// ringkasan aktivitas dari LogBook (ringkasan nilai per LogBook, migrasi 031) & analisis kulit
			'UPDATE customers c JOIN (SELECT customer_id, COUNT(*) n, SUM(nilai) t, MAX(tanggal) d FROM logbooks GROUP BY customer_id) x ON x.customer_id = c.id
				SET c.kunjungan = x.n, c.total_belanja = x.t, c.terakhir_datang = x.d',
			'UPDATE customers c JOIN logbooks l ON l.customer_id = c.id AND l.tanggal = c.terakhir_datang JOIN visits v ON v.id = l.visit_id SET c.terakhir_store_id = v.store_id',
			'UPDATE customers c JOIN skin_analyses a ON a.customer_id = c.id AND a.store_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM skin_analyses b WHERE b.customer_id = a.customer_id
					AND (b.tanggal_pemeriksaan > a.tanggal_pemeriksaan OR (b.tanggal_pemeriksaan = a.tanggal_pemeriksaan AND b.id > a.id)))
				SET c.terakhir_store_id = a.store_id WHERE c.terakhir_datang IS NULL OR a.tanggal_pemeriksaan > c.terakhir_datang',
			'UPDATE customers c JOIN (SELECT customer_id, MAX(tanggal_pemeriksaan) d FROM skin_analyses GROUP BY customer_id) x ON x.customer_id = c.id
				SET c.terakhir_datang = GREATEST(COALESCE(c.terakhir_datang, x.d), x.d)',
			'UPDATE customers SET terakhir_datang = bergabung_pada WHERE terakhir_datang IS NULL',
			'UPDATE customers c JOIN stores s ON s.id = c.terakhir_store_id SET c.terakhir_kota_id = s.kota_id',
			// nomor urut per toko (tanpa toko: per kota) sesuai urutan bergabung, lalu kode
			"UPDATE customers c JOIN (SELECT id, ROW_NUMBER() OVER (PARTITION BY IFNULL(CONCAT('toko:', bergabung_store_id), CONCAT('kota:', IFNULL(bergabung_kota_id, 0)))
					ORDER BY bergabung_pada, id) n FROM customers) x ON x.id = c.id SET c.nomor = x.n",
			"UPDATE customers c LEFT JOIN stores s ON s.id = c.bergabung_store_id LEFT JOIN cities k ON k.id = c.bergabung_kota_id
				SET c.kode = CONCAT(IFNULL(NULLIF(LEFT(UPPER(REGEXP_REPLACE(k.kode_kota, '[^A-Za-z0-9]', '')), 10), ''), 'PF'), '-',
					IF(s.id IS NULL, 'UMUM', IFNULL(NULLIF(LEFT(UPPER(REGEXP_REPLACE(s.kode, '[^A-Za-z0-9]', '')), 10), ''), 'TOKO')), '-', LPAD(c.nomor, 6, '0'))",
			"INSERT INTO customer_urut (kunci, terakhir) SELECT IFNULL(CONCAT('toko:', bergabung_store_id), CONCAT('kota:', IFNULL(bergabung_kota_id, 0))) k, MAX(nomor)
				FROM customers GROUP BY k ON DUPLICATE KEY UPDATE terakhir = VALUES(terakhir)",
		);
	}

	protected function _permission_up()
	{
		if ($this->db->count_all('permissions') === 0) return; // instalasi baru: diisi seeder dari config/access.php
		$order = (int) $this->db->select_max('urutan')->get('permissions')->row('urutan');
		$this->db->insert('permissions', array('kode_fitur' => 'customer.view', 'nama_fitur' => 'Lihat data customer', 'modul' => 'Customer', 'urutan' => $order + 1));
		$this->db->query("INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT r.id, p.id FROM roles r JOIN permissions p ON p.kode_fitur = 'customer.view'");
	}

	public function down()
	{
		// role_permissions & user_permissions ikut terhapus (FK ON DELETE CASCADE, 001_create_schema)
		$this->db->where('kode_fitur', 'customer.view')->delete('permissions');
		$this->db->query('ALTER TABLE customers DROP FOREIGN KEY fk_cust_join_store, DROP FOREIGN KEY fk_cust_join_kota, DROP FOREIGN KEY fk_cust_join_ba, DROP FOREIGN KEY fk_cust_last_store, DROP FOREIGN KEY fk_cust_last_kota');
		$this->db->query('ALTER TABLE customers DROP COLUMN kode, DROP COLUMN nomor, DROP COLUMN bergabung_pada, DROP COLUMN bergabung_via, DROP COLUMN bergabung_store_id,
			DROP COLUMN bergabung_kota_id, DROP COLUMN bergabung_ba_id, DROP COLUMN kunjungan, DROP COLUMN total_belanja, DROP COLUMN terakhir_datang, DROP COLUMN terakhir_store_id, DROP COLUMN terakhir_kota_id');
		$this->db->query('DROP TABLE customer_urut');
	}
}

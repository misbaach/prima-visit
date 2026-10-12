<?php

defined('BASEPATH') OR exit('No direct script access allowed');

class Migration_Create_schema extends CI_Migration {

	public function up()
	{
		$opt = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

		$sql = array(
			"CREATE TABLE roles (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				kode VARCHAR(20) NOT NULL UNIQUE,
				nama_role VARCHAR(50) NOT NULL,
				deskripsi VARCHAR(255) NULL
			) $opt",

			"CREATE TABLE cities (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				nama_kota VARCHAR(100) NOT NULL,
				kode_kota VARCHAR(20) NOT NULL UNIQUE
			) $opt",

			"CREATE TABLE users (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				nama_lengkap VARCHAR(100) NOT NULL,
				email VARCHAR(150) NOT NULL UNIQUE,
				kata_sandi VARCHAR(255) NOT NULL,
				role_id BIGINT UNSIGNED NOT NULL,
				kota_id BIGINT UNSIGNED NULL,
				no_hp VARCHAR(25) NULL,
				status_aktif TINYINT(1) NOT NULL DEFAULT 1,
				login_terakhir DATETIME NULL,
				dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
				CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles(id),
				CONSTRAINT fk_users_kota FOREIGN KEY (kota_id) REFERENCES cities(id) ON DELETE SET NULL
			) $opt",

			"CREATE TABLE permissions (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				kode_fitur VARCHAR(100) NOT NULL UNIQUE,
				nama_fitur VARCHAR(150) NOT NULL,
				modul VARCHAR(100) NOT NULL,
				urutan INT NOT NULL DEFAULT 0
			) $opt",

			"CREATE TABLE role_permissions (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				role_id BIGINT UNSIGNED NOT NULL,
				permission_id BIGINT UNSIGNED NOT NULL,
				UNIQUE KEY uq_role_perm (role_id, permission_id),
				CONSTRAINT fk_rp_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
				CONSTRAINT fk_rp_perm FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
			) $opt",

			"CREATE TABLE user_permissions (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				user_id BIGINT UNSIGNED NOT NULL,
				permission_id BIGINT UNSIGNED NOT NULL,
				boleh_akses TINYINT(1) NOT NULL,
				UNIQUE KEY uq_user_perm (user_id, permission_id),
				CONSTRAINT fk_up_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
				CONSTRAINT fk_up_perm FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
			) $opt",

			"CREATE TABLE retailers (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				nama_retailer VARCHAR(100) NOT NULL UNIQUE,
				status_aktif TINYINT(1) NOT NULL DEFAULT 1
			) $opt",

			"CREATE TABLE stores (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				nama_toko VARCHAR(150) NOT NULL,
				kode VARCHAR(20) NOT NULL,
				kota_id BIGINT UNSIGNED NOT NULL,
				retailer_id BIGINT UNSIGNED NOT NULL,
				alamat TEXT NULL,
				status_aktif TINYINT(1) NOT NULL DEFAULT 1,
				KEY idx_stores_kota (kota_id),
				CONSTRAINT fk_stores_kota FOREIGN KEY (kota_id) REFERENCES cities(id),
				CONSTRAINT fk_stores_retailer FOREIGN KEY (retailer_id) REFERENCES retailers(id)
			) $opt",

			"CREATE TABLE products (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				nama_produk VARCHAR(150) NOT NULL,
				jenis ENUM('Jual','Tester','Sample') NOT NULL,
				satuan VARCHAR(20) NOT NULL,
				stok_saat_ini INT NOT NULL DEFAULT 0,
				batas_stok_minimum INT NOT NULL DEFAULT 5,
				status_aktif TINYINT(1) NOT NULL DEFAULT 1,
				KEY idx_products_jenis (jenis)
			) $opt",

			"CREATE TABLE stock_movements (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				produk_id BIGINT UNSIGNED NOT NULL,
				jenis_pergerakan ENUM('Masuk','Keluar') NOT NULL,
				jumlah INT NOT NULL,
				sumber ENUM('LogBook','Penambahan Manual','Penyesuaian') NOT NULL,
				referensi_id BIGINT UNSIGNED NULL,
				catatan VARCHAR(255) NULL,
				dicatat_oleh BIGINT UNSIGNED NOT NULL,
				waktu DATETIME NOT NULL,
				KEY idx_sm_produk_waktu (produk_id, waktu),
				KEY idx_sm_waktu (waktu),
				CONSTRAINT fk_sm_produk FOREIGN KEY (produk_id) REFERENCES products(id),
				CONSTRAINT fk_sm_user FOREIGN KEY (dicatat_oleh) REFERENCES users(id)
			) $opt",

			"CREATE TABLE schedules (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				ba_id BIGINT UNSIGNED NOT NULL,
				store_id BIGINT UNSIGNED NOT NULL,
				tanggal DATE NOT NULL,
				jenis_jadwal ENUM('Manual','Rotasi Otomatis') NOT NULL DEFAULT 'Manual',
				dibuat_oleh BIGINT UNSIGNED NOT NULL,
				status ENUM('Terjadwal','Selesai','Dibatalkan') NOT NULL DEFAULT 'Terjadwal',
				UNIQUE KEY uq_schedule_ba_tanggal (ba_id, tanggal),
				KEY idx_schedule_tanggal (tanggal),
				CONSTRAINT fk_sch_ba FOREIGN KEY (ba_id) REFERENCES users(id),
				CONSTRAINT fk_sch_store FOREIGN KEY (store_id) REFERENCES stores(id),
				CONSTRAINT fk_sch_creator FOREIGN KEY (dibuat_oleh) REFERENCES users(id)
			) $opt",

			"CREATE TABLE holidays (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				tanggal DATE NOT NULL UNIQUE,
				keterangan VARCHAR(150) NOT NULL
			) $opt",

			"CREATE TABLE visits (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				schedule_id BIGINT UNSIGNED NOT NULL UNIQUE,
				ba_id BIGINT UNSIGNED NOT NULL,
				store_id BIGINT UNSIGNED NOT NULL,
				tanggal DATE NOT NULL,
				waktu_check_in DATETIME NULL,
				waktu_check_out DATETIME NULL,
				jam_absen_eksternal TIME NULL,
				status ENUM('Belum Mulai','Berjalan','Selesai','Ditutup Otomatis') NOT NULL DEFAULT 'Belum Mulai',
				KEY idx_visits_ba_tanggal (ba_id, tanggal),
				KEY idx_visits_tanggal_status (tanggal, status),
				CONSTRAINT fk_visit_schedule FOREIGN KEY (schedule_id) REFERENCES schedules(id),
				CONSTRAINT fk_visit_ba FOREIGN KEY (ba_id) REFERENCES users(id),
				CONSTRAINT fk_visit_store FOREIGN KEY (store_id) REFERENCES stores(id)
			) $opt",

			"CREATE TABLE customers (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				nama_customer VARCHAR(150) NOT NULL,
				no_hp VARCHAR(25) NOT NULL UNIQUE,
				kota_id BIGINT UNSIGNED NULL,
				dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
				CONSTRAINT fk_cust_kota FOREIGN KEY (kota_id) REFERENCES cities(id) ON DELETE SET NULL
			) $opt",

			"CREATE TABLE logbooks (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				visit_id BIGINT UNSIGNED NOT NULL,
				customer_id BIGINT UNSIGNED NOT NULL,
				nama_customer VARCHAR(150) NOT NULL,
				no_hp VARCHAR(25) NOT NULL,
				kota_id BIGINT UNSIGNED NULL,
				jam_kunjungan TIME NOT NULL,
				topik_edukasi TEXT NOT NULL,
				tanggal_follow_up DATE NULL,
				catatan_follow_up TEXT NULL,
				status_validasi ENUM('Pending','Valid','Ditolak') NOT NULL DEFAULT 'Pending',
				dibuat_pada DATETIME NOT NULL,
				KEY idx_lb_visit (visit_id),
				KEY idx_lb_status (status_validasi),
				KEY idx_lb_customer (customer_id),
				KEY idx_lb_hp (no_hp),
				CONSTRAINT fk_lb_visit FOREIGN KEY (visit_id) REFERENCES visits(id),
				CONSTRAINT fk_lb_customer FOREIGN KEY (customer_id) REFERENCES customers(id),
				CONSTRAINT fk_lb_kota FOREIGN KEY (kota_id) REFERENCES cities(id) ON DELETE SET NULL
			) $opt",

			"CREATE TABLE logbook_items (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				logbook_id BIGINT UNSIGNED NOT NULL,
				produk_id BIGINT UNSIGNED NOT NULL,
				jenis_item ENUM('Tester','Sample','Purchase') NOT NULL,
				jumlah INT NOT NULL,
				KEY idx_li_logbook (logbook_id),
				KEY idx_li_produk (produk_id),
				CONSTRAINT fk_li_logbook FOREIGN KEY (logbook_id) REFERENCES logbooks(id) ON DELETE CASCADE,
				CONSTRAINT fk_li_produk FOREIGN KEY (produk_id) REFERENCES products(id)
			) $opt",

			"CREATE TABLE logbook_validations (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				logbook_id BIGINT UNSIGNED NOT NULL,
				validator_id BIGINT UNSIGNED NOT NULL,
				keputusan ENUM('Valid','Ditolak') NOT NULL,
				alasan_penolakan TEXT NULL,
				waktu_validasi DATETIME NOT NULL,
				KEY idx_lv_logbook (logbook_id),
				KEY idx_lv_waktu (waktu_validasi),
				CONSTRAINT fk_lv_logbook FOREIGN KEY (logbook_id) REFERENCES logbooks(id) ON DELETE CASCADE,
				CONSTRAINT fk_lv_validator FOREIGN KEY (validator_id) REFERENCES users(id)
			) $opt",
		);

		foreach ($sql as $q)
		{
			$this->db->query($q);
		}
	}

	public function down()
	{
		$this->db->query('SET FOREIGN_KEY_CHECKS = 0');
		foreach (array('logbook_validations', 'logbook_items', 'logbooks', 'customers', 'visits', 'holidays', 'schedules',
			'stock_movements', 'products', 'stores', 'retailers', 'user_permissions', 'role_permissions', 'permissions',
			'users', 'cities', 'roles') as $t)
		{
			$this->db->query('DROP TABLE IF EXISTS '.$t);
		}
		$this->db->query('SET FOREIGN_KEY_CHECKS = 1');
	}
}

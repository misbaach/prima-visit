<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Pembeli Online Primaderma Center (keputusan 25 Des 2026, docs/keputusan/2026-12-25-pembeli-online-pdc.md §4): pesanan selesai
 * Shopee & Tokopedia dari Jubelio disimpan terpisah dari POS (jubelio_orders tidak diubah).
 * - online_buyers: satu baris per pembeli per platform (platform + buyer_id Jubelio), domisili dari pesanan terakhir, ringkasan belanja,
 *   tautan ke customer (bila nomornya diketahui). Data minimal: tanpa alamat lengkap, nama penerima, nomor HP.
 * - online_orders + online_order_items: pesanan & barangnya; wilayah per pesanan (teks asli + kode bila cocok tabel wil_*).
 * - Izin pdc.online (Admin, Admin PDC, Supervisor PDC) — menu Pembeli Online & tab Analitik Online (PR berikutnya).
 */
class Migration_Pembeli_online_pdc extends CI_Migration {

	const GRANTS = array('pdc.online' => array('admin', 'admin_pdc', 'supervisor_pdc'));

	public function up()
	{
		$this->db->query("CREATE TABLE IF NOT EXISTS online_buyers (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			platform ENUM('shopee','tokopedia') NOT NULL,
			buyer_id VARCHAR(40) NOT NULL COMMENT 'ID pembeli marketplace (buyer_id Jubelio)',
			username VARCHAR(100) NULL COMMENT 'Shopee; Tokopedia tidak tersedia',
			nama VARCHAR(150) NULL COMMENT 'apa adanya dari Jubelio (Tokopedia tersamar)',
			provinsi VARCHAR(100) NULL, kota VARCHAR(100) NULL, kecamatan VARCHAR(100) NULL,
			kabupaten_kode CHAR(5) NULL, kecamatan_kode CHAR(8) NULL,
			pesanan_pertama DATETIME NULL, pesanan_terakhir DATETIME NULL,
			jumlah_pesanan INT UNSIGNED NOT NULL DEFAULT 0, total_belanja DECIMAL(14,0) NOT NULL DEFAULT 0 COMMENT 'nilai barang, tanpa ongkir',
			customer_id BIGINT UNSIGNED NULL, ditautkan_oleh BIGINT UNSIGNED NULL, ditautkan_pada DATETIME NULL,
			dibuat_pada DATETIME NOT NULL,
			UNIQUE KEY uq_ob_buyer (platform, buyer_id),
			KEY idx_ob_terakhir (pesanan_terakhir), KEY idx_ob_kab (kabupaten_kode), KEY idx_ob_kec (kecamatan_kode),
			KEY idx_ob_customer (customer_id), KEY fk_ob_linker (ditautkan_oleh),
			CONSTRAINT fk_ob_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL,
			CONSTRAINT fk_ob_linker FOREIGN KEY (ditautkan_oleh) REFERENCES users (id) ON DELETE SET NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		$this->_orders();
		$this->_grants();
	}

	public function down()
	{
		$this->db->query('DROP TABLE IF EXISTS online_order_items');
		$this->db->query('DROP TABLE IF EXISTS online_orders');
		$this->db->query('DROP TABLE IF EXISTS online_buyers');
		$this->db->where_in('nama', array('online_riwayat_sampai', 'online_terbaru_sampai'))->delete('jubelio_cursors');
		$this->db->where('jenis', 'online')->delete('jubelio_sync_runs');
		$this->db->where_in('kode_fitur', array_keys(self::GRANTS))->delete('permissions');   // role_permissions ikut (FK CASCADE)
	}

	protected function _orders()
	{
		$this->db->query("CREATE TABLE IF NOT EXISTS online_orders (
			salesorder_id BIGINT UNSIGNED NOT NULL PRIMARY KEY COMMENT 'id Jubelio',
			salesorder_no VARCHAR(50) NOT NULL DEFAULT '',
			platform ENUM('shopee','tokopedia') NOT NULL,
			toko VARCHAR(100) NOT NULL DEFAULT '' COMMENT 'store_name Jubelio',
			online_buyer_id BIGINT UNSIGNED NULL,
			tanggal DATETIME NOT NULL COMMENT 'waktu pesanan dibuat (WIB)',
			nilai_barang DECIMAL(14,0) NOT NULL DEFAULT 0 COMMENT 'jumlah baris barang = omzet (tanpa ongkir)',
			sub_total DECIMAL(14,0) NOT NULL DEFAULT 0, diskon DECIMAL(14,0) NOT NULL DEFAULT 0,
			ongkir DECIMAL(14,0) NOT NULL DEFAULT 0, grand_total DECIMAL(14,0) NOT NULL DEFAULT 0,
			kurir VARCHAR(100) NULL, cod TINYINT(1) NOT NULL DEFAULT 0,
			provinsi VARCHAR(100) NULL, kota VARCHAR(100) NULL, kecamatan VARCHAR(100) NULL,
			kabupaten_kode CHAR(5) NULL, kecamatan_kode CHAR(8) NULL,
			diubah_jubelio DATETIME NULL, disinkron_pada DATETIME NOT NULL,
			KEY idx_oo_tanggal (tanggal), KEY idx_oo_buyer (online_buyer_id, tanggal), KEY idx_oo_platform (platform, tanggal),
			KEY idx_oo_kab (kabupaten_kode), KEY idx_oo_kec (kecamatan_kode),
			CONSTRAINT fk_oo_buyer FOREIGN KEY (online_buyer_id) REFERENCES online_buyers (id) ON DELETE SET NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		$this->db->query("CREATE TABLE IF NOT EXISTS online_order_items (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			salesorder_id BIGINT UNSIGNED NOT NULL,
			kode_barang VARCHAR(60) NOT NULL DEFAULT '', nama_barang VARCHAR(255) NOT NULL DEFAULT '',
			qty DECIMAL(12,2) NOT NULL DEFAULT 0, harga DECIMAL(14,0) NOT NULL DEFAULT 0,
			diskon DECIMAL(14,0) NOT NULL DEFAULT 0, jumlah DECIMAL(14,0) NOT NULL DEFAULT 0,
			KEY idx_ooi_order (salesorder_id), KEY idx_ooi_kode (kode_barang),
			CONSTRAINT fk_ooi_order FOREIGN KEY (salesorder_id) REFERENCES online_orders (salesorder_id) ON DELETE CASCADE
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	}

	protected function _grants()
	{
		if ($this->db->count_all('roles') === 0) return;   // instalasi baru: permission diisi seeder (config/access.php)
		$this->config->load('access', TRUE);
		$permissions = array_column($this->config->item('access')['permissions'], NULL, 'kode_fitur');
		foreach (self::GRANTS as $kode => $roles){
			if ( ! $this->db->where('kode_fitur', $kode)->count_all_results('permissions')){
				$order = (int) $this->db->select_max('urutan')->get('permissions')->row('urutan');
				$this->db->insert('permissions', $permissions[$kode] + array('urutan' => $order + 1));
			}
			$this->db->query('INSERT IGNORE INTO role_permissions (role_id, permission_id)
				SELECT r.id, p.id FROM roles r JOIN permissions p ON p.kode_fitur = ? WHERE r.kode IN ?', array($kode, $roles));
		}
	}
}

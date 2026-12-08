<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Selisih kurang stok opname BA (8 Des 2026, cegah kecurangan "hilang ditulis rusak"): setiap hasil hitung fisik yang lebih
 * kecil dari stok sistem wajib beralasan (Hilang / Rusak / Kedaluwarsa / Salah catat; Rusak & Kedaluwarsa wajib foto) dan
 * menunggu verifikasi fisik Team Leader (kota tanpa TL: Manager Retail) → Sesuai / Tidak sesuai.
 * - stock_discrepancies: satu baris per produk yang kurang saat stok opname
 * - izin stok.verifikasi_selisih: Admin, Manager Retail, Team Leader (kotanya)
 */
class Migration_Selisih_stok extends CI_Migration {

	const PERM = 'stok.verifikasi_selisih';

	public function up()
	{
		$this->db->query('CREATE TABLE stock_discrepancies (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			store_id BIGINT UNSIGNED NOT NULL,
			produk_id BIGINT UNSIGNED NOT NULL,
			ba_id BIGINT UNSIGNED NOT NULL,
			jumlah INT UNSIGNED NOT NULL,
			stok_sistem INT NOT NULL,
			stok_fisik INT NOT NULL,
			alasan VARCHAR(20) NOT NULL,
			foto VARCHAR(80) NULL,
			catatan VARCHAR(200) NULL,
			dibuat_pada DATETIME NOT NULL,
			status VARCHAR(20) NOT NULL DEFAULT \'Menunggu\',
			diverifikasi_oleh BIGINT UNSIGNED NULL,
			diverifikasi_pada DATETIME NULL,
			catatan_verifikasi VARCHAR(200) NULL,
			KEY idx_selisih_status (status, store_id),
			KEY idx_selisih_toko (store_id, dibuat_pada),
			CONSTRAINT fk_selisih_store FOREIGN KEY (store_id) REFERENCES stores (id),
			CONSTRAINT fk_selisih_produk FOREIGN KEY (produk_id) REFERENCES products (id),
			CONSTRAINT fk_selisih_ba FOREIGN KEY (ba_id) REFERENCES users (id),
			CONSTRAINT fk_selisih_verifikator FOREIGN KEY (diverifikasi_oleh) REFERENCES users (id) ON DELETE SET NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
		$this->_permission();
	}

	public function down()
	{
		$this->db->query('DROP TABLE IF EXISTS stock_discrepancies');
		$this->db->query("DELETE FROM permissions WHERE kode_fitur = '".self::PERM."'");
	}

	protected function _permission()
	{
		if ($this->db->count_all('permissions') === 0) return;   // instalasi baru: diisi seeder (config/access.php)
		if ( ! $this->db->where('kode_fitur', self::PERM)->count_all_results('permissions')){
			$order = (int) $this->db->select('urutan')->where('kode_fitur', 'stok.opname')->get('permissions')->row('urutan');
			$this->db->insert('permissions', array('kode_fitur' => self::PERM, 'nama_fitur' => 'Verifikasi selisih stok opname',
				'modul' => 'Stok', 'urutan' => $order));
		}
		$this->db->query("INSERT IGNORE INTO role_permissions (role_id, permission_id)
			SELECT r.id, p.id FROM roles r JOIN permissions p ON p.kode_fitur = '".self::PERM."' WHERE r.kode IN ('admin', 'manager_retail', 'tl')");
	}
}

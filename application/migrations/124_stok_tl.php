<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Stok TL (keputusan 2 Jan 2027, docs/keputusan/2027-01-02-stok-tl.md): PE mengirim sample & tester ke Team Leader, BA memintanya
 * ke TL. Stok dicatat per orang TL × produk: on_hand (fisik di TL) & reserved (dipesan surat BA yang belum dialokasikan — dipakai
 * PR 3A). Batas "stok TL menipis" per produk, bawaan 20, diubah Admin di Data Master. Izin: stok_tl.view (TL stoknya sendiri; MR,
 * PE & Admin semua TL) dan stok_tl.manage (Admin: koreksi & stok awal).
 */
class Migration_Stok_tl extends CI_Migration {

	const GRANTS = array(
		'stok_tl.view'   => array('admin', 'tl', 'manager_retail', 'pe'),
		'stok_tl.manage' => array('admin'),
	);

	public function up()
	{
		$this->db->query("CREATE TABLE tl_stocks (
				user_id BIGINT UNSIGNED NOT NULL,
				produk_id BIGINT UNSIGNED NOT NULL,
				on_hand INT NOT NULL DEFAULT 0,
				reserved INT NOT NULL DEFAULT 0,
				diperbarui_pada DATETIME NULL,
				PRIMARY KEY (user_id, produk_id),
				KEY idx_tls_produk (produk_id),
				CONSTRAINT fk_tls_user FOREIGN KEY (user_id) REFERENCES users(id),
				CONSTRAINT fk_tls_produk FOREIGN KEY (produk_id) REFERENCES products(id)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		$this->db->query("CREATE TABLE tl_stock_moves (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				user_id BIGINT UNSIGNED NOT NULL,
				produk_id BIGINT UNSIGNED NOT NULL,
				jenis VARCHAR(30) NOT NULL,
				jumlah INT NOT NULL,
				saldo INT NOT NULL,
				catatan VARCHAR(255) NULL,
				oleh BIGINT UNSIGNED NULL,
				pada DATETIME NOT NULL,
				KEY idx_tlm_user_pada (user_id, pada),
				KEY idx_tlm_produk (produk_id),
				CONSTRAINT fk_tlm_user FOREIGN KEY (user_id) REFERENCES users(id),
				CONSTRAINT fk_tlm_produk FOREIGN KEY (produk_id) REFERENCES products(id),
				CONSTRAINT fk_tlm_oleh FOREIGN KEY (oleh) REFERENCES users(id) ON DELETE SET NULL
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		$this->db->query('ALTER TABLE products ADD COLUMN batas_stok_tl SMALLINT UNSIGNED NOT NULL DEFAULT 20 AFTER batas_stok_minimum');
		$this->_grant();
	}

	public function down()
	{
		$this->db->where_in('kode_fitur', array_keys(self::GRANTS))->delete('permissions');   // role_permissions ikut (FK CASCADE)
		$this->db->query('ALTER TABLE products DROP COLUMN batas_stok_tl');
		$this->db->query('DROP TABLE tl_stock_moves');
		$this->db->query('DROP TABLE tl_stocks');
	}

	protected function _grant()
	{
		if ($this->db->count_all('roles') === 0) return;   // instalasi baru: permission diisi seeder (config/access.php)
		$this->config->load('access', TRUE);
		$permissions = array_column($this->config->item('access')['permissions'], NULL, 'kode_fitur');
		foreach (self::GRANTS as $kode => $roles){
			$order = (int) $this->db->select_max('urutan')->get('permissions')->row('urutan');
			$this->db->insert('permissions', $permissions[$kode] + array('urutan' => $order + 1));
			$this->db->query('INSERT IGNORE INTO role_permissions (role_id, permission_id)
				SELECT r.id, p.id FROM roles r JOIN permissions p ON p.kode_fitur = ? WHERE r.kode IN ?', array($kode, $roles));
		}
	}
}

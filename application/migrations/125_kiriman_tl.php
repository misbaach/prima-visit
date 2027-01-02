<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Kiriman PE → TL (keputusan 2 Jan 2027, docs/keputusan/2027-01-02-stok-tl.md, PR 2): PE mencatat sample & tester yang dikirim ke
 * Team Leader; selama belum diterima jumlahnya tampil sebagai On Delivery di Stok TL. TL mengonfirmasi per produk (Sesuai / Kurang /
 * Rusak) → yang diterima masuk stok TL; yang kurang / rusak menunggu keputusan Admin (Sesuai / Tidak sesuai). Izin stok_tl.kirim:
 * PE & Admin (PE tetap pantau saja di menu lain).
 */
class Migration_Kiriman_tl extends CI_Migration {

	const GRANTS = array('stok_tl.kirim' => array('admin', 'pe'));

	public function up()
	{
		$this->db->query("CREATE TABLE tl_shipments (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				user_id BIGINT UNSIGNED NOT NULL,
				status VARCHAR(20) NOT NULL DEFAULT 'Dikirim',
				catatan VARCHAR(200) NULL,
				dikirim_oleh BIGINT UNSIGNED NULL,
				dikirim_pada DATETIME NOT NULL,
				diterima_oleh BIGINT UNSIGNED NULL,
				diterima_pada DATETIME NULL,
				catatan_terima VARCHAR(500) NULL,
				foto_terima VARCHAR(80) NULL,
				dibatalkan_oleh BIGINT UNSIGNED NULL,
				dibatalkan_pada DATETIME NULL,
				KEY idx_tlk_user_status (user_id, status),
				KEY idx_tlk_status (status, dikirim_pada),
				CONSTRAINT fk_tlk_user FOREIGN KEY (user_id) REFERENCES users(id),
				CONSTRAINT fk_tlk_pengirim FOREIGN KEY (dikirim_oleh) REFERENCES users(id) ON DELETE SET NULL,
				CONSTRAINT fk_tlk_penerima FOREIGN KEY (diterima_oleh) REFERENCES users(id) ON DELETE SET NULL,
				CONSTRAINT fk_tlk_pembatal FOREIGN KEY (dibatalkan_oleh) REFERENCES users(id) ON DELETE SET NULL
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		$this->db->query("CREATE TABLE tl_shipment_items (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				kiriman_id BIGINT UNSIGNED NOT NULL,
				produk_id BIGINT UNSIGNED NOT NULL,
				jumlah INT UNSIGNED NOT NULL,
				kondisi_terima VARCHAR(10) NULL,
				jumlah_diterima INT UNSIGNED NULL,
				alasan_terima VARCHAR(255) NULL,
				selisih VARCHAR(20) NULL,
				diperiksa_oleh BIGINT UNSIGNED NULL,
				diperiksa_pada DATETIME NULL,
				catatan_periksa VARCHAR(200) NULL,
				UNIQUE KEY uq_tlki_produk (kiriman_id, produk_id),
				KEY idx_tlki_produk (produk_id),
				KEY idx_tlki_selisih (selisih),
				CONSTRAINT fk_tlki_kiriman FOREIGN KEY (kiriman_id) REFERENCES tl_shipments(id) ON DELETE CASCADE,
				CONSTRAINT fk_tlki_produk FOREIGN KEY (produk_id) REFERENCES products(id),
				CONSTRAINT fk_tlki_pemeriksa FOREIGN KEY (diperiksa_oleh) REFERENCES users(id) ON DELETE SET NULL
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		$this->_grant();
	}

	public function down()
	{
		$this->db->where_in('kode_fitur', array_keys(self::GRANTS))->delete('permissions');   // role_permissions ikut (FK CASCADE)
		$this->db->query('DROP TABLE tl_shipment_items');
		$this->db->query('DROP TABLE tl_shipments');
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

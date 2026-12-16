<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Gabung pelanggan ganda (keputusan 16 Des 2026 — docs/keputusan/2026-12-16-gabung-pelanggan-pdc.md):
 * - customer_merges: jejak penggabungan — data kedua customer sebelum digabung & baris yang dipindah (JSON) agar bisa dibatalkan
 * - customer_phones: nomor lain milik customer (nomor customer yang digabungkan) — dicari seperti nomor utama oleh LogBook,
 *   analisis kulit & sinkron Jubelio, sehingga belanja berikutnya dari nomor lama masuk ke customer utama
 * - customer_merge_skips: kelompok kandidat (nama sama) yang ditandai "bukan orang yang sama"
 * - izin pdc.merge: Admin, Admin PDC, Supervisor PDC (customer dengan riwayat retail hanya Admin; batal: Admin & Admin PDC)
 */
class Migration_Pdc_gabung_pelanggan extends CI_Migration {

	const GRANTS = array('pdc.merge' => array('admin', 'admin_pdc', 'supervisor_pdc'));

	public function up()
	{
		$this->db->query("CREATE TABLE customer_merges (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			utama_id BIGINT UNSIGNED NOT NULL COMMENT 'customer yang dipertahankan (tanpa FK: tetap tercatat bila kemudian digabung lagi)',
			ganda_id BIGINT UNSIGNED NOT NULL COMMENT 'id customer yang digabungkan (baris customers dihapus)',
			ganda_kode VARCHAR(40) NULL,
			ganda_nama VARCHAR(150) NOT NULL,
			ganda_hp VARCHAR(25) NULL,
			sebelum LONGTEXT NOT NULL COMMENT 'JSON: customers, customer_toko & pdc_customer_contact kedua customer',
			dipindah LONGTEXT NOT NULL COMMENT 'JSON: tabel => id baris yang dipindah ke customer utama',
			sesudah_hash CHAR(32) NOT NULL COMMENT 'ringkasan belanja customer utama sesudah digabung (batal ditolak bila berubah)',
			oleh BIGINT UNSIGNED NULL,
			pada DATETIME NOT NULL,
			dibatalkan_oleh BIGINT UNSIGNED NULL,
			dibatalkan_pada DATETIME NULL,
			KEY idx_cm_utama (utama_id),
			KEY idx_cm_pada (pada),
			CONSTRAINT fk_cm_user FOREIGN KEY (oleh) REFERENCES users(id) ON DELETE SET NULL,
			CONSTRAINT fk_cm_undo FOREIGN KEY (dibatalkan_oleh) REFERENCES users(id) ON DELETE SET NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		$this->db->query("CREATE TABLE customer_phones (
			no_hp VARCHAR(25) NOT NULL PRIMARY KEY,
			customer_id BIGINT UNSIGNED NOT NULL,
			merge_id BIGINT UNSIGNED NULL,
			KEY idx_cp_customer (customer_id),
			CONSTRAINT fk_cp_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
			CONSTRAINT fk_cp_merge FOREIGN KEY (merge_id) REFERENCES customer_merges(id) ON DELETE SET NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		$this->db->query("CREATE TABLE customer_merge_skips (
			kunci CHAR(32) NOT NULL PRIMARY KEY COMMENT 'md5 daftar id anggota kelompok kandidat (anggota baru → muncul lagi)',
			nama VARCHAR(150) NOT NULL,
			oleh BIGINT UNSIGNED NULL,
			pada DATETIME NOT NULL,
			CONSTRAINT fk_cms_user FOREIGN KEY (oleh) REFERENCES users(id) ON DELETE SET NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		$this->_grants();
	}

	public function down()
	{
		$this->db->where_in('kode_fitur', array_keys(self::GRANTS))->delete('permissions');   // role_permissions ikut (FK CASCADE)
		$this->db->query('DROP TABLE IF EXISTS customer_merge_skips');
		$this->db->query('DROP TABLE IF EXISTS customer_phones');
		$this->db->query('DROP TABLE IF EXISTS customer_merges');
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

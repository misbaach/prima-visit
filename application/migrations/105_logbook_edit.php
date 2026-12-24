<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Edit LogBook oleh Admin (24 Des 2026): semua isian LogBook bisa diperbaiki (tanggal, BA, toko, jam, customer, alamat, kebutuhan,
 * topik, produk, follow up, foto) — stok, hitungan customer & follow up WA ikut dirapikan (Logbook_edit_model).
 * - logbook_edits: riwayat perubahan (alasan wajib, daftar perubahan per isian, salinan data sebelum diubah)
 * - logbooks.diubah_pada / diubah_oleh: perubahan terakhir (tampil di laci detail tanpa membaca riwayat)
 * - izin logbook.edit (Admin)
 */
class Migration_Logbook_edit extends CI_Migration {

	const GRANTS = array('logbook.edit' => array('admin'));

	public function up()
	{
		$this->db->query("CREATE TABLE logbook_edits (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				logbook_id BIGINT UNSIGNED NOT NULL,
				diubah_oleh BIGINT UNSIGNED NOT NULL,
				diubah_pada DATETIME NOT NULL,
				alasan VARCHAR(500) NOT NULL,
				perubahan TEXT NOT NULL COMMENT 'JSON: [[isian, sebelum, sesudah], …] — teks siap tampil',
				sebelum MEDIUMTEXT NOT NULL COMMENT 'JSON: baris LogBook & itemnya sebelum diubah',
				KEY idx_lbe_logbook (logbook_id, diubah_pada),
				CONSTRAINT fk_lbe_logbook FOREIGN KEY (logbook_id) REFERENCES logbooks(id) ON DELETE CASCADE,
				CONSTRAINT fk_lbe_user FOREIGN KEY (diubah_oleh) REFERENCES users(id)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		$this->db->query('ALTER TABLE logbooks ADD COLUMN diubah_pada DATETIME NULL AFTER dibuat_pada,
			ADD COLUMN diubah_oleh BIGINT UNSIGNED NULL AFTER diubah_pada,
			ADD CONSTRAINT fk_lb_diubah FOREIGN KEY (diubah_oleh) REFERENCES users(id)');
		$this->_grants();
	}

	public function down()
	{
		$this->db->query('ALTER TABLE logbooks DROP FOREIGN KEY fk_lb_diubah');
		$this->db->query('ALTER TABLE logbooks DROP KEY fk_lb_diubah, DROP COLUMN diubah_oleh, DROP COLUMN diubah_pada');
		$this->db->query('DROP TABLE logbook_edits');
		$this->db->where_in('kode_fitur', array_keys(self::GRANTS))->delete('permissions');   // role_permissions ikut (FK CASCADE)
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

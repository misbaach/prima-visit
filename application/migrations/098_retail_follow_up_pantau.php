<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Follow up WhatsApp Retail tahap 2B (keputusan 23 Des 2026 — docs/keputusan/2026-12-23-follow-up-retail-pantau.md):
 * - followup.view_all kini juga untuk Team Leader & Manager Retail: menu "Follow up" (rekap per toko & BA + daftar baca saja,
 *   sesuai wilayah masing-masing); label izin diperbarui.
 * - followup.handover (Admin): pindahkan follow up terbuka BA nonaktif ke BA lain, per toko.
 * - retail_followups.dipindah_dari / dipindah_pada: jejak pemindahan di kartu follow up.
 * - retail_followup_handovers: riwayat pemindahan (dari BA, ke BA, toko, jumlah) sekaligus pengganti BA nonaktif di toko itu —
 *   pemicu otomatis (ulang tahun, lama tidak datang, …) customer BA lama dibuat untuk BA penggantinya.
 */
class Migration_Retail_follow_up_pantau extends CI_Migration {

	const VIEW_ALL = 'followup.view_all';
	const VIEW_LABEL = 'Pantau follow up WhatsApp BA (rekap per toko & daftar, baca saja; TL & MR sesuai wilayah)';
	const VIEW_OLD_LABEL = 'Lihat follow up WhatsApp seluruh BA';

	public function up()
	{
		$this->db->query('ALTER TABLE retail_followups
			ADD COLUMN dipindah_dari BIGINT UNSIGNED NULL COMMENT \'BA pemilik sebelumnya bila dipindahkan Admin (BA nonaktif)\' AFTER ba_id,
			ADD COLUMN dipindah_pada DATETIME NULL AFTER dipindah_dari,
			ADD CONSTRAINT fk_rf_pindah FOREIGN KEY (dipindah_dari) REFERENCES users(id) ON DELETE SET NULL');
		$this->db->query("CREATE TABLE retail_followup_handovers (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			dari_ba_id BIGINT UNSIGNED NOT NULL COMMENT 'BA nonaktif',
			ke_ba_id BIGINT UNSIGNED NOT NULL COMMENT 'BA pengganti',
			store_id BIGINT UNSIGNED NULL COMMENT 'NULL = follow up tanpa toko',
			jumlah INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'follow up terbuka yang dipindahkan',
			oleh BIGINT UNSIGNED NULL, pada DATETIME NOT NULL,
			KEY idx_rfh_dari (dari_ba_id, store_id, id),
			CONSTRAINT fk_rfh_dari FOREIGN KEY (dari_ba_id) REFERENCES users(id) ON DELETE CASCADE,
			CONSTRAINT fk_rfh_ke FOREIGN KEY (ke_ba_id) REFERENCES users(id) ON DELETE CASCADE,
			CONSTRAINT fk_rfh_toko FOREIGN KEY (store_id) REFERENCES stores(id) ON DELETE CASCADE,
			CONSTRAINT fk_rfh_oleh FOREIGN KEY (oleh) REFERENCES users(id) ON DELETE SET NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		$this->db->where('kode_fitur', self::VIEW_ALL)->update('permissions', array('nama_fitur' => self::VIEW_LABEL));
		if ($this->db->count_all('roles') === 0) return;   // instalasi baru: permission diisi seeder (config/access.php)
		$this->config->load('access', TRUE);
		$this->_grant(self::VIEW_ALL, array('tl', 'manager_retail'));
		$this->_grant('followup.handover', array('admin'));
	}

	public function down()
	{
		$this->db->where('kode_fitur', 'followup.handover')->delete('permissions');   // role_permissions ikut (FK CASCADE)
		$this->db->query('DELETE rp FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id JOIN roles r ON r.id = rp.role_id
			WHERE p.kode_fitur = ? AND r.kode IN (\'tl\', \'manager_retail\')', array(self::VIEW_ALL));
		$this->db->where('kode_fitur', self::VIEW_ALL)->update('permissions', array('nama_fitur' => self::VIEW_OLD_LABEL));
		$this->db->query('DROP TABLE IF EXISTS retail_followup_handovers');
		$this->db->query('ALTER TABLE retail_followups DROP FOREIGN KEY fk_rf_pindah, DROP COLUMN dipindah_pada, DROP COLUMN dipindah_dari');
	}

	protected function _grant($kode, array $roles)
	{
		if ( ! $this->db->where('kode_fitur', $kode)->count_all_results('permissions')){
			$perm  = current(array_filter($this->config->item('access')['permissions'], function ($p) use ($kode) { return $p['kode_fitur'] === $kode; }));
			$order = (int) $this->db->select_max('urutan')->get('permissions')->row('urutan');
			$this->db->insert('permissions', $perm + array('urutan' => $order + 1));
		}
		$this->db->query('INSERT IGNORE INTO role_permissions (role_id, permission_id)
			SELECT r.id, p.id FROM roles r JOIN permissions p ON p.kode_fitur = ? WHERE r.kode IN ?', array($kode, $roles));
	}
}

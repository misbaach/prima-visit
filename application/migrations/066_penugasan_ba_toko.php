<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Penugasan BA ke toko & status aktif toko otomatis (7 Des 2026, keputusan pengguna): daftar toko dari pabrik = semua toko yang
 * diajukan TL, jadi toko AKTIF hanya bila punya minimal satu BA aktif yang ditugaskan DAN (toko pabrik) masih Published.
 * - store_ba: penugasan BA ↔ toko (satu toko boleh beberapa BA, satu BA beberapa toko)
 * - stores.aktif_pabrik: status dari pabrik (1 Published, 0 ditutup / hilang dari API, NULL = toko manual)
 * - penugasan awal: dari riwayat toko hari ini & LogBook BA 60 hari terakhir, lalu status semua toko dihitung ulang
 * - izin penugasan.ba (halaman Penugasan BA): Admin, Manager Retail, Team Leader (kotanya)
 */
class Migration_Penugasan_ba_toko extends CI_Migration {

	const PERM = 'penugasan.ba';

	public function up()
	{
		$this->db->query('CREATE TABLE store_ba (
			store_id BIGINT UNSIGNED NOT NULL,
			user_id BIGINT UNSIGNED NOT NULL,
			ditetapkan_oleh BIGINT UNSIGNED NULL,
			ditetapkan_pada DATETIME NOT NULL,
			PRIMARY KEY (store_id, user_id),
			KEY idx_store_ba_user (user_id),
			CONSTRAINT fk_store_ba_store FOREIGN KEY (store_id) REFERENCES stores (id) ON DELETE CASCADE,
			CONSTRAINT fk_store_ba_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
			CONSTRAINT fk_store_ba_oleh FOREIGN KEY (ditetapkan_oleh) REFERENCES users (id) ON DELETE SET NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
		$this->db->query('ALTER TABLE stores ADD aktif_pabrik TINYINT(1) NULL AFTER kode_pabrik');
		$this->db->query('UPDATE stores SET aktif_pabrik = status_aktif WHERE kode_pabrik IS NOT NULL');   // sampai kini status = status pabrik
		$this->db->query(self::backfill());
		$this->_permission();
		$this->db->query(self::refresh_sql());
	}

	public function down()
	{
		$this->db->query('DROP TABLE IF EXISTS store_ba');
		$this->db->query('ALTER TABLE stores DROP COLUMN aktif_pabrik');
		$this->db->query("DELETE FROM permissions WHERE kode_fitur = '".self::PERM."'");
	}

	/** Penugasan awal dari kebiasaan BA 60 hari terakhir (toko hari ini & LogBook); dipakai juga Migrate::demo */
	public static function backfill()
	{
		$since = date('Y-m-d', strtotime('-60 days'));
		$ba    = "JOIN users u ON u.id = x.user_id JOIN roles r ON r.id = u.role_id AND r.kode = 'ba'";
		return "INSERT IGNORE INTO store_ba (store_id, user_id, ditetapkan_pada)
			SELECT DISTINCT x.store_id, x.user_id, NOW() FROM (
				SELECT store_id, user_id FROM daily_stores WHERE tanggal >= '$since'
				UNION SELECT store_id, ba_id FROM visits WHERE tanggal >= '$since'
			) x $ba";
	}

	/** Sama dengan Store_ba_model::REFRESH_SQL (migrasi tidak memuat model) */
	public static function refresh_sql()
	{
		return "UPDATE stores s SET s.status_aktif = IF(COALESCE(s.aktif_pabrik, 1) = 1 AND EXISTS (SELECT 1 FROM store_ba sb
			JOIN users u ON u.id = sb.user_id AND u.status_aktif = 1 JOIN roles r ON r.id = u.role_id AND r.kode = 'ba'
			WHERE sb.store_id = s.id), 1, 0)";
	}

	protected function _permission()
	{
		if ($this->db->count_all('permissions') === 0) return;   // instalasi baru: diisi seeder (config/access.php)
		if ( ! $this->db->where('kode_fitur', self::PERM)->count_all_results('permissions')){
			$order = (int) $this->db->select('urutan')->where('kode_fitur', 'master.toko')->get('permissions')->row('urutan');
			$this->db->insert('permissions', array('kode_fitur' => self::PERM, 'nama_fitur' => 'Atur penugasan BA ke toko',
				'modul' => 'Data Master', 'urutan' => $order));
		}
		$this->db->query("INSERT IGNORE INTO role_permissions (role_id, permission_id)
			SELECT r.id, p.id FROM roles r JOIN permissions p ON p.kode_fitur = '".self::PERM."' WHERE r.kode IN ('admin', 'manager_retail', 'tl')");
	}
}

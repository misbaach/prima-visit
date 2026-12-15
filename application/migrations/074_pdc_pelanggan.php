<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Pelanggan Primaderma Center (/pdc/pelanggan, Tahap 3 docs/RANCANGAN-PDC.md, keputusan 15 Des 2026 —
 * docs/keputusan/2026-12-15-pelanggan-pdc.md). Data milik modul PDC — tidak tampil di lapangan (K6):
 * - pdc_customer_notes: catatan internal bertanggal (penulis, waktu, isi)
 * - pdc_customer_contact: persetujuan WhatsApp & tanda "jangan dihubungi" (waktu + siapa), satu baris per customer
 * - izin pdc.serve (Admin, BA PDC, Supervisor PDC, Admin PDC): daftar & profil pelanggan, catatan, status kontak
 * Identitas customer tetap hanya diubah Admin (customer.edit, migrasi 071).
 */
class Migration_Pdc_pelanggan extends CI_Migration {

	const PERM  = 'pdc.serve';
	const ROLES = array('admin', 'ba_pdc', 'supervisor_pdc', 'admin_pdc');

	public function up()
	{
		foreach ($this->_tables() as $sql) $this->db->query($sql.' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
		if ($this->db->count_all('roles') === 0) return;   // instalasi baru: permission diisi seeder (config/access.php)
		$this->config->load('access', TRUE);
		$this->_grant(current(array_filter($this->config->item('access')['permissions'], function ($p) {
			return $p['kode_fitur'] === self::PERM;
		})));
	}

	public function down()
	{
		$this->db->where('kode_fitur', self::PERM)->delete('permissions');   // role_permissions ikut (FK CASCADE)
		foreach (array('pdc_customer_notes', 'pdc_customer_contact') as $t) $this->db->query('DROP TABLE IF EXISTS '.$t);
	}

	/** @return string[] CREATE TABLE tanpa opsi mesin; customer dihapus → catatan & status kontaknya ikut */
	protected function _tables()
	{
		return array(
			"CREATE TABLE pdc_customer_notes (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				customer_id BIGINT UNSIGNED NOT NULL,
				isi VARCHAR(500) NOT NULL,
				dibuat_oleh BIGINT UNSIGNED NOT NULL,
				dibuat_pada DATETIME NOT NULL,
				KEY idx_pcn_customer (customer_id, dibuat_pada),
				CONSTRAINT fk_pcn_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
				CONSTRAINT fk_pcn_user FOREIGN KEY (dibuat_oleh) REFERENCES users(id)
			)",
			"CREATE TABLE pdc_customer_contact (
				customer_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
				wa_setuju_pada DATETIME NULL COMMENT 'NULL = belum menyetujui pesan WhatsApp',
				wa_setuju_oleh BIGINT UNSIGNED NULL,
				jangan_hubungi_pada DATETIME NULL COMMENT 'NULL = boleh dihubungi',
				jangan_hubungi_oleh BIGINT UNSIGNED NULL,
				CONSTRAINT fk_pcc_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
				CONSTRAINT fk_pcc_wa_user FOREIGN KEY (wa_setuju_oleh) REFERENCES users(id) ON DELETE SET NULL,
				CONSTRAINT fk_pcc_dnc_user FOREIGN KEY (jangan_hubungi_oleh) REFERENCES users(id) ON DELETE SET NULL
			)",
		);
	}

	protected function _grant(array $perm)
	{
		if ( ! $this->db->where('kode_fitur', self::PERM)->count_all_results('permissions')){
			$order = (int) $this->db->select_max('urutan')->get('permissions')->row('urutan');
			$this->db->insert('permissions', $perm + array('urutan' => $order + 1));
		}
		$this->db->query('INSERT IGNORE INTO role_permissions (role_id, permission_id)
			SELECT r.id, p.id FROM roles r JOIN permissions p ON p.kode_fitur = ? WHERE r.kode IN ?', array(self::PERM, self::ROLES));
	}
}

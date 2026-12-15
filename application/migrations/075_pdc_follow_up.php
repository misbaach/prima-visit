<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Follow up WhatsApp Primaderma Center (Tahap 4 bagian 1, keputusan 15 Des 2026 — docs/keputusan/2026-12-15-follow-up-wa-pdc.md):
 * - pdc_wa_templates: template pesan ({nama}, {produk}, {tanggal_belanja}, {nama_ba}); 4 template awal
 * - pdc_followups: follow up per pelanggan (sumber manual / tugas), status direncanakan → terkirim → dibalas → membeli | batal
 * - pdc_followup_log: jejak setiap status (siapa & kapan)
 * - pdc_task_skips: tugas otomatis yang dilewati (ulang tahun, pelanggan baru, perlu perhatian) per kunci
 * - izin pdc.settings (Admin & Admin PDC): kelola template WA. Follow up & Tugas Hari Ini memakai pdc.serve (074).
 */
class Migration_Pdc_follow_up extends CI_Migration {

	const PERM   = 'pdc.settings';
	const ROLES  = array('admin', 'admin_pdc');
	const STATUS = "ENUM('direncanakan','terkirim','dibalas','membeli','batal')";
	const TABLES = array('pdc_followup_log', 'pdc_followups', 'pdc_task_skips', 'pdc_wa_templates');
	const TEMPLATES = array(
		array('Tanya hasil pemakaian', 'pemakaian', 'Halo Kak {nama}, saya {nama_ba} dari Primaderma Center. Bagaimana hasil pemakaian '
			.'{produk} yang dibeli {tanggal_belanja}? Kalau ada pertanyaan soal cara pakai, kabari saya ya.'),
		array('Ucapan ulang tahun', 'ulang_tahun', 'Selamat ulang tahun, Kak {nama}! Semoga sehat dan bahagia selalu. '
			.'Salam hangat dari {nama_ba} dan tim Primaderma Center.'),
		array('Sapa pelanggan baru', 'baru', 'Halo Kak {nama}, terima kasih sudah berbelanja di Primaderma Center. Saya {nama_ba}, '
			.'siap membantu kalau ada pertanyaan seputar perawatan kulit Kakak.'),
		array('Kangen belanja', 'perhatian', 'Halo Kak {nama}, lama tidak berjumpa di Primaderma Center. Bagaimana kabar kulitnya? '
			.'Kalau {produk} sudah hampir habis, saya siap bantu ya. Salam, {nama_ba}.'),
	);

	public function up()
	{
		foreach ($this->_tables() as $sql) $this->db->query($sql.' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
		foreach (self::TEMPLATES as $i => $t) {
			$this->db->insert('pdc_wa_templates', array('nama' => $t[0], 'jenis' => $t[1], 'isi' => $t[2], 'urutan' => $i + 1,
				'diubah_pada' => date('Y-m-d H:i:s')));
		}
		if ($this->db->count_all('roles') === 0) return;   // instalasi baru: permission diisi seeder (config/access.php)
		$this->config->load('access', TRUE);
		$this->_grant(current(array_filter($this->config->item('access')['permissions'], function ($p) {
			return $p['kode_fitur'] === self::PERM;
		})));
	}

	public function down()
	{
		$this->db->where('kode_fitur', self::PERM)->delete('permissions');   // role_permissions ikut (FK CASCADE)
		foreach (self::TABLES as $t) $this->db->query('DROP TABLE IF EXISTS '.$t);
	}

	/** @return string[] CREATE TABLE tanpa opsi mesin; customer dihapus → follow up, jejak & tugas dilewatinya ikut */
	protected function _tables()
	{
		return array(
			"CREATE TABLE pdc_wa_templates (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				nama VARCHAR(80) NOT NULL,
				jenis ENUM('umum','pemakaian','ulang_tahun','baru','perhatian') NOT NULL DEFAULT 'umum'
					COMMENT 'dipilih otomatis untuk tugas sejenis',
				isi VARCHAR(1000) NOT NULL,
				urutan INT UNSIGNED NOT NULL DEFAULT 0,
				aktif TINYINT(1) NOT NULL DEFAULT 1,
				diubah_oleh BIGINT UNSIGNED NULL,
				diubah_pada DATETIME NOT NULL,
				CONSTRAINT fk_pwt_user FOREIGN KEY (diubah_oleh) REFERENCES users(id) ON DELETE SET NULL
			)",
			"CREATE TABLE pdc_followups (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				customer_id BIGINT UNSIGNED NOT NULL,
				sumber ENUM('manual','ulang_tahun','baru','perhatian') NOT NULL DEFAULT 'manual',
				kunci VARCHAR(10) NOT NULL DEFAULT '' COMMENT 'tugas asal: tahun ulang tahun / tgl belanja pertama / terakhir',
				template_id BIGINT UNSIGNED NULL,
				produk VARCHAR(150) NULL,
				pesan VARCHAR(1000) NOT NULL,
				tanggal_rencana DATE NOT NULL,
				status ".self::STATUS." NOT NULL DEFAULT 'direncanakan',
				dibuat_oleh BIGINT UNSIGNED NOT NULL,
				dibuat_pada DATETIME NOT NULL,
				diubah_pada DATETIME NOT NULL,
				KEY idx_pf_status (status, tanggal_rencana),
				KEY idx_pf_customer (customer_id, status),
				KEY idx_pf_task (sumber, customer_id, kunci),
				CONSTRAINT fk_pf_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
				CONSTRAINT fk_pf_template FOREIGN KEY (template_id) REFERENCES pdc_wa_templates(id) ON DELETE SET NULL,
				CONSTRAINT fk_pf_user FOREIGN KEY (dibuat_oleh) REFERENCES users(id)
			)",
			"CREATE TABLE pdc_followup_log (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				followup_id BIGINT UNSIGNED NOT NULL,
				status ".self::STATUS." NOT NULL,
				oleh BIGINT UNSIGNED NOT NULL,
				pada DATETIME NOT NULL,
				KEY idx_pfl_followup (followup_id, id),
				CONSTRAINT fk_pfl_followup FOREIGN KEY (followup_id) REFERENCES pdc_followups(id) ON DELETE CASCADE,
				CONSTRAINT fk_pfl_user FOREIGN KEY (oleh) REFERENCES users(id)
			)",
			"CREATE TABLE pdc_task_skips (
				customer_id BIGINT UNSIGNED NOT NULL,
				jenis ENUM('ulang_tahun','baru','perhatian') NOT NULL,
				kunci VARCHAR(10) NOT NULL,
				dilewati_oleh BIGINT UNSIGNED NOT NULL,
				dilewati_pada DATETIME NOT NULL,
				PRIMARY KEY (customer_id, jenis, kunci),
				CONSTRAINT fk_pts_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
				CONSTRAINT fk_pts_user FOREIGN KEY (dilewati_oleh) REFERENCES users(id)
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

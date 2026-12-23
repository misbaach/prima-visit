<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Follow up WhatsApp Retail tahap 1 (keputusan 23 Des 2026 — docs/keputusan/2026-12-23-follow-up-retail.md):
 * - retail_wa_templates: template bersama (pemilik_id NULL, dikelola Admin) & template pribadi BA (pemilik_id = BA)
 * - retail_followups: follow up milik BA yang melayani (ba_id) — dari LogBook (asal_logbook_id unik) atau manual dari profil customer.
 *   pesan NULL = dirangkai dari template saat ditampilkan, dikunci saat ditandai terkirim
 * - retail_followup_log: jejak setiap status (siapa & kapan)
 * - izin followup.manage (BA), followup.view_all & followup.template (Admin)
 * - tanggal follow-up LogBook mulai hari ini dipindahkan menjadi follow up (template bersama sesuai isi LogBook)
 */
class Migration_Retail_follow_up extends CI_Migration {

	const PERMS = array('followup.manage' => array('ba'), 'followup.view_all' => array('admin'), 'followup.template' => array('admin'));
	const STATUS = "ENUM('direncanakan','terkirim','dibalas','membeli','batal')";
	const TABLES = array('retail_followup_log', 'retail_followups', 'retail_wa_templates');
	const TEMPLATES = array(
		array('Tanya hasil sample', 'sample', 'Halo Kak {nama}, saya {nama_ba} dari Primaderma di {toko}. Bagaimana hasil pemakaian sample '
			.'{produk}-nya? Kalau cocok, saya siap bantu untuk ukuran penuhnya ya.'),
		array('Terima kasih sudah membeli', 'pembelian', 'Halo Kak {nama}, terima kasih sudah membeli {produk} di {toko}. Bagaimana '
			.'pemakaiannya sejauh ini? Kalau ada pertanyaan soal cara pakai, kabari saya ya. Salam, {nama_ba}.'),
		array('Sapaan umum', 'umum', 'Halo Kak {nama}, saya {nama_ba} dari Primaderma di {toko}. Terima kasih sudah mampir pada '
			.'{tanggal_kunjungan}. Ada yang bisa saya bantu untuk perawatan kulitnya?'),
	);

	public function up()
	{
		foreach ($this->_tables() as $sql) $this->db->query($sql.' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
		foreach (self::TEMPLATES as $i => $t) {
			$this->db->insert('retail_wa_templates', array('nama' => $t[0], 'jenis' => $t[1], 'isi' => $t[2], 'urutan' => $i + 1,
				'diubah_pada' => date('Y-m-d H:i:s')));
		}
		$this->_move_logbook_followups();
		if ($this->db->count_all('roles') === 0) return;   // instalasi baru: permission diisi seeder (config/access.php)
		$this->config->load('access', TRUE);
		foreach (self::PERMS as $kode => $roles) $this->_grant($kode, $roles);
	}

	public function down()
	{
		$this->db->where_in('kode_fitur', array_keys(self::PERMS))->delete('permissions');   // role_permissions ikut (FK CASCADE)
		foreach (self::TABLES as $t) $this->db->query('DROP TABLE IF EXISTS '.$t);
	}

	/** @return string[] CREATE TABLE tanpa opsi mesin; customer dihapus → follow up & jejaknya ikut, BA dihapus → template pribadinya ikut */
	protected function _tables()
	{
		return array(
			"CREATE TABLE retail_wa_templates (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				pemilik_id BIGINT UNSIGNED NULL COMMENT 'NULL = template bersama (Admin), selain itu template pribadi BA',
				nama VARCHAR(80) NOT NULL,
				jenis ENUM('umum','sample','pembelian') NOT NULL DEFAULT 'umum' COMMENT 'dipilih otomatis untuk follow up dari LogBook',
				isi VARCHAR(1000) NOT NULL,
				urutan INT UNSIGNED NOT NULL DEFAULT 0,
				aktif TINYINT(1) NOT NULL DEFAULT 1,
				diubah_oleh BIGINT UNSIGNED NULL,
				diubah_pada DATETIME NOT NULL,
				KEY idx_rwt_pemilik (pemilik_id, aktif, jenis),
				CONSTRAINT fk_rwt_pemilik FOREIGN KEY (pemilik_id) REFERENCES users(id) ON DELETE CASCADE,
				CONSTRAINT fk_rwt_user FOREIGN KEY (diubah_oleh) REFERENCES users(id) ON DELETE SET NULL
			)",
			"CREATE TABLE retail_followups (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				customer_id BIGINT UNSIGNED NOT NULL,
				ba_id BIGINT UNSIGNED NOT NULL COMMENT 'pemilik: BA yang melayani (tetap miliknya walau pindah toko)',
				store_id BIGINT UNSIGNED NULL,
				logbook_id BIGINT UNSIGNED NULL COMMENT 'LogBook konteks pesan ({toko}, {tanggal_kunjungan}): asal atau terakhir customer',
				asal_logbook_id BIGINT UNSIGNED NULL COMMENT 'diisi bila dibuat dari isian tanggal follow-up LogBook (satu per LogBook)',
				template_id BIGINT UNSIGNED NULL,
				produk VARCHAR(150) NULL,
				catatan VARCHAR(1000) NULL COMMENT 'catatan follow-up dari LogBook / pembuat',
				pesan VARCHAR(1000) NULL COMMENT 'NULL = dirangkai dari template saat ditampilkan',
				tanggal_rencana DATE NOT NULL,
				status ".self::STATUS." NOT NULL DEFAULT 'direncanakan',
				terkirim_oleh BIGINT UNSIGNED NULL,
				terkirim_pada DATETIME NULL,
				dibuat_oleh BIGINT UNSIGNED NOT NULL,
				dibuat_pada DATETIME NOT NULL,
				diubah_pada DATETIME NOT NULL,
				KEY idx_rf_ba (ba_id, status, tanggal_rencana),
				KEY idx_rf_status (status, tanggal_rencana),
				KEY idx_rf_customer (customer_id, terkirim_pada),
				UNIQUE KEY uq_rf_asal (asal_logbook_id),
				CONSTRAINT fk_rf_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
				CONSTRAINT fk_rf_ba FOREIGN KEY (ba_id) REFERENCES users(id),
				CONSTRAINT fk_rf_store FOREIGN KEY (store_id) REFERENCES stores(id) ON DELETE SET NULL,
				CONSTRAINT fk_rf_logbook FOREIGN KEY (logbook_id) REFERENCES logbooks(id) ON DELETE SET NULL,
				CONSTRAINT fk_rf_asal FOREIGN KEY (asal_logbook_id) REFERENCES logbooks(id) ON DELETE SET NULL,
				CONSTRAINT fk_rf_template FOREIGN KEY (template_id) REFERENCES retail_wa_templates(id) ON DELETE SET NULL,
				CONSTRAINT fk_rf_sent FOREIGN KEY (terkirim_oleh) REFERENCES users(id) ON DELETE SET NULL,
				CONSTRAINT fk_rf_user FOREIGN KEY (dibuat_oleh) REFERENCES users(id)
			)",
			"CREATE TABLE retail_followup_log (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				followup_id BIGINT UNSIGNED NOT NULL,
				status ".self::STATUS." NOT NULL,
				oleh BIGINT UNSIGNED NOT NULL,
				pada DATETIME NOT NULL,
				KEY idx_rfl_followup (followup_id, id),
				CONSTRAINT fk_rfl_followup FOREIGN KEY (followup_id) REFERENCES retail_followups(id) ON DELETE CASCADE,
				CONSTRAINT fk_rfl_user FOREIGN KEY (oleh) REFERENCES users(id)
			)",
		);
	}

	/**
	 * Tanggal follow-up LogBook ≥ hari ini → follow up direncanakan milik BA kunjungannya (kecuali customer yang minta tidak dihubungi);
	 * template bersama sesuai isi LogBook,
	 * {produk} = barang dibeli, atau sample bila tidak membeli (sama dengan Retail_followup_model::from_logbook)
	 */
	protected function _move_logbook_followups()
	{
		$bought = "EXISTS (SELECT 1 FROM logbook_items b WHERE b.logbook_id = l.id AND b.jenis_item = 'Purchase')";
		$kind   = "CASE WHEN $bought THEN 'pembelian'
			WHEN EXISTS (SELECT 1 FROM logbook_items i WHERE i.logbook_id = l.id AND i.jenis_item = 'Sample') THEN 'sample' ELSE 'umum' END";
		$this->db->query("INSERT INTO retail_followups (customer_id, ba_id, store_id, logbook_id, asal_logbook_id, template_id, produk, catatan,
				tanggal_rencana, status, dibuat_oleh, dibuat_pada, diubah_pada)
			SELECT l.customer_id, v.ba_id, v.store_id, l.id, l.id,
				(SELECT t.id FROM retail_wa_templates t WHERE t.pemilik_id IS NULL AND t.jenis = $kind ORDER BY t.urutan LIMIT 1),
				(SELECT LEFT(GROUP_CONCAT(DISTINCT p.nama_produk ORDER BY p.nama_produk SEPARATOR ', '), 150) FROM logbook_items i
					JOIN products p ON p.id = i.produk_id WHERE i.logbook_id = l.id AND i.jenis_item = IF($bought, 'Purchase', 'Sample')),
				NULLIF(TRIM(l.catatan_follow_up), ''), l.tanggal_follow_up, 'direncanakan', v.ba_id, NOW(), NOW()
			FROM logbooks l JOIN visits v ON v.id = l.visit_id
			WHERE l.tanggal_follow_up >= CURDATE() AND l.customer_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM pdc_customer_contact k
				WHERE k.customer_id = l.customer_id AND k.jangan_hubungi_pada IS NOT NULL)");
		$this->db->query("INSERT INTO retail_followup_log (followup_id, status, oleh, pada)
			SELECT id, 'direncanakan', dibuat_oleh, dibuat_pada FROM retail_followups");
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

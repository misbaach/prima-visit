<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Follow up WhatsApp Primaderma Center bagian 2 (keputusan 16 Des 2026 — docs/keputusan/2026-12-16-follow-up-otomatis-pdc.md):
 * - pdc_followup_rules: aturan "N hari setelah belanja" → grup tugas di Tugas Hari Ini dengan template terpilih (1 aturan awal)
 * - pdc_followups: sumber 'aturan' + aturan_id; terkirim_oleh/_pada (rekap per BA & awal jendela atribusi);
 *   salesorder_id = belanja PDC ≤ 14 hari setelah terkirim (atribusi otomatis → status membeli)
 * - pdc_followup_log.oleh boleh NULL = perubahan otomatis (atribusi)
 * - pdc_task_skips: jenis 'aturan' + aturan_id (0 untuk tugas bawaan) di kunci utama
 */
class Migration_Pdc_follow_up_otomatis extends CI_Migration {

	const PERM_NAME = 'Kelola template pesan & aturan follow up WhatsApp Primaderma Center';
	const OLD_NAME  = 'Kelola template pesan WhatsApp Primaderma Center';

	public function up()
	{
		$this->db->query("CREATE TABLE pdc_followup_rules (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			nama VARCHAR(80) NOT NULL,
			hari SMALLINT UNSIGNED NOT NULL COMMENT 'tampil di Tugas Hari Ini hari ke-N s.d. N+6 setelah belanja terakhir',
			template_id BIGINT UNSIGNED NULL,
			aktif TINYINT(1) NOT NULL DEFAULT 1,
			diubah_oleh BIGINT UNSIGNED NULL,
			diubah_pada DATETIME NOT NULL,
			CONSTRAINT fk_pfr_template FOREIGN KEY (template_id) REFERENCES pdc_wa_templates(id) ON DELETE SET NULL,
			CONSTRAINT fk_pfr_user FOREIGN KEY (diubah_oleh) REFERENCES users(id) ON DELETE SET NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		$this->_followups_up();
		$this->_skips_up();
		$this->_seed();
	}

	public function down()
	{
		$this->db->query("DELETE FROM pdc_task_skips WHERE jenis = 'aturan'");
		$this->db->query("UPDATE pdc_followups SET sumber = 'manual', kunci = '' WHERE sumber = 'aturan'");
		$this->db->query('ALTER TABLE pdc_task_skips DROP PRIMARY KEY, DROP COLUMN aturan_id, ADD PRIMARY KEY (customer_id, jenis, kunci),
			MODIFY jenis '.$this->_enum(FALSE).' NOT NULL');
		$this->db->query('ALTER TABLE pdc_followups DROP FOREIGN KEY fk_pf_rule, DROP FOREIGN KEY fk_pf_sender, DROP FOREIGN KEY fk_pf_order');
		$this->db->query('ALTER TABLE pdc_followups DROP KEY idx_pf_sent, DROP COLUMN aturan_id, DROP COLUMN terkirim_oleh,
			DROP COLUMN terkirim_pada, DROP COLUMN salesorder_id, MODIFY sumber '.$this->_enum(TRUE)." NOT NULL DEFAULT 'manual'");
		$this->db->query('DELETE FROM pdc_followup_log WHERE oleh IS NULL');
		$this->db->query('ALTER TABLE pdc_followup_log MODIFY oleh BIGINT UNSIGNED NOT NULL');
		$this->db->query('DROP TABLE IF EXISTS pdc_followup_rules');
		$this->db->where('kode_fitur', 'pdc.settings')->update('permissions', array('nama_fitur' => self::OLD_NAME));
	}

	protected function _followups_up()
	{
		$this->db->query('ALTER TABLE pdc_followups MODIFY sumber '.$this->_enum(TRUE, TRUE)." NOT NULL DEFAULT 'manual',
			ADD aturan_id BIGINT UNSIGNED NULL AFTER sumber,
			ADD terkirim_oleh BIGINT UNSIGNED NULL AFTER status, ADD terkirim_pada DATETIME NULL AFTER terkirim_oleh,
			ADD salesorder_id BIGINT UNSIGNED NULL COMMENT 'belanja PDC <= 14 hari setelah terkirim' AFTER terkirim_pada,
			ADD KEY idx_pf_sent (terkirim_pada),
			ADD CONSTRAINT fk_pf_rule FOREIGN KEY (aturan_id) REFERENCES pdc_followup_rules(id) ON DELETE SET NULL,
			ADD CONSTRAINT fk_pf_sender FOREIGN KEY (terkirim_oleh) REFERENCES users(id) ON DELETE SET NULL,
			ADD CONSTRAINT fk_pf_order FOREIGN KEY (salesorder_id) REFERENCES jubelio_orders(salesorder_id) ON DELETE SET NULL");
		// Follow up yang sudah terkirim sebelum migrasi: pengirim & waktu dari jejak status terkirim terakhir
		$this->db->query("UPDATE pdc_followups f JOIN pdc_followup_log l ON l.id = (SELECT MAX(x.id) FROM pdc_followup_log x
			WHERE x.followup_id = f.id AND x.status = 'terkirim') SET f.terkirim_oleh = l.oleh, f.terkirim_pada = l.pada");
		$this->db->query('ALTER TABLE pdc_followup_log MODIFY oleh BIGINT UNSIGNED NULL COMMENT \'NULL = otomatis (atribusi belanja)\'');
	}

	protected function _skips_up()
	{
		$this->db->query('ALTER TABLE pdc_task_skips MODIFY jenis '.$this->_enum(FALSE, TRUE).' NOT NULL,
			ADD aturan_id BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER jenis,
			DROP PRIMARY KEY, ADD PRIMARY KEY (customer_id, jenis, aturan_id, kunci)');
	}

	/** Aturan awal: 14 hari setelah belanja → template "Tanya hasil pemakaian" (bila ada) */
	protected function _seed()
	{
		$tpl = $this->db->select('id')->where('jenis', 'pemakaian')->order_by('urutan, id')->limit(1)->get('pdc_wa_templates')->row('id');
		$this->db->insert('pdc_followup_rules', array('nama' => 'Tanya hasil pemakaian', 'hari' => 14, 'template_id' => $tpl ?: NULL,
			'diubah_pada' => date('Y-m-d H:i:s')));
		$this->db->where('kode_fitur', 'pdc.settings')->update('permissions', array('nama_fitur' => self::PERM_NAME));
	}

	protected function _enum($manual, $rule = FALSE)
	{
		$v = array_merge($manual ? array('manual') : array(), array('ulang_tahun', 'baru', 'perhatian'), $rule ? array('aturan') : array());
		return "ENUM('".implode("','", $v)."')";
	}
}

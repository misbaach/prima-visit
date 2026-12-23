<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Hasil kampanye follow up Primaderma Center (keputusan 23 Des 2026 — docs/keputusan/2026-12-23-kampanye-retensi-pdc.md):
 * - pdc_campaigns: satu baris per pembuatan follow up dari hasil filter Analitik (nama, label filter, tautan filter asal, periode,
 *   template, tanggal rencana, pemilik, jumlah follow up, pembuat).
 * - pdc_followups.kampanye_id (NULL = follow up biasa: manual / otomatis).
 * - Follow up 'analitik' yang dibuat sebelum migrasi ini dikelompokkan menjadi kampanye per waktu pembuatan (satu klik "Buat"
 *   menyimpan semua follow up dengan dibuat_pada, template & pemilik yang sama).
 */
class Migration_Pdc_kampanye extends CI_Migration {

	public function up()
	{
		$this->db->query("CREATE TABLE pdc_campaigns (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			nama VARCHAR(120) NOT NULL,
			filter VARCHAR(500) NOT NULL DEFAULT '' COMMENT 'label filter saat dibuat, mis. Belanja ≥ Rp200.000',
			tautan VARCHAR(1000) NOT NULL DEFAULT '' COMMENT 'query periode + filter Analitik asal',
			periode_dari DATE NULL,
			periode_sampai DATE NULL,
			template_id BIGINT UNSIGNED NULL,
			tanggal_rencana DATE NOT NULL,
			pemilik BIGINT UNSIGNED NULL COMMENT 'pemilik follow up (Milik saya)',
			jumlah INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'follow up yang dibuat',
			dibuat_oleh BIGINT UNSIGNED NULL,
			dibuat_pada DATETIME NOT NULL,
			KEY idx_pc_dibuat (dibuat_pada),
			CONSTRAINT fk_pc_template FOREIGN KEY (template_id) REFERENCES pdc_wa_templates(id) ON DELETE SET NULL,
			CONSTRAINT fk_pc_owner FOREIGN KEY (pemilik) REFERENCES users(id) ON DELETE SET NULL,
			CONSTRAINT fk_pc_creator FOREIGN KEY (dibuat_oleh) REFERENCES users(id) ON DELETE SET NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		$this->db->query('ALTER TABLE pdc_followups ADD kampanye_id BIGINT UNSIGNED NULL AFTER aturan_id,
			ADD KEY idx_pf_kampanye (kampanye_id),
			ADD CONSTRAINT fk_pf_kampanye FOREIGN KEY (kampanye_id) REFERENCES pdc_campaigns(id) ON DELETE SET NULL');
		$this->_backfill();
	}

	public function down()
	{
		$this->db->query('ALTER TABLE pdc_followups DROP FOREIGN KEY fk_pf_kampanye, DROP KEY idx_pf_kampanye, DROP COLUMN kampanye_id');
		$this->db->query('DROP TABLE IF EXISTS pdc_campaigns');
	}

	/** Follow up 'analitik' lama → satu kampanye per (waktu dibuat, template, pemilik); pembuat dari jejak "direncanakan" */
	protected function _backfill()
	{
		$groups = $this->db->query("SELECT f.dibuat_pada, f.template_id, f.dibuat_oleh, MIN(f.tanggal_rencana) rencana, COUNT(*) n,
			MIN(f.id) pertama FROM pdc_followups f WHERE f.sumber = 'analitik' GROUP BY f.dibuat_pada, f.template_id, f.dibuat_oleh
			ORDER BY pertama")
			->result_array();
		foreach ($groups as $g){
			$g['pembuat'] = $this->db->select('oleh')->where(array('followup_id' => (int) $g['pertama'], 'status' => 'direncanakan'))
				->limit(1)->get('pdc_followup_log')->row('oleh');
			$this->db->insert('pdc_campaigns', array('nama' => 'Follow up dari analitik '.date('d/m/Y H.i', strtotime($g['dibuat_pada'])),
				'template_id' => $g['template_id'], 'tanggal_rencana' => $g['rencana'], 'pemilik' => $g['dibuat_oleh'],
				'jumlah' => (int) $g['n'], 'dibuat_oleh' => $g['pembuat'], 'dibuat_pada' => $g['dibuat_pada']));
			$id = (int) $this->db->insert_id();
			$this->db->where(array('sumber' => 'analitik', 'dibuat_pada' => $g['dibuat_pada']))
				->where($g['template_id'] === NULL ? 'template_id IS NULL' : 'template_id = '.(int) $g['template_id'], NULL, FALSE)
				->where($g['dibuat_oleh'] === NULL ? 'dibuat_oleh IS NULL' : 'dibuat_oleh = '.(int) $g['dibuat_oleh'], NULL, FALSE)
				->update('pdc_followups', array('kampanye_id' => $id));
		}
	}
}

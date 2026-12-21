<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Follow up otomatis dari penjualan Primaderma Center (keputusan 21 Des 2026 —
 * docs/keputusan/2026-12-21-follow-up-dari-penjualan.md): setiap belanja POS membuat follow up "direncanakan" tanpa tombol
 * Follow up / Lewati (aturan N hari, Sapa pelanggan baru, Hampir habis) — Pdc_followup_auto_model.
 * - pdc_followups.otomatis_kunci: "<sumber>:<aturan/lama pakai>:<order asal>" (unik → sinkron ulang tidak menggandakan);
 *   salesorder_asal = belanja pemicu; dibuat_oleh boleh NULL = otomatis tanpa penjual yang tertaut ke akun
 * - pdc_followup_rules.mulai: hanya belanja sejak tanggal ini (aturan baru); NULL = semua belanja (aturan yang sudah ada)
 * Follow up otomatis sendiri dibuat saat sinkron Jubelio / halaman Tugas Hari Ini & Follow up dibuka, bukan oleh migrasi ini.
 */
class Migration_Pdc_follow_up_dari_penjualan extends CI_Migration {

	public function up()
	{
		$this->db->query("ALTER TABLE pdc_followups
			ADD otomatis_kunci VARCHAR(48) NULL COMMENT 'follow up otomatis dari penjualan: <sumber>:<aturan/lama pakai>:<order asal>'
				AFTER kunci,
			ADD salesorder_asal BIGINT UNSIGNED NULL COMMENT 'belanja yang memicu follow up otomatis' AFTER otomatis_kunci,
			MODIFY dibuat_oleh BIGINT UNSIGNED NULL COMMENT 'pemilik (Milik saya); NULL = otomatis tanpa penjual tertaut',
			ADD UNIQUE KEY uq_pf_otomatis (otomatis_kunci),
			ADD CONSTRAINT fk_pf_origin FOREIGN KEY (salesorder_asal) REFERENCES jubelio_orders(salesorder_id) ON DELETE SET NULL");
		$this->db->query("ALTER TABLE pdc_followup_rules ADD mulai DATE NULL
			COMMENT 'follow up otomatis hanya untuk belanja sejak tanggal ini; NULL = semua belanja' AFTER hari");
	}

	public function down()
	{
		$this->db->query('DELETE FROM pdc_followups WHERE otomatis_kunci IS NOT NULL OR dibuat_oleh IS NULL');
		$this->db->query('ALTER TABLE pdc_followup_rules DROP COLUMN mulai');
		$this->db->query('ALTER TABLE pdc_followups DROP FOREIGN KEY fk_pf_origin');
		$this->db->query('ALTER TABLE pdc_followups DROP KEY uq_pf_otomatis, DROP KEY fk_pf_origin, DROP COLUMN otomatis_kunci,
			DROP COLUMN salesorder_asal, MODIFY dibuat_oleh BIGINT UNSIGNED NOT NULL');
	}
}

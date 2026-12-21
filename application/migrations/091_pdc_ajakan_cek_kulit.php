<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Ajakan cek kulit ulang Primaderma Center (Pengaturan PDC tahap 2, keputusan 21 Des 2026 — docs/keputusan/2026-12-21-pengaturan-pdc.md):
 * saran di Tugas Hari Ini N hari setelah cek kulit LineVu terakhir di PDC (Follow up / Lewati), berlaku 7 hari.
 * - pdc_followups.sumber, pdc_task_skips.jenis & pdc_wa_templates.jenis + 'cek_kulit'
 * - satu template awal "Ajakan cek kulit ulang" ({tanggal_cek} = tanggal cek kulit terakhir)
 * - app_settings 'pdc_cek_kulit_hari' = 60 (diatur di Pengaturan → Aturan; kosong = mati)
 */
class Migration_Pdc_ajakan_cek_kulit extends CI_Migration {

	const SOURCES  = "'manual','ulang_tahun','baru','perhatian','aturan','habis'";
	const SKIPS    = "'ulang_tahun','baru','perhatian','aturan','lengkapi','habis'";
	const TPL      = "'umum','pemakaian','ulang_tahun','baru','perhatian','habis'";
	const DAYS     = 60;
	const SETTING  = 'pdc_cek_kulit_hari';
	const TEMPLATE = 'Halo Kak {nama}, saya {nama_ba} dari Primaderma Center. Sudah cukup lama sejak cek kulit terakhir Kakak pada '
		.'{tanggal_cek}. Yuk cek ulang di Primaderma Center untuk melihat perkembangannya. Kabari kami jadwal yang nyaman ya, Kak.';

	public function up()
	{
		$this->_enums(",'cek_kulit'");
		$urutan = (int) $this->db->select_max('urutan')->get('pdc_wa_templates')->row('urutan') + 1;
		$this->db->insert('pdc_wa_templates', array('nama' => 'Ajakan cek kulit ulang', 'jenis' => 'cek_kulit', 'isi' => self::TEMPLATE,
			'urutan' => $urutan, 'diubah_pada' => date('Y-m-d H:i:s')));
		$this->db->replace('app_settings', array('kunci' => self::SETTING, 'nilai' => (string) self::DAYS, 'diperbarui_oleh' => NULL,
			'diperbarui_pada' => date('Y-m-d H:i:s')));
	}

	public function down()
	{
		$this->db->query("DELETE FROM pdc_task_skips WHERE jenis = 'cek_kulit'");
		$this->db->query("UPDATE pdc_followups SET sumber = 'manual', kunci = '' WHERE sumber = 'cek_kulit'");
		$this->db->query("UPDATE pdc_wa_templates SET jenis = 'umum' WHERE jenis = 'cek_kulit'");
		$this->db->delete('app_settings', array('kunci' => self::SETTING));
		$this->_enums('');
	}

	/** Daftar ENUM ketiga kolom + $extra */
	protected function _enums($extra)
	{
		$this->db->query('ALTER TABLE pdc_followups MODIFY sumber ENUM('.self::SOURCES.$extra.") NOT NULL DEFAULT 'manual'");
		$this->db->query('ALTER TABLE pdc_task_skips MODIFY jenis ENUM('.self::SKIPS.$extra.') NOT NULL');
		$this->db->query('ALTER TABLE pdc_wa_templates MODIFY jenis ENUM('.self::TPL.$extra.") NOT NULL DEFAULT 'umum'
			COMMENT 'dipilih otomatis untuk tugas sejenis'");
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Follow up WhatsApp Retail tahap 2 bagian A — pemicu otomatis (keputusan 23 Des 2026 —
 * docs/keputusan/2026-12-23-follow-up-retail-otomatis.md):
 * - retail_followups.sumber (logbook | manual | sample | pembelian | lama | ultah) + otomatis_kunci (unik, mencegah ganda);
 *   dibuat_oleh & retail_followup_log.oleh boleh NULL (= dibuat / dibatalkan sistem, tampil "Otomatis")
 * - retail_wa_templates.jenis + 'lama' & 'ultah', dua template bersama baru
 * - app_settings retail_fu_<pemicu> = jumlah hari ('' = nonaktif): sample 3, pembelian 14, lama 60, ultah 0 (hari H)
 */
class Migration_Retail_follow_up_otomatis extends CI_Migration {

	const SETTINGS = array('retail_fu_sample' => '3', 'retail_fu_pembelian' => '14', 'retail_fu_lama' => '60', 'retail_fu_ultah' => '0');
	const TEMPLATES = array(
		array('Lama tidak berkunjung', 'lama', 'Halo Kak {nama}, saya {nama_ba} dari Primaderma di {toko}. Sudah lama tidak bertemu sejak '
			.'{tanggal_kunjungan}. Bagaimana kabar kulitnya? Kalau perlu saran perawatan atau mau cek produk baru, mampir ya Kak.'),
		array('Selamat ulang tahun', 'ultah', 'Halo Kak {nama}, selamat ulang tahun! Semoga sehat, bahagia, dan kulitnya makin cantik. '
			.'Salam hangat dari {nama_ba}, Primaderma {toko}.'),
	);

	public function up()
	{
		$this->db->query("ALTER TABLE retail_followups
			ADD sumber ENUM('logbook','manual','sample','pembelian','lama','ultah') NOT NULL DEFAULT 'manual' AFTER ba_id,
			ADD otomatis_kunci VARCHAR(60) NULL COMMENT 'pemicu otomatis: <sumber>:<logbook | customer>[:<tanggal | tahun>]' AFTER sumber,
			ADD UNIQUE KEY uq_rf_otomatis (otomatis_kunci),
			MODIFY dibuat_oleh BIGINT UNSIGNED NULL COMMENT 'NULL = dibuat otomatis'");
		$this->db->query("UPDATE retail_followups SET sumber = 'logbook' WHERE asal_logbook_id IS NOT NULL");
		$this->db->query("ALTER TABLE retail_followup_log MODIFY oleh BIGINT UNSIGNED NULL COMMENT 'NULL = sistem (otomatis)'");
		$this->db->query("ALTER TABLE retail_wa_templates MODIFY jenis ENUM('umum','sample','pembelian','lama','ultah') NOT NULL DEFAULT 'umum'");
		$last = (int) $this->db->select_max('urutan')->where('pemilik_id IS NULL', NULL, FALSE)->get('retail_wa_templates')->row('urutan');
		foreach (self::TEMPLATES as $i => $t) {
			$this->db->insert('retail_wa_templates', array('nama' => $t[0], 'jenis' => $t[1], 'isi' => $t[2], 'urutan' => $last + $i + 1,
				'diubah_pada' => date('Y-m-d H:i:s')));
		}
		foreach (self::SETTINGS as $key => $value) {
			$this->db->replace('app_settings', array('kunci' => $key, 'nilai' => $value, 'diperbarui_pada' => date('Y-m-d H:i:s')));
		}
	}

	public function down()
	{
		$this->db->where_in('kunci', array_merge(array_keys(self::SETTINGS), array('retail_fu_terakhir')))->delete('app_settings');
		$this->db->query("DELETE FROM retail_followups WHERE dibuat_oleh IS NULL");
		$this->db->query("DELETE FROM retail_followup_log WHERE oleh IS NULL");
		$this->db->where_in('jenis', array('lama', 'ultah'))->delete('retail_wa_templates');
		$this->db->query("ALTER TABLE retail_wa_templates MODIFY jenis ENUM('umum','sample','pembelian') NOT NULL DEFAULT 'umum'");
		$this->db->query('ALTER TABLE retail_followup_log MODIFY oleh BIGINT UNSIGNED NOT NULL');
		$this->db->query('ALTER TABLE retail_followups DROP INDEX uq_rf_otomatis, DROP otomatis_kunci, DROP sumber,
			MODIFY dibuat_oleh BIGINT UNSIGNED NOT NULL');
	}
}

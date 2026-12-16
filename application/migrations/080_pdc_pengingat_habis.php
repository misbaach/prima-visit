<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Pengingat "hampir habis" per barang Primaderma Center (keputusan 16 Des 2026 —
 * docs/keputusan/2026-12-16-pengingat-habis-pdc.md):
 * - pdc_item_durations: lama pakai per kode barang Jubelio (diatur Admin & Admin PDC); hari NULL = tanpa pengingat
 *   (baris dipertahankan agar id — bagian kunci tugas — tetap)
 * - pdc_followups.sumber & pdc_task_skips.jenis + 'habis'; kunci diperlebar untuk "<id lama pakai>:<tanggal beli>"
 * - pdc_wa_templates.jenis + 'habis' dan satu template awal "Pengingat hampir habis"
 */
class Migration_Pdc_pengingat_habis extends CI_Migration {

	const SOURCES  = "'manual','ulang_tahun','baru','perhatian','aturan'";
	const SKIPS    = "'ulang_tahun','baru','perhatian','aturan','lengkapi'";
	const TPL      = "'umum','pemakaian','ulang_tahun','baru','perhatian'";
	const TEMPLATE = 'Halo Kak {nama}, saya {nama_ba} dari Primaderma Center. {produk} yang Kakak beli {tanggal_belanja} biasanya '
		.'mulai habis sekitar waktu ini. Mau saya siapkan lagi supaya perawatannya tidak terputus?';

	public function up()
	{
		$this->db->query("CREATE TABLE pdc_item_durations (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			kode_barang VARCHAR(60) NOT NULL,
			nama_barang VARCHAR(255) NOT NULL DEFAULT '',
			hari SMALLINT UNSIGNED NULL COMMENT 'lama pakai (hari); NULL = tanpa pengingat',
			diubah_oleh BIGINT UNSIGNED NULL,
			diubah_pada DATETIME NOT NULL,
			UNIQUE KEY uq_pid_kode (kode_barang),
			CONSTRAINT fk_pid_user FOREIGN KEY (diubah_oleh) REFERENCES users(id) ON DELETE SET NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		$this->db->query('ALTER TABLE pdc_followups MODIFY sumber ENUM('.self::SOURCES.",'habis') NOT NULL DEFAULT 'manual',
			MODIFY kunci VARCHAR(32) NOT NULL DEFAULT '' COMMENT 'tugas asal: tahun / tanggal / <id lama pakai>:<tanggal beli>'");
		$this->db->query('ALTER TABLE pdc_task_skips MODIFY jenis ENUM('.self::SKIPS.",'habis') NOT NULL, MODIFY kunci VARCHAR(32) NOT NULL");
		$this->db->query('ALTER TABLE pdc_wa_templates MODIFY jenis ENUM('.self::TPL.",'habis') NOT NULL DEFAULT 'umum'
			COMMENT 'dipilih otomatis untuk tugas sejenis'");
		$urutan = (int) $this->db->select_max('urutan')->get('pdc_wa_templates')->row('urutan') + 1;
		$this->db->insert('pdc_wa_templates', array('nama' => 'Pengingat hampir habis', 'jenis' => 'habis', 'isi' => self::TEMPLATE,
			'urutan' => $urutan, 'diubah_pada' => date('Y-m-d H:i:s')));
	}

	public function down()
	{
		$this->db->query("DELETE FROM pdc_task_skips WHERE jenis = 'habis'");
		$this->db->query("UPDATE pdc_followups SET sumber = 'manual', kunci = '' WHERE sumber = 'habis'");
		$this->db->query("UPDATE pdc_wa_templates SET jenis = 'umum' WHERE jenis = 'habis'");
		$this->db->query('ALTER TABLE pdc_task_skips MODIFY jenis ENUM('.self::SKIPS.') NOT NULL, MODIFY kunci VARCHAR(10) NOT NULL');
		$this->db->query('ALTER TABLE pdc_followups MODIFY sumber ENUM('.self::SOURCES.") NOT NULL DEFAULT 'manual',
			MODIFY kunci VARCHAR(10) NOT NULL DEFAULT '' COMMENT 'tugas asal: tahun ulang tahun / tgl belanja pertama / terakhir'");
		$this->db->query('ALTER TABLE pdc_wa_templates MODIFY jenis ENUM('.self::TPL.") NOT NULL DEFAULT 'umum'
			COMMENT 'dipilih otomatis untuk tugas sejenis'");
		$this->db->query('DROP TABLE IF EXISTS pdc_item_durations');
	}
}

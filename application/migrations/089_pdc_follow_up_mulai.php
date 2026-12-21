<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Follow up otomatis dari penjualan hanya untuk belanja sejak 1 Desember 2026 (revisi 21 Des 2026 —
 * docs/keputusan/2026-12-21-follow-up-dari-penjualan.md): semua order lama terlalu banyak.
 * - app_settings 'pdc_followup_mulai' = tanggal belanja paling awal yang dibuatkan follow up otomatis (kosong = semua belanja)
 * - follow up otomatis yang masih "direncanakan" dari belanja sebelum tanggal itu dihapus (log ikut terhapus, FK CASCADE);
 *   yang sudah dikirim / dibatalkan BA tetap disimpan.
 */
class Migration_Pdc_follow_up_mulai extends CI_Migration {

	const SINCE = '2026-12-01';

	public function up()
	{
		$this->db->replace('app_settings', array('kunci' => 'pdc_followup_mulai', 'nilai' => self::SINCE,
			'diperbarui_oleh' => NULL, 'diperbarui_pada' => date('Y-m-d H:i:s')));
		$this->db->query("DELETE f FROM pdc_followups f JOIN jubelio_orders o ON o.salesorder_id = f.salesorder_asal
			WHERE f.otomatis_kunci IS NOT NULL AND f.status = 'direncanakan' AND o.tanggal < ?", array(self::SINCE));
	}

	public function down()
	{
		// follow up yang dihapus dibuat ulang otomatis saat Tugas Hari Ini / Follow up dibuka
		$this->db->delete('app_settings', array('kunci' => 'pdc_followup_mulai'));
	}
}

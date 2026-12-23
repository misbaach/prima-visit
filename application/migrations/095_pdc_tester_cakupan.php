<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Revisi Tester Primaderma Center (keputusan 23 Des 2026 — docs/keputusan/2026-12-23-revisi-tester-pdc.md):
 * - pdc_tester_skips: barang Jubelio yang ditandai "tidak perlu tester" (paket, aksesoris, dst.) — keluar dari daftar Tanpa
 *   tester & hitungan cakupan; siapa & kapan dicatat, bisa dibatalkan (baris dihapus).
 * Cakupan dihitung dari barang Jubelio yang terjual 90 hari terakhir (tanpa tabel baru).
 */
class Migration_Pdc_tester_cakupan extends CI_Migration {

	public function up()
	{
		$this->db->query("CREATE TABLE pdc_tester_skips (
			kode_barang VARCHAR(60) NOT NULL PRIMARY KEY,
			nama_barang VARCHAR(255) NOT NULL DEFAULT '',
			oleh BIGINT UNSIGNED NULL,
			pada DATETIME NOT NULL,
			CONSTRAINT fk_ptskip_user FOREIGN KEY (oleh) REFERENCES users(id) ON DELETE SET NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	}

	public function down()
	{
		$this->db->query('DROP TABLE IF EXISTS pdc_tester_skips');
	}
}

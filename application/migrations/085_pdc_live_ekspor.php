<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Live selling BA PDC — Tahap 2a ekspor bulanan (docs/keputusan/2026-12-18-live-selling-pdc.md §4.4–4.6):
 * - pdc_live_exports: unggahan ekspor Seller Center per akun per bulan (mulai tgl 15 bulan berikutnya). Unggah ulang
 *   menggantikan yang lama (aktif = 0) tanpa menghapus riwayatnya. Ringkasan angka disimpan; omzet = angka final
 *   (Shopee: Penjualan Pesanan Siap Dikirim, TikTok: jumlah Attributed GMV).
 * - pdc_live_export_sessions: sesi per baris ekspor TikTok (Room ID) untuk dicocokkan dengan laporan harian BA.
 * Izin memakai pdc.live (084); tidak ada izin baru.
 */
class Migration_Pdc_live_ekspor extends CI_Migration {

	public function up()
	{
		$this->db->query("CREATE TABLE pdc_live_exports (
			id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			akun_id INT UNSIGNED NOT NULL,
			bulan CHAR(7) NOT NULL COMMENT 'Y-m',
			aktif TINYINT(1) NOT NULL DEFAULT 1 COMMENT '0 = digantikan unggahan yang lebih baru',
			berkas VARCHAR(80) NOT NULL COMMENT 'live-ekspor/<uuid>.csv — file asli (privat)',
			nama_berkas VARCHAR(150) NOT NULL,
			periode_awal DATE NULL, periode_akhir DATE NULL,
			omzet BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'omzet final',
			omzet_dibuat BIGINT UNSIGNED NULL COMMENT 'Shopee: Penjualan Pesanan Dibuat',
			pesanan INT UNSIGNED NOT NULL DEFAULT 0, produk INT UNSIGNED NOT NULL DEFAULT 0,
			sesi SMALLINT UNSIGNED NOT NULL DEFAULT 0, durasi_detik INT UNSIGNED NOT NULL DEFAULT 0,
			penonton INT UNSIGNED NULL, komentar INT UNSIGNED NULL, keranjang INT UNSIGNED NULL,
			diunggah_oleh BIGINT UNSIGNED NULL, diunggah_pada DATETIME NOT NULL,
			KEY idx_ple_akun (akun_id, bulan, aktif),
			CONSTRAINT fk_ple_akun FOREIGN KEY (akun_id) REFERENCES pdc_live_accounts(id),
			CONSTRAINT fk_ple_user FOREIGN KEY (diunggah_oleh) REFERENCES users(id) ON DELETE SET NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		$this->db->query("CREATE TABLE pdc_live_export_sessions (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			ekspor_id INT UNSIGNED NOT NULL,
			room_id VARCHAR(25) NOT NULL,
			judul VARCHAR(255) NULL,
			mulai DATETIME NOT NULL, selesai DATETIME NOT NULL, durasi_detik INT UNSIGNED NOT NULL,
			gmv BIGINT UNSIGNED NOT NULL DEFAULT 0,
			pesanan INT UNSIGNED NOT NULL DEFAULT 0, produk INT UNSIGNED NOT NULL DEFAULT 0, pembeli INT UNSIGNED NOT NULL DEFAULT 0,
			penonton INT UNSIGNED NOT NULL DEFAULT 0, komentar INT UNSIGNED NOT NULL DEFAULT 0, pengikut INT UNSIGNED NOT NULL DEFAULT 0,
			UNIQUE KEY uq_ples_room (ekspor_id, room_id),
			KEY idx_ples_room (room_id),
			CONSTRAINT fk_ples_ekspor FOREIGN KEY (ekspor_id) REFERENCES pdc_live_exports(id) ON DELETE CASCADE
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	}

	public function down()
	{
		$this->db->query('DROP TABLE IF EXISTS pdc_live_export_sessions');
		$this->db->query('DROP TABLE IF EXISTS pdc_live_exports');
	}
}

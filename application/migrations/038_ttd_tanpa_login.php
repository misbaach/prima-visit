<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Manager Retail menyetujui / menolak surat tanpa login lewat link yang dikirim WhatsApp (fitur #6):
 * - users.pin_ttd: hash PIN 4–6 angka milik MR (diatur di Akun → PIN TTD; Admin bisa mereset)
 * - approval_links: link per surat untuk satu MR — hanya hash token yang disimpan; berlaku 48 jam, sekali pakai,
 *   batal bila dibuat link baru untuk surat itu atau PIN salah 5 kali
 * - stock_request_approvals.lewat_link: keputusan diambil lewat link (tampil di linimasa surat)
 */
class Migration_Ttd_tanpa_login extends CI_Migration {

	public function up()
	{
		$this->db->query('ALTER TABLE users ADD COLUMN pin_ttd VARCHAR(255) NULL AFTER kata_sandi, ADD COLUMN pin_ttd_diatur DATETIME NULL AFTER pin_ttd');
		$this->db->query('CREATE TABLE approval_links (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			request_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL, token_hash CHAR(64) NOT NULL,
			dibuat_oleh BIGINT UNSIGNED NOT NULL, dibuat_pada DATETIME NOT NULL, berlaku_sampai DATETIME NOT NULL,
			dipakai_pada DATETIME NULL, dibatalkan_pada DATETIME NULL, gagal_pin TINYINT UNSIGNED NOT NULL DEFAULT 0,
			UNIQUE KEY uq_link_token (token_hash), KEY idx_link_request (request_id),
			CONSTRAINT fk_link_request FOREIGN KEY (request_id) REFERENCES stock_requests(id) ON DELETE CASCADE,
			CONSTRAINT fk_link_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
			CONSTRAINT fk_link_creator FOREIGN KEY (dibuat_oleh) REFERENCES users(id) ON DELETE CASCADE
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
		$this->db->query('ALTER TABLE stock_request_approvals ADD COLUMN lewat_link TINYINT(1) NOT NULL DEFAULT 0');
	}

	public function down()
	{
		$this->db->query('ALTER TABLE stock_request_approvals DROP COLUMN lewat_link');
		$this->db->query('DROP TABLE approval_links');
		$this->db->query('ALTER TABLE users DROP COLUMN pin_ttd_diatur, DROP COLUMN pin_ttd');
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Cara kirim "Jasa ekspedisi" (19 Nov 2026): pilihan "Pandu" diganti umum — kiriman bisa lewat ekspedisi mana pun.
 * - cara_kirim: 'Pandu' → 'Ekspedisi'; kolom baru ekspedisi (nama ekspedisi, opsional — mis. Pandu, JNE, J&T)
 * - data lama: cara_kirim 'Pandu' menjadi 'Ekspedisi' dengan ekspedisi = 'Pandu'
 */
class Migration_Cara_kirim_ekspedisi extends CI_Migration {

	public function up()
	{
		$this->db->query("ALTER TABLE stock_requests MODIFY cara_kirim ENUM('Pandu','Antar','Ekspedisi') NULL, ADD COLUMN ekspedisi VARCHAR(60) NULL AFTER pengantar");
		$this->db->query("UPDATE stock_requests SET cara_kirim = 'Ekspedisi', ekspedisi = 'Pandu' WHERE cara_kirim = 'Pandu'");
		$this->db->query("ALTER TABLE stock_requests MODIFY cara_kirim ENUM('Ekspedisi','Antar') NULL");
	}

	public function down()
	{
		$this->db->query("ALTER TABLE stock_requests MODIFY cara_kirim ENUM('Pandu','Antar','Ekspedisi') NULL");
		$this->db->query("UPDATE stock_requests SET cara_kirim = 'Pandu' WHERE cara_kirim = 'Ekspedisi'");
		$this->db->query("ALTER TABLE stock_requests MODIFY cara_kirim ENUM('Pandu','Antar') NULL, DROP COLUMN ekspedisi");
	}
}

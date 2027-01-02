<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Permintaan BA lewat stok TL (keputusan 2 Jan 2027, docs/keputusan/2027-01-02-stok-tl.md, PR 3A): surat Sample & Tester baru
 * berjalur 'tl' — jumlahnya langsung dipesan (reserved) di stok TL pemegang kota toko (tl_id). TL / MR boleh mengurangi jumlah
 * (jumlah_diminta = permintaan awal BA); BA boleh membatalkan sebelum TL menyetujui (status Dibatalkan). Ditolak / dibatalkan =
 * pesanan dilepas.
 */
class Migration_Permintaan_ba extends CI_Migration {

	public function up()
	{
		$this->db->query("ALTER TABLE stock_requests
			MODIFY jalur ENUM('standar','jual','tl') NOT NULL DEFAULT 'standar',
			MODIFY status ENUM('Menunggu','Disetujui','Ditolak','Dibatalkan') NOT NULL DEFAULT 'Menunggu',
			ADD tl_id BIGINT UNSIGNED NULL COMMENT 'jalur tl: TL yang stoknya dipesan' AFTER tanpa_tl,
			ADD CONSTRAINT fk_sr_tl FOREIGN KEY (tl_id) REFERENCES users(id) ON DELETE SET NULL");
		$this->db->query("ALTER TABLE stock_request_items
			ADD jumlah_diminta INT UNSIGNED NULL COMMENT 'jumlah awal BA bila dikurangi TL / MR' AFTER jumlah");
	}

	public function down()
	{
		$this->db->query("UPDATE stock_requests SET status = 'Ditolak' WHERE status = 'Dibatalkan'");
		$this->db->query("UPDATE stock_requests SET jalur = 'standar' WHERE jalur = 'tl'");
		$this->db->query('ALTER TABLE stock_request_items DROP COLUMN jumlah_diminta');
		$this->db->query("ALTER TABLE stock_requests DROP FOREIGN KEY fk_sr_tl, DROP COLUMN tl_id,
			MODIFY jalur ENUM('standar','jual') NOT NULL DEFAULT 'standar',
			MODIFY status ENUM('Menunggu','Disetujui','Ditolak') NOT NULL DEFAULT 'Menunggu'");
	}
}

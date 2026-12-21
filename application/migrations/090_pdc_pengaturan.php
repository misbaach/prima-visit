<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Pengaturan Primaderma Center (keputusan 21 Des 2026 — docs/keputusan/2026-12-21-pengaturan-pdc.md): menu Template WA menjadi
 * Pengaturan dengan tab Template WA · Aturan · Produk · Sinkronisasi.
 * - pdc_item_durations.cara_pakai: cara pakai singkat barang Jubelio — variabel {cara_pakai} di pesan follow up
 * - aturan bawaan "Tanya hasil pemakaian" 14 → 7 hari setelah belanja (bila belum diubah Admin); follow up otomatisnya yang masih
 *   direncanakan dijadwalkan ulang ke belanja + 7 hari
 */
class Migration_Pdc_pengaturan extends CI_Migration {

	const RULE = 'Tanya hasil pemakaian';

	public function up()
	{
		$this->db->query("ALTER TABLE pdc_item_durations ADD cara_pakai VARCHAR(300) NULL
			COMMENT 'cara pakai singkat — {cara_pakai} di pesan follow up' AFTER produk_id");
		$this->_days(14, 7);
	}

	public function down()
	{
		$this->_days(7, 14);
		$this->db->query('ALTER TABLE pdc_item_durations DROP COLUMN cara_pakai');
	}

	/** Aturan bawaan $from → $to hari + jadwal ulang follow up otomatisnya yang belum dikirim */
	protected function _days($from, $to)
	{
		$id = $this->db->select('id')->where(array('nama' => self::RULE, 'hari' => $from))->get('pdc_followup_rules')->row('id');
		if ( ! $id) return;
		$this->db->where('id', $id)->update('pdc_followup_rules', array('hari' => $to));
		$this->db->query("UPDATE pdc_followups f JOIN jubelio_orders o ON o.salesorder_id = f.salesorder_asal
			SET f.tanggal_rencana = DATE(o.tanggal) + INTERVAL ? DAY
			WHERE f.aturan_id = ? AND f.otomatis_kunci IS NOT NULL AND f.status = 'direncanakan'", array($to, $id));
	}
}

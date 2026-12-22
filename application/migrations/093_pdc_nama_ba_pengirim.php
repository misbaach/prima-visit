<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Wa_message.php';

/**
 * {nama_ba} = nama BA yang login & mengirim (revisi 22 Des 2026 — docs/keputusan/2026-12-21-follow-up-dari-penjualan.md):
 * pesan follow up kini disimpan dengan {nama_ba} dan baru diisi saat ditampilkan / WhatsApp dibuka (Wa_message::sign), lalu
 * dikunci saat ditandai terkirim. Follow up yang masih DIRENCANAKAN dengan nama yang sudah terisi dikembalikan ke {nama_ba}:
 * otomatis dari penjualan = nama penjual order (akun, lalu nama Jubelio, lalu "Admin"); manual = nama pembuatnya. Hanya bila
 * pesan masih cocok dengan templatenya (Wa_message::unsign) — pesan yang sudah diubah BA dibiarkan. Tidak mengubah skema.
 */
class Migration_Pdc_nama_ba_pengirim extends CI_Migration {

	const NO_SELLER = 'Admin';
	const TAG = '{nama_ba}';

	public function up()
	{
		foreach ($this->_rows("LOCATE('".self::TAG."', t.isi) > 0 AND LOCATE('".self::TAG."', f.pesan) = 0") as $r) {
			$pesan = Wa_message::unsign($r['pesan'], $r['isi'], $this->_name($r));
			if ($pesan !== NULL) $this->db->where('id', (int) $r['id'])->update('pdc_followups', array('pesan' => $pesan));
		}
	}

	public function down()
	{
		foreach ($this->_rows("LOCATE('".self::TAG."', f.pesan) > 0") as $r) {
			$this->db->where('id', (int) $r['id'])->update('pdc_followups', array('pesan' => Wa_message::sign($r['pesan'], $this->_name($r))));
		}
	}

	/** Follow up direncanakan + template, nama penjual order asal & nama pembuat */
	protected function _rows($where)
	{
		return $this->db->query("SELECT f.id, f.pesan, IFNULL(t.isi, '') isi, f.otomatis_kunci, COALESCE(su.nama_lengkap, s.nama) penjual,
			cu.nama_lengkap pembuat FROM pdc_followups f LEFT JOIN pdc_wa_templates t ON t.id = f.template_id
			LEFT JOIN jubelio_orders o ON o.salesorder_id = f.salesorder_asal LEFT JOIN jubelio_salesmen s ON s.salesmen_id = o.salesmen_id
			LEFT JOIN users su ON su.id = s.user_id LEFT JOIN users cu ON cu.id = f.dibuat_oleh
			WHERE f.status = 'direncanakan' AND ".$where)->result_array();
	}

	/** Nama yang dulu dipakai saat pesan dibuat */
	protected function _name(array $r)
	{
		if ($r['otomatis_kunci'] !== NULL) return Wa_message::panggilan((string) $r['penjual']) ?: self::NO_SELLER;
		return Wa_message::panggilan((string) $r['pembuat']);
	}
}

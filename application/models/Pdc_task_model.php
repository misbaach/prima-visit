<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Rfm_segment.php';
require_once APPPATH.'models/Pdc_customer_model.php';
require_once APPPATH.'models/Pdc_followup_model.php';

/**
 * Tugas otomatis Tugas Hari Ini Primaderma Center (migrasi 075 & 076), dihitung langsung dari data (tidak disimpan):
 * - ulang_tahun: pelanggan PDC berulang tahun 0–6 hari lagi (kunci = tahun ulang tahun berikutnya)
 * - perhatian: belanja terakhir 61–120 hari lalu, segmen Perlu perhatian (kunci = tanggal belanja terakhir)
 * - lengkapi (migrasi 077): belanja terakhir ≤ 7 hari lalu & data belum lengkap (tanggal lahir, gender, status WhatsApp) —
 *   tindakan = buka profil, bukan follow up; tetap tampil walau ada follow up terbuka / jangan dihubungi (kunci = tgl belanja terakhir)
 * Tidak tampil bila: jangan dihubungi, masih ada follow up terbuka untuk pelanggan itu, sudah di-follow up atau dilewati
 * untuk kunci yang sama. Kunci berganti (tahun depan / belanja baru) → tugas bisa muncul lagi.
 * Migrasi 088: aturan "N hari setelah belanja", Sapa pelanggan baru & Hampir habis bukan tugas lagi — belanja langsung membuat
 * follow up otomatis (Pdc_followup_auto_model). Aturannya tetap dikelola di sini (halaman Template WA).
 * Revisi UI 17 Des 2026: 3 teratas per bagian, urut dari yang paling perlu dikerjakan (Lengkapi data paling akhir), Lewati bisa diurungkan.
 */
class Pdc_task_model extends MY_Model {

	const LIMIT = 3;
	const BIRTHDAY_DAYS = 7;
	const NEW_DAYS = 7;
	const NEXT_BIRTHDAY = "DATE_ADD(c.tanggal_lahir, INTERVAL (YEAR(CURDATE()) - YEAR(c.tanggal_lahir)
		+ (DATE_FORMAT(c.tanggal_lahir, '%m%d') < DATE_FORMAT(CURDATE(), '%m%d'))) YEAR)";
	/** jenis => [judul, keterangan] */
	const TYPES = array(
		'ulang_tahun' => array('Ulang tahun', 'Berulang tahun dalam 7 hari ke depan'),
		'perhatian'   => array('Perlu diajak kembali', 'Tidak belanja 61–120 hari'),
		'lengkapi'    => array('Lengkapi data', 'Belanja dalam 7 hari terakhir'),
	);

	/** @return array grup => [judul, keterangan] */
	public function groups()
	{
		return self::TYPES;
	}

	public function valid($group)
	{
		return isset(self::TYPES[$group]);
	}

	/** @return array semua aturan + nama template (halaman Template WA) */
	public function rules()
	{
		return $this->db->select('r.*, t.nama template, t.aktif template_aktif')->from('pdc_followup_rules r')
			->join('pdc_wa_templates t', 't.id = r.template_id', 'left')->order_by('r.aktif DESC, r.hari, r.id')->get()->result_array();
	}

	public function rule($id)
	{
		return $this->db->get_where('pdc_followup_rules', array('id' => (int) $id))->row_array() ?: NULL;
	}

	/** @param array $r nama, hari, template_id, aktif; $id 0 = baru — aturan baru hanya untuk belanja sejak hari ini (migrasi 088) */
	public function save_rule($id, array $r, $user_id)
	{
		$r += array('diubah_oleh' => (int) $user_id, 'diubah_pada' => date('Y-m-d H:i:s'));
		if ( ! $id) return $this->db->insert('pdc_followup_rules', $r + array('mulai' => date('Y-m-d')));
		$this->db->where('id', (int) $id)->update('pdc_followup_rules', $r);
		// jumlah hari berubah → follow up otomatis aturan ini yang belum dikirim ikut dijadwalkan ulang (belanja + N hari)
		$this->db->query("UPDATE pdc_followups f JOIN jubelio_orders o ON o.salesorder_id = f.salesorder_asal
			SET f.tanggal_rencana = DATE(o.tanggal) + INTERVAL ? DAY
			WHERE f.aturan_id = ? AND f.otomatis_kunci IS NOT NULL AND f.status = 'direncanakan'", array((int) $r['hari'], (int) $id));
	}

	/** @return array id, kode, nama_customer, no_hp, tanggal_lahir, tanggal (tanggal acuan), kunci, terakhir, produk, wa_setuju_pada */
	public function of_type($type, $limit = NULL)
	{
		list($kunci, $tanggal, $order) = self::_type_sql($type);
		$this->_candidates($type, $kunci)->select("c.id, c.kode, c.nama_customer, c.no_hp, c.tanggal_lahir, c.gender,
			k.wa_setuju_pada, k.jangan_hubungi_pada, $tanggal tanggal, CAST($kunci AS CHAR) kunci, s.terakhir, "
			.self::_last_item_sql().' produk', FALSE)->order_by($order, '', FALSE);
		if ($limit) $this->db->limit((int) $limit);
		return $this->db->get()->result_array();
	}

	public function count_type($type)
	{
		list($kunci) = self::_type_sql($type);
		return $this->_candidates($type, $kunci)->count_all_results();
	}

	/** Tugas yang sedang tampil untuk pelanggan & kunci ini? (sebelum dilewati) */
	public function exists($type, $customer_id, $kunci)
	{
		list($expr) = self::_type_sql($type);
		$this->_candidates($type, $expr)->where('c.id', (int) $customer_id)
			->where("CAST($expr AS CHAR) = ".$this->db->escape((string) $kunci), NULL, FALSE);
		return $this->db->count_all_results() > 0;
	}

	public function skip($type, $customer_id, $kunci, $user_id)
	{
		$row = array('customer_id' => (int) $customer_id, 'jenis' => $type, 'aturan_id' => 0, 'kunci' => (string) $kunci,
			'dilewati_oleh' => (int) $user_id, 'dilewati_pada' => date('Y-m-d H:i:s'));
		$this->db->query(str_replace('INSERT', 'INSERT IGNORE', $this->db->insert_string('pdc_task_skips', $row)));
	}

	/** Batalkan "Lewati" milik akun ini (toast Urungkan) @return bool ada yang dibatalkan */
	public function unskip($type, $customer_id, $kunci, $user_id)
	{
		$this->db->where(array('customer_id' => (int) $customer_id, 'jenis' => $type, 'aturan_id' => 0,
			'kunci' => (string) $kunci, 'dilewati_oleh' => (int) $user_id))->delete('pdc_task_skips');
		return $this->db->affected_rows() > 0;
	}

	/** @return array [ekspresi kunci, ekspresi tanggal acuan, urutan] */
	protected static function _type_sql($type)
	{
		$sql = array(
			'ulang_tahun' => array('YEAR('.self::NEXT_BIRTHDAY.')', self::NEXT_BIRTHDAY, 'tanggal, c.id'),
			'lengkapi'    => array('DATE(s.terakhir)', 'DATE(s.terakhir)', 'tanggal DESC, c.id'),
			'perhatian'   => array('DATE(s.terakhir)', 'DATE(s.terakhir)', 'tanggal DESC, c.id'),
		);
		return $sql[$type];
	}

	/**
	 * Query builder: pelanggan PDC yang memenuhi syarat jenis $type dan belum ditangani untuk kuncinya. Kolom kunci (teks)
	 * dibandingkan langsung dengan ekspresi DATE/angka — CAST(... AS CHAR) memakai collation koneksi, bukan collation tabel
	 * (Illegal mix of collations).
	 */
	protected function _candidates($type, $kunci)
	{
		$this->db->from('customers c')->join(Pdc_customer_model::STATS_SQL.' s', 's.customer_id = c.id', 'inner', FALSE)
			->join('pdc_customer_contact k', 'k.customer_id = c.id', 'left')->where(self::_condition($type), NULL, FALSE);
		$jenis = $this->db->escape($type);
		if ($type !== 'lengkapi') $this->_contactable($jenis, $kunci);
		return $this->db->where("NOT EXISTS (SELECT 1 FROM pdc_task_skips t WHERE t.customer_id = c.id AND t.jenis = $jenis
			AND t.aturan_id = 0 AND t.kunci = $kunci)", NULL, FALSE);
	}

	/**
	 * Tugas menghubungi: bukan "jangan dihubungi", tanpa follow up terbuka, belum di-follow up untuk tugas & kunci ini.
	 * Follow up otomatis dari penjualan yang masih direncanakan tidak menyembunyikan tugas (migrasi 088) — hampir setiap pelanggan
	 * punya satu; yang sudah terkirim / dibalas tetap menyembunyikan (percakapan sedang berjalan).
	 */
	protected function _contactable($jenis, $kunci)
	{
		$open = "'".implode("', '", Pdc_followup_model::OPEN)."'";
		$this->db->where('k.jangan_hubungi_pada IS NULL', NULL, FALSE)
			->where("NOT EXISTS (SELECT 1 FROM pdc_followups f WHERE f.customer_id = c.id AND ((f.status IN ($open)
			AND (f.otomatis_kunci IS NULL OR f.status <> 'direncanakan')) OR (f.sumber = $jenis AND f.kunci = $kunci)))", NULL, FALSE);
	}

	protected static function _condition($type)
	{
		if ($type === 'ulang_tahun') {
			return 'c.tanggal_lahir IS NOT NULL AND DATEDIFF('.self::NEXT_BIRTHDAY.', CURDATE()) BETWEEN 0 AND '.(self::BIRTHDAY_DAYS - 1);
		}
		if ($type === 'lengkapi') return 'DATE(s.terakhir) >= CURDATE() - INTERVAL '.(self::NEW_DAYS - 1).' DAY AND '
			.Pdc_customer_model::INCOMPLETE_SQL;
		return 'DATEDIFF(CURDATE(), DATE(s.terakhir)) BETWEEN '.(Rfm_segment::ACTIVE_DAYS + 1).' AND '.Rfm_segment::WATCH_DAYS;
	}

	/** Nama barang dari transaksi terakhir pelanggan (isi bawaan {produk}) */
	protected static function _last_item_sql()
	{
		return "(SELECT NULLIF(i.nama_barang, '') FROM jubelio_orders o JOIN jubelio_order_items i ON i.salesorder_id = o.salesorder_id
			WHERE o.customer_id = c.id ORDER BY o.tanggal DESC, i.id LIMIT 1)";
	}
}

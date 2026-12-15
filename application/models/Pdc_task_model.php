<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Rfm_segment.php';
require_once APPPATH.'models/Pdc_customer_model.php';
require_once APPPATH.'models/Pdc_followup_model.php';

/**
 * Tugas otomatis Tugas Hari Ini Primaderma Center (migrasi 075), dihitung langsung dari data (tidak disimpan):
 * - ulang_tahun: pelanggan PDC berulang tahun 0–6 hari lagi (kunci = tahun ulang tahun berikutnya)
 * - baru: belanja PDC pertama dalam 7 hari terakhir (kunci = tanggal belanja pertama)
 * - perhatian: belanja terakhir 61–120 hari lalu, segmen Perlu perhatian (kunci = tanggal belanja terakhir)
 * Tidak tampil bila: jangan dihubungi, masih ada follow up terbuka untuk pelanggan itu, sudah di-follow up atau dilewati
 * untuk kunci yang sama. Kunci berganti (tahun depan / belanja baru) → tugas bisa muncul lagi.
 */
class Pdc_task_model extends MY_Model {

	const LIMIT = 5;
	const BIRTHDAY_DAYS = 7;
	const NEW_DAYS = 7;
	const NEXT_BIRTHDAY = "DATE_ADD(c.tanggal_lahir, INTERVAL (YEAR(CURDATE()) - YEAR(c.tanggal_lahir)
		+ (DATE_FORMAT(c.tanggal_lahir, '%m%d') < DATE_FORMAT(CURDATE(), '%m%d'))) YEAR)";
	/** jenis => [judul, keterangan] */
	const TYPES = array(
		'ulang_tahun' => array('Ulang tahun', 'Berulang tahun dalam 7 hari ke depan'),
		'baru'        => array('Sapa pelanggan baru', 'Belanja pertama dalam 7 hari terakhir'),
		'perhatian'   => array('Perlu perhatian', 'Tidak belanja 61–120 hari — ajak kembali sebelum hilang'),
	);

	/** @return array id, kode, nama_customer, no_hp, tanggal_lahir, tanggal (tanggal acuan), kunci, terakhir, produk, wa_setuju_pada */
	public function of_type($type, $limit = NULL)
	{
		list($kunci, $tanggal, $order) = $this->_type_sql($type);
		$this->_candidates($type, $kunci)->select("c.id, c.kode, c.nama_customer, c.no_hp, c.tanggal_lahir, s.terakhir,
			k.wa_setuju_pada, $tanggal tanggal, CAST($kunci AS CHAR) kunci, ".self::_last_item_sql().' produk', FALSE)
			->order_by($order, '', FALSE);
		if ($limit) $this->db->limit((int) $limit);
		return $this->db->get()->result_array();
	}

	public function count_type($type)
	{
		list($kunci) = $this->_type_sql($type);
		return $this->_candidates($type, $kunci)->count_all_results();
	}

	/** Tugas yang sedang tampil untuk pelanggan & kunci ini? (sebelum dilewati) */
	public function exists($type, $customer_id, $kunci)
	{
		list($expr) = $this->_type_sql($type);
		$this->_candidates($type, $expr)->where('c.id', (int) $customer_id)
			->where("CAST($expr AS CHAR) = ".$this->db->escape((string) $kunci), NULL, FALSE);
		return $this->db->count_all_results() > 0;
	}

	public function skip($type, $customer_id, $kunci, $user_id)
	{
		$row = array('customer_id' => (int) $customer_id, 'jenis' => $type, 'kunci' => (string) $kunci, 'dilewati_oleh' => (int) $user_id,
			'dilewati_pada' => date('Y-m-d H:i:s'));
		$this->db->query(str_replace('INSERT', 'INSERT IGNORE', $this->db->insert_string('pdc_task_skips', $row)));
	}

	/** @return array [ekspresi kunci, ekspresi tanggal acuan, urutan] */
	protected function _type_sql($type)
	{
		$sql = array(
			'ulang_tahun' => array('YEAR('.self::NEXT_BIRTHDAY.')', self::NEXT_BIRTHDAY, 'tanggal, c.id'),
			'baru'        => array('DATE(s.pertama)', 'DATE(s.pertama)', 'tanggal DESC, c.id'),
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
			->join('pdc_customer_contact k', 'k.customer_id = c.id', 'left')->where('k.jangan_hubungi_pada IS NULL', NULL, FALSE)
			->where($this->_condition($type), NULL, FALSE);
		$open = "'".implode("', '", Pdc_followup_model::OPEN)."'";
		$type = $this->db->escape($type);
		return $this->db->where("NOT EXISTS (SELECT 1 FROM pdc_followups f WHERE f.customer_id = c.id AND (f.status IN ($open)
			OR (f.sumber = $type AND f.kunci = $kunci)))", NULL, FALSE)
			->where("NOT EXISTS (SELECT 1 FROM pdc_task_skips t WHERE t.customer_id = c.id AND t.jenis = $type
				AND t.kunci = $kunci)", NULL, FALSE);
	}

	protected function _condition($type)
	{
		if ($type === 'ulang_tahun') {
			return 'c.tanggal_lahir IS NOT NULL AND DATEDIFF('.self::NEXT_BIRTHDAY.', CURDATE()) BETWEEN 0 AND '.(self::BIRTHDAY_DAYS - 1);
		}
		if ($type === 'baru') return 'DATE(s.pertama) >= CURDATE() - INTERVAL '.(self::NEW_DAYS - 1).' DAY';
		return 'DATEDIFF(CURDATE(), DATE(s.terakhir)) BETWEEN '.(Rfm_segment::ACTIVE_DAYS + 1).' AND '.Rfm_segment::WATCH_DAYS;
	}

	/** Nama barang dari transaksi terakhir pelanggan — isi bawaan {produk} */
	protected static function _last_item_sql()
	{
		return "(SELECT NULLIF(i.nama_barang, '') FROM jubelio_orders o JOIN jubelio_order_items i ON i.salesorder_id = o.salesorder_id
			WHERE o.customer_id = c.id ORDER BY o.tanggal DESC, i.id LIMIT 1)";
	}
}

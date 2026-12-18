<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Rfm_segment.php';
require_once APPPATH.'models/Pdc_customer_model.php';
require_once APPPATH.'models/Pdc_followup_model.php';

/**
 * Tugas otomatis Tugas Hari Ini Primaderma Center (migrasi 075 & 076), dihitung langsung dari data (tidak disimpan):
 * - ulang_tahun: pelanggan PDC berulang tahun 0–6 hari lagi (kunci = tahun ulang tahun berikutnya)
 * - baru: belanja PDC pertama dalam 7 hari terakhir (kunci = tanggal belanja pertama)
 * - aturan_<id>: aturan "N hari setelah belanja" (pdc_followup_rules) — belanja terakhir N s.d. N+6 hari lalu
 *   (kunci = tanggal belanja terakhir); template aturan terpilih otomatis
 * - lengkapi (migrasi 077): belanja terakhir ≤ 7 hari lalu & data belum lengkap (tanggal lahir, gender, status WhatsApp) —
 *   tindakan = buka profil, bukan follow up; tetap tampil walau ada follow up terbuka / jangan dihubungi (kunci = tgl belanja terakhir)
 * - habis (migrasi 080): barang berlama pakai (pdc_item_durations) yang perkiraan habisnya ≤ 7 hari lagi atau sudah lewat,
 *   sampai pelanggan membeli barang itu lagi; satu tugas per pelanggan & barang (kunci = "<id lama pakai>:<tanggal beli>")
 * - perhatian: belanja terakhir 61–120 hari lalu, segmen Perlu perhatian (kunci = tanggal belanja terakhir)
 * Tidak tampil bila: jangan dihubungi, masih ada follow up terbuka untuk pelanggan itu, sudah di-follow up atau dilewati
 * untuk kunci yang sama. Kunci berganti (tahun depan / belanja baru) → tugas bisa muncul lagi.
 * Grup = kunci di TYPES atau "aturan_<id>"; disimpan sebagai sumber/jenis + aturan_id (0 / NULL untuk tugas bawaan).
 * Revisi UI 17 Des 2026: 3 teratas per bagian, urut dari yang paling perlu dikerjakan (Lengkapi data paling akhir), Lewati bisa diurungkan.
 */
class Pdc_task_model extends MY_Model {

	const LIMIT = 3;
	const BIRTHDAY_DAYS = 7;
	const NEW_DAYS = 7;
	const RULE_DAYS = 7;
	const DUE_DAYS = 7;
	/** per pelanggan & barang berlama pakai: tanggal beli terakhir & perkiraan habis (alias h) */
	const DUE_SQL = '(SELECT o.customer_id, d.id durasi_id, d.nama_barang, MAX(DATE(o.tanggal)) beli,
		MAX(DATE(o.tanggal)) + INTERVAL d.hari DAY habis FROM jubelio_orders o
		JOIN jubelio_order_items i ON i.salesorder_id = o.salesorder_id JOIN pdc_item_durations d ON d.kode_barang = i.kode_barang
		WHERE o.customer_id IS NOT NULL AND d.hari IS NOT NULL GROUP BY o.customer_id, d.id, d.nama_barang, d.hari)';
	const NEXT_BIRTHDAY = "DATE_ADD(c.tanggal_lahir, INTERVAL (YEAR(CURDATE()) - YEAR(c.tanggal_lahir)
		+ (DATE_FORMAT(c.tanggal_lahir, '%m%d') < DATE_FORMAT(CURDATE(), '%m%d'))) YEAR)";
	/** jenis => [judul, keterangan]; dua terakhir ditaruh sesudah aturan otomatis (groups) */
	const TYPES = array(
		'ulang_tahun' => array('Ulang tahun', 'Berulang tahun dalam 7 hari ke depan'),
		'baru'        => array('Sapa pelanggan baru', 'Belanja pertama dalam 7 hari terakhir'),
		'habis'       => array('Hampir habis', 'Perkiraan habis 7 hari lagi atau sudah lewat'),
		'perhatian'   => array('Perlu diajak kembali', 'Tidak belanja 61–120 hari'),
		'lengkapi'    => array('Lengkapi data', 'Belanja dalam 7 hari terakhir'),
	);

	/** @var array|NULL aturan aktif per id (cache per permintaan) */
	protected $active = NULL;

	/** @return array grup => [judul, keterangan, template_id] — ulang tahun, baru, hampir habis, aturan (hari naik), perhatian, lengkapi */
	public function groups()
	{
		$groups = array_map(function ($t) { return array($t[0], $t[1], NULL); }, self::TYPES);
		$rules  = array();
		foreach ($this->active_rules() as $r) {
			$rules['aturan_'.$r['id']] = array($r['nama'], 'Belanja terakhir '.$r['hari'].'–'.($r['hari'] + self::RULE_DAYS - 1)
				.' hari lalu', $r['template_id']);
		}
		return array_slice($groups, 0, -2, TRUE) + $rules + array_slice($groups, -2, NULL, TRUE);
	}

	public function valid($group)
	{
		return $this->_parse($group) !== NULL;
	}

	/** @return array aturan aktif per id, urut hari */
	public function active_rules()
	{
		if ($this->active === NULL) {
			$rows = $this->db->where('aktif', 1)->order_by('hari, id')->get('pdc_followup_rules')->result_array();
			$this->active = array_column($rows, NULL, 'id');
		}
		return $this->active;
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

	/** @param array $r nama, hari, template_id, aktif; $id 0 = baru */
	public function save_rule($id, array $r, $user_id)
	{
		$r += array('diubah_oleh' => (int) $user_id, 'diubah_pada' => date('Y-m-d H:i:s'));
		if ($id) return $this->db->where('id', (int) $id)->update('pdc_followup_rules', $r);
		$this->db->insert('pdc_followup_rules', $r);
	}

	/** @return array id, kode, nama_customer, no_hp, tanggal_lahir, tanggal (tanggal acuan), kunci, terakhir, produk, wa_setuju_pada */
	public function of_type($type, $limit = NULL)
	{
		list($kunci, $tanggal, $order) = $this->_type_sql($type);
		$this->_candidates($type, $kunci)->select("c.id, c.kode, c.nama_customer, c.no_hp, c.tanggal_lahir, c.gender,
			k.wa_setuju_pada, k.jangan_hubungi_pada, $tanggal tanggal, CAST($kunci AS CHAR) kunci, ".self::_detail_sql($type), FALSE)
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
		list($jenis, $rule) = $this->_parse($type);
		$row = array('customer_id' => (int) $customer_id, 'jenis' => $jenis, 'aturan_id' => $rule, 'kunci' => (string) $kunci,
			'dilewati_oleh' => (int) $user_id, 'dilewati_pada' => date('Y-m-d H:i:s'));
		$this->db->query(str_replace('INSERT', 'INSERT IGNORE', $this->db->insert_string('pdc_task_skips', $row)));
	}

	/** Batalkan "Lewati" milik akun ini (toast Urungkan) @return bool ada yang dibatalkan */
	public function unskip($type, $customer_id, $kunci, $user_id)
	{
		list($jenis, $rule) = $this->_parse($type);
		$this->db->where(array('customer_id' => (int) $customer_id, 'jenis' => $jenis, 'aturan_id' => $rule,
			'kunci' => (string) $kunci, 'dilewati_oleh' => (int) $user_id))->delete('pdc_task_skips');
		return $this->db->affected_rows() > 0;
	}

	/** @return array [ekspresi kunci, ekspresi tanggal acuan, urutan] */
	protected function _type_sql($type)
	{
		if (strpos($type, 'aturan_') === 0) return array('DATE(s.terakhir)', 'DATE(s.terakhir)', 'tanggal DESC, c.id');
		$near = 'ABS(DATEDIFF(h.habis, CURDATE())), c.id, h.durasi_id';   // perkiraan habis paling dekat hari ini dulu
		if ($type === 'habis') return array("CONCAT(h.durasi_id, ':', h.beli)", 'h.habis', $near);
		$sql = array(
			'ulang_tahun' => array('YEAR('.self::NEXT_BIRTHDAY.')', self::NEXT_BIRTHDAY, 'tanggal, c.id'),
			'baru'        => array('DATE(s.pertama)', 'DATE(s.pertama)', 'tanggal DESC, c.id'),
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
			->join('pdc_customer_contact k', 'k.customer_id = c.id', 'left');
		if ($type === 'habis') $this->db->join(self::DUE_SQL.' h', 'h.customer_id = c.id', 'inner', FALSE);
		$this->db->where($this->_condition($type), NULL, FALSE);
		list($jenis, $rule) = $this->_parse($type);
		$jenis = $this->db->escape($jenis);
		if ($type !== 'lengkapi') $this->_contactable($jenis, $rule, $kunci);
		return $this->db->where("NOT EXISTS (SELECT 1 FROM pdc_task_skips t WHERE t.customer_id = c.id AND t.jenis = $jenis
			AND t.aturan_id = $rule AND t.kunci = $kunci)", NULL, FALSE);
	}

	/** Tugas menghubungi: bukan "jangan dihubungi", tanpa follow up terbuka, belum di-follow up untuk tugas & kunci ini */
	protected function _contactable($jenis, $rule, $kunci)
	{
		$open = "'".implode("', '", Pdc_followup_model::OPEN)."'";
		$this->db->where('k.jangan_hubungi_pada IS NULL', NULL, FALSE)
			->where("NOT EXISTS (SELECT 1 FROM pdc_followups f WHERE f.customer_id = c.id AND (f.status IN ($open)
			OR (f.sumber = $jenis AND IFNULL(f.aturan_id, 0) = $rule AND f.kunci = $kunci)))", NULL, FALSE);
	}

	protected function _condition($type)
	{
		list(, , $r) = $this->_parse($type);
		if ($r) return Pdc_customer_model::SINCE_SQL.' BETWEEN '.(int) $r['hari'].' AND '.((int) $r['hari'] + self::RULE_DAYS - 1);
		if ($type === 'ulang_tahun') {
			return 'c.tanggal_lahir IS NOT NULL AND DATEDIFF('.self::NEXT_BIRTHDAY.', CURDATE()) BETWEEN 0 AND '.(self::BIRTHDAY_DAYS - 1);
		}
		if ($type === 'habis') return 'DATEDIFF(h.habis, CURDATE()) <= '.self::DUE_DAYS;
		if ($type === 'baru') return 'DATE(s.pertama) >= CURDATE() - INTERVAL '.(self::NEW_DAYS - 1).' DAY';
		if ($type === 'lengkapi') return 'DATE(s.terakhir) >= CURDATE() - INTERVAL '.(self::NEW_DAYS - 1).' DAY AND '
			.Pdc_customer_model::INCOMPLETE_SQL;
		return 'DATEDIFF(CURDATE(), DATE(s.terakhir)) BETWEEN '.(Rfm_segment::ACTIVE_DAYS + 1).' AND '.Rfm_segment::WATCH_DAYS;
	}

	/** @return array|NULL [jenis/sumber, aturan_id (0 = tugas bawaan), aturan|NULL]; NULL = grup tidak dikenal / aturan nonaktif */
	protected function _parse($group)
	{
		if (isset(self::TYPES[$group])) return array($group, 0, NULL);
		$rules = $this->active_rules();
		$id = preg_match('/^aturan_(\d+)$/', (string) $group, $m) ? (int) $m[1] : 0;
		return isset($rules[$id]) ? array('aturan', $id, $rules[$id]) : NULL;
	}

	/** Kolom terakhir (tanggal belanja untuk {tanggal_belanja}) & produk (isi bawaan {produk}) */
	protected static function _detail_sql($type)
	{
		if ($type === 'habis') return 'h.beli terakhir, h.nama_barang produk';
		return 's.terakhir, '.self::_last_item_sql().' produk';
	}

	/** Nama barang dari transaksi terakhir pelanggan */
	protected static function _last_item_sql()
	{
		return "(SELECT NULLIF(i.nama_barang, '') FROM jubelio_orders o JOIN jubelio_order_items i ON i.salesorder_id = o.salesorder_id
			WHERE o.customer_id = c.id ORDER BY o.tanggal DESC, i.id LIMIT 1)";
	}
}

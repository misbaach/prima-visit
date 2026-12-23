<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'models/Tester_condition_model.php';

/**
 * Tester Primaderma Center (migrasi 081; revisi 23 Des 2026, migrasi 095 — docs/keputusan/2026-12-23-revisi-tester-pdc.md):
 * tester fisik yang dipajang per barang Jubelio, dengan exp & kondisi terakhir (pilihan & bobot sama dengan tester retail —
 * Tester_condition_model::OPTIONS). Tiap pajang / cek / tarik dicatat di pdc_tester_logs.
 * - Perlu tindakan = masih dipajang dan exp ≤ 30 hari lagi (atau lewat) atau kondisi bermasalah.
 * - Belum dicek = dicek terakhir lebih dari 7 hari lalu (terpisah dari perlu tindakan; lencana menu & Tugas Hari Ini menghitung
 *   keduanya — due_sql).
 * - Cakupan = barang Jubelio terjual 90 hari terakhir (kecuali "tidak perlu tester", pdc_tester_skips) yang punya tester dipajang
 *   dengan isi belum habis; sisanya tampil di tab Tanpa tester (belum pernah / ditarik / tester habis).
 */
class Pdc_tester_model extends MY_Model {

	const PER_PAGE   = 20;
	const EXP_DAYS   = 30;
	const CHECK_DAYS = 7;
	const SOLD_DAYS  = 90;
	const EMPTY      = 'Habis';
	const REPLACED   = 'Diganti tester baru';
	const TABS  = array('dipajang' => 'Dipajang', 'tanpa' => 'Tanpa tester', 'ditarik' => 'Ditarik');
	const CHIPS = array('' => 'Semua', 'perlu' => 'Perlu tindakan', 'exp' => 'Exp ≤ 30 hari', 'idle' => 'Belum dicek');
	const MISSING = array('' => 'Semua', 'belum' => 'Belum pernah', 'ditarik' => 'Ditarik', 'habis' => 'Tester habis');
	const GONE = 'Tester tidak ditemukan atau sudah ditarik. Muat ulang halaman.';
	/** nama barang terbaru per kode (alias i = jubelio_order_items) */
	const LATEST_NAME = "SUBSTRING_INDEX(GROUP_CONCAT(i.nama_barang ORDER BY i.id DESC SEPARATOR '\\n'), '\\n', 1) nama_barang";

	/** @var array[]|NULL products() untuk satu permintaan */
	protected $_products = NULL;

	/** SQL "perlu tindakan" (alias t): exp ≤ EXP_DAYS hari lagi atau kondisi bermasalah (pilihan berbobot > 0) */
	public static function action_sql()
	{
		$bad = array();
		foreach (Tester_condition_model::OPTIONS as $aspect => $weights) {
			$bad[] = 't.'.$aspect." IN ('".implode("', '", array_keys(array_filter($weights)))."')";
		}
		return '('.self::exp_sql().' OR '.implode(' OR ', $bad).')';
	}

	public static function exp_sql()
	{
		return 't.exp <= CURDATE() + INTERVAL '.self::EXP_DAYS.' DAY';
	}

	public static function idle_sql()
	{
		return 't.dicek_pada < NOW() - INTERVAL '.self::CHECK_DAYS.' DAY';
	}

	/** SQL lencana menu & Tugas Hari Ini: dipajang dan (perlu tindakan atau belum dicek) */
	public static function due_sql()
	{
		return "(t.status = 'dipajang' AND (".self::action_sql().' OR '.self::idle_sql().'))';
	}

	/** @param array $f status (dipajang | ditarik), chip (CHIPS | due), q */
	public function count(array $f)
	{
		return $this->_filter($f)->count_all_results();
	}

	/** @return array[] tester + nama pengecek/penarik + alasan (reasons); perlu tindakan & exp terdekat dulu */
	public function search(array $f, $offset, $limit = self::PER_PAGE)
	{
		$rows = $this->_filter($f)->select('t.*, u.nama_lengkap dicek_nama, x.nama_lengkap ditarik_nama, '.self::due_sql().' perlu', FALSE)
			->join('users u', 'u.id = t.dicek_oleh', 'left')->join('users x', 'x.id = t.ditarik_oleh', 'left')
			->order_by($f['status'] === 'ditarik' ? 't.ditarik_pada DESC' : 'perlu DESC, t.exp', '', FALSE)->order_by('t.id', 'DESC')
			->limit((int) $limit, (int) $offset)->get()->result_array();
		return array_map(function ($r) { return $r + array('alasan' => self::reasons($r)); }, $rows);
	}

	public function due_count()
	{
		return $this->db->from('pdc_testers t')->where(self::due_sql(), NULL, FALSE)->count_all_results();
	}

	/** @return array dipajang, perlu, exp, exp_min (hari ke exp terdekat | NULL), idle — tester yang sedang dipajang */
	public function stats()
	{
		$exp = self::exp_sql();
		$row = $this->db->query('SELECT COUNT(*) dipajang, COALESCE(SUM('.self::action_sql().'), 0) perlu, COALESCE(SUM('.$exp.'), 0) exp,
			MIN(CASE WHEN '.$exp.' THEN DATEDIFF(t.exp, CURDATE()) END) exp_min, COALESCE(SUM('.self::idle_sql().'), 0) idle
			FROM pdc_testers t WHERE t.status = \'dipajang\'')->row_array();
		return array_map(function ($v) { return $v === NULL ? NULL : (int) $v; }, $row);
	}

	/** @return array|NULL tester + nama pemajang, pengecek, penarik + riwayat (log, terbaru dulu) */
	public function find($id)
	{
		$t = $this->db->select('t.*, p.nama_lengkap dipajang_nama, u.nama_lengkap dicek_nama, x.nama_lengkap ditarik_nama')
			->from('pdc_testers t')->join('users p', 'p.id = t.dipajang_oleh', 'left')->join('users u', 'u.id = t.dicek_oleh', 'left')
			->join('users x', 'x.id = t.ditarik_oleh', 'left')->where('t.id', (int) $id)->get()->row_array();
		if ( ! $t) return NULL;
		$log = $this->db->select('l.*, u.nama_lengkap oleh_nama')->from('pdc_tester_logs l')->join('users u', 'u.id = l.oleh', 'left')
			->where('l.tester_id', (int) $id)->order_by('l.id', 'DESC')->get()->result_array();
		return $t + array('alasan' => self::reasons($t), 'log' => $log);
	}

	/** @return string[] alasan perlu tindakan / belum dicek (kosong = aman / sudah ditarik) */
	public static function reasons(array $t)
	{
		if ($t['status'] !== 'dipajang') return array();
		$days = (int) floor((strtotime($t['exp']) - strtotime(date('Y-m-d'))) / 86400);
		$soon = $days <= self::EXP_DAYS ? array('Exp '.($days ? $days.' hari lagi' : 'hari ini')) : array();
		$out  = $days < 0 ? array('Lewat exp') : $soon;
		$out  = array_merge($out, Tester_condition_model::problems($t));
		$idle = (int) floor((time() - strtotime($t['dicek_pada'])) / 86400);
		if ($idle >= self::CHECK_DAYS) $out[] = 'Belum dicek '.$idle.' hari';
		return $out;
	}

	/** @return array covered, total — cakupan tester barang yang dijual (products) */
	public function coverage()
	{
		$rows = $this->products();
		$covered = count(array_filter($rows, function ($r) { return $r['jenis'] === 'ada'; }));
		return array('covered' => $covered, 'total' => count($rows));
	}

	/** @param array $f chip (MISSING), q @return array[] barang tanpa tester layak + jenis (belum | ditarik | habis) */
	public function missing(array $f)
	{
		$q = mb_strtolower(trim((string) $f['q']));
		return array_values(array_filter($this->products(), function ($r) use ($f, $q) {
			if ($r['jenis'] === 'ada' || ($f['chip'] !== '' && $r['jenis'] !== $f['chip'])) return FALSE;
			return $q === '' || mb_strpos(mb_strtolower($r['nama_barang'].' '.$r['kode_barang']), $q) !== FALSE;
		}));
	}

	/** @return array<string, int> jumlah barang tanpa tester per jenis ('' = semua) */
	public function missing_counts()
	{
		$counts = array_fill_keys(array_keys(self::MISSING), 0);
		foreach ($this->products() as $r) {
			if ($r['jenis'] === 'ada') continue;
			$counts['']++;
			$counts[$r['jenis']]++;
		}
		return $counts;
	}

	/**
	 * Barang Jubelio terjual SOLD_DAYS hari terakhir, kecuali "tidak perlu tester", dengan keadaan testernya.
	 * @return array[] kode_barang, nama_barang, jenis (ada | habis | ditarik | belum), ditarik_pada, alasan_tarik — urut nama
	 */
	public function products()
	{
		if ($this->_products !== NULL) return $this->_products;
		$state = array_column($this->_tester_state(), NULL, 'kode_barang');
		$none  = array('aktif' => 0, 'dipajang' => 0, 'ditarik_pada' => NULL, 'alasan_tarik' => NULL);
		$this->_products = array();
		foreach ($this->_sold() as $r) {
			$s = isset($state[$r['kode_barang']]) ? $state[$r['kode_barang']] : $none;
			$kind = $s['aktif'] ? 'ada' : ($s['dipajang'] ? 'habis' : ($s['ditarik_pada'] ? 'ditarik' : 'belum'));
			$this->_products[] = $r + array('jenis' => $kind, 'ditarik_pada' => $s['ditarik_pada'], 'alasan_tarik' => $s['alasan_tarik']);
		}
		return $this->_products;
	}

	/** @return array[] kode_barang, nama_barang — terjual SOLD_DAYS hari terakhir, bukan "tidak perlu tester" */
	protected function _sold()
	{
		return $this->db->query('SELECT i.kode_barang, '.self::LATEST_NAME." FROM jubelio_order_items i
			JOIN jubelio_orders o ON o.salesorder_id = i.salesorder_id
			WHERE i.kode_barang <> '' AND o.tanggal >= CURDATE() - INTERVAL ".self::SOLD_DAYS.' DAY
			AND NOT EXISTS (SELECT 1 FROM pdc_tester_skips k WHERE k.kode_barang = i.kode_barang)
			GROUP BY i.kode_barang ORDER BY nama_barang')->result_array();
	}

	/** @return array[] per barang: aktif (dipajang & isi belum habis), dipajang, ditarik_pada & alasan_tarik terakhir */
	protected function _tester_state()
	{
		return $this->db->query("SELECT kode_barang, SUM(status = 'dipajang' AND isi <> ?) aktif, SUM(status = 'dipajang') dipajang,
			MAX(ditarik_pada) ditarik_pada, SUBSTRING_INDEX(GROUP_CONCAT(alasan_tarik ORDER BY ditarik_pada DESC SEPARATOR '\\n'), '\\n', 1)
			alasan_tarik FROM pdc_testers GROUP BY kode_barang", array(self::EMPTY))->result_array();
	}

	/** @return array[] kode_barang, nama_barang, ada (punya tester dipajang yang isinya belum habis) — semua barang Jubelio */
	public function catalog()
	{
		return $this->db->query('SELECT i.kode_barang, '.self::LATEST_NAME.", EXISTS (SELECT 1 FROM pdc_testers t
			WHERE t.kode_barang = i.kode_barang AND t.status = 'dipajang' AND t.isi <> ?) ada FROM jubelio_order_items i
			WHERE i.kode_barang <> '' GROUP BY i.kode_barang ORDER BY nama_barang", array(self::EMPTY))->result_array();
	}

	/** @return array[] barang "tidak perlu tester": kode_barang, nama_barang, oleh_nama, pada — terbaru dulu */
	public function skips()
	{
		return $this->db->select('k.*, u.nama_lengkap oleh_nama')->from('pdc_tester_skips k')->join('users u', 'u.id = k.oleh', 'left')
			->order_by('k.pada', 'DESC')->get()->result_array();
	}

	public function skip($kode, $nama, $user_id)
	{
		$this->db->replace('pdc_tester_skips', array('kode_barang' => $kode, 'nama_barang' => $nama, 'oleh' => (int) $user_id,
			'pada' => date('Y-m-d H:i:s')));
	}

	public function unskip($kode)
	{
		$this->db->where('kode_barang', (string) $kode)->delete('pdc_tester_skips');
	}

	/**
	 * Pajang beberapa tester sekaligus (satu transaksi). @param array[] $items kode_barang, nama_barang, exp
	 * @param array $cond isi, wadah, kualitas, catatan (berlaku untuk semuanya) @return int[] id tester
	 */
	public function put_many(array $items, array $cond, $user_id)
	{
		return $this->_transaction(function () use ($items, $cond, $user_id) {
			return array_map(function ($it) use ($cond, $user_id) { return $this->_insert($it + $cond, $user_id); }, $items);
		}, 'Gagal menyimpan tester.');
	}

	/** @param array $d kode_barang, nama_barang, exp, isi, wadah, kualitas, catatan @return int id tester */
	protected function _insert(array $d, $user_id)
	{
		$now = date('Y-m-d H:i:s');
		$this->db->insert('pdc_testers', $d + array('status' => 'dipajang', 'dicek_oleh' => (int) $user_id, 'dicek_pada' => $now,
			'dipajang_oleh' => (int) $user_id, 'dipajang_pada' => $now));
		$id = (int) $this->db->insert_id();
		$this->_log(array('tester_id' => $id, 'aksi' => 'pajang') + $d, $user_id);
		return $id;
	}

	/** @param array $d exp, isi, wadah, kualitas, catatan */
	public function check($id, array $d, $user_id)
	{
		$this->_transaction(function () use ($id, $d, $user_id) {
			$this->_lock_shown($id);
			$this->_checked($id, $d, $user_id);
		}, 'Gagal menyimpan kondisi tester.');
	}

	/** Tandai sudah dicek tanpa mengubah exp & kondisi (satu transaksi; satu saja yang sudah ditarik → semua batal) */
	public function check_many(array $ids, $user_id)
	{
		$this->_transaction(function () use ($ids, $user_id) {
			foreach ($ids as $id) {
				$t = $this->_lock_shown($id);
				$this->_checked($id, array('exp' => $t['exp'], 'isi' => $t['isi'], 'wadah' => $t['wadah'], 'kualitas' => $t['kualitas'],
					'catatan' => NULL), $user_id);
			}
		}, 'Gagal menandai tester sudah dicek.');
	}

	protected function _checked($id, array $d, $user_id)
	{
		$this->db->where('id', (int) $id)->update('pdc_testers', $d + array('dicek_oleh' => (int) $user_id,
			'dicek_pada' => date('Y-m-d H:i:s')));
		$this->_log(array('tester_id' => (int) $id, 'aksi' => 'cek') + $d, $user_id);
	}

	/** Tarik satu atau beberapa tester dengan satu alasan (satu transaksi) */
	public function pull_many(array $ids, $alasan, $user_id)
	{
		$this->_transaction(function () use ($ids, $alasan, $user_id) {
			foreach ($ids as $id) $this->_pull($this->_lock_shown($id), $alasan, $user_id);
		}, 'Gagal menarik tester.');
	}

	/** Ganti tester: yang lama ditarik ("Diganti tester baru"), tester baru barang yang sama dipajang. @return int id tester baru */
	public function replace($id, array $d, $user_id)
	{
		return $this->_transaction(function () use ($id, $d, $user_id) {
			$t = $this->_lock_shown($id);
			$this->_pull($t, self::REPLACED, $user_id);
			return $this->_insert(array('kode_barang' => $t['kode_barang'], 'nama_barang' => $t['nama_barang']) + $d, $user_id);
		}, 'Gagal mengganti tester.');
	}

	protected function _pull(array $t, $alasan, $user_id)
	{
		$this->db->where('id', (int) $t['id'])->update('pdc_testers', array('status' => 'ditarik', 'ditarik_oleh' => (int) $user_id,
			'ditarik_pada' => date('Y-m-d H:i:s'), 'alasan_tarik' => $alasan));
		$this->_log(array('tester_id' => (int) $t['id'], 'aksi' => 'tarik', 'catatan' => $alasan) + $t, $user_id);
	}

	/** @return array tester yang masih dipajang (dikunci) — selain itu 409 */
	protected function _lock_shown($id)
	{
		$this->db->where(array('id' => (int) $id, 'status' => 'dipajang'));
		$t = $this->_get_for_update('pdc_testers');
		if ( ! $t) throw new Domain_exception(self::GONE, array(), array(), 409);
		return $t;
	}

	/** @param array $row tester_id, aksi, exp, isi, wadah, kualitas, catatan (kolom lain diabaikan) */
	protected function _log(array $row, $user_id)
	{
		$keep = array_flip(array('tester_id', 'aksi', 'exp', 'isi', 'wadah', 'kualitas', 'catatan'));
		$this->db->insert('pdc_tester_logs', array_intersect_key($row, $keep) + array('oleh' => (int) $user_id ?: NULL,
			'pada' => date('Y-m-d H:i:s')));
	}

	protected function _filter(array $f)
	{
		$chips = array('perlu' => self::action_sql(), 'exp' => self::exp_sql(), 'idle' => self::idle_sql(), 'due' => self::due_sql());
		$this->db->from('pdc_testers t')->where('t.status', $f['status']);
		if ( ! empty($f['chip']) && isset($chips[$f['chip']])) $this->db->where($chips[$f['chip']], NULL, FALSE);
		if ( ! empty($f['q'])) $this->db->group_start()->like('t.nama_barang', $f['q'])->or_like('t.kode_barang', $f['q'])->group_end();
		return $this->db;
	}
}

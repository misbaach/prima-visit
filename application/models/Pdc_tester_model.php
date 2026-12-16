<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'models/Tester_condition_model.php';

/**
 * Tester Primaderma Center (migrasi 081): tester fisik yang dipajang per barang Jubelio, dengan exp & kondisi terakhir
 * (pilihan & bobot sama dengan tester retail — Tester_condition_model::OPTIONS). Tiap pajang / cek / tarik dicatat di
 * pdc_tester_logs. Perlu tindakan = masih dipajang dan exp ≤ 30 hari lagi (atau lewat), kondisi bermasalah, atau belum dicek
 * 14 hari.
 */
class Pdc_tester_model extends MY_Model {

	const PER_PAGE   = 20;
	const EXP_DAYS   = 30;
	const CHECK_DAYS = 14;
	const TABS = array('dipajang' => 'Dipajang', 'ditarik' => 'Ditarik');
	const GONE = 'Tester tidak ditemukan atau sudah ditarik. Muat ulang halaman.';

	/** SQL kondisi "perlu tindakan" (alias t) — kondisi bermasalah = pilihan berbobot > 0 */
	public static function due_sql()
	{
		$bad = array();
		foreach (Tester_condition_model::OPTIONS as $aspect => $weights) {
			$opts = array_keys(array_filter($weights));
			$bad[] = 't.'.$aspect." IN ('".implode("', '", $opts)."')";
		}
		return "(t.status = 'dipajang' AND (t.exp <= CURDATE() + INTERVAL ".self::EXP_DAYS.' DAY OR '.implode(' OR ', $bad)
			.' OR t.dicek_pada < NOW() - INTERVAL '.self::CHECK_DAYS.' DAY))';
	}

	/** @param array $f status (TABS), perlu (bool) */
	public function count(array $f)
	{
		return $this->_filter($f)->count_all_results();
	}

	/** @return array[] tester + nama pengecek + alasan (Pdc_tester_model::reasons); perlu tindakan & exp terdekat dulu */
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

	/** @return string[] alasan perlu tindakan (kosong = aman / sudah ditarik) */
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

	/** @return array[] kode_barang, nama_barang — semua barang yang pernah terjual di Jubelio, urut nama */
	public function catalog()
	{
		return $this->db->query("SELECT kode_barang, SUBSTRING_INDEX(GROUP_CONCAT(nama_barang ORDER BY id DESC SEPARATOR '\\n'), '\\n', 1)
			nama_barang FROM jubelio_order_items WHERE kode_barang <> '' GROUP BY kode_barang ORDER BY nama_barang")->result_array();
	}

	/** @param array $d kode_barang, nama_barang, exp, isi, wadah, kualitas, catatan @return int id tester */
	public function put(array $d, $user_id)
	{
		return $this->_transaction(function () use ($d, $user_id) {
			$now = date('Y-m-d H:i:s');
			$this->db->insert('pdc_testers', $d + array('status' => 'dipajang', 'dicek_oleh' => (int) $user_id, 'dicek_pada' => $now,
				'dipajang_oleh' => (int) $user_id, 'dipajang_pada' => $now));
			$id = (int) $this->db->insert_id();
			$this->_log(array('tester_id' => $id, 'aksi' => 'pajang') + $d, $user_id);
			return $id;
		}, 'Gagal menyimpan tester.');
	}

	/** @param array $d exp, isi, wadah, kualitas, catatan */
	public function check($id, array $d, $user_id)
	{
		$this->_transaction(function () use ($id, $d, $user_id) {
			$this->_lock_shown($id);
			$this->db->where('id', (int) $id)->update('pdc_testers', $d + array('dicek_oleh' => (int) $user_id,
				'dicek_pada' => date('Y-m-d H:i:s')));
			$this->_log(array('tester_id' => (int) $id, 'aksi' => 'cek') + $d, $user_id);
		}, 'Gagal menyimpan kondisi tester.');
	}

	public function pull($id, $alasan, $user_id)
	{
		$this->_transaction(function () use ($id, $alasan, $user_id) {
			$t = $this->_lock_shown($id);
			$this->db->where('id', (int) $id)->update('pdc_testers', array('status' => 'ditarik', 'ditarik_oleh' => (int) $user_id,
				'ditarik_pada' => date('Y-m-d H:i:s'), 'alasan_tarik' => $alasan));
			$this->_log(array('tester_id' => (int) $id, 'aksi' => 'tarik', 'catatan' => $alasan) + $t, $user_id);
		}, 'Gagal menarik tester.');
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
		$this->db->from('pdc_testers t')->where('t.status', $f['status']);
		if ( ! empty($f['perlu'])) $this->db->where(self::due_sql(), NULL, FALSE);
		return $this->db;
	}
}

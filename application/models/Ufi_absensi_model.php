<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Absensi dari API pabrik (endpoint visit_store) — keputusan pengguna 2 Des 2026: disimpan dulu apa adanya (kode pabrik),
 * ditautkan ke akun (users.kode_pabrik) & toko (stores.kode_pabrik) begitu kodenya cocok. Penautan diulang setiap sinkron,
 * jadi catatan lama ikut tertaut setelah vendor membetulkan kode. Jam disimpan dalam waktu lokal aplikasi (WIB).
 * Kunci: kode kunjungan pabrik bila ada; selain itu sidik karyawan|toko|tanggal|jam masuk.
 */
class Ufi_absensi_model extends MY_Model {

	const DAYS     = 60;   // jendela tanggal yang diminta tiap sinkron
	const PER_PAGE = 50;
	const VALIDASI = array('valid', 'invalid');
	/** kolom ufi_absensi => nama field di jawaban API */
	const FIELDS = array('kode_kunjungan' => 'Code_visit', 'kode_karyawan' => 'Code (employee)', 'kode_toko' => 'Code_internal (store)',
		'tanggal' => 'Date', 'jam_masuk' => 'check in', 'jam_pulang' => 'check out', 'validasi' => 'validasi', 'status' => 'status',
		'diperbarui_pabrik' => 'diperbarui_pada');

	/** @return array isi permintaan visit_store: DAYS hari terakhir s.d. hari ini */
	public static function request_body()
	{
		return array('planned_date_from' => date('Y-m-d', strtotime('-'.self::DAYS.' days')), 'planned_date_to' => date('Y-m-d'),
			'Code_employee' => '', 'Code_internal_store' => '', 'City_Store' => '');
	}

	/**
	 * Daftar kosong bukan galat (bisa memang tidak ada kunjungan di jendela tanggal).
	 * @return array baru, diubah, dilewati, tertaut (catatan yang baru tertaut ke akun/toko)
	 */
	public function sync(array $rows)
	{
		return $this->_transaction(function () use ($rows) {
			$sum = array('baru' => 0, 'diubah' => 0, 'dilewati' => 0, 'tertaut' => 0);
			foreach ($rows as $row) $this->_upsert($row, $sum);
			$sum['tertaut'] = $this->link();
			return $sum;
		});
	}

	public static function summary(array $s)
	{
		$text = 'baru '.$s['baru'].', diubah '.$s['diubah'].', baru tertaut '.$s['tertaut'];
		return $text.($s['dilewati'] ? ', dilewati '.$s['dilewati'].' (kode karyawan/toko/tanggal kosong)' : '').'.';
	}

	/** Tautkan catatan yang belum tertaut ke akun & toko lewat kode pabrik. @return int jumlah tautan baru */
	public function link()
	{
		$this->db->query('UPDATE ufi_absensi a JOIN users u ON u.kode_pabrik = a.kode_karyawan
			SET a.user_id = u.id WHERE a.user_id IS NULL');
		$linked = $this->db->affected_rows();
		$this->db->query('UPDATE ufi_absensi a JOIN stores s ON s.kode_pabrik = a.kode_toko
			SET a.store_id = s.id WHERE a.store_id IS NULL');
		return $linked + $this->db->affected_rows();
	}

	/** @param array $f dari, sampai, validasi, tautan ('' | tertaut | belum) */
	public function search(array $f, $offset = 0)
	{
		$this->_filtered($f)->select('a.*, u.nama_lengkap, s.nama_toko')
			->join('users u', 'u.id = a.user_id', 'left')->join('stores s', 's.id = a.store_id', 'left');
		return $this->db->order_by('a.tanggal DESC, a.jam_masuk DESC, a.id DESC')
			->limit(self::PER_PAGE, (int) $offset)->get()->result_array();
	}

	/** @return array total, valid, invalid, belum (belum tertaut ke akun atau toko) — mengikuti filter tanggal saja */
	public function counts(array $f)
	{
		$this->_filtered(array('validasi' => '', 'tautan' => '') + $f)->select("COUNT(*) AS total,
			COALESCE(SUM(a.validasi = 'valid'), 0) AS valid, COALESCE(SUM(a.validasi = 'invalid'), 0) AS invalid,
			COALESCE(SUM(a.user_id IS NULL OR a.store_id IS NULL), 0) AS belum", FALSE);
		$row = $this->db->get()->row_array();
		return array_map('intval', $row);
	}

	public function filtered_total(array $f)
	{
		return $this->_filtered($f)->count_all_results();
	}

	protected function _filtered(array $f)
	{
		$this->db->from('ufi_absensi a')->where('a.tanggal >=', $f['dari'])->where('a.tanggal <=', $f['sampai']);
		if (in_array($f['validasi'], self::VALIDASI, TRUE)) $this->db->where('a.validasi', $f['validasi']);
		if ($f['tautan'] === 'tertaut') $this->db->where('a.user_id IS NOT NULL AND a.store_id IS NOT NULL', NULL, FALSE);
		if ($f['tautan'] === 'belum') $this->db->where('(a.user_id IS NULL OR a.store_id IS NULL)', NULL, FALSE);
		return $this->db;
	}

	protected function _upsert(array $r, array &$sum)
	{
		$data = $this->_row($r);
		if ( ! $data){
			$sum['dilewati']++;
			return;
		}
		$old = $this->db->get_where('ufi_absensi', array('kunci' => $data['kunci']))->row_array();
		if ( ! $old){
			$this->db->insert('ufi_absensi', $data + array('disinkron_pada' => date('Y-m-d H:i:s')));
			$sum['baru']++;
		}
		elseif (array_diff_assoc(array_map('strval', $data), array_map('strval', array_intersect_key($old, $data)))){
			$this->db->where('id', (int) $old['id'])->update('ufi_absensi', $data + array('disinkron_pada' => date('Y-m-d H:i:s')));
			$sum['diubah']++;
		}
	}

	/** @return array|NULL kolom ufi_absensi dari satu baris API; NULL bila kode karyawan/toko/tanggal tidak lengkap */
	protected function _row(array $r)
	{
		$v = array();
		foreach (self::FIELDS as $col => $field) $v[$col] = isset($r[$field]) ? trim((string) $r[$field]) : '';
		if ($v['kode_karyawan'] === '' || $v['kode_toko'] === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v['tanggal'])) return NULL;
		$kunci = $v['kode_kunjungan'] !== '' ? 'V:'.$v['kode_kunjungan']
			: 'N:'.sha1(implode('|', array($v['kode_karyawan'], $v['kode_toko'], $v['tanggal'], $v['jam_masuk'])));
		foreach (array('jam_masuk', 'jam_pulang', 'diperbarui_pabrik') as $col) $v[$col] = self::local_time($v[$col]);
		foreach (array('kode_kunjungan', 'validasi', 'status') as $col) $v[$col] = $v[$col] !== '' ? $v[$col] : NULL;
		return array('kunci' => $kunci) + $v;
	}

	/** ISO 8601 (mis. 2026-11-11T09:58:00+07:00) → 'Y-m-d H:i:s' zona waktu aplikasi; NULL bila kosong / tidak terbaca */
	public static function local_time($iso)
	{
		if ($iso === '' || $iso === NULL) return NULL;
		try{
			return (new DateTime($iso))->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
		}
		catch (Exception $e){
			return NULL;
		}
	}
}

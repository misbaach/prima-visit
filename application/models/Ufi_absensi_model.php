<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__.'/Ufi_record_model.php';

/**
 * Absensi dari API pabrik (endpoint visit_store) — keputusan pengguna 2 Des 2026: disimpan dulu apa adanya (kode pabrik),
 * ditautkan ke akun (users.kode_pabrik) & toko (stores.kode_pabrik) begitu kodenya cocok. Penautan diulang setiap sinkron,
 * jadi catatan lama ikut tertaut setelah vendor membetulkan kode. Jam disimpan dalam waktu lokal aplikasi (WIB).
 * Kunci: kode kunjungan pabrik bila ada; selain itu sidik karyawan|toko|tanggal|jam masuk.
 * Penautan, simpan per kunci & konversi jam: Ufi_record_model (sama dengan jadwal).
 */
class Ufi_absensi_model extends Ufi_record_model {

	const TABLE    = 'ufi_absensi';
	const ENDPOINT = 'visit_store';

	const DAYS     = 60;   // jendela tanggal yang diminta tiap sinkron
	const PER_PAGE = 50;
	const VALIDASI = array('valid', 'invalid');
	/** kolom ufi_absensi => nama field di jawaban API */
	const FIELDS = array('kode_kunjungan' => 'Code_visit', 'kode_karyawan' => 'Code (employee)', 'kode_toko' => 'Code_internal (store)',
		'tanggal' => 'Date', 'jam_masuk' => 'check in', 'jam_pulang' => 'check out', 'validasi' => 'validasi', 'status' => 'status',
		'diperbarui_pabrik' => 'diperbarui_pada');

	/** @return array isi permintaan visit_store: DAYS hari terakhir s.d. hari ini */
	public function request_body()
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

	public function summary(array $s)
	{
		$text = 'baru '.$s['baru'].', diubah '.$s['diubah'].', baru tertaut '.$s['tertaut'];
		return $text.($s['dilewati'] ? ', dilewati '.$s['dilewati'].' (kode karyawan/toko/tanggal kosong)' : '').'.';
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
		if ($data) return $this->_save_record($data, $sum);
		$sum['dilewati']++;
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
}

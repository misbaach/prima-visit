<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'models/Ufi_absensi_model.php';

/**
 * Jadwal dari API pabrik (endpoint planning_store) & halaman Jadwal & Kehadiran — keputusan pengguna 2 Des 2026.
 * Vendor belum mengirim jadwal maupun contoh jawaban, jadi nama field dicocokkan longgar lewat FIELDS (tanpa huruf besar,
 * spasi & tanda baca) dan tiap baris disimpan utuh di data_mentah. Bila jadwal mulai datang dengan nama field lain,
 * sinkron GAGAL dengan pesan "format belum dikenali" + daftar field yang diterima → cukup tambahkan namanya di FIELDS.
 *
 * Seperti absensi: disimpan dengan kode pabrik, ditautkan ke akun & toko saat kodenya cocok (diulang tiap sinkron).
 * Jadwal yang hilang dari jawaban API (dalam jendela tanggal yang diminta) dihapus — jadwal batal tidak jadi "Tidak hadir".
 * Jadwal dicocokkan dengan absensi lewat kode karyawan + tanggal + kode toko (sama-sama kode pabrik, tidak perlu tertaut).
 */
class Ufi_jadwal_model extends MY_Model {

	const DAYS_BACK    = 60;
	const DAYS_AHEAD   = 30;
	const PER_PAGE     = 50;
	const LATE_MINUTES = 15;   // toleransi: masuk lebih dari 15 menit setelah jam mulai = Terlambat
	const STATUS = array('terjadwal' => 'Terjadwal', 'hadir' => 'Hadir', 'terlambat' => 'Terlambat', 'tidak_hadir' => 'Tidak hadir',
		'di_luar_jadwal' => 'Di luar jadwal');
	/** kolom ufi_jadwal => kemungkinan nama field API (urutan = prioritas); sesuaikan begitu contoh jawaban vendor ada */
	const FIELDS = array(
		'kode_jadwal'   => array('Code_planning', 'Code (planning)', 'Code_plan', 'Code_schedule', 'Code_planning_store', 'id_planning'),
		'kode_karyawan' => array('Code (employee)', 'Code_employee', 'employee_code', 'kode_karyawan'),
		'kode_toko'     => array('Code_internal (store)', 'Code_internal_store', 'Code_internal', 'store_code', 'kode_toko'),
		'tanggal'       => array('Date', 'planned_date (from)', 'planned_date', 'plan_date', 'Date_planning', 'tanggal'),   // asli 7 Des
		'jam_mulai'     => array('start', 'start_time', 'time_start', 'planned_start', 'check in', 'jam_mulai'),
		'jam_selesai'   => array('end', 'end_time', 'time_end', 'planned_end', 'check out', 'jam_selesai'),
		'status'        => array('status', 'Status_planning'),
	);

	/** @return array isi permintaan planning_store: DAYS_BACK hari lalu s.d. DAYS_AHEAD hari ke depan */
	public static function request_body()
	{
		return array('planned_date_from' => date('Y-m-d', strtotime('-'.self::DAYS_BACK.' days')),
			'planned_date_to' => date('Y-m-d', strtotime('+'.self::DAYS_AHEAD.' days')),
			'Code_employee' => '', 'Code_internal_store' => '', 'City_Store' => '');
	}

	/**
	 * Daftar kosong bukan galat (vendor belum mengisi jadwal). Bila ada baris tapi TIDAK satu pun terbaca → galat format.
	 * @return array baru, diubah, dihapus, dilewati, tertaut
	 */
	public function sync(array $rows)
	{
		$parsed = array_values(array_filter(array_map(array('Ufi_jadwal_model', 'parse'), $rows)));
		if ($rows && ! $parsed) throw new RuntimeException(self::unknown_format($rows));
		return $this->_transaction(function () use ($rows, $parsed) {
			$sum = array('baru' => 0, 'diubah' => 0, 'dihapus' => 0, 'dilewati' => count($rows) - count($parsed), 'tertaut' => 0);
			foreach ($parsed as $data) $this->_upsert($data, $sum);
			if ($parsed) $sum['dihapus'] = $this->_delete_missing(array_column($parsed, 'kunci'));
			$sum['tertaut'] = $this->link();
			return $sum;
		});
	}

	public static function summary(array $s)
	{
		$text = 'baru '.$s['baru'].', diubah '.$s['diubah'].', dihapus '.$s['dihapus'].', baru tertaut '.$s['tertaut'];
		$text .= $s['dilewati'] ? ', dilewati '.$s['dilewati'].' (kode karyawan/toko/tanggal kosong)' : '';
		$empty = $s['baru'] + $s['diubah'] + $s['dilewati'] === 0 && ! self::_count_all();
		return $text.($empty ? ' — jadwal dari pabrik masih kosong.' : '.');
	}

	public static function unknown_format(array $rows)
	{
		$first = reset($rows);
		$keys  = is_array($first) ? implode(', ', array_keys($first)) : gettype($first);
		return 'Format jadwal dari pabrik belum dikenali: '.count($rows).' baris tanpa kode karyawan/toko/tanggal yang terbaca. '
			.'Field yang diterima: '.$keys.'. Sesuaikan Ufi_jadwal_model::FIELDS.';
	}

	/** @return array|NULL kolom ufi_jadwal dari satu baris API; NULL bila kode karyawan/toko/tanggal tidak terbaca */
	public static function parse($r)
	{
		if ( ! is_array($r)) return NULL;
		$v = self::pick($r);
		$v['tanggal'] = self::date_only($v['tanggal']);
		if ($v['kode_karyawan'] === '' || $v['kode_toko'] === '' || ! $v['tanggal']) return NULL;
		$kunci = $v['kode_jadwal'] !== '' ? 'P:'.$v['kode_jadwal']
			: 'N:'.sha1(implode('|', array($v['kode_karyawan'], $v['kode_toko'], $v['tanggal'], $v['jam_mulai'])));
		foreach (array('jam_mulai', 'jam_selesai') as $col) $v[$col] = self::time_only($v[$col]);
		foreach (array('kode_jadwal', 'status') as $col) $v[$col] = $v[$col] !== '' ? $v[$col] : NULL;
		return array('kunci' => $kunci) + $v + array('data_mentah' => json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
	}

	/** @return array kolom FIELDS => teks ('' bila tidak ada); nama field dibandingkan tanpa huruf besar, spasi & tanda baca */
	public static function pick(array $r)
	{
		$norm = array();
		foreach ($r as $k => $v) $norm[self::_key($k)] = is_scalar($v) ? trim((string) $v) : '';
		$out = array();
		foreach (self::FIELDS as $col => $names){
			$out[$col] = '';
			foreach ($names as $name) if ($out[$col] === '' && isset($norm[self::_key($name)])) $out[$col] = $norm[self::_key($name)];
		}
		return $out;
	}

	/** '2026-11-10', '2026-11-10T09:00:00+07:00', '10 Nov 2026' → 'Y-m-d'; NULL bila kosong / tidak terbaca */
	public static function date_only($s)
	{
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) return $s;
		$dt = $s === '' ? NULL : Ufi_absensi_model::local_time($s);
		return $dt ? substr($dt, 0, 10) : NULL;
	}

	/** '9:00', '09:00:00', '2026-11-10T09:00:00+07:00' → 'H:i:s' (WIB); NULL bila kosong / tidak terbaca */
	public static function time_only($s)
	{
		if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $s, $m)){
			return sprintf('%02d:%02d:%02d', $m[1], $m[2], isset($m[3]) ? $m[3] : 0);
		}
		$dt = Ufi_absensi_model::local_time($s);
		return $dt ? substr($dt, 11) : NULL;
	}

	/** Tautkan jadwal yang belum tertaut ke akun & toko lewat kode pabrik. @return int jumlah tautan baru */
	public function link()
	{
		$this->db->query('UPDATE ufi_jadwal j JOIN users u ON u.kode_pabrik = j.kode_karyawan
			SET j.user_id = u.id WHERE j.user_id IS NULL');
		$linked = $this->db->affected_rows();
		$this->db->query('UPDATE ufi_jadwal j JOIN stores s ON s.kode_pabrik = j.kode_toko
			SET j.store_id = s.id WHERE j.store_id IS NULL');
		return $linked + $this->db->affected_rows();
	}

	public function has_any()
	{
		return self::_count_all() > 0;
	}

	/**
	 * @param array $f     dari, sampai, status ('' | kunci STATUS)
	 * @param array $scope role, user_id, kota_ids (NULL = nasional) — lihat _scope_sql
	 */
	public function search(array $f, array $scope, $offset = 0)
	{
		list($where, $binds) = $this->_where($f, $scope);
		$sql = 'SELECT k.*, u.nama_lengkap, s.nama_toko FROM ('.$this->_kehadiran_sql().') k
			LEFT JOIN users u ON u.id = k.user_id LEFT JOIN stores s ON s.id = k.store_id WHERE '.$where.'
			ORDER BY k.tanggal, COALESCE(k.jam_mulai, TIME(k.jam_masuk)), k.kode_karyawan LIMIT '.(int) $offset.', '.self::PER_PAGE;
		return $this->db->query($sql, $binds)->result_array();
	}

	/** @return array total + jumlah per STATUS — mengikuti filter tanggal & cakupan saja */
	public function counts(array $f, array $scope)
	{
		list($where, $binds) = $this->_where(array('status' => '') + $f, $scope);
		$sql  = 'SELECT k.status, COUNT(*) AS n FROM ('.$this->_kehadiran_sql().') k WHERE '.$where.' GROUP BY k.status';
		$rows = $this->db->query($sql, $binds)->result_array();
		$counts = array_fill_keys(array_keys(self::STATUS), 0);
		foreach ($rows as $r) $counts[$r['status']] = (int) $r['n'];
		return array('total' => array_sum($counts)) + $counts;
	}

	public function filtered_total(array $f, array $scope)
	{
		list($where, $binds) = $this->_where($f, $scope);
		return (int) $this->db->query('SELECT COUNT(*) AS n FROM ('.$this->_kehadiran_sql().') k WHERE '.$where, $binds)->row('n');
	}

	protected function _where(array $f, array $scope)
	{
		$where = array('k.tanggal >= ?', 'k.tanggal <= ?', $this->_scope_sql($scope));
		$binds = array($f['dari'], $f['sampai']);
		if (array_key_exists($f['status'], self::STATUS)){
			$where[] = 'k.status = ?';
			$binds[] = $f['status'];
		}
		return array(implode(' AND ', $where), $binds);
	}

	/**
	 * BA: hanya jadwalnya sendiri. Cakupan nasional (Admin, Manager Retail): semua. Selain itu (Team Leader): jadwalnya sendiri
	 * + jadwal BA di toko kota yang dipegang — bukan jadwal TL lain. Catatan yang belum tertaut hanya terlihat oleh cakupan nasional.
	 */
	protected function _scope_sql(array $s)
	{
		$me = (int) $s['user_id'];
		if ($s['role'] === 'ba') return 'k.user_id = '.$me;
		if ($s['kota_ids'] === NULL) return '1 = 1';
		$cities = implode(',', array_map('intval', $s['kota_ids'])) ?: '0';
		return '(k.user_id = '.$me.' OR (k.store_id IN (SELECT id FROM stores WHERE kota_id IN ('.$cities.'))
			AND k.user_id IN (SELECT bu.id FROM users bu JOIN roles br ON br.id = bu.role_id WHERE br.kode = \'ba\')))';
	}

	/** Jadwal + absensi pertamanya (status dihitung), ditambah absensi di luar jadwal milik karyawan yang punya jadwal */
	protected function _kehadiran_sql()
	{
		$today = $this->db->escape(date('Y-m-d'));
		$match = 'a2.kode_karyawan = j.kode_karyawan AND a2.tanggal = j.tanggal AND a2.kode_toko = j.kode_toko';
		$late  = 'ADDTIME(j.jam_mulai, SEC_TO_TIME('.(int) self::LATE_MINUTES.' * 60))';
		return 'SELECT j.id AS jadwal_id, j.tanggal, j.kode_karyawan, j.kode_toko, j.user_id, j.store_id, j.jam_mulai, j.jam_selesai,
				a.jam_masuk, a.jam_pulang, a.validasi,
				CASE WHEN a.id IS NULL THEN IF(j.tanggal < '.$today.', \'tidak_hadir\', \'terjadwal\')
				WHEN j.jam_mulai IS NOT NULL AND TIME(a.jam_masuk) > '.$late.' THEN \'terlambat\' ELSE \'hadir\' END AS status
			FROM ufi_jadwal j LEFT JOIN ufi_absensi a ON a.id = (SELECT a2.id FROM ufi_absensi a2 WHERE '.$match.'
				ORDER BY a2.jam_masuk IS NULL, a2.jam_masuk, a2.id LIMIT 1)
			UNION ALL
			SELECT NULL, a.tanggal, a.kode_karyawan, a.kode_toko, a.user_id, a.store_id, NULL, NULL,
				a.jam_masuk, a.jam_pulang, a.validasi, \'di_luar_jadwal\'
			FROM ufi_absensi a WHERE a.kode_karyawan IN (SELECT kode_karyawan FROM ufi_jadwal)
				AND NOT EXISTS (SELECT 1 FROM ufi_jadwal j WHERE j.kode_karyawan = a.kode_karyawan AND j.tanggal = a.tanggal
					AND j.kode_toko = a.kode_toko)';
	}

	protected function _upsert(array $data, array &$sum)
	{
		$old = $this->db->get_where('ufi_jadwal', array('kunci' => $data['kunci']))->row_array();
		if ( ! $old){
			$this->db->insert('ufi_jadwal', $data + array('disinkron_pada' => date('Y-m-d H:i:s')));
			$sum['baru']++;
		}
		elseif (array_diff_assoc(array_map('strval', $data), array_map('strval', array_intersect_key($old, $data)))){
			$this->db->where('id', (int) $old['id'])->update('ufi_jadwal', $data + array('disinkron_pada' => date('Y-m-d H:i:s')));
			$sum['diubah']++;
		}
	}

	/** Hapus jadwal di jendela tanggal yang diminta tetapi tidak ada lagi di jawaban API. @return int */
	protected function _delete_missing(array $keys)
	{
		$body = self::request_body();
		$this->db->where('tanggal >=', $body['planned_date_from'])->where('tanggal <=', $body['planned_date_to'])
			->where_not_in('kunci', $keys)->delete('ufi_jadwal');
		return $this->db->affected_rows();
	}

	protected static function _key($name)
	{
		return preg_replace('/[^a-z0-9]/', '', strtolower((string) $name));
	}

	protected static function _count_all()
	{
		return (int) get_instance()->db->count_all('ufi_jadwal');
	}
}

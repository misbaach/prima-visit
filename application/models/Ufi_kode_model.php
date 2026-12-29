<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Pengaturan → Kode pabrik (migrasi 123, 29 Des 2026): kode karyawan & kode toko yang dikirim absensi/jadwal pabrik, ditautkan
 * Admin ke akun & toko Prima Field. Saran hanya bantuan validasi, tidak pernah ditautkan sendiri:
 * - toko: toko yang angka kode pabriknya sama (STR-0012 ↔ OTL…12; diuji 29 Des: 9/9 karyawan, 92% absensi di toko BA yang sama)
 * - karyawan menetap (≤ ROVING toko): BA yang ditugaskan (store_ba) di toko tempat ia absen
 * - karyawan berkeliling (> ROVING toko): TL yang memegang kota tempat ia absen (user_cities)
 *   Saran hanya bila satu calon jelas memegang minimal separuh absensi (_best); diuji 29 Des pada data nyata: 9 dari 9 kode benar.
 *
 * @property Ufi_absensi_model $ufi_absensi_model
 * @property Ufi_jadwal_model  $ufi_jadwal_model
 */
class Ufi_kode_model extends MY_Model {

	const JENIS  = array('karyawan' => 'Kode karyawan', 'toko' => 'Kode toko');
	const COLUMN = array('karyawan' => array('kode_karyawan', 'user_id', 'users'), 'toko' => array('kode_toko', 'store_id', 'stores'));
	/** lebih dari ini toko berbeda = pola berkeliling (TL / Sales Manager), bukan BA */
	const ROVING    = 5;
	/** saran hanya bila absensi yang jadi dasar penilaian minimal sebanyak ini */
	const MIN_BUKTI = 3;

	/** @return array kode, catatan, terakhir, target (id tertaut), manual, oleh, pada, saran, saran_teks, ringkas; belum tertaut dulu */
	public function codes($jenis)
	{
		$rows  = $this->_rows($jenis);
		$hints = $jenis === 'toko' ? $this->_store_hints() : $this->_employee_hints();
		$none  = array('saran' => NULL, 'saran_teks' => '', 'ringkas' => '');
		foreach ($rows as &$r) $r += (isset($hints[$r['kode']]) ? $hints[$r['kode']] : array()) + $none;
		return $rows;
	}

	/** @return array<string, int> jumlah kode yang belum tertaut per jenis */
	public function unlinked()
	{
		$out = array();
		foreach (array_keys(self::JENIS) as $jenis){
			$out[$jenis] = count(array_filter($this->_rows($jenis), function ($r) { return $r['target'] === NULL; }));
		}
		return $out;
	}

	protected function _rows($jenis)
	{
		list($col, $target, $table) = self::COLUMN[$jenis];
		return $this->db->query("SELECT r.kode, COUNT(*) catatan, MAX(r.tanggal) terakhir, COALESCE(t.$target, a.id) target,
				t.kode IS NOT NULL manual, o.nama_lengkap oleh, t.pada
			FROM (SELECT $col kode, tanggal FROM ufi_absensi UNION ALL SELECT $col, tanggal FROM ufi_jadwal) r
			LEFT JOIN ufi_kode_tautan t ON t.jenis = ? AND t.kode = r.kode LEFT JOIN users o ON o.id = t.oleh
			LEFT JOIN $table a ON a.kode_pabrik = r.kode
			GROUP BY r.kode ORDER BY target IS NOT NULL, catatan DESC, r.kode", array($jenis))->result_array();
	}

	/** @return array pilihan tautan: karyawan = akun BA, TL & Manager Retail aktif, toko = toko Retail (id => label) */
	public function options($jenis)
	{
		if ($jenis === 'toko'){
			$rows = $this->db->select("s.id, CONCAT(s.nama_toko, ' · ', c.nama_kota) label", FALSE)->from('stores s')
				->join('cities c', 'c.id = s.kota_id')->where('s.unit', self::UNIT_FIELD)->order_by('s.nama_toko')->get()->result_array();
			return array_column($rows, 'label', 'id');
		}
		$rows = $this->db->select("u.id, CONCAT(u.nama_lengkap, ' · ', r.nama_role) label", FALSE)->from('users u')
			->join('roles r', 'r.id = u.role_id')->where('u.status_aktif', 1)
			->where_in('r.kode', array(Role::BA, Role::TL, Role::MANAGER_RETAIL))->order_by('u.nama_lengkap')->get()->result_array();
		return array_column($rows, 'label', 'id');
	}

	/** Kode yang pernah dikirim pabrik untuk jenis ini? */
	public function known($jenis, $kode)
	{
		$col = self::COLUMN[$jenis][0];
		return (bool) $this->db->query("SELECT 1 FROM ufi_absensi WHERE $col = ? UNION SELECT 1 FROM ufi_jadwal WHERE $col = ?",
			array($kode, $kode))->num_rows();
	}

	/** Simpan tautan ($target NULL = lepas), lalu tautkan ulang absensi & jadwal. @return int catatan yang tautannya berubah */
	public function save($jenis, $kode, $target, $by)
	{
		$this->db->delete('ufi_kode_tautan', array('jenis' => $jenis, 'kode' => $kode));
		if ($target){
			$this->db->insert('ufi_kode_tautan', array('jenis' => $jenis, 'kode' => $kode, self::COLUMN[$jenis][1] => (int) $target,
				'oleh' => (int) $by, 'pada' => date('Y-m-d H:i:s')));
		}
		$this->load->model(array('ufi_absensi_model', 'ufi_jadwal_model'));
		return $this->ufi_absensi_model->link() + $this->ufi_jadwal_model->link();
	}

	/** @return array<string, array> kode toko pabrik => saran (toko dengan angka kode pabrik sama, hanya bila tepat satu) */
	protected function _store_hints()
	{
		$by = array();
		foreach ($this->db->select('id, kode_pabrik')->where('kode_pabrik IS NOT NULL', NULL, FALSE)->get('stores')->result_array() as $s){
			$by[self::_number($s['kode_pabrik'])][] = (int) $s['id'];
		}
		$out = array();
		foreach ($this->db->query('SELECT kode_toko FROM ufi_absensi UNION SELECT kode_toko FROM ufi_jadwal')->result_array() as $r){
			$n = self::_number($r['kode_toko']);
			if ($n !== NULL && isset($by[$n]) && count($by[$n]) === 1) $out[$r['kode_toko']] = array('saran' => $by[$n][0],
				'saran_teks' => 'Angka kodenya sama dengan kode pabrik toko ini');
		}
		return $out;
	}

	/** @return array<string, array> kode karyawan => saran, saran_teks, ringkas (pola menetap → BA, berkeliling → TL) */
	protected function _employee_hints()
	{
		$out = array();
		foreach ($this->_employee_visits() as $kode => $v){
			$roving = count($v['toko']) > self::ROVING;
			list($pool, $base, $where) = $roving ? array($v['tl'], $v['kota_n'], 'di kota yang ia pegang')
				: array($v['ba'], $v['ba_n'], 'di toko yang ditugaskan kepadanya');
			$pick = self::_best($pool, $base);
			$out[$kode] = array('saran' => $pick ? $pick[0] : NULL, 'ringkas' => self::_summary($v, $roving),
				'saran_teks' => $pick ? $pick[1].' dari '.$base.' absensi '.$where : '');
		}
		return $out;
	}

	/** @return array<string, array> kode karyawan => jumlah absensi per kode toko, nama toko, kota, BA pemegang toko, TL pemegang kota */
	protected function _employee_visits()
	{
		$stores = array_map(function ($h) { return $h['saran']; }, $this->_store_hints());
		$ctx    = array('info' => $this->_store_info(), 'ba' => $this->_store_owners(), 'tl' => $this->_city_leaders());
		$out    = array();
		foreach ($this->db->query('SELECT kode_karyawan k, kode_toko t, store_id s, COUNT(*) n FROM ufi_absensi
				GROUP BY kode_karyawan, kode_toko, store_id')->result_array() as $r){
			$store = $r['s'] ? (int) $r['s'] : (isset($stores[$r['t']]) ? $stores[$r['t']] : 0);
			$out[$r['k']] = self::_add(isset($out[$r['k']]) ? $out[$r['k']] : array(), $r['t'], $store, (int) $r['n'], $ctx);
		}
		return $out;
	}

	/** Tambahkan $n absensi di satu toko ke hitungan satu kode karyawan */
	protected static function _add(array $v, $code, $store, $n, array $ctx)
	{
		$v += array('toko' => array(), 'nama' => array(), 'kota' => array(), 'kota_n' => 0, 'tl' => array(), 'ba' => array(), 'ba_n' => 0);
		$info = isset($ctx['info'][$store]) ? $ctx['info'][$store] : NULL;
		self::_inc($v['toko'], $code, $n);
		self::_inc($v['nama'], $info ? $info['nama_toko'].' ('.$info['nama_kota'].')' : $code, $n);
		if ( ! $info) return $v;
		self::_inc($v['kota'], $info['nama_kota'], $n);
		$v['kota_n'] += $n;
		foreach (isset($ctx['tl'][$info['kota_id']]) ? $ctx['tl'][$info['kota_id']] : array() as $tl) self::_inc($v['tl'], $tl, $n);
		$owners = isset($ctx['ba'][$store]) ? $ctx['ba'][$store] : array();
		if ($owners) $v['ba_n'] += $n;
		foreach ($owners as $ba) self::_inc($v['ba'], $ba, $n);
		return $v;
	}

	/**
	 * Calon terkuat: satu pemenang jelas (tidak seri), memegang minimal separuh dari $base absensi, dan $base ≥ MIN_BUKTI.
	 * @return array|NULL [id, jumlah]
	 */
	protected static function _best(array $pool, $base)
	{
		if ( ! $pool || $base < self::MIN_BUKTI) return NULL;
		arsort($pool);
		$top = array_slice($pool, 0, 2, TRUE);
		$ids = array_keys($top);
		if ($top[$ids[0]] * 2 < $base || (isset($ids[1]) && $top[$ids[1]] === $top[$ids[0]])) return NULL;
		return array($ids[0], $top[$ids[0]]);
	}

	/** "Absen di BOROBUDUR (Kediri) 15×, …" atau "Berkeliling: 56 toko di 9 kota — terbanyak Kediri 59, … · kemungkinan TL …" */
	protected static function _summary(array $v, $roving)
	{
		$list = $roving ? $v['kota'] : $v['nama'];
		arsort($list);
		$top = array();
		foreach (array_slice($list, 0, 3, TRUE) as $name => $n) $top[] = $name.' '.$n.($roving ? '' : '×');
		if ( ! $roving) return 'Absen di '.implode(', ', $top);
		return 'Berkeliling: '.count($v['toko']).' toko di '.count($v['kota']).' kota — terbanyak '.implode(', ', $top)
			.' · kemungkinan TL / Sales Manager';
	}

	protected static function _inc(array &$a, $key, $n)
	{
		$a[$key] = (isset($a[$key]) ? $a[$key] : 0) + $n;
	}

	/** @return array<int, array> id toko => nama_toko, kota_id, nama_kota */
	protected function _store_info()
	{
		$rows = $this->db->select('s.id, s.nama_toko, s.kota_id, c.nama_kota')->from('stores s')->join('cities c', 'c.id = s.kota_id')
			->get()->result_array();
		return array_column($rows, NULL, 'id');
	}

	/** @return array<int, int[]> id kota => id TL aktif yang memegangnya (user_cities) */
	protected function _city_leaders()
	{
		$out = array();
		foreach ($this->db->select('uc.kota_id, u.id')->from('user_cities uc')->join('users u', 'u.id = uc.user_id')
				->join('roles r', 'r.id = u.role_id')->where('u.status_aktif', 1)->where('r.kode', Role::TL)->get()->result_array() as $r){
			$out[(int) $r['kota_id']][] = (int) $r['id'];
		}
		return $out;
	}

	/** @return array<int, int[]> id toko => id BA aktif yang ditugaskan */
	protected function _store_owners()
	{
		$out = array();
		foreach ($this->db->select('sb.store_id, sb.user_id')->from('store_ba sb')->join('users u', 'u.id = sb.user_id')
				->where('u.status_aktif', 1)->get()->result_array() as $r){
			$out[(int) $r['store_id']][] = (int) $r['user_id'];
		}
		return $out;
	}

	/** Angka di dalam kode tanpa nol depan ('STR-0012' → 12); NULL bila tanpa angka */
	protected static function _number($kode)
	{
		$digits = preg_replace('/\D/', '', (string) $kode);
		return $digits === '' ? NULL : (int) $digits;
	}
}

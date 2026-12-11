<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Penugasan BA ke toko & status aktif toko otomatis (migrasi 066, keputusan pengguna 7 Des 2026):
 * toko AKTIF = punya minimal satu BA aktif yang ditugaskan DAN tidak ditutup pabrik (stores.aktif_pabrik ≠ 0).
 * Status dihitung ulang (refresh) setiap penugasan / akun BA / kota BA / sinkron toko pabrik berubah.
 * Menugaskan BA ke toko di kota yang belum termasuk kota tugasnya menambahkan kota itu ke kota tugas BA (user_cities).
 *
 * @property User_model $user_model
 */
class Store_ba_model extends MY_Model {

	const REFRESH_SQL = "UPDATE stores s SET s.status_aktif = IF(COALESCE(s.aktif_pabrik, 1) = 1 AND EXISTS (SELECT 1 FROM store_ba sb
		JOIN users u ON u.id = sb.user_id AND u.status_aktif = 1 JOIN roles r ON r.id = u.role_id AND r.kode = '".Role::BA."'
		WHERE sb.store_id = s.id), 1, 0) WHERE s.unit = '".MY_Model::UNIT_FIELD."'";   // toko PDC selalu aktif (migrasi 068)
	/** judul kolom berkas impor (= templat penugasan-ba/templat) */
	const COL_KODE = 'Kode Toko (pabrik)';
	const COL_NAMA = 'Nama Toko';
	const COL_KOTA = 'Kota';
	const COL_BA   = array('Email BA 1', 'Email BA 2', 'Email BA 3');

	/** @var array selama impor: cols (judul kolom => indeks), actor (id pengimpor) */
	protected $import = array();

	/** Hitung ulang status aktif semua toko. @return int jumlah toko yang statusnya berubah */
	public function refresh()
	{
		$this->db->query(self::REFRESH_SQL);
		return $this->db->affected_rows();
	}

	/**
	 * Setelah akun berubah (kota tugas, peran, status — menu Pengguna & Data Master BA): lepas penugasan toko di kota yang
	 * bukan lagi kota tugasnya (user_cities), lalu hitung ulang status toko. @return int jumlah toko yang statusnya berubah
	 */
	public function sync_ba($user_id)
	{
		$this->db->query('DELETE sb FROM store_ba sb JOIN stores s ON s.id = sb.store_id WHERE sb.user_id = ?
			AND s.kota_id NOT IN (SELECT uc.kota_id FROM user_cities uc WHERE uc.user_id = ?)', array((int) $user_id, (int) $user_id));
		return $this->refresh();
	}

	/** @return array toko di wilayah pemakai + BA yang ditugaskan (ba_ids, ba = nama dipisah koma; BA nonaktif ditandai) */
	public function overview()
	{
		$name = "IF(u.status_aktif = 1, u.nama_lengkap, CONCAT(u.nama_lengkap, ' (nonaktif)'))";
		$this->db->select("s.id, s.nama_toko, s.kode, s.kode_pabrik, s.aktif_pabrik, s.status_aktif, s.kota_id, c.nama_kota,
				GROUP_CONCAT(u.id ORDER BY u.nama_lengkap) AS ba_ids,
				GROUP_CONCAT($name ORDER BY u.nama_lengkap SEPARATOR ', ') AS ba", FALSE)
			->from('stores s')->join('cities c', 'c.id = s.kota_id')
			->join('store_ba sb', 'sb.store_id = s.id', 'left')->join('users u', 'u.id = sb.user_id', 'left')
			->where('s.unit', self::UNIT_FIELD);
		$this->where_kota('s.kota_id');
		return $this->db->group_by('s.id, c.nama_kota')->order_by('c.nama_kota, s.nama_toko')->get()->result_array();
	}

	/** @return array baris templat impor: No, kode pabrik, nama, kota, status pabrik, Email BA 1–3, Catatan */
	public function template_rows()
	{
		$emails = array();
		foreach ($this->db->select('sb.store_id, u.email')->from('store_ba sb')->join('users u', 'u.id = sb.user_id')
			->order_by('u.nama_lengkap')->get()->result_array() as $e) $emails[$e['store_id']][] = $e['email'];
		$label = array('1' => 'Published', '0' => 'Ditutup pabrik');
		$rows  = array();
		foreach ($this->overview() as $i => $s){
			$ba     = array_pad(array_slice(isset($emails[$s['id']]) ? $emails[$s['id']] : array(), 0, 3), 3, '');
			$rows[] = array_merge(array($i + 1, (string) $s['kode_pabrik'], $s['nama_toko'], $s['nama_kota'],
				isset($label[(string) $s['aktif_pabrik']]) ? $label[(string) $s['aktif_pabrik']] : 'Manual'), $ba, array(''));
		}
		return $rows;
	}

	/** @return int[] id BA yang ditugaskan di toko */
	public function ba_ids_of($store_id)
	{
		return array_map('intval', array_column($this->db->select('user_id')->get_where('store_ba', array('store_id' => (int) $store_id))
			->result_array(), 'user_id'));
	}

	/** @return int[] user_id => jumlah toko yang ditugaskan (kolom Data Master BA) */
	public function store_counts()
	{
		$rows = $this->db->select('user_id, COUNT(*) n')->group_by('user_id')->get('store_ba')->result_array();
		return array_map('intval', array_column($rows, 'n', 'user_id'));
	}

	/**
	 * Ganti BA yang ditugaskan di satu toko. Pemakai berwilayah (TL) hanya bisa memilih BA di wilayahnya; BA dari wilayah lain
	 * yang sudah ditugaskan di toko itu dipertahankan.
	 * @return string[] kota yang ditambahkan ke kota tugas BA ("NAMA BA → Kota")
	 */
	public function assign($store_id, array $ba_ids, $actor_id)
	{
		$store   = $this->_visible_store($store_id);
		$visible = $this->_visible_bas();
		$asked   = array_values(array_unique(array_filter(array_map('intval', $ba_ids))));
		if (array_diff($asked, array_keys($visible))){
			$msg = 'BA tidak ditemukan atau di luar wilayah Anda.';
			throw new Domain_exception($msg, array('ba_ids' => 'Pilih BA di wilayah Anda.'), array(), 403);
		}
		$keep = array_diff($this->ba_ids_of($store['id']), array_keys($visible));
		return $this->_transaction(function () use ($store, $asked, $keep, $actor_id) {
			$added = $this->_replace($store, array_merge($asked, $keep), $actor_id);
			$this->refresh();
			return $added;
		});
	}

	/**
	 * Impor penugasan dari Excel (Xlsx_reader::rows). Tiap toko yang ada di berkas: BA-nya diganti persis sesuai berkas (kosong =
	 * tanpa BA → nonaktif). Toko yang tidak ada di berkas tidak diubah. Toko dicocokkan lewat kode pabrik / kode, lalu nama + kota.
	 * @return array toko, ditugaskan, dilepas, kota (string[]), lewat (string[] alasan per baris), aktif, nonaktif
	 */
	public function import(array $rows, $actor_id)
	{
		$this->import = array('cols' => $this->_import_columns(isset($rows[0]) ? $rows[0] : array()), 'actor' => (int) $actor_id);
		return $this->_transaction(function () use ($rows) {
			$r = array('toko' => 0, 'ditugaskan' => 0, 'dilepas' => 0, 'kota' => array(), 'lewat' => array());
			foreach ($rows as $i => $row) if ($i > 0) $this->_import_row($row, $i + 1, $r);
			$this->refresh();
			$status = $this->db->select('SUM(status_aktif = 1) aktif, SUM(status_aktif = 0) nonaktif', FALSE)
				->where('unit', self::UNIT_FIELD)->get('stores')->row_array();
			return $r + array_map('intval', $status);
		});
	}

	/** @return array kolom => indeks kolom berkas; galat bila judul kolom wajib tidak ada */
	protected function _import_columns(array $header)
	{
		$index = array_flip(array_map(function ($h) { return mb_strtolower(trim($h), 'UTF-8'); }, $header));
		$cols  = array();
		foreach (array_merge(array(self::COL_KODE, self::COL_NAMA, self::COL_KOTA), self::COL_BA) as $name){
			$key = mb_strtolower($name, 'UTF-8');
			if ( ! isset($index[$key])){
				throw new Domain_exception('Kolom "'.$name.'" tidak ada di baris pertama. Pakai templat dari tombol Unduh templat.');
			}
			$cols[$name] = $index[$key];
		}
		return $cols;
	}

	/** Satu baris impor; alasan baris yang dilewati dicatat di $r['lewat'] */
	protected function _import_row(array $row, $line, array &$r)
	{
		$cols = $this->import['cols'];
		$get  = function ($name) use ($row, $cols) { return isset($row[$cols[$name]]) ? trim($row[$cols[$name]]) : ''; };
		if ($get(self::COL_KODE) === '' && $get(self::COL_NAMA) === '') return;   // baris kosong
		$store = $this->_find_store($get(self::COL_KODE), $get(self::COL_NAMA), $get(self::COL_KOTA));
		if ( ! $store){
			$r['lewat'][] = 'Baris '.$line.': toko "'.$get(self::COL_NAMA).'" ('.$get(self::COL_KOTA).')'
				.' tidak ditemukan di Data Master Toko.';
			return;
		}
		$ids = $this->_import_bas(array_map($get, self::COL_BA), $line, $r);
		$old = $this->ba_ids_of($store['id']);
		$r['kota'] = array_merge($r['kota'], $this->_replace($store, $ids, $this->import['actor']));
		$r['toko']++;
		$r['ditugaskan'] += count(array_diff($ids, $old));
		$r['dilepas']    += count(array_diff($old, $ids));
	}

	/** @return int[] id akun BA dari email di baris; email tanpa akun BA dicatat dilewati */
	protected function _import_bas(array $emails, $line, array &$r)
	{
		$ids = array();
		foreach (array_filter($emails) as $email){
			$ba = $this->db->select('u.id')->from('users u')->join('roles ro', 'ro.id = u.role_id')
				->where(array('u.email' => mb_strtolower($email, 'UTF-8'), 'ro.kode' => Role::BA))->get()->row_array();
			if ($ba) $ids[] = (int) $ba['id'];
			else $r['lewat'][] = 'Baris '.$line.': '.$email.' belum punya akun Beauty Advisor (penugasan ini dilewati).';
		}
		return array_values(array_unique($ids));
	}

	/** Kode pabrik / kode toko, lalu nama + kota (tanpa beda huruf besar-kecil) */
	protected function _find_store($kode, $nama, $kota)
	{
		if ($kode !== ''){
			$store = $this->db->where('unit', self::UNIT_FIELD)->group_start()->where('kode_pabrik', $kode)
				->or_group_start()->where('kode_pabrik IS NULL', NULL, FALSE)->where('kode', $kode)->group_end()
				->group_end()->get('stores')->row_array();
			if ($store) return $store;
		}
		if ($nama === '') return NULL;
		return $this->db->select('s.*')->from('stores s')->join('cities c', 'c.id = s.kota_id')->where('s.unit', self::UNIT_FIELD)
			->where('s.nama_toko', $nama)->where('c.nama_kota', $kota)->get()->row_array() ?: NULL;
	}

	/** Tulis ulang BA toko; kota toko ditambahkan ke kota tugas BA yang belum memegangnya. @return string[] "NAMA → Kota" */
	protected function _replace(array $store, array $ba_ids, $actor_id)
	{
		$this->db->delete('store_ba', array('store_id' => (int) $store['id']));
		$now   = date('Y-m-d H:i:s');
		$added = array();
		foreach (array_unique($ba_ids) as $id){
			$this->db->insert('store_ba', array('store_id' => (int) $store['id'], 'user_id' => (int) $id,
				'ditetapkan_oleh' => (int) $actor_id, 'ditetapkan_pada' => $now));
			$added = array_merge($added, $this->_ensure_city((int) $id, (int) $store['kota_id']));
		}
		return $added;
	}

	/** @return string[] */
	protected function _ensure_city($ba_id, $kota_id)
	{
		$this->_insert_ignore('user_cities', array('user_id' => $ba_id, 'kota_id' => $kota_id));
		if ( ! $this->db->affected_rows()) return array();
		$this->db->where('id', $ba_id)->where('kota_id IS NULL', NULL, FALSE)->update('users', array('kota_id' => $kota_id));   // utama
		$row = $this->db->select('u.nama_lengkap, c.nama_kota')->from('users u')->join('cities c', 'c.id = '.(int) $kota_id)
			->where('u.id', $ba_id)->get()->row_array();
		return array($row['nama_lengkap'].' → '.$row['nama_kota']);
	}

	protected function _visible_store($store_id)
	{
		$this->where_kota('kota_id');
		$store = $this->db->get_where('stores', array('id' => (int) $store_id, 'unit' => self::UNIT_FIELD))->row_array();
		if ( ! $store) throw new Domain_exception('Toko tidak ditemukan atau di luar wilayah Anda.', array(), array(), 404);
		return $store;
	}

	/** @return array id => BA aktif yang terlihat pemakai (wilayahnya) */
	protected function _visible_bas()
	{
		$this->load->model('user_model');
		return $this->user_model->bas(TRUE);
	}
}

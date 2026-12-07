<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Sinkron data pabrik (API United Farmatic, libraries/Ufi_api.php) ke Prima Field — keputusan pengguna 2 Des 2026:
 * pabrik selalu menang. Dijalankan Cron per jam (`php index.php cron ufi`) dan tombol "Sinkron sekarang" di Pengaturan.
 * Setiap jenis tercatat di ufi_sync_runs (berhasil / gagal + ringkasan).
 *
 * Toko: dicocokkan lewat stores.kode_pabrik, lalu lewat kode manual = kode pabrik (toko yang diinput Admin dengan kode pabrik).
 * Nama, kota, alamat, koordinat & status pabrik (aktif_pabrik) mengikuti pabrik; retailer tetap diatur di Prima Field (toko baru:
 * BELUM DITENTUKAN). Status AKTIF toko di Prima Field = ada BA aktif ditugaskan & tidak ditutup pabrik (Store_ba_model, migrasi 066).
 * Kota yang belum ada dibuat (kode dari 3 huruf awal nama — periksa di Data Master Kota). Toko pabrik yang hilang dari
 * jawaban API dinonaktifkan, kecuali separuh atau lebih toko tertaut hilang (jawaban API diduga tidak lengkap).
 * Karyawan → akun: lihat Ufi_employee_model. Absensi & jadwal: lihat Ufi_absensi_model & Ufi_jadwal_model (disimpan dulu,
 * ditautkan saat kode cocok).
 *
 * @property Ufi_api            $ufi_api
 * @property Ufi_employee_model $ufi_employee_model
 * @property Ufi_absensi_model  $ufi_absensi_model
 * @property Ufi_jadwal_model   $ufi_jadwal_model
 * @property Store_ba_model     $store_ba_model
 */
class Ufi_sync_model extends MY_Model {

	/** Jenis yang sudah aktif disinkronkan (urutan jalan); jenis lain menyusul */
	const ACTIVE    = array('toko', 'karyawan', 'absensi', 'jadwal');
	const JENIS     = array('toko' => 'Toko', 'karyawan' => 'Karyawan', 'absensi' => 'Absensi', 'jadwal' => 'Jadwal', 'produk' => 'Produk');
	const PUBLISHED = 'Published';
	const RETAILER_DEFAULT = 'BELUM DITENTUKAN';

	/** @var int[] nama kota (huruf kecil) => id, selama satu sinkron */
	protected $cities = array();

	/**
	 * Ambil dari API lalu sinkronkan satu jenis; selalu tercatat di ufi_sync_runs, galat dilempar ulang.
	 * @return string ringkasan untuk log / pesan Admin
	 */
	public function run($jenis)
	{
		if ( ! in_array($jenis, self::ACTIVE, TRUE)) throw new InvalidArgumentException('Jenis sinkron tidak dikenal: '.$jenis);
		$mulai = date('Y-m-d H:i:s');
		try{
			$text = $this->{'_run_'.$jenis}();
			$this->_record(array('jenis' => $jenis, 'mulai' => $mulai, 'status' => 'berhasil', 'ringkasan' => $text));
			return $text;
		}
		catch (Throwable $e){
			$this->_record(array('jenis' => $jenis, 'mulai' => $mulai, 'status' => 'gagal', 'ringkasan' => $e->getMessage()));
			throw $e;
		}
	}

	/**
	 * @param array $rows hasil Ufi_api::fetch('store'): code_internal, name, city, address, latitude, longitude, publication_status
	 * @return array baru, diubah, dinonaktifkan, ditahan (penonaktifan yang ditahan), dilewati, kota_baru (nama)
	 */
	public function sync_stores(array $rows)
	{
		if ( ! $rows) throw new RuntimeException('API toko mengembalikan 0 toko; tidak ada yang diubah.');
		return $this->_transaction(function () use ($rows) {
			$sum = array('baru' => 0, 'diubah' => 0, 'dinonaktifkan' => 0, 'ditahan' => 0, 'dilewati' => 0, 'kota_baru' => array());
			foreach ($rows as $row) $this->_sync_store($row, $sum);
			$this->_deactivate_missing(array_filter(array_map('trim', array_column($rows, 'code_internal'))), $sum);
			$this->_refresh_stores();
			$sum['ditutup_ber_ba'] = (int) $this->db->query('SELECT COUNT(DISTINCT s.id) n FROM stores s
				JOIN store_ba sb ON sb.store_id = s.id WHERE s.aktif_pabrik = 0')->row('n');
			return $sum;
		});
	}

	/** @return array jenis => baris terakhir ufi_sync_runs (mulai, selesai, status, ringkasan) */
	public function last_runs()
	{
		$latest = 'SELECT jenis, MAX(id) AS id FROM ufi_sync_runs GROUP BY jenis';
		$rows   = $this->db->query('SELECT r.* FROM ufi_sync_runs r JOIN ('.$latest.') t ON t.id = r.id')->result_array();
		return array_column($rows, NULL, 'jenis');
	}

	public static function store_summary(array $s)
	{
		$text = 'baru '.$s['baru'].', diubah '.$s['diubah'].', dinonaktifkan '.$s['dinonaktifkan'];
		if ($s['dilewati']) $text .= ', dilewati '.$s['dilewati'].' (kode/nama kosong)';
		if ($s['kota_baru']) $text .= '. Kota baru: '.implode(', ', $s['kota_baru']).' (periksa kode & provinsinya di Data Master Kota)';
		if ($s['ditahan']) $text .= '. '.$s['ditahan'].' toko tidak ada di jawaban API tetapi TIDAK dinonaktifkan'
			.' (jawaban API diduga tidak lengkap)';
		if ( ! empty($s['ditutup_ber_ba'])){
			$text .= '. PERHATIAN: '.$s['ditutup_ber_ba'].' toko ditutup pabrik masih punya BA (lihat Penugasan BA)';
		}
		return $text.'.';
	}

	protected function _run_toko()
	{
		return self::store_summary($this->sync_stores($this->_api()->fetch('store', array('Publication Status' => self::PUBLISHED))));
	}

	protected function _run_karyawan()
	{
		$this->load->model('ufi_employee_model');
		$rows = $this->_api()->fetch('employee', array('Publication Status' => self::PUBLISHED));
		$sum  = $this->ufi_employee_model->sync($rows);
		$this->_refresh_stores();   // BA dinonaktifkan pabrik → tokonya bisa ikut nonaktif
		return Ufi_employee_model::summary($sum);
	}

	/** Status aktif toko = BA aktif ditugaskan & tidak ditutup pabrik (Store_ba_model, migrasi 066) */
	protected function _refresh_stores()
	{
		$this->load->model('store_ba_model');
		$this->store_ba_model->refresh();
	}

	protected function _run_absensi()
	{
		$this->load->model('ufi_absensi_model');
		$rows = $this->_api()->fetch('visit_store', Ufi_absensi_model::request_body());
		return Ufi_absensi_model::summary($this->ufi_absensi_model->sync($rows));
	}

	protected function _run_jadwal()
	{
		$this->load->model('ufi_jadwal_model');
		$rows = $this->_api()->fetch('planning_store', Ufi_jadwal_model::request_body());
		return Ufi_jadwal_model::summary($this->ufi_jadwal_model->sync($rows));
	}

	/** @return Ufi_api */
	protected function _api()
	{
		$this->load->library('ufi_api', $this->config->item('ufi_api') ?: array());
		return $this->ufi_api;
	}

	protected function _sync_store(array $r, array &$sum)
	{
		$code = trim((string) (isset($r['code_internal']) ? $r['code_internal'] : ''));
		$name = trim((string) (isset($r['name']) ? $r['name'] : ''));
		if ($code === '' || $name === '' || trim((string) (isset($r['city']) ? $r['city'] : '')) === ''){
			$sum['dilewati']++;
			return;
		}
		$data  = $this->_store_data($r, $sum);
		$store = $this->_find_store($code);
		if ( ! $store){
			$this->db->insert('stores', $data + array('kode' => $code, 'retailer_id' => $this->_default_retailer()));
			$sum['baru']++;
		}
		elseif ($this->_differs($store, $data)){
			$this->db->where('id', (int) $store['id'])->update('stores', $data);
			$sum['diubah']++;
		}
	}

	/** Kolom stores dari satu baris API (kode & nama sudah diperiksa tidak kosong) */
	protected function _store_data(array $r, array &$sum)
	{
		$coord = function ($key) use ($r) { return isset($r[$key]) && is_numeric($r[$key]) ? (float) $r[$key] : NULL; };
		return array(
			'nama_toko'    => nama_besar($r['name']),
			'kode_pabrik'  => trim($r['code_internal']),
			'kota_id'      => $this->_city_id(trim($r['city']), $sum),
			'alamat'       => trim((string) (isset($r['address']) ? $r['address'] : '')),
			'latitude'     => $coord('latitude'),
			'longitude'    => $coord('longitude'),
			'aktif_pabrik' => (int) (isset($r['publication_status']) && $r['publication_status'] === self::PUBLISHED),
		);
	}

	/** Tertaut lewat kode_pabrik, atau toko yang diinput manual dengan kode = kode pabrik */
	protected function _find_store($code)
	{
		$store = $this->db->get_where('stores', array('kode_pabrik' => $code))->row_array();
		return $store ?: $this->db->where('kode_pabrik IS NULL', NULL, FALSE)->get_where('stores', array('kode' => $code))->row_array();
	}

	/** Angka (koordinat) dibandingkan sebagai angka: DECIMAL dari database berekor nol */
	protected function _differs(array $store, array $data)
	{
		foreach ($data as $key => $value){
			$same = is_numeric($value) && is_numeric($store[$key])
				? abs($value - $store[$key]) < 0.0000001
				: (string) $value === (string) $store[$key];
			if ( ! $same) return TRUE;
		}
		return FALSE;
	}

	protected function _city_id($name, array &$sum)
	{
		$key = mb_strtolower($name, 'UTF-8');
		if (isset($this->cities[$key])) return $this->cities[$key];
		$id = (int) $this->db->select('id')->get_where('cities', array('nama_kota' => $name))->row('id');   // collation tanpa beda huruf
		if ( ! $id){
			$id = $this->_create_city($name);
			$sum['kota_baru'][] = mb_convert_case($name, MB_CASE_TITLE, 'UTF-8');
		}
		return $this->cities[$key] = $id;
	}

	/** Kode kota: 3 huruf awal nama, ditambah angka bila sudah dipakai */
	protected function _create_city($name)
	{
		$base = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $name), 0, 3)) ?: 'KOT';
		for ($kode = $base, $n = 2; $this->db->where('kode_kota', $kode)->count_all_results('cities'); $n++) $kode = $base.$n;
		$this->db->insert('cities', array('nama_kota' => mb_convert_case($name, MB_CASE_TITLE, 'UTF-8'), 'kode_kota' => $kode));
		return (int) $this->db->insert_id();
	}

	protected function _default_retailer()
	{
		$id = (int) $this->db->select('id')->get_where('retailers', array('nama_retailer' => self::RETAILER_DEFAULT))->row('id');
		if ($id) return $id;
		$this->db->insert('retailers', array('nama_retailer' => self::RETAILER_DEFAULT, 'status_aktif' => 1));
		return (int) $this->db->insert_id();
	}

	/** Toko pabrik yang masih Published tetapi tidak ada di jawaban API → ditutup pabrik; ditahan bila separuh atau lebih toko tertaut */
	protected function _deactivate_missing(array $codes, array &$sum)
	{
		if ( ! $codes) return;   // tak satu pun berkode: jangan menonaktifkan apa pun
		$linked  = $this->db->where('kode_pabrik IS NOT NULL', NULL, FALSE)->count_all_results('stores');
		$missing = $this->db->where('kode_pabrik IS NOT NULL', NULL, FALSE)->where('aktif_pabrik', 1)
			->where_not_in('kode_pabrik', $codes)->get('stores')->result_array();
		if ($missing && count($missing) * 2 >= $linked){
			$sum['ditahan'] = count($missing);
			return;
		}
		foreach ($missing as $store) $this->db->where('id', (int) $store['id'])->update('stores', array('aktif_pabrik' => 0));
		$sum['dinonaktifkan'] = count($missing);
	}

	/** @param array $run jenis, mulai, status, ringkasan */
	protected function _record(array $run)
	{
		$run['ringkasan'] = mb_substr((string) $run['ringkasan'], 0, 500);
		$this->db->insert('ufi_sync_runs', $run + array('selesai' => date('Y-m-d H:i:s')));
	}
}

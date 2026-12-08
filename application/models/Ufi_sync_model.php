<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Sinkron data pabrik (API United Farmatic, libraries/Ufi_api.php) ke Prima Field — keputusan pengguna 2 Des 2026:
 * pabrik selalu menang. Dijalankan Cron per jam (`php index.php cron ufi`) dan tombol "Sinkron sekarang" di Pengaturan.
 * Setiap jenis tercatat di ufi_sync_runs (berhasil / gagal + ringkasan).
 *
 * Tiap jenis = satu class yang menerapkan Ufi_feed (endpoint, isi permintaan, sinkron, ringkasan) — FEEDS. Menambah jenis baru
 * (mis. produk) cukup membuat class Ufi_feed baru & mendaftarkannya di FEEDS (refactor Tahap 1, 8 Des 2026):
 * toko → Ufi_store_model, karyawan → Ufi_employee_model, absensi → Ufi_absensi_model, jadwal → Ufi_jadwal_model.
 *
 * @property Ufi_api            $ufi_api
 * @property Ufi_store_model    $ufi_store_model
 * @property Ufi_employee_model $ufi_employee_model
 * @property Ufi_absensi_model  $ufi_absensi_model
 * @property Ufi_jadwal_model   $ufi_jadwal_model
 */
class Ufi_sync_model extends MY_Model {

	/** Jenis yang sudah aktif disinkronkan (urutan jalan) => model Ufi_feed-nya; jenis lain di JENIS menyusul */
	const FEEDS = array('toko' => 'ufi_store_model', 'karyawan' => 'ufi_employee_model', 'absensi' => 'ufi_absensi_model',
		'jadwal' => 'ufi_jadwal_model');
	const JENIS = array('toko' => 'Toko', 'karyawan' => 'Karyawan', 'absensi' => 'Absensi', 'jadwal' => 'Jadwal', 'produk' => 'Produk');

	/**
	 * Ambil dari API lalu sinkronkan satu jenis; selalu tercatat di ufi_sync_runs, galat dilempar ulang.
	 * @return string ringkasan untuk log / pesan Admin
	 */
	public function run($jenis)
	{
		$feed  = $this->_feed($jenis);
		$mulai = date('Y-m-d H:i:s');
		try{
			$text = $feed->summary($feed->sync($this->_api()->fetch($feed->endpoint(), $feed->request_body())));
			$this->_record(array('jenis' => $jenis, 'mulai' => $mulai, 'status' => 'berhasil', 'ringkasan' => $text));
			return $text;
		}
		catch (Throwable $e){
			$this->_record(array('jenis' => $jenis, 'mulai' => $mulai, 'status' => 'gagal', 'ringkasan' => $e->getMessage()));
			throw $e;
		}
	}

	/** @return array jenis => baris terakhir ufi_sync_runs (mulai, selesai, status, ringkasan) */
	public function last_runs()
	{
		$latest = 'SELECT jenis, MAX(id) AS id FROM ufi_sync_runs GROUP BY jenis';
		$rows   = $this->db->query('SELECT r.* FROM ufi_sync_runs r JOIN ('.$latest.') t ON t.id = r.id')->result_array();
		return array_column($rows, NULL, 'jenis');
	}

	/** @return string[] jenis yang aktif, urutan jalan (Cron, Pengaturan) */
	public static function active()
	{
		return array_keys(self::FEEDS);
	}

	/** @return Ufi_feed model jenis itu; InvalidArgumentException bila jenis belum aktif */
	protected function _feed($jenis)
	{
		if ( ! isset(self::FEEDS[$jenis])) throw new InvalidArgumentException('Jenis sinkron tidak dikenal: '.$jenis);
		$this->load->model(self::FEEDS[$jenis]);
		$feed = $this->{self::FEEDS[$jenis]};
		if ( ! $feed instanceof Ufi_feed) throw new LogicException(get_class($feed).' belum menerapkan Ufi_feed.');
		return $feed;
	}

	/** @return Ufi_api */
	protected function _api()
	{
		$this->load->library('ufi_api', $this->config->item('ufi_api') ?: array());
		return $this->ufi_api;
	}

	/** @param array $run jenis, mulai, status, ringkasan */
	protected function _record(array $run)
	{
		$run['ringkasan'] = mb_substr((string) $run['ringkasan'], 0, 500);
		$this->db->insert('ufi_sync_runs', $run + array('selesai' => date('Y-m-d H:i:s')));
	}
}

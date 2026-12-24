<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Hari kerja BA (tabel visits): "BA bertugas di toko X pada tanggal Y". Jadwal & absensi ada di aplikasi lain
 * (migrasi 030) — BA memilih toko di form, baris dibuat otomatis saat LogBook pertama hari itu di toko tersebut.
 * Toko aktif BA = toko hari ini (Daily_store_model, dipilih sekali per hari; ganti lewat ?toko= di dashboard/LogBook/Stok/Analisis),
 * cadangan toko LogBook terakhirnya.
 * @property Master_model      $master_model
 * @property Daily_store_model $daily_store_model
 */
class Visit_model extends MY_Model {

	/** @return array id => toko aktif yang ditugaskan ke BA (Penugasan BA, migrasi 066) */
	public function ba_stores(array $ba)
	{
		$this->load->model('master_model');
		return $this->master_model->stores_of_ba($ba['id']);
	}

	/**
	 * Toko pilihan BA: ?toko= bila termasuk tokonya (lalu diingat sebagai toko aktif), selain itu toko aktifnya, lalu toko pertama.
	 * @return array stores, store (NULL bila kota BA belum punya toko aktif)
	 */
	public function store_choice(array $ba, $requested)
	{
		$stores = $this->ba_stores($ba);
		$id     = (int) $requested;
		if (isset($stores[$id])) $this->remember_store($ba['id'], $id);
		else $id = $this->active_store_id($ba['id']);
		if ( ! isset($stores[$id])) $id = (int) key($stores);
		return array('stores' => $stores, 'store' => isset($stores[$id]) ? $stores[$id] : NULL);
	}

	/** Toko aktif BA: toko hari ini, atau toko tempat ia terakhir mencatat LogBook */
	public function active_store_id($ba_id)
	{
		$this->load->model('daily_store_model');
		return $this->daily_store_model->today_id($ba_id) ?: $this->last_store_id($ba_id);
	}

	/** Toko yang dipilih/dipakai BA menjadi toko hari ininya (pemanggil sudah memastikan tokonya valid) */
	public function remember_store($ba_id, $store_id)
	{
		$this->load->model('daily_store_model');
		$this->daily_store_model->set($ba_id, $store_id);
	}

	public function last_store_id($ba_id)
	{
		return (int) $this->db->select('store_id')->where('ba_id', (int) $ba_id)->order_by('tanggal DESC, id DESC')->limit(1)->get('visits')->row('store_id');
	}

	/** @return array ba_id => toko (nama, dipisah koma), logbook (jumlah), terakhir (jam LogBook terakhir) — hanya BA yang mencatat hari ini */
	public function today_activity(array $ba_ids)
	{
		if ( ! $ba_ids) return array();
		$rows = $this->db->select("v.ba_id, GROUP_CONCAT(DISTINCT s.nama_toko ORDER BY s.nama_toko SEPARATOR ', ') AS toko, COUNT(l.id) AS logbook, MAX(l.jam_kunjungan) AS terakhir", FALSE)
			->from('visits v')->join('stores s', 's.id = v.store_id')->join('logbooks l', 'l.visit_id = v.id')
			->where('v.tanggal', date('Y-m-d'))->where_in('v.ba_id', array_map('intval', $ba_ids))->group_by('v.ba_id')->get()->result_array();
		return array_column($rows, NULL, 'ba_id');
	}

	/** Hari kerja BA di toko ini hari ini (dibuat bila belum ada); toko harus aktif & sekota dengan BA */
	/**
	 * @param string|NULL $tanggal tanggal kunjungan Y-m-d (divalidasi controller: hari ini s.d. Logbook_model::BACKDATE_DAYS lalu);
	 *                            NULL = hari ini
	 */
	public function open_day(array $ba, $store_id, $tanggal = NULL)
	{
		if ( ! isset($this->ba_stores($ba)[(int) $store_id])){
			throw new Domain_exception('Pilih toko tempat kamu bertugas (toko aktif di kotamu).', array('store_id' => 'Pilih toko yang valid.'));
		}
		$key = array('ba_id' => (int) $ba['id'], 'store_id' => (int) $store_id, 'tanggal' => $tanggal ?: date('Y-m-d'));
		$this->_insert_ignore('visits', $key);
		$this->remember_store($ba['id'], $store_id);
		return $this->db->get_where('visits', $key)->row_array();
	}
}

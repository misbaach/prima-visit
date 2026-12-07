<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Toko hari ini BA (tabel daily_stores, migrasi 040): dipilih saat pertama membuka aplikasi tiap hari
 * (Session_guard::require_today_store → halaman toko-hari-ini), lalu dipakai otomatis di LogBook, Stok, Permohonan &
 * Analisis Kulit. Berganti hari = harus memilih lagi; boleh ganti toko di tengah hari. Team Leader tidak memilih toko:
 * posisinya dari Kunjungan TL (Tl_visit_model::today_store_id / today_overview).
 * @property Master_model $master_model
 */
class Daily_store_model extends MY_Model {

	const ROLES = array('ba');

	/** @var array user_id => pilihan hari ini (cache per permintaan) */
	protected $today = array();

	public static function applies_to(array $user)
	{
		return in_array($user['role'], self::ROLES, TRUE);
	}

	/** @return array id => toko aktif di kota-kota tugas BA (BA bisa memegang beberapa kota, migrasi 065) */
	public function stores_for(array $user)
	{
		$this->load->model('master_model');
		$cities = User_model::cities_of($user);
		return $cities ? $this->master_model->stores(TRUE, $cities) : array();
	}

	/** @return array|NULL store_id, dipilih_pada, nama_toko, nama_kota — NULL bila belum memilih hari ini (atau tokonya dinonaktifkan) */
	public function today($user_id)
	{
		$id = (int) $user_id;
		if ( ! array_key_exists($id, $this->today)){
			$this->today[$id] = $this->db->select('d.store_id, d.dipilih_pada, s.nama_toko, c.nama_kota')->from('daily_stores d')
				->join('stores s', 's.id = d.store_id AND s.status_aktif = 1')->join('cities c', 'c.id = s.kota_id')
				->where(array('d.user_id' => $id, 'd.tanggal' => date('Y-m-d')))->get()->row_array();
		}
		return $this->today[$id];
	}

	public function today_id($user_id)
	{
		$row = $this->today($user_id);
		return $row ? (int) $row['store_id'] : 0;
	}

	/** Pilihan dari halaman toko-hari-ini: harus toko aktif di kota tugasnya */
	public function choose(array $user, $store_id)
	{
		if ( ! isset($this->stores_for($user)[(int) $store_id])){
			throw new Domain_exception('Pilih toko tempatmu bertugas hari ini.', array('store_id' => 'Pilih toko yang valid.'));
		}
		$this->set($user['id'], $store_id);
		return $this->today($user['id']);
	}

	/** Catat toko hari ini (pemanggil sudah memastikan tokonya valid); jam pilih hanya berubah bila tokonya berganti */
	public function set($user_id, $store_id)
	{
		$row = array('user_id' => (int) $user_id, 'tanggal' => date('Y-m-d'), 'store_id' => (int) $store_id, 'dipilih_pada' => date('Y-m-d H:i:s'));
		$this->db->query($this->db->insert_string('daily_stores', $row)
			.' ON DUPLICATE KEY UPDATE dipilih_pada = IF(store_id = VALUES(store_id), dipilih_pada, VALUES(dipilih_pada)), store_id = VALUES(store_id)');
		unset($this->today[(int) $user_id]);
	}

	/** Saran pilihan di halaman toko-hari-ini: toko yang terakhir dipilih (kemarin dst.) */
	public function last_id($user_id)
	{
		return (int) $this->db->select('store_id')->where('user_id', (int) $user_id)->order_by('tanggal', 'DESC')->limit(1)->get('daily_stores')->row('store_id');
	}

	/** @return array user_id => toko, jam (HH:MM pilihan terakhir) — posisi BA hari ini untuk dashboard atasan */
	public function positions(array $user_ids)
	{
		if ( ! $user_ids) return array();
		$this->db->select("d.user_id, s.nama_toko AS toko, DATE_FORMAT(d.dipilih_pada, '%H:%i') AS jam", FALSE)->from('daily_stores d')->join('stores s', 's.id = d.store_id');
		$rows = $this->_where_ids('d.user_id', $user_ids)->where('d.tanggal', date('Y-m-d'))->get()->result_array();
		return array_column($rows, NULL, 'user_id');
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Pengaturan aplikasi yang diubah Admin (tabel app_settings, migrasi 045) — halaman Pengaturan.
 * DISTRIBUTOR_EMAIL: tujuan surat Produk Jual bila kota belum punya email distributor sendiri (kini Saka Jaya untuk semua kota).
 * WAREHOUSE_EMAIL: tujuan surat Tester & Sample (pabrik / gudang). Isi boleh beberapa alamat dipisah koma.
 */
class Setting_model extends MY_Model {

	const DISTRIBUTOR_EMAIL = 'email_distributor_bawaan';
	const WAREHOUSE_EMAIL   = 'email_gudang';
	const KEYS = array(self::DISTRIBUTOR_EMAIL, self::WAREHOUSE_EMAIL);
	/** Waktu Cron::harian terakhir selesai (diisi sistem, bukan diubah Admin) */
	const DAILY_RUN = 'cron_harian_terakhir';
	/** Tugas harian dianggap terlambat setelah sekian hari tidak berjalan (notifikasi Admin) */
	const DAILY_LATE_DAYS = 2;

	/** @var array kunci => nilai (dibaca sekali per permintaan) */
	protected $cache = NULL;

	public function get($key)
	{
		$all = $this->all();
		return isset($all[$key]) ? $all[$key] : NULL;
	}

	/** @return array kunci => nilai untuk semua KEYS (kosong = '') */
	public function all()
	{
		if ($this->cache === NULL){
			$rows = $this->db->where_in('kunci', self::KEYS)->get('app_settings')->result_array();
			$this->cache = array_merge(array_fill_keys(self::KEYS, ''), array_column($rows, 'nilai', 'kunci'));
		}
		return $this->cache;
	}

	/** @return array baris terakhir diubah: waktu + nama pengubah per kunci */
	public function changes()
	{
		return array_column($this->db->select('s.kunci, s.diperbarui_pada, u.nama_lengkap')->from('app_settings s')->join('users u', 'u.id = s.diperbarui_oleh', 'left')
			->get()->result_array(), NULL, 'kunci');
	}

	public function mark_daily_run()
	{
		$this->set_system(self::DAILY_RUN, date('Y-m-d H:i:s'));
	}

	/** @return string|NULL waktu tugas harian terakhir selesai */
	public function last_daily_run()
	{
		return $this->system(self::DAILY_RUN);
	}

	/** @return string|NULL nilai yang diisi sistem (bukan diubah Admin), mis. waktu Cron harian & email kesehatan terakhir */
	public function system($key)
	{
		$value = $this->db->select('nilai')->where('kunci', $key)->get('app_settings')->row('nilai');
		return $value ?: NULL;
	}

	public function set_system($key, $value)
	{
		$row = array('kunci' => $key, 'nilai' => $value, 'diperbarui_oleh' => NULL, 'diperbarui_pada' => date('Y-m-d H:i:s'));
		$this->db->replace('app_settings', $row);
	}

	/** Belum pernah berjalan, atau terakhir berjalan ≥ DAILY_LATE_DAYS hari lalu */
	public function daily_run_late()
	{
		$last = $this->last_daily_run();
		return ! $last || strtotime($last) < strtotime('-'.self::DAILY_LATE_DAYS.' days');
	}

	/** Simpan daftar email (dipisah koma); alamat tidak sah → Domain_exception per kolom */
	public function save_emails(array $input, $user_id)
	{
		$clean = array();
		foreach (self::KEYS as $key) $clean[$key] = $this->_emails(isset($input[$key]) ? $input[$key] : '', $key);
		foreach ($clean as $key => $value) $this->db->replace('app_settings', array('kunci' => $key, 'nilai' => $value, 'diperbarui_oleh' => (int) $user_id, 'diperbarui_pada' => date('Y-m-d H:i:s')));
		$this->cache = NULL;
	}

	protected function _emails($raw, $key)
	{
		$list = array_values(array_filter(preg_split('/[\s,;]+/', strtolower(trim((string) $raw)))));
		$bad  = array_filter($list, function ($e) { return ! filter_var($e, FILTER_VALIDATE_EMAIL); });
		if ($bad) throw new Domain_exception('Alamat email tidak sah: '.implode(', ', $bad).'.', array($key => 'Alamat email tidak sah: '.implode(', ', $bad).'.'));
		return implode(', ', array_unique($list));
	}
}

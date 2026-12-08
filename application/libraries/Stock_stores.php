<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Toko yang boleh dibuka di halaman stok (Stok, Stok_massal, Rekap_stok) & toko yang sedang dipilih — dipisah dari controller
 * Stok (refactor Tahap 2, 8 Des 2026). BA: toko aktif yang ditugaskan kepadanya (Daily_store_model, migrasi 066);
 * peran lain: toko aktif dalam wilayahnya (Master_model::stores mengikuti MY_Model::$wilayah).
 * Dimuat dengan akun yang login: $this->load->library('stock_stores', array('user' => $this->user)).
 */
class Stock_stores {

	/** @var MY_Controller */
	protected $CI;

	/** @var array akun yang login (id, role, kota) */
	protected $user;

	/** @var array|NULL id => toko, dihitung sekali per permintaan */
	protected $allowed;

	public function __construct(array $params = array())
	{
		$this->CI   =& get_instance();
		$this->user = $params['user'];
		$this->CI->load->model(array('master_model', 'visit_model'));
	}

	/** @return array id => toko */
	public function allowed()
	{
		if ($this->allowed !== NULL) return $this->allowed;
		if ($this->user['role'] !== Role::BA) return $this->allowed = $this->CI->master_model->stores(TRUE);
		$this->CI->load->model('daily_store_model');
		return $this->allowed = $this->CI->daily_store_model->stores_for($this->user);
	}

	public function has($store_id)
	{
		return isset($this->allowed()[(int) $store_id]);
	}

	/**
	 * Toko terpilih dari ?toko=. BA: toko yang dipilih diingat sebagai toko hari ininya; bila tidak valid, toko aktifnya.
	 * TL tanpa pilihan yang valid: toko Kunjungan TL hari ini. Selebihnya toko pertama.
	 * @return int id toko (0 bila tidak ada toko sama sekali)
	 */
	public function selected($requested)
	{
		$stores = $this->allowed();
		$id     = (int) $requested;
		if ($this->user['role'] === Role::BA) $id = $this->_ba_store($stores, $id);
		elseif ( ! isset($stores[$id]) && $this->user['role'] === Role::TL) $id = $this->_tl_visit_store();
		return isset($stores[$id]) ? (int) $id : (int) key($stores);
	}

	protected function _ba_store(array $stores, $id)
	{
		if ( ! isset($stores[$id])) return $this->CI->visit_model->active_store_id($this->user['id']);
		$this->CI->visit_model->remember_store($this->user['id'], $id);
		return $id;
	}

	protected function _tl_visit_store()
	{
		$this->CI->load->model('tl_visit_model');
		return $this->CI->tl_visit_model->today_store_id($this->user['id']);
	}
}

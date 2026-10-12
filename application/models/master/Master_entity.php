<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Satu jenis data master (kota, retailer, toko, produk, BA) untuk halaman CRUD generik (views/master/crud.php).
 * Turunan menentukan kolom tabel, field form, baris, cara simpan & ekspor — controller Master memperlakukan
 * semua jenis dengan cara yang sama (tanpa switch per jenis).
 *
 * @property Master_model $master_model
 */
abstract class Master_entity extends MY_Model {

	/** Segmen URL (master/<KEY>), permission, dan key menu */
	const KEY        = '';
	const PERMISSION = '';
	const MENU       = '';

	/** Tabel database (hapus & cek keberadaan) */
	const TABLE = '';

	public function __construct()
	{
		parent::__construct();
		$this->load->model('master_model');
	}

	/**
	 * Judul, subjudul, kolom, filter, kartu angka, dsb. (tanpa field & baris).
	 *
	 * @param array|NULL $region wilayah pengguna (MY_Controller::$region + jumlah toko aktif), NULL = semua wilayah
	 */
	abstract protected function _page($region);

	/** @return array field form tambah/ubah (name, label, type, rules, ...) */
	abstract public function fields();

	/** @return array baris tabel: id, cells, filters, fill (isian form ubah), name, [lock] */
	abstract public function rows($region);

	/** Pemeriksaan lanjutan (unik, relasi, wilayah) lalu simpan — Domain_exception bila ditolak */
	abstract public function save($id, array $input);

	/** @return array array(nama file, header, baris) */
	abstract public function export($region);

	/** Konfigurasi lengkap untuk views/master/crud.php */
	public function page($region)
	{
		$defaults = array('filters' => array(), 'stats' => array(), 'wide' => FALSE, 'note' => NULL, 'key' => static::KEY, 'menu' => static::MENU);
		return array_merge($defaults, $this->_page($region), array('fields' => $this->fields(), 'rows' => $this->rows($region)));
	}

	/** Aturan form_validation dari field (switch tidak divalidasi; field khusus tambah dilewati saat ubah) */
	public function rules($id)
	{
		$rules = array();
		foreach ($this->fields() as $field)
		{
			if ($field['type'] === 'switch' || ( ! empty($field['create_only']) && $id)) continue;
			$rules[$field['name']] = array($field['label'], $field['rules']);
		}
		return $rules;
	}

	/** Data yang diubah harus masih ada (diperiksa sebelum validasi form) */
	public function ensure_exists($id)
	{
		if ($id && ! $this->master_model->exists(static::TABLE, $id)) throw new Domain_exception('Data tidak ditemukan.', array(), array(), 404);
	}

	/** Hapus bila tidak dipakai data lain; @return string pesan sukses */
	public function delete($id)
	{
		if ( ! $this->master_model->exists(static::TABLE, $id)) throw new Domain_exception('Data tidak ditemukan.', array(), array(), 404);
		$blocker = $this->master_model->delete_blocker(static::TABLE, $id);
		if ($blocker) throw new Domain_exception($blocker, array(), array(), 409);
		$this->master_model->delete(static::TABLE, $id);
		return 'Data dihapus.';
	}

	/** @param array $field kolom => nilai yang tidak boleh sama dengan baris lain */
	protected function _ensure_unique(array $field, $id, $message)
	{
		if ($this->master_model->is_taken(static::TABLE, $field, $id)) throw new Domain_exception($message, array(key($field) => $message));
	}

	protected function _status_label($active)
	{
		return $active ? 'Aktif' : 'Nonaktif';
	}

	/** Filter status yang sama di semua halaman master */
	protected function _status_filter()
	{
		return array('key' => 'status', 'label' => 'Semua status', 'options' => array('Aktif', 'Nonaktif'));
	}

	/** Filter kota (nama kota di wilayah pengguna) */
	protected function _city_filter()
	{
		return array('key' => 'kota', 'label' => 'Semua kota', 'options' => array_column($this->master_model->cities(), 'nama_kota'));
	}
}

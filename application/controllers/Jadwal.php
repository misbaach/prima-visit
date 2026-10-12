<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Jadwal tim mingguan (TL / Admin), jadwal manual, rotasi otomatis, dan hari libur.
 *
 * @property Schedule_model $schedule_model
 * @property Holiday_model  $holiday_model
 * @property Master_model   $master_model
 */
class Jadwal extends MY_Controller {

	const SLOT_RULES = array(
		'ba_id'    => array('Beauty Advisor', 'required|is_natural_no_zero'),
		'store_id' => array('Toko', 'required|is_natural_no_zero'),
		'tanggal'  => array('Tanggal', 'required|regex_match[/^\d{4}-\d{2}-\d{2}$/]'),
	);

	const ROTATION_RULES = array(
		'dari'   => array('Tanggal awal', 'required|regex_match[/^\d{4}-\d{2}-\d{2}$/]'),
		'sampai' => array('Tanggal akhir', 'required|regex_match[/^\d{4}-\d{2}-\d{2}$/]'),
		'pola'   => array('Pola rotasi', 'required|in_list[1,2,7]'),
	);

	const HOLIDAY_RULES = array(
		'tanggal'    => array('Tanggal', 'required|regex_match[/^\d{4}-\d{2}-\d{2}$/]'),
		'keterangan' => array('Keterangan', 'trim|required|max_length[150]'),
		'kota_id'    => array('Wilayah', 'is_natural'),
	);

	/** Minggu yang bisa dilihat: 12 minggu ke belakang / ke depan */
	const MAX_WEEK_OFFSET = 12;

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('schedule_model', 'holiday_model', 'master_model'));
	}

	public function index()
	{
		$this->require_perm('jadwal.view');
		$offset   = max(-self::MAX_WEEK_OFFSET, min(self::MAX_WEEK_OFFSET, (int) $this->input->get('minggu')));
		$kota     = $this->_region_city((int) $this->input->get('kota'));
		$week     = $this->schedule_model->week_grid($offset, $kota ?: NULL);
		$holidays = $this->holiday_model->upcoming(date('Y-m-d'), date('Y-m-d', strtotime('+365 days')));
		$this->render('jadwal/index', array_merge($this->_week_data($week, $offset, $holidays), $this->_form_options($kota)), array('title' => 'Jadwal Tim', 'active' => 'jadwal'));
	}

	/** POST id (kosong = jadwal baru), ba_id, store_id, tanggal */
	public function simpan()
	{
		$this->require_perm('jadwal.manage');
		$this->require_post();
		if ( ! $this->validate(self::SLOT_RULES)) return;
		$slot = $this->input->post(array('ba_id', 'store_id', 'tanggal'));
		$id   = (int) $this->input->post('id');
		$id ? $this->schedule_model->update($id, $slot, $this->user['id']) : $this->schedule_model->save_manual($slot, $this->user['id']);
		$this->json_ok($id ? 'Perubahan jadwal disimpan.' : 'Jadwal disimpan.', array('reload' => TRUE));
	}

	public function batal($id = 0)
	{
		$this->require_perm('jadwal.manage');
		$this->require_post();
		$this->schedule_model->cancel($id, $this->user['id']);
		$this->json_ok('Jadwal dibatalkan.', array('reload' => TRUE));
	}

	public function rotasi()
	{
		$this->require_perm('jadwal.manage');
		$this->require_post();
		if ( ! $this->validate(self::ROTATION_RULES)) return;
		$result = $this->schedule_model->rotate($this->_rotation_plan(), $this->user['id']);
		$this->json_ok(sprintf('Rotasi dibuat: %d jadwal baru, %d diperbarui, %d dilewati.', $result['created'], $result['updated'], $result['skipped']), array('reload' => TRUE));
	}

	public function libur_tambah()
	{
		$this->require_perm('jadwal.holiday');
		$this->require_post();
		if ( ! $this->validate(self::HOLIDAY_RULES)) return;
		$this->holiday_model->add(array('tanggal' => $this->input->post('tanggal'), 'keterangan' => $this->input->post('keterangan'), 'kota_id' => $this->_holiday_city() ?: NULL));
		$this->json_ok('Hari libur ditambahkan.', array('reload' => TRUE));
	}

	public function libur_hapus($id = 0)
	{
		$this->require_perm('jadwal.holiday');
		$this->require_post();
		$this->holiday_model->delete($id);
		$this->json_ok('Hari libur dihapus.', array('reload' => TRUE));
	}

	/* ------------------------------------------------------------------
	 * Halaman
	 * ------------------------------------------------------------------ */

	protected function _week_data(array $week, $offset, array $holidays)
	{
		return array(
			'days'              => $week['days'],
			'offset'            => $offset,
			'grid'              => $week['grid'],
			'holidays'          => $week['holidays'],
			'hol_dates'         => $this->holiday_model->dates_by_city($holidays),
			'upcoming_holidays' => $holidays,
			'wilayah'           => $this->region,
		);
	}

	/** Pilihan form jadwal / rotasi / libur dan hak aksi */
	protected function _form_options($kota)
	{
		return array(
			'bas'         => $this->user_model->bas(TRUE),
			'stores'      => $this->master_model->stores(TRUE),
			'cities'      => $this->master_model->cities(),
			'kota'        => $kota,
			'can_manage'  => $this->can('jadwal.manage'),
			'can_holiday' => $this->can('jadwal.holiday'),
			'open_rotasi' => (bool) $this->input->get('rotasi'),
		);
	}

	/** Wilayah satu kota (TL): kota itu. Wilayah provinsi: kota pilihan bila termasuk wilayahnya. Tanpa wilayah: kota pilihan. */
	protected function _region_city($kota)
	{
		if ( ! $this->region) return $kota;
		return $this->region['kota_id'] ?: (in_array($kota, $this->region['kota_ids'], TRUE) ? $kota : 0);
	}

	/* ------------------------------------------------------------------
	 * Input
	 * ------------------------------------------------------------------ */

	protected function _rotation_plan()
	{
		return array(
			'dari'         => $this->input->post('dari'),
			'sampai'       => $this->input->post('sampai'),
			'ba_ids'       => (array) $this->input->post('ba'),
			'setiap'       => max(1, (int) $this->input->post('pola')),
			'lewati_libur' => (bool) $this->input->post('lewati_libur'),
			'timpa'        => (bool) $this->input->post('timpa'),
		);
	}

	/** Kota hari libur baru; 0 = libur nasional (hanya pengguna tanpa batas wilayah) */
	protected function _holiday_city()
	{
		$kota_id = $this->_region_city((int) $this->input->post('kota_id'));
		if ($this->region && ! $kota_id) throw $this->_missing_holiday_city();
		if ( ! $this->region && $kota_id && ! $this->master_model->exists('cities', $kota_id))
		{
			throw new Domain_exception('Kota tidak ditemukan.', array('kota_id' => 'Kota tidak ditemukan.'));
		}
		return $kota_id;
	}

	/** Admin Wilayah wajib memilih kota di provinsinya; akun berwilayah tanpa kota sama sekali harus diatur Admin */
	protected function _missing_holiday_city()
	{
		if ($this->region['provinsi'] && $this->region['kota_ids'])
		{
			return new Domain_exception('Pilih kota tempat hari libur ini berlaku.', array('kota_id' => 'Pilih kota di wilayah Anda.'));
		}
		return new Domain_exception('Akun Anda belum punya wilayah (kota tugas / provinsi). Hubungi Admin.');
	}
}

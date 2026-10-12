<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__.'/Regional_master_entity.php';

/**
 * Beauty Advisor (akun login role BA). Kota BA menentukan toko yang bisa dijadwalkan.
 * TL / Admin Wilayah hanya mengelola BA di wilayahnya.
 *
 * @property User_model       $user_model
 * @property Permission_model $permission_model
 */
class Ba_entity extends Regional_master_entity {

	const KEY        = 'ba';
	const PERMISSION = 'master.ba';
	const MENU       = 'm_ba';
	const TABLE      = 'users';

	const COLUMNS = array(
		array('key' => 'nama',      'label' => 'Nama', 'type' => 'person', 'sub' => 'email'),
		array('key' => 'hp',        'label' => 'No. HP', 'type' => 'text'),
		array('key' => 'kota',      'label' => 'Kota', 'type' => 'text'),
		array('key' => 'kunjungan', 'label' => 'Kunjungan bulan ini', 'type' => 'number'),
		array('key' => 'status',    'label' => 'Status', 'type' => 'status'),
	);

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('user_model', 'permission_model'));
	}

	protected function _page($region)
	{
		return array(
			'title'    => 'Beauty Advisor',
			'entity'   => 'Beauty Advisor',
			'subtitle' => 'Daftar Beauty Advisor yang bertugas. Kota BA menentukan toko yang bisa dijadwalkan.',
			'columns'  => self::COLUMNS,
			'filters'  => array($this->_city_filter(), $this->_status_filter()),
			'note'     => 'BA otomatis mendapat akun login dengan role Beauty Advisor. Bagikan kata sandi awal secara pribadi; BA dapat menggantinya sendiri.',
		);
	}

	public function fields()
	{
		return array(
			array('name' => 'nama_lengkap', 'label' => 'Nama lengkap', 'type' => 'text', 'required' => TRUE, 'col' => 'full', 'rules' => 'trim|required|max_length[100]'),
			array('name' => 'email', 'label' => 'Email (untuk login)', 'type' => 'email', 'required' => TRUE, 'rules' => 'trim|required|valid_email|max_length[150]'),
			array('name' => 'no_hp', 'label' => 'No. HP', 'type' => 'tel', 'rules' => 'trim|max_length[25]|regex_match[/^[0-9+\-\s]*$/]'),
			array('name' => 'kota_id', 'label' => 'Kota tugas', 'type' => 'select', 'required' => TRUE, 'options' => array_column($this->master_model->cities(), 'nama_kota', 'id'), 'rules' => 'required|is_natural_no_zero'),
			array('name' => 'password', 'label' => 'Kata sandi awal', 'type' => 'text', 'required' => TRUE, 'create_only' => TRUE, 'generate' => TRUE, 'col' => 'full', 'help' => 'Minimal 8 karakter. Klik "Buat acak" lalu berikan ke BA; BA dapat menggantinya sendiri.', 'rules' => 'required|min_length[8]|max_length[72]'),
			array('name' => 'status_aktif', 'label' => 'BA aktif', 'type' => 'switch', 'help' => 'BA nonaktif tidak bisa login dan tidak dijadwalkan.'),
		);
	}

	public function rows($region)
	{
		$visits = $this->_visits_this_month();
		return array_values(array_map(function ($u) use ($visits) { return $this->_row($u, isset($visits[$u['id']]) ? $visits[$u['id']] : 0); }, $this->user_model->bas()));
	}

	protected function _row(array $u, $visits)
	{
		$status = $this->_status_label($u['status_aktif']);
		return array(
			'id'      => $u['id'],
			'cells'   => array('nama' => $u['nama_lengkap'], 'email' => $u['email'], 'hp' => $u['no_hp'] ?: '-', 'kota' => $u['kota'] ?: '-', 'kunjungan' => $visits, 'status' => $status),
			'filters' => array('kota' => $u['kota'] ?: '-', 'status' => $status),
			'fill'    => array('id' => $u['id'], 'nama_lengkap' => $u['nama_lengkap'], 'email' => $u['email'], 'no_hp' => $u['no_hp'], 'kota_id' => $u['kota_id'], 'status_aktif' => $u['status_aktif']),
			'name'    => $u['nama_lengkap'],
		);
	}

	/** @return array ba_id => jumlah kunjungan sejak awal bulan */
	protected function _visits_this_month()
	{
		$rows = $this->db->select('ba_id, COUNT(*) n')->where('tanggal >=', date('Y-m-01'))->group_by('ba_id')->get('visits')->result_array();
		return array_map('intval', array_column($rows, 'n', 'ba_id'));
	}

	/** BA lama dicek setelah validasi form (bukan di ensure_exists) agar urutan pesan sama dengan pemeriksaan wilayah */
	public function ensure_exists($id)
	{
	}

	public function save($id, array $input)
	{
		$this->_ensure_in_region($id, $input['kota_id']);
		if ($id) $this->_existing_ba($id);
		if ($this->user_model->email_taken($input['email'], $id)) throw new Domain_exception('Email sudah dipakai akun lain.', array('email' => 'Email sudah dipakai akun lain.'));
		if ( ! $this->master_model->exists('cities', $input['kota_id'])) throw new Domain_exception('Kota tidak ditemukan.', array('kota_id' => 'Kota tidak ditemukan.'));
		$this->user_model->save($id, array('role_id' => $this->permission_model->roles()['ba']['id']) + $input);
	}

	/** BA tanpa riwayat jadwal/kunjungan/surat boleh dihapus; selain itu cukup dinonaktifkan */
	public function delete($id)
	{
		$this->_ensure_visible($id);
		$ba = $this->_existing_ba($id);
		if ($this->user_model->has_history($id)) throw new Domain_exception('BA ini sudah punya riwayat jadwal/kunjungan. Nonaktifkan saja agar riwayat tetap utuh.', array(), array(), 409);
		$this->user_model->delete($id);
		return $ba['nama_lengkap'].' dihapus.';
	}

	protected function _existing_ba($id)
	{
		$ba = $this->user_model->find($id);
		if ( ! $ba || $ba['role'] !== 'ba') throw new Domain_exception('Beauty Advisor tidak ditemukan.', array(), array(), 404);
		return $ba;
	}

	public function export($region)
	{
		$rows = array_map(function ($u) { return array($u['nama_lengkap'], $u['email'], $u['no_hp'], $u['kota'], $this->_status_label($u['status_aktif'])); }, $this->user_model->bas());
		return array('beauty_advisor', array('Nama', 'Email', 'No. HP', 'Kota', 'Status'), array_values($rows));
	}

	protected function _visible($id)
	{
		return isset($this->user_model->bas()[(int) $id]);
	}
}

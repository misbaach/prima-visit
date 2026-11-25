<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__.'/Regional_master_entity.php';

/**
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
		array('key' => 'logbook',   'label' => 'LogBook bulan ini', 'type' => 'number'),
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
			'subtitle' => 'Daftar Beauty Advisor yang bertugas. Kota BA menentukan toko yang bisa dipilihnya saat mengisi LogBook.',
			'columns'  => self::COLUMNS,
			'filters'  => array($this->_city_filter(), $this->_status_filter()),
			'note'     => 'BA otomatis mendapat akun login dengan role Beauty Advisor. Bagikan kata sandi awal secara pribadi; '
				.'BA dapat menggantinya sendiri.',
		);
	}

	public function fields()
	{
		return array(
			array('name' => 'nama_lengkap', 'label' => 'Nama lengkap', 'type' => 'text', 'required' => TRUE,
				'col' => 'full', 'upper' => TRUE, 'rules' => 'trim|required|max_length[100]'),
			array('name' => 'email', 'label' => 'Email (untuk login)', 'type' => 'email', 'required' => TRUE,
				'rules' => 'trim|required|valid_email|max_length[150]'),
			array('name' => 'no_hp', 'label' => 'No. HP', 'type' => 'tel', 'rules' => 'trim|max_length[25]|regex_match[/^[0-9+\-\s]*$/]'),
			array('name' => 'kota_id', 'label' => 'Kota tugas', 'type' => 'select', 'required' => TRUE,
				'options' => array_column($this->master_model->cities(), 'nama_kota', 'id'), 'rules' => 'required|is_natural_no_zero'),
			array('name' => 'password', 'label' => 'Kata sandi awal', 'type' => 'text', 'required' => TRUE,
				'create_only' => TRUE, 'generate' => TRUE, 'col' => 'full',
				'help' => 'Minimal 8 karakter. Klik "Buat acak" lalu berikan ke BA; BA dapat menggantinya sendiri.',
				'rules' => 'required|min_length[8]|max_length[72]'),
			array('name' => 'status_aktif', 'label' => 'BA aktif', 'type' => 'switch', 'help' => 'BA nonaktif tidak bisa login.'),
		);
	}

	public function rows($region)
	{
		$counts = $this->_logbooks_this_month();
		return array_values(array_map(function ($u) use ($counts) {
			return $this->_row($u, isset($counts[$u['id']]) ? $counts[$u['id']] : 0);
		}, $this->user_model->bas()));
	}

	protected function _row(array $u, $logbooks)
	{
		$status = $this->_status_label($u['status_aktif']);
		return array(
			'id'      => $u['id'],
			'cells'   => array('nama' => $u['nama_lengkap'], 'email' => $u['email'], 'hp' => $u['no_hp'] ?: '-',
				'kota' => $u['kota'] ?: '-', 'logbook' => $logbooks, 'status' => $status),
			'filters' => array('kota' => $u['kota'] ?: '-', 'status' => $status),
			'fill'    => array('id' => $u['id'], 'nama_lengkap' => $u['nama_lengkap'], 'email' => $u['email'], 'no_hp' => $u['no_hp'],
				'kota_id' => $u['kota_id'], 'status_aktif' => $u['status_aktif']),
			'name'    => $u['nama_lengkap'],
		);
	}

	/** @return array */
	protected function _logbooks_this_month()
	{
		$rows = $this->db->select('v.ba_id, COUNT(*) n')->from('logbooks l')->join('visits v', 'v.id = l.visit_id')
			->where('v.tanggal >=', date('Y-m-01'))->group_by('v.ba_id')->get()->result_array();
		return array_map('intval', array_column($rows, 'n', 'ba_id'));
	}

	public function ensure_exists($id)
	{
	}

	public function save($id, array $input)
	{
		$this->_ensure_in_region($id, $input['kota_id']);
		if ($id) $this->_existing_ba($id);
		$taken = 'Email sudah dipakai akun lain.';
		if ($this->user_model->email_taken($input['email'], $id)) throw new Domain_exception($taken, array('email' => $taken));
		$no_city = 'Kota tidak ditemukan.';
		if ( ! $this->master_model->exists('cities', $input['kota_id'])) throw new Domain_exception($no_city, array('kota_id' => $no_city));
		$data = array('role_id' => $this->permission_model->roles()['ba']['id']) + $input;
		$this->_transaction(function () use ($id, $data) { return $this->user_model->save_with_password($id, $data); });
	}

	public function delete($id)
	{
		$this->_ensure_visible($id);
		$ba = $this->_existing_ba($id);
		$keep = 'BA ini sudah punya riwayat LogBook/stok/permohonan. Nonaktifkan saja agar riwayat tetap utuh.';
		if ($this->user_model->has_history($id)) throw new Domain_exception($keep, array(), array(), 409);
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
		$rows = array_map(function ($u) {
			return array($u['nama_lengkap'], $u['email'], $u['no_hp'], $u['kota'], $this->_status_label($u['status_aktif']));
		}, $this->user_model->bas());
		return array('beauty_advisor', array('Nama', 'Email', 'No. HP', 'Kota', 'Status'), array_values($rows));
	}

	protected function _visible($id)
	{
		return isset($this->user_model->bas()[(int) $id]);
	}
}

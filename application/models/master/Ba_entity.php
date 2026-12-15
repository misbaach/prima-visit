<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__.'/Regional_master_entity.php';

/**
 * @property User_model       $user_model
 * @property Permission_model $permission_model
 * @property Store_ba_model   $store_ba_model
 */
class Ba_entity extends Regional_master_entity {

	const KEY        = 'ba';
	const PERMISSION = 'master.ba';
	const MENU       = 'm_ba';
	const TABLE      = 'users';

	const COLUMNS = array(
		array('key' => 'nama',      'label' => 'Nama', 'type' => 'person', 'sub' => 'email'),
		array('key' => 'hp',        'label' => 'No. HP', 'type' => 'text', 'more' => TRUE),
		array('key' => 'kota',      'label' => 'Kota', 'type' => 'text'),
		array('key' => 'toko',      'label' => 'Toko ditugaskan', 'type' => 'number', 'more' => TRUE),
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
			'subtitle' => 'Daftar Beauty Advisor yang bertugas. Kota tugas BA (boleh lebih dari satu) menentukan toko pilihannya.',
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
			array('name' => 'kota_ids', 'label' => 'Kota tugas', 'type' => 'checkboxes', 'required' => TRUE, 'col' => 'full',
				'options' => array_column($this->master_model->cities(), 'nama_kota', 'id'),
				'rules' => 'is_natural_no_zero',   // "minimal satu kota" dicek _cities: TL boleh melepas kotanya, kota TL lain tetap
				'help' => 'Boleh lebih dari satu untuk BA yang memegang dua wilayah (mis. Jombang & Nganjuk).'),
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
		$this->load->model('store_ba_model');
		$stores = $this->store_ba_model->store_counts();
		return array_values(array_map(function ($u) use ($counts, $stores) {
			$n = array('logbook' => isset($counts[$u['id']]) ? $counts[$u['id']] : 0,
				'toko' => isset($stores[$u['id']]) ? $stores[$u['id']] : 0);
			return $this->_row($u, $n);
		}, $this->user_model->bas()));
	}

	/** @param array $n logbook (LogBook bulan ini), toko (toko yang ditugaskan) */
	protected function _row(array $u, array $n)
	{
		$status = $this->_status_label($u['status_aktif']);
		return array(
			'id'      => $u['id'],
			'cells'   => array('nama' => $u['nama_lengkap'], 'email' => $u['email'], 'hp' => $u['no_hp'] ?: '-',
				'kota' => $u['kota'] ?: '-', 'toko' => $n['toko'], 'logbook' => $n['logbook'], 'status' => $status),
			'filters' => array('kota' => $u['kota'] ? str_replace(', ', '|', $u['kota']) : '-', 'status' => $status),   // BA multi-kota
			'fill'    => array('id' => $u['id'], 'nama_lengkap' => $u['nama_lengkap'], 'email' => $u['email'], 'no_hp' => $u['no_hp'],
				'kota_ids[]' => Region_scope::cities_of($u), 'status_aktif' => $u['status_aktif']),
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
		$cities = $this->_cities($id ? $this->_existing_ba($id) : NULL, $this->_asked_cities($input));
		$taken  = 'Email sudah dipakai akun lain.';
		if ($this->user_model->email_taken($input['email'], $id)) throw new Domain_exception($taken, array('email' => $taken));
		$data = array('role_id' => $this->permission_model->roles()[Role::BA]['id'], 'kota_id' => $cities[0]) + $input;
		$this->load->model('store_ba_model');
		$this->_transaction(function () use ($id, $data, $cities) {
			$saved = $this->user_model->save_with_password($id, $data);
			$this->user_model->set_cities($saved, $cities);
			$this->store_ba_model->sync_ba($saved);   // penugasan di kota yang dilepas ikut dilepas, status toko dihitung ulang
		});
	}

	/** @return int[] kota yang dicentang (harus ada di Data Master Kota) */
	protected function _asked_cities(array $input)
	{
		$ids   = isset($input['kota_ids']) ? (array) $input['kota_ids'] : array();
		$ids   = array_values(array_unique(array_filter(array_map('intval', $ids))));
		$known = $ids ? $this->db->where_in('id', $ids)->count_all_results('cities') : 0;
		if ($known !== count($ids)) throw new Domain_exception('Kota tidak ditemukan.', array('kota_ids' => 'Kota tidak ditemukan.'));
		return $ids;
	}

	/**
	 * Kota tugas akhir. Admin/MR: persis yang dicentang. TL: hanya boleh mengubah kota di wilayahnya — kota BA di luar wilayahnya
	 * dipertahankan (BA lintas wilayah tetap dipegang TL lain).
	 * @return int[]
	 */
	protected function _cities($ba, array $asked)
	{
		if (self::$wilayah !== NULL && ($ba && ! $this->_visible($ba['id']) || array_diff($asked, self::$wilayah))){
			$msg = 'Anda hanya bisa mengelola data di wilayah Anda sendiri.';
			throw new Domain_exception($msg, array('kota_ids' => 'Pilih kota di wilayah Anda.'), array(), 403);
		}
		$keep  = $ba && self::$wilayah !== NULL ? array_diff(Region_scope::cities_of($ba), self::$wilayah) : array();
		$final = array_values(array_unique(array_merge($asked, $keep)));
		if ( ! $final) throw new Domain_exception('Pilih minimal satu kota tugas.', array('kota_ids' => 'Pilih minimal satu kota.'));
		return $final;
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
		if ( ! $ba || $ba['role'] !== Role::BA) throw new Domain_exception('Beauty Advisor tidak ditemukan.', array(), array(), 404);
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

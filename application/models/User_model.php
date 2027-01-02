<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * @property Master_model         $master_model
 * @property Area_model           $area_model
 * @property Permission_model     $permission_model
 * @property Remember_token_model $remember_token_model
 * @property Password_model       $password_model
 */
class User_model extends MY_Model {

	/** Username: huruf kecil saja, karena tampil di pesan WhatsApp ({nama_ba} = "Natasya") dan diketik saat masuk */
	const USERNAME_RULES = 'trim|strtolower|regex_match[/^[a-z]{3,20}$/]';
	const USERNAME_TAKEN = 'Username sudah dipakai akun lain.';

	public function find($id)
	{
		return $this->_cast($this->_base()->where('u.id', (int) $id)->get()->row_array());
	}

	/** Masuk dengan email atau username (migrasi 112): tanpa @ = username */
	public function find_by_login($login)
	{
		$login = strtolower(trim($login));
		return $this->_cast($this->_base()->where(strpos($login, '@') === FALSE ? 'u.username' : 'u.email', $login)->get()->row_array());
	}

	public function all()
	{
		return $this->_public_rows($this->_base()->order_by('r.id DESC, u.nama_lengkap')->get()->result_array());
	}

	public function bas($active_only = FALSE, $kota_id = NULL)
	{
		$this->_base()->where('r.kode', Role::BA);
		if ($active_only) $this->db->where('u.status_aktif', 1);
		if ($kota_id) $this->db->where('('.self::user_in_cities_sql('u.id', (int) $kota_id).')', NULL, FALSE);
		$this->where_ba('u.id');
		$rows = $this->_public_rows($this->db->order_by('u.nama_lengkap')->get()->result_array());
		return array_column($rows, NULL, 'id');
	}

	public function by_role($kode)
	{
		return $this->_public_rows($this->_base()->where('r.kode', $kode)->where('u.status_aktif', 1)->order_by('u.nama_lengkap')->get()->result_array());
	}

	public function email_taken($email, $except_id = NULL)
	{
		$this->db->where('email', strtolower(trim($email)));
		if ($except_id) $this->db->where('id !=', (int) $except_id);
		return $this->db->count_all_results('users') > 0;
	}

	/** @throws Domain_exception username yang dikirim sudah dipakai akun lain */
	public function check_username(array $input, $id)
	{
		$username = self::_username(isset($input['username']) ? $input['username'] : '');
		if ($username === NULL) return;
		$taken = $this->db->where('username', $username)->where('id !=', (int) $id)->count_all_results('users') > 0;
		if ($taken) throw new Domain_exception(self::USERNAME_TAKEN, array('username' => self::USERNAME_TAKEN));
	}

	/** Diisi sendiri lewat Akun → Username; '' = dikosongkan */
	public function set_username($id, $username)
	{
		$this->check_username(array('username' => $username), $id);
		$this->db->where('id', (int) $id)->update('users', array('username' => self::_username($username)));
	}

	/** @return string|NULL huruf kecil; kosong = NULL (kolom unik, NULL boleh banyak) */
	protected static function _username($value)
	{
		$value = strtolower(trim((string) $value));
		return $value !== '' ? $value : NULL;
	}

	protected function _base()
	{
		return $this->db->select('u.id, u.nama_lengkap, u.username, u.email, u.kata_sandi, u.wajib_ganti_sandi, u.sesi_versi,
				u.pin_ttd_diatur, u.role_id, u.kota_id, u.provinsi_kode, u.no_hp, u.tanda_tangan_url, u.ttd_diperbarui,
				u.status_aktif, u.login_terakhir, u.unit_terakhir, u.dibuat_pada, r.kode AS role, r.nama_role AS role_label,
				c.nama_kota AS kota, wp.nama AS provinsi,
				(SELECT GROUP_CONCAT(uc.kota_id ORDER BY cc.nama_kota) FROM user_cities uc JOIN cities cc ON cc.id = uc.kota_id WHERE uc.user_id = u.id) AS tl_kota_ids,
				(SELECT GROUP_CONCAT(cc.nama_kota ORDER BY cc.nama_kota SEPARATOR \', \') FROM user_cities uc JOIN cities cc ON cc.id = uc.kota_id WHERE uc.user_id = u.id) AS tl_kota', FALSE)
			->from('users u')->join('roles r', 'r.id = u.role_id')->join('cities c', 'c.id = u.kota_id', 'left')->join('wil_provinsi wp', 'wp.kode = u.provinsi_kode', 'left');
	}

	protected function _cast($row)
	{
		if ( ! $row) return NULL;
		$row['id']                = (int) $row['id'];
		$row['role_id']           = (int) $row['role_id'];
		$row['kota_id']           = $row['kota_id'] !== NULL ? (int) $row['kota_id'] : NULL;
		$row['status_aktif']      = (bool) $row['status_aktif'];
		$row['wajib_ganti_sandi'] = ! empty($row['wajib_ganti_sandi']);
		$row['no_hp']             = $row['no_hp'] ? format_hp($row['no_hp']) : '';
		return $this->_with_tl_cities($row);
	}

	protected function _with_tl_cities(array $row)
	{
		$row['kota_ids'] = $row['tl_kota_ids'] ? array_map('intval', explode(',', $row['tl_kota_ids'])) : array();
		if ($row['tl_kota']) $row['kota'] = $row['tl_kota'];
		unset($row['tl_kota_ids'], $row['tl_kota']);
		return $row;
	}

	protected function _public_rows(array $rows)
	{
		return array_map(function ($row) { unset($row['kata_sandi']); return $this->_cast($row); }, $rows);
	}

	/** Kota yang belum punya TL aktif (BA di kota ini dipantau Manager Retail — Region_scope). @param int[]|NULL $within NULL = semua */
	public function cities_without_team_leader($within = NULL)
	{
		$this->db->select('c.id')->from('cities c')->where("NOT EXISTS (SELECT 1 FROM user_cities uc JOIN users tl ON tl.id = uc.user_id JOIN roles ro ON ro.id = tl.role_id
			WHERE ro.kode = '".Role::TL."' AND tl.status_aktif = 1 AND uc.kota_id = c.id)", NULL, FALSE);
		if ($within !== NULL) $this->db->where_in('c.id', $within ?: array(0));
		return array_map('intval', array_column($this->db->order_by('c.id')->get()->result_array(), 'id'));
	}

	/**
	 * Simpan akun dari menu Pengguna. Status toko & penugasan BA yang ikut berubah diurus pemanggil (Store_ba_model::sync_ba).
	 * @return int id akun
	 */
	public function save_account(array $input, array $admin)
	{
		$id       = (int) $input['id'];
		$existing = $id ? $this->find($id) : NULL;
		if ($id && ! $existing) throw new Domain_exception('Pengguna tidak ditemukan.', array(), array(), 404);
		if ($this->email_taken($input['email'], $id)) throw new Domain_exception('Email sudah dipakai akun lain.', array('email' => 'Email sudah dipakai akun lain.'));
		$this->check_username($input, $id);
		$data = array_merge($input, $this->_account_area($input), array('role_id' => $this->_role_id($input['role'])));
		if ($id === $admin['id']) $data = array_merge($data, array('role_id' => $admin['role_id'], 'status_aktif' => 1));
		if ($existing) $data = array_merge($data, array('no_hp' => $existing['no_hp'])); // kata sandi akun lama diganti lewat reset (save_with_password mengabaikannya)
		return $this->_transaction(function () use ($id, $data) { return $this->_save_with_cities($id, $data); });
	}

	protected function _save_with_cities($id, array $data)
	{
		$id    = $this->save_with_password($id, $data);
		$multi = array_map(array($this, '_role_id'), Role::MULTI_CITY);
		$this->set_cities($id, isset($data['kota_ids']) && in_array((int) $data['role_id'], $multi, TRUE) ? $data['kota_ids'] : array());
		return $id;
	}

	/** Ganti seluruh kota tugas akun di user_cities (TL & BA). Penugasan toko di kota yang dilepas: Store_ba_model::sync_ba */
	public function set_cities($user_id, array $kota_ids)
	{
		$user_id = (int) $user_id;
		$this->db->delete('user_cities', array('user_id' => $user_id));
		$rows = array_map(function ($k) use ($user_id) { return array('user_id' => $user_id, 'kota_id' => (int) $k); }, $kota_ids);
		if ($rows) $this->db->insert_batch('user_cities', $rows);
	}

	/** @return array */
	protected function _account_area(array $input)
	{
		if (in_array($input['role'], Role::MULTI_CITY, TRUE)) return $this->_multi_area($input);
		$this->load->model('master_model');
		$kota_id = $input['kota_id'];
		if ($kota_id && ! $this->master_model->exists('cities', $kota_id)) throw new Domain_exception('Kota tidak ditemukan.', array('kota_id' => 'Kota tidak ditemukan.'));
		return array('kota_id' => $kota_id, 'provinsi_kode' => NULL);
	}

	protected function _multi_area(array $input)
	{
		$ids   = array_values(array_unique(array_filter(array_map('intval', (array) $input['kota_ids']))));
		$known = $ids ? $this->db->where_in('id', $ids)->count_all_results('cities') : 0;
		$who   = $input['role'] === Role::TL ? 'yang dipegang Team Leader' : 'tugas Beauty Advisor';
		if ( ! $ids || $known !== count($ids)){
			throw new Domain_exception('Pilih minimal satu kota '.$who.' ini.', array('kota_ids' => 'Pilih minimal satu kota.'));
		}
		return array('kota_id' => $ids[0], 'provinsi_kode' => NULL, 'kota_ids' => $ids);
	}

	protected function _role_id($role)
	{
		$this->load->model('permission_model');
		return $this->permission_model->roles()[$role]['id'];
	}

	/**
	 * Simpan akun; akun **baru** langsung diberi kata sandi awal lewat Password_model::set (satu-satunya penulis kata sandi,
	 * wajib diganti saat masuk). Akun lama: field password diabaikan — kata sandi diganti lewat reset / ganti sandi sendiri.
	 * Panggil di dalam transaksi supaya akun tidak pernah tersimpan tanpa kata sandi.
	 * @return int
	 */
	public function save_with_password($id, array $data)
	{
		$saved = $this->save($id, $data);
		if ($id) return $saved;
		$this->load->model('password_model');
		$this->password_model->set($saved, (string) $data['password'], TRUE);
		return $saved;
	}

	/**
	 * Data akun tanpa kata sandi (lihat save_with_password). Akun baru disimpan dengan penanda '!' — bukan hash, jadi tidak
	 * pernah cocok saat login — sampai Password_model::set menulis hash aslinya.
	 * @return int
	 */
	public function save($id, array $data)
	{
		$row = $this->_account_row($data);
		if ($id)
		{
			$this->db->where('id', (int) $id)->update('users', $row);
			return (int) $id;
		}
		$this->db->insert('users', $row + array('kata_sandi' => '!', 'dibuat_pada' => date('Y-m-d H:i:s')));
		return (int) $this->db->insert_id();
	}

	protected function _account_row(array $data)
	{
		return array(
			'nama_lengkap'  => nama_besar($data['nama_lengkap']),
			'email'         => strtolower(trim($data['email'])),
			'role_id'       => (int) $data['role_id'],
			'kota_id'       => ! empty($data['kota_id']) ? (int) $data['kota_id'] : NULL,
			'provinsi_kode' => ! empty($data['provinsi_kode']) ? (string) $data['provinsi_kode'] : NULL,
			'no_hp'         => isset($data['no_hp']) && $data['no_hp'] !== '' ? normalize_hp($data['no_hp']) : NULL,
			'status_aktif'  => empty($data['status_aktif']) ? 0 : 1,
		) + (array_key_exists('username', $data) ? array('username' => self::_username($data['username'])) : array());
	}

	/**
	 * @return array
	 */
	public function change_status($id, $active, $admin_id)
	{
		$user = $this->find($id);
		if ( ! $user) throw new Domain_exception('Pengguna tidak ditemukan.', array(), array(), 404);
		if ($user['id'] === (int) $admin_id) throw new Domain_exception('Tidak bisa menonaktifkan akun sendiri.', array(), array(), 409);
		$this->db->where('id', $user['id'])->update('users', array('status_aktif' => $active ? 1 : 0));
		$this->load->model('remember_token_model');
		if ( ! $active) $this->remember_token_model->delete_all($user['id']);
		return $user;
	}

	public function touch_login($id)
	{
		$this->db->where('id', (int) $id)->update('users', array('login_terakhir' => date('Y-m-d H:i:s')));
	}

	/** Unit kerja terakhir yang dibuka (Work_unit, migrasi 072) — beranda setelah login */
	public function remember_unit($id, $unit)
	{
		$this->db->where('id', (int) $id)->update('users', array('unit_terakhir' => $unit));
	}

	public function has_history($id)
	{
		return $this->db->where('ba_id', (int) $id)->count_all_results('visits') > 0
			|| $this->db->where('dicatat_oleh', (int) $id)->count_all_results('stock_movements') > 0
			|| $this->db->where('ba_id', (int) $id)->count_all_results('stock_requests') > 0
			|| $this->db->where('user_id', (int) $id)->count_all_results('stock_request_approvals') > 0
			|| $this->db->where('tl_id', (int) $id)->count_all_results('tl_visits') > 0
			|| $this->db->where('user_id', (int) $id)->count_all_results('tl_stocks') > 0
			|| $this->db->where('user_id', (int) $id)->count_all_results('tl_shipments') > 0
			|| $this->db->where('user_id', (int) $id)->count_all_results('pdc_live_sessions') > 0
			|| $this->db->where('user_id', (int) $id)->count_all_results('pdc_live_reviews') > 0;
	}

	public function delete($id)
	{
		$this->db->where('ba_id', (int) $id)->delete('kpi_targets');
		return $this->db->where('id', (int) $id)->delete('users');
	}

	/** @return string|NULL */
	public function replace_signature(array $user, $file)
	{
		$this->db->where('id', (int) $user['id'])->update('users', array('tanda_tangan_url' => $file, 'ttd_diperbarui' => date('Y-m-d H:i:s')));
		$old = $user['tanda_tangan_url'];
		return $old && ! $this->signature_in_use($old) ? $old : NULL;
	}

	/**
	 * @return string|NULL
	 */
	public function clear_signature($id)
	{
		$old = $this->db->select('tanda_tangan_url')->get_where('users', array('id' => (int) $id))->row('tanda_tangan_url');
		$this->db->where('id', (int) $id)->update('users', array('tanda_tangan_url' => NULL, 'ttd_diperbarui' => date('Y-m-d H:i:s')));
		return $old && ! $this->signature_in_use($old) ? $old : NULL;
	}

	public function signature_in_use($file)
	{
		return $this->db->where('tanda_tangan_url', $file)->count_all_results('users') > 0
			|| $this->db->where('ttd_file', $file)->or_where('ttd_pemohon_file', $file)->or_where('ttd_toko_file', $file)->count_all_results('stock_requests') > 0
			|| $this->db->where('ttd_file', $file)->count_all_results('stock_request_approvals') > 0;
	}
}

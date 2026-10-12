<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Akun pengguna: pencarian, wilayah data, kelola akun (Admin), dan berkas tanda tangan akun.
 * Kata sandi: Password_model. Masuk & brute force: Login_model. "Ingat saya": Remember_token_model.
 *
 * @property Master_model         $master_model
 * @property Area_model           $area_model
 * @property Permission_model     $permission_model
 * @property Remember_token_model $remember_token_model
 */
class User_model extends MY_Model {

	/* ------------------------------------------------------------------
	 * Pencarian
	 * ------------------------------------------------------------------ */

	/** Akun lengkap termasuk hash kata sandi (untuk verifikasi) */
	public function find($id)
	{
		return $this->_cast($this->_base()->where('u.id', (int) $id)->get()->row_array());
	}

	public function find_by_email($email)
	{
		return $this->_cast($this->_base()->where('u.email', strtolower(trim($email)))->get()->row_array());
	}

	/** Semua akun (role tertinggi dulu), tanpa hash kata sandi */
	public function all()
	{
		return $this->_public_rows($this->_base()->order_by('r.id DESC, u.nama_lengkap')->get()->result_array());
	}

	/** BA di wilayah pengguna (opsional: aktif saja / satu kota), id => akun */
	public function bas($active_only = FALSE, $kota_id = NULL)
	{
		$this->_base()->where('r.kode', 'ba');
		if ($active_only) $this->db->where('u.status_aktif', 1);
		if ($kota_id) $this->db->where('u.kota_id', (int) $kota_id);
		$this->where_kota('u.kota_id');
		$rows = $this->_public_rows($this->db->order_by('u.nama_lengkap')->get()->result_array());
		return array_column($rows, NULL, 'id');
	}

	/** Akun aktif satu role (masuk cepat development) */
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

	protected function _base()
	{
		return $this->db->select('u.id, u.nama_lengkap, u.email, u.kata_sandi, u.wajib_ganti_sandi, u.role_id, u.kota_id, u.provinsi_kode, u.no_hp, u.ttd_file, u.ttd_diperbarui,
				u.status_aktif, u.login_terakhir, u.dibuat_pada, r.kode AS role, r.nama_role AS role_label, c.nama_kota AS kota, wp.nama AS provinsi')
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
		return $row;
	}

	/** Baris akun tanpa hash kata sandi */
	protected function _public_rows(array $rows)
	{
		return array_map(function ($row) { unset($row['kata_sandi']); return $this->_cast($row); }, $rows);
	}

	/* ------------------------------------------------------------------
	 * Wilayah data
	 * ------------------------------------------------------------------ */

	/**
	 * Kota yang datanya boleh dilihat pengguna; NULL = semua wilayah (Admin, BA, Manager Retail nasional).
	 * Team Leader & Manager Retail berkota: kota tugasnya. Admin Wilayah: semua kota di provinsinya. Belum diatur = array kosong.
	 */
	public function region_city_ids(array $user)
	{
		if ($user['role'] === 'admin_wilayah') return $this->_city_ids_in_province($user['provinsi_kode']);
		if ($user['role'] === 'tl') return $user['kota_id'] ? array($user['kota_id']) : array();
		if ($user['role'] === 'manager_retail' && $user['kota_id']) return array($user['kota_id']);
		return NULL;
	}

	protected function _city_ids_in_province($provinsi_kode)
	{
		if ( ! $provinsi_kode) return array();
		$this->load->model('master_model');
		return array_column($this->master_model->cities_in_province($provinsi_kode), 'id');
	}

	/**
	 * Wilayah untuk tampilan: NULL = semua wilayah. kota_id = kota tugas bila wilayahnya satu kota (TL), 0 bila provinsi / belum ada;
	 * kota_ids = semua kota yang boleh dilihat; nama = "Kediri" (TL) atau "Jawa Timur" (Admin Wilayah); NULL bila belum diatur.
	 */
	public function region_info(array $user, $city_ids)
	{
		if ($city_ids === NULL) return NULL;
		$province = $user['role'] === 'admin_wilayah';
		return array(
			'kota_id'  => ! $province && count($city_ids) === 1 ? $city_ids[0] : 0,
			'kota_ids' => $city_ids,
			'nama'     => $province ? ($user['provinsi_kode'] ? $user['provinsi'] : NULL) : ($city_ids ? $user['kota'] : NULL),
			'provinsi' => $province,
		);
	}

	/* ------------------------------------------------------------------
	 * Kelola akun (Admin)
	 * ------------------------------------------------------------------ */

	/**
	 * Simpan akun dari halaman Pengguna. Role berwilayah: BA → kota tugas; Admin Wilayah → provinsi (bukan kota).
	 *
	 * @param array $input id, nama_lengkap, email, role, kota_id, provinsi_kode, password (akun baru), status_aktif
	 * @param array $admin akun yang menyimpan — role & status akunnya sendiri tidak bisa diubah
	 * @return int id
	 */
	public function save_account(array $input, array $admin)
	{
		$id       = (int) $input['id'];
		$existing = $id ? $this->find($id) : NULL;
		if ($id && ! $existing) throw new Domain_exception('Pengguna tidak ditemukan.', array(), array(), 404);
		if ($this->email_taken($input['email'], $id)) throw new Domain_exception('Email sudah dipakai akun lain.', array('email' => 'Email sudah dipakai akun lain.'));
		$data = array_merge($input, $this->_account_area($input), array('role_id' => $this->_role_id($input['role'])));
		if ($id === $admin['id']) $data = array_merge($data, array('role_id' => $admin['role_id'], 'status_aktif' => 1));
		if ($existing) $data = array_merge(array_diff_key($data, array('password' => 1)), array('no_hp' => $existing['no_hp'])); // kata sandi diganti lewat reset
		return $this->save($id, $data);
	}

	/** @return array kota_id & provinsi_kode sesuai role (Admin Wilayah: provinsi; lainnya: kota) */
	protected function _account_area(array $input)
	{
		$this->load->model(array('master_model', 'area_model'));
		$province = $input['role'] === 'admin_wilayah';
		$kota_id  = $province ? NULL : $input['kota_id'];
		$kode     = $province ? (string) $input['provinsi_kode'] : NULL;
		if ($kota_id && ! $this->master_model->exists('cities', $kota_id)) throw new Domain_exception('Kota tidak ditemukan.', array('kota_id' => 'Kota tidak ditemukan.'));
		if ($province && ! isset($this->area_model->provinces()[$kode])) throw new Domain_exception('Provinsi tidak ditemukan.', array('provinsi_kode' => 'Pilih provinsi dari daftar.'));
		return array('kota_id' => $kota_id, 'provinsi_kode' => $kode);
	}

	protected function _role_id($role)
	{
		$this->load->model('permission_model');
		return $this->permission_model->roles()[$role]['id'];
	}

	/**
	 * Insert / update baris akun. Kata sandi (bila diisi) dibuat Admin → pemilik wajib menggantinya saat pertama masuk.
	 *
	 * @return int id
	 */
	public function save($id, array $data)
	{
		$row = $this->_account_row($data);
		if ( ! empty($data['password'])) $row += array('kata_sandi' => password_hash($data['password'], PASSWORD_DEFAULT), 'wajib_ganti_sandi' => 1);
		if ($id)
		{
			$this->db->where('id', (int) $id)->update('users', $row);
			return (int) $id;
		}
		$this->db->insert('users', $row + array('dibuat_pada' => date('Y-m-d H:i:s')));
		return (int) $this->db->insert_id();
	}

	protected function _account_row(array $data)
	{
		return array(
			'nama_lengkap'  => trim($data['nama_lengkap']),
			'email'         => strtolower(trim($data['email'])),
			'role_id'       => (int) $data['role_id'],
			'kota_id'       => ! empty($data['kota_id']) ? (int) $data['kota_id'] : NULL,
			'provinsi_kode' => ! empty($data['provinsi_kode']) ? (string) $data['provinsi_kode'] : NULL,
			'no_hp'         => isset($data['no_hp']) && $data['no_hp'] !== '' ? normalize_hp($data['no_hp']) : NULL,
			'status_aktif'  => empty($data['status_aktif']) ? 0 : 1,
		);
	}

	/**
	 * Aktif / nonaktifkan akun lain. Akun nonaktif langsung kehilangan sesi "Ingat saya".
	 *
	 * @return array akun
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

	/** Punya jadwal, pergerakan stok, surat, atau riwayat persetujuan → tidak boleh dihapus (cukup dinonaktifkan) */
	public function has_history($id)
	{
		return $this->db->where('ba_id', (int) $id)->count_all_results('schedules') > 0
			|| $this->db->where('dicatat_oleh', (int) $id)->count_all_results('stock_movements') > 0
			|| $this->db->where('ba_id', (int) $id)->count_all_results('stock_requests') > 0
			|| $this->db->where('user_id', (int) $id)->count_all_results('stock_request_approvals') > 0;
	}

	public function delete($id)
	{
		$this->db->where('ba_id', (int) $id)->delete('kpi_targets');
		return $this->db->where('id', (int) $id)->delete('users');
	}

	/* ------------------------------------------------------------------
	 * Tanda tangan akun
	 * ------------------------------------------------------------------ */

	/** Pasang tanda tangan baru; @return string|NULL berkas lama yang boleh dihapus dari disk */
	public function replace_signature(array $user, $file)
	{
		$this->db->where('id', (int) $user['id'])->update('users', array('ttd_file' => $file, 'ttd_diperbarui' => date('Y-m-d H:i:s')));
		$old = $user['ttd_file'];
		return $old && ! $this->signature_in_use($old) ? $old : NULL;
	}

	/**
	 * Kosongkan tanda tangan akun.
	 *
	 * @return string|NULL berkas lama yang boleh dihapus dari disk — NULL bila tidak ada atau masih dipakai surat (surat lama harus tetap utuh)
	 */
	public function clear_signature($id)
	{
		$old = $this->db->select('ttd_file')->get_where('users', array('id' => (int) $id))->row('ttd_file');
		$this->db->where('id', (int) $id)->update('users', array('ttd_file' => NULL, 'ttd_diperbarui' => date('Y-m-d H:i:s')));
		return $old && ! $this->signature_in_use($old) ? $old : NULL;
	}

	/**
	 * Berkas tanda tangan masih dipakai akun lain atau surat: kolom lama stock_requests.ttd_file, tanda tangan pemohon (BA),
	 * atau riwayat tahap persetujuan (TL / MR / Admin Wilayah). Berkas yang dipakai tidak boleh dihapus dari disk.
	 */
	public function signature_in_use($file)
	{
		return $this->db->where('ttd_file', $file)->count_all_results('users') > 0
			|| $this->db->where('ttd_file', $file)->or_where('ttd_pemohon_file', $file)->count_all_results('stock_requests') > 0
			|| $this->db->where('ttd_file', $file)->count_all_results('stock_request_approvals') > 0;
	}
}

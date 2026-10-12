<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Pengguna & role (akses.users): buat / ubah akun, aktif-nonaktif, reset kata sandi.
 *
 * @property Master_model   $master_model
 * @property Area_model     $area_model
 * @property Password_model $password_model
 */
class Pengguna extends MY_Controller {

	public function __construct()
	{
		parent::__construct();
		$this->require_perm('akses.users');
		$this->load->model(array('master_model', 'area_model', 'password_model'));
	}

	public function index()
	{
		$users = $this->_users_with_override_counts();
		$this->render('pengguna/index', array(
			'users'      => $users,
			'roles'      => $this->permission_model->roles(),
			'role_count' => array_count_values(array_column($users, 'role')),
			'cities'     => $this->master_model->cities(),
			'provinsi'   => $this->area_model->provinces(),
			'role_perms' => $this->permission_model->role_map(),
		), array('title' => 'Pengguna & Role', 'active' => 'pengguna'));
	}

	/** POST id (kosong = akun baru), nama_lengkap, email, role, kota_id / provinsi_kode, password (akun baru), status_aktif */
	public function simpan()
	{
		$this->require_post();
		$id = (int) $this->input->post('id');
		if ( ! $this->validate($this->_account_rules($id))) return;
		$input = array('id' => $id) + $this->input->post(array('nama_lengkap', 'email', 'role', 'kota_id', 'provinsi_kode', 'no_hp', 'password', 'status_aktif'));
		$this->user_model->save_account($input, $this->user);
		$this->json_ok($id ? 'Data pengguna disimpan.' : 'Akun '.$input['email'].' dibuat.', array('reload' => TRUE));
	}

	public function status()
	{
		$this->require_post();
		$active = (bool) $this->input->post('aktif');
		$user   = $this->user_model->change_status((int) $this->input->post('id'), $active, $this->user['id']);
		$this->json_ok($user['nama_lengkap'].($active ? ' diaktifkan.' : ' dinonaktifkan — tidak bisa login.'));
	}

	public function reset_password($id = 0)
	{
		$this->require_post();
		list($user, $password) = $this->password_model->reset($id);
		$this->json_ok('Kata sandi '.$user['nama_lengkap'].' direset.', array('notice' => $this->_new_password_notice($user, $password)));
	}

	protected function _users_with_override_counts()
	{
		$overrides = $this->permission_model->override_counts();
		return array_map(function ($user) use ($overrides) {
			return $user + array('override' => isset($overrides[$user['id']]) ? $overrides[$user['id']] : 0);
		}, $this->user_model->all());
	}

	/** Role berwilayah: BA wajib punya kota tugas; Admin Wilayah wajib punya provinsi (semua kota di provinsi itu) */
	protected function _account_rules($id)
	{
		$rules = array(
			'nama_lengkap' => array('Nama lengkap', 'trim|required|max_length[100]'),
			'email'        => array('Email', 'trim|required|valid_email|max_length[150]'),
			'role'         => array('Role', 'required|in_list['.implode(',', array_keys($this->permission_model->roles())).']'),
		);
		if ( ! $id) $rules['password'] = array('Kata sandi awal', Password_model::RULES);
		if ($this->input->post('role') === 'ba') $rules['kota_id'] = array('Kota', 'required|is_natural_no_zero');
		if ($this->input->post('role') === 'admin_wilayah') $rules['provinsi_kode'] = array('Provinsi', 'required|exact_length[2]');
		return $rules;
	}

	/** Kotak informasi kata sandi baru (ditampilkan sekali) */
	protected function _new_password_notice(array $user, $password)
	{
		return array(
			'title' => 'Kata sandi baru',
			'html'  => 'Kata sandi baru untuk <b>'.html_escape($user['nama_lengkap']).'</b>:'
				.'<p class="my-3 select-all rounded-lg bg-line-100 px-3 py-2 text-center font-mono text-base font-semibold tracking-wider text-ink-900">'.html_escape($password).'</p>'
				.'Bagikan secara pribadi. Kata sandi ini hanya ditampilkan sekali, dan pengguna wajib menggantinya saat pertama masuk.',
		);
	}
}

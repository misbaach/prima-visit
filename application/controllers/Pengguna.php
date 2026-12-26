<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/User_directory.php';

/**
 * Pengguna & Role (izin akses.users; revisi UI 26 Des 2026 — docs/keputusan/2026-12-26-revisi-ui-pengguna.md): tab Pengguna (daftar per
 * role, panel ubah di kanan / layar penuh di HP, akun ganda, Team Leader tanpa wilayah) dan tab Role (?tab=role).
 *
 * @property Master_model   $master_model
 * @property Password_model $password_model
 * @property Pin_model      $pin_model
 * @property Store_ba_model $store_ba_model
 * @property Retail_followup_handover_model $retail_followup_handover_model
 */
class Pengguna extends MY_Controller {

	public function __construct()
	{
		parent::__construct();
		$this->require_perm('akses.users');
		$this->load->model(array('master_model', 'password_model', 'store_ba_model'));
	}

	public function index()
	{
		$this->render('pengguna/index', $this->_page(), array('title' => 'Pengguna & Role', 'active' => 'pengguna'));
	}

	/** @return array data tab Pengguna & Role (lihat views/pengguna/index.php) */
	protected function _page()
	{
		$users = $this->_users_with_override_counts();
		$roles = $this->permission_model->roles();
		$this->load->model('retail_followup_handover_model');
		return array('users' => $users, 'groups' => User_directory::groups($users, $roles), 'roles' => $roles,
			'role_order' => User_directory::role_order($roles), 'role_count' => array_count_values(array_column($users, 'role')),
			'cities' => $this->master_model->cities(), 'role_perms' => $this->permission_model->role_map(),
			'twins' => User_directory::duplicates($users), 'no_area' => User_directory::missing_area($users),
			'followups' => $this->retail_followup_handover_model->open_counts(),
			'tab' => $this->input->get('tab') === 'role' ? 'role' : 'pengguna');
	}

	/** Jejak ekspor Excel (migrasi 044): siapa mengunduh data apa, kapan, berapa baris — termasuk yang ditolak karena terlalu besar */
	public function log_ekspor()
	{
		$this->load->model('export_log_model');
		$total  = $this->export_log_model->total();
		$paging = $this->paginate($total, Export_log_model::PER_PAGE);
		$this->render('pengguna/log_ekspor', array('rows' => $this->export_log_model->recent($paging['offset']), 'total' => $total) + $paging,
			array('title' => 'Log Ekspor', 'active' => 'log_ekspor'));
	}

	/** Akun baru tanpa kata sandi awal → dibuat acak & ditampilkan sekali (respons sandi); akun lama: kata sandi lewat reset */
	public function simpan()
	{
		$this->require_post();
		$id = (int) $this->input->post('id');
		if ( ! $this->validate($this->_account_rules($id))) return;
		$fields = array('nama_lengkap', 'email', 'username', 'role', 'kota_id', 'kota_ids', 'no_hp', 'password', 'status_aktif');
		$input  = array('id' => $id) + $this->input->post($fields);
		$made  = ! $id && trim((string) $input['password']) === '';
		if ($made) $input['password'] = Password_model::random();
		$saved = $this->user_model->save_account($input, $this->user);
		$this->store_ba_model->sync_ba($saved);   // kota / peran / status berubah → penugasan & status toko menyesuaikan
		if ($id) return $this->json_ok('Data pengguna disimpan.', array('reload' => TRUE));
		$this->json_ok('Akun '.$input['email'].' dibuat.', $made ? array('sandi' => $input['password'],
			'nama' => nama_besar($input['nama_lengkap'])) : array('reload' => TRUE));
	}

	/** Akun ganda: akun yang dipilih tetap aktif, akun aktif lain bernama sama dinonaktifkan (riwayat tetap) */
	public function pilih_akun()
	{
		$this->require_post();
		$keep = $this->user_model->find((int) $this->input->post('id'));
		if ( ! $keep || ! $keep['status_aktif']){
			return $this->json_error('Akun yang dipilih tidak ditemukan atau sudah nonaktif.', array(), 404);
		}
		$twins = User_directory::duplicates($this->user_model->all());
		$group = isset($twins[$keep['nama_lengkap']]) ? $twins[$keep['nama_lengkap']] : array();
		if ($keep['id'] !== $this->user['id'] && in_array($this->user['id'], array_column($group, 'id'), TRUE)){
			return $this->json_error('Akun Anda sendiri tidak bisa dinonaktifkan — pilih akun yang sedang Anda pakai.', array(), 409);
		}
		foreach ($group as $u){
			if ($u['id'] !== $keep['id']) $this->user_model->change_status($u['id'], FALSE, $this->user['id']);
		}
		$this->store_ba_model->refresh();
		$this->json_ok('Akun '.$keep['email'].' dipakai; '.(count($group) - 1).' akun lain dinonaktifkan.', array('reload' => TRUE));
	}

	public function status()
	{
		$this->require_post();
		$active = (bool) $this->input->post('aktif');
		$user   = $this->user_model->change_status((int) $this->input->post('id'), $active, $this->user['id']);
		$this->store_ba_model->refresh();   // toko yang BA-nya dinonaktifkan ikut nonaktif
		$this->json_ok($user['nama_lengkap'].($active ? ' diaktifkan.' : ' dinonaktifkan — tidak bisa login.'));
	}

	public function reset_password($id = 0)
	{
		$this->require_post();
		list($user, $password) = $this->password_model->reset($id);
		$this->json_ok('Kata sandi '.$user['nama_lengkap'].' direset.', array('notice' => $this->_new_password_notice($user, $password),
			'sandi' => $password, 'nama' => $user['nama_lengkap']));   // halaman Pengguna memakai sandi + nama; notice untuk pemanggil lain
	}

	/** Hapus PIN TTD (mis. lupa PIN); pengguna membuat PIN baru di Akun → PIN TTD sebelum memakai link persetujuan lagi */
	public function reset_pin($id = 0)
	{
		$this->require_post();
		$user = $this->user_model->find($id);
		if ( ! $user) return $this->json_error('Pengguna tidak ditemukan.', array(), 404);
		$this->load->model('pin_model');
		$this->pin_model->clear($user['id']);
		$this->json_ok('PIN TTD '.$user['nama_lengkap'].' direset. Ia perlu membuat PIN baru di menu Akun → PIN TTD.', array('reload' => TRUE));
	}

	protected function _users_with_override_counts()
	{
		$overrides = $this->permission_model->override_counts();
		return array_map(function ($user) use ($overrides) {
			return $user + array('override' => isset($overrides[$user['id']]) ? $overrides[$user['id']] : 0);
		}, $this->user_model->all());
	}

	protected function _account_rules($id)
	{
		$rules = array(
			'nama_lengkap' => array('Nama lengkap', 'trim|required|max_length[100]'),
			'email'        => array('Email', 'trim|required|valid_email|max_length[150]'),
			'username'     => array('Username', User_model::USERNAME_RULES),
			'role'         => array('Role', 'required|in_list['.implode(',', array_keys($this->permission_model->roles())).']'),
		);
		$typed = trim((string) $this->input->post('password')) !== '';   // akun baru tanpa sandi → dibuat acak di simpan()
		if ( ! $id && $typed) $rules['password'] = array('Kata sandi awal', Password_model::RULES);
		return $rules;
	}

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

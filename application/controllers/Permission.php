<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/** Matriks permission per role dan pengecualian per akun (akses.permission) */
class Permission extends MY_Controller {

	public function __construct()
	{
		parent::__construct();
		$this->require_perm('akses.permission');
	}

	public function index()
	{
		$users    = array_column($this->user_model->all(), NULL, 'id');
		$selected = (int) $this->input->get('user');
		if ( ! isset($users[$selected])) $selected = (int) key($users);
		$this->render('permission/index', array(
			'modules' => $this->permission_model->modules(), 'roles' => $this->permission_model->roles(), 'role_perms' => $this->permission_model->role_map(),
			'user_perms' => array($selected => $this->permission_model->user_overrides($selected)), 'users' => $users, 'selected' => $selected,
			'locked' => Permission_model::LOCKED, 'tab' => $this->input->get('tab') === 'akun' ? 'akun' : 'role', 'focus_role' => (string) $this->input->get('role'),
		), array('title' => 'Permission', 'active' => 'permission'));
	}

	/** POST matrix[kode role][] = kode permission */
	public function simpan_role()
	{
		$this->require_post();
		$matrix = $this->input->post('matrix');
		$this->permission_model->save_role_matrix(is_array($matrix) ? $matrix : array());
		$this->json_ok('Permission role disimpan. Berlaku pada halaman berikutnya yang dibuka pengguna.', array('reload' => TRUE));
	}

	/** POST user_id, override[permission id] = grant | revoke | (kosong = ikut role) */
	public function simpan_akun()
	{
		$this->require_post();
		$user = $this->permission_model->save_user_overrides((int) $this->input->post('user_id'), (array) $this->input->post('override'), $this->user['id']);
		$this->json_ok('Pengecualian untuk '.$user['nama_lengkap'].' disimpan.', array('reload' => TRUE));
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Hak akses: permission per role (role_permissions) + pengecualian per akun (user_permissions: beri / cabut).
 *
 * @property User_model $user_model
 */
class Permission_model extends MY_Model {

	/** Memvalidasi surat permohonan produk di salah satu tahap (TL, Manager Retail, Admin Wilayah) */
	const REQUEST_APPROVE = array('permohonan.approve', 'permohonan.approve_mr', 'permohonan.approve_aw');

	/** Membuka menu surat permohonan: pembuat (BA) atau salah satu penyetuju */
	const REQUEST_ACCESS = array('permohonan.create', 'permohonan.approve', 'permohonan.approve_mr', 'permohonan.approve_aw');

	/** Permission yang selalu melekat pada role (tidak bisa dicabut lewat matriks) */
	const LOCKED = array('admin' => array('akses.permission', 'akses.users'));

	/** Pengecualian per akun yang dikenal */
	const OVERRIDE_VALUES = array('grant', 'revoke');

	/* ------------------------------------------------------------------
	 * Baca
	 * ------------------------------------------------------------------ */

	/** @return array kode role => baris role (id bertipe int) */
	public function roles()
	{
		$roles = array();
		foreach ($this->db->order_by('id')->get('roles')->result_array() as $role)
		{
			$roles[$role['kode']] = array('id' => (int) $role['id']) + $role;
		}
		return $roles;
	}

	public function all()
	{
		return $this->db->order_by('urutan, id')->get('permissions')->result_array();
	}

	/** @return array modul => daftar permission (urut tampilan) */
	public function modules()
	{
		$modules = array();
		foreach ($this->all() as $permission)
		{
			$modules[$permission['modul']][] = $permission;
		}
		return $modules;
	}

	/** @return array kode role => daftar kode permission */
	public function role_map()
	{
		$map  = array_fill_keys(array_keys($this->roles()), array());
		$rows = $this->db->select('r.kode AS role, p.kode_fitur')->from('role_permissions rp')->join('roles r', 'r.id = rp.role_id')
			->join('permissions p', 'p.id = rp.permission_id')->order_by('p.urutan')->get()->result_array();
		foreach ($rows as $row)
		{
			$map[$row['role']][] = $row['kode_fitur'];
		}
		return $map;
	}

	/** @return array kode permission => TRUE (diberi) / FALSE (dicabut) untuk satu akun */
	public function user_overrides($user_id)
	{
		$rows = $this->db->select('up.boleh_akses, p.kode_fitur')->from('user_permissions up')->join('permissions p', 'p.id = up.permission_id')
			->where('up.user_id', (int) $user_id)->get()->result_array();
		return array_map('boolval', array_column($rows, 'boleh_akses', 'kode_fitur'));
	}

	/** @return array id akun => jumlah pengecualian */
	public function override_counts()
	{
		$rows = $this->db->select('user_id, COUNT(*) n')->group_by('user_id')->get('user_permissions')->result_array();
		return array_map('intval', array_column($rows, 'n', 'user_id'));
	}

	/** Permission efektif akun: permission role, ditambah yang diberi, dikurangi yang dicabut */
	public function effective(array $user)
	{
		$map   = $this->role_map();
		$perms = array_fill_keys(isset($map[$user['role']]) ? $map[$user['role']] : array(), TRUE);
		foreach ($this->user_overrides($user['id']) as $code => $allowed)
		{
			if ($allowed) $perms[$code] = TRUE;
			else unset($perms[$code]);
		}
		return array_keys($perms);
	}

	/* ------------------------------------------------------------------
	 * Simpan
	 * ------------------------------------------------------------------ */

	/** @param array $matrix kode role => daftar kode permission yang dicentang */
	public function save_role_matrix(array $matrix)
	{
		$roles    = $this->roles();
		$perm_ids = array_column($this->all(), 'id', 'kode_fitur');
		$this->_transaction(function () use ($roles, $perm_ids, $matrix) {
			foreach ($roles as $code => $role)
			{
				$this->_replace_role_permissions($role['id'], array_intersect_key($perm_ids, array_flip($this->_checked_codes($code, $matrix))));
			}
		}, 'Gagal menyimpan permission.');
	}

	/** Kode yang dicentang untuk role, ditambah permission terkunci role itu */
	protected function _checked_codes($role, array $matrix)
	{
		$codes = isset($matrix[$role]) ? (array) $matrix[$role] : array();
		return isset(self::LOCKED[$role]) ? array_unique(array_merge($codes, self::LOCKED[$role])) : $codes;
	}

	protected function _replace_role_permissions($role_id, array $permission_ids)
	{
		$this->db->where('role_id', $role_id)->delete('role_permissions');
		foreach ($permission_ids as $permission_id)
		{
			$this->db->insert('role_permissions', array('role_id' => $role_id, 'permission_id' => $permission_id));
		}
	}

	/**
	 * Simpan pengecualian satu akun dari form (permission id => grant | revoke | kosong = ikut role).
	 * Admin tidak bisa mencabut akses pengaturan dari akunnya sendiri.
	 *
	 * @return array akun
	 */
	public function save_user_overrides($user_id, array $overrides, $admin_id)
	{
		$this->load->model('user_model');
		$user = $this->user_model->find($user_id);
		if ( ! $user) throw new Domain_exception('Pengguna tidak ditemukan.', array(), array(), 404);
		$map = $this->_overrides_by_code($overrides);
		if ($user['id'] === (int) $admin_id) $this->_ensure_settings_kept($map);
		$this->_transaction(function () use ($user, $map) { $this->_replace_user_overrides($user['id'], $map); }, 'Gagal menyimpan pengecualian.');
		return $user;
	}

	/** Form memakai id permission; simpan memakai kodenya (id tak dikenal diabaikan) */
	protected function _overrides_by_code(array $overrides)
	{
		$codes = array_column($this->all(), 'kode_fitur', 'id');
		$map   = array();
		foreach ($overrides as $permission_id => $value)
		{
			if (isset($codes[$permission_id])) $map[$codes[$permission_id]] = $value;
		}
		return $map;
	}

	protected function _ensure_settings_kept(array $map)
	{
		foreach (array('akses.permission', 'akses.users') as $code)
		{
			if (isset($map[$code]) && $map[$code] === 'revoke') throw new Domain_exception('Tidak bisa mencabut akses pengaturan dari akun sendiri.', array(), array(), 409);
		}
	}

	protected function _replace_user_overrides($user_id, array $map)
	{
		$perm_ids = array_column($this->all(), 'id', 'kode_fitur');
		$this->db->where('user_id', (int) $user_id)->delete('user_permissions');
		foreach ($map as $code => $value)
		{
			if ( ! isset($perm_ids[$code]) || ! in_array($value, self::OVERRIDE_VALUES, TRUE)) continue;
			$this->db->insert('user_permissions', array('user_id' => (int) $user_id, 'permission_id' => $perm_ids[$code], 'boleh_akses' => $value === 'grant' ? 1 : 0));
		}
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Kode peran (roles.kode) — refactor Tahap 4, 8 Des 2026: pengganti teks 'ba' / 'tl' / … yang tersebar. Nama & deskripsi peran
 * ada di config/access.php ('roles'); hak akses tetap lewat permission (MY_Controller::can), kode peran hanya untuk perilaku
 * yang memang khusus satu peran (mis. BA bekerja di toko hari ininya, TL di toko kunjungannya).
 */
class Role {

	const BA             = 'ba';
	const TL             = 'tl';
	const ADMIN          = 'admin';
	const MANAGER_RETAIL = 'manager_retail';

	/** Peran yang boleh memegang beberapa kota (user_cities): TL (migrasi 042) & BA (migrasi 065) */
	const MULTI_CITY = array(self::TL, self::BA);

	/** @param array $user akun (kolom role = roles.kode) */
	public static function is(array $user, $role)
	{
		return isset($user['role']) && $user['role'] === $role;
	}
}

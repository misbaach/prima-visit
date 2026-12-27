<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Kode peran (roles.kode) — refactor Tahap 4, 8 Des 2026: pengganti teks 'ba' / 'tl' / … yang tersebar. Nama & deskripsi peran
 * ada di config/access.php ('roles'); hak akses tetap lewat permission (MY_Controller::can), kode peran hanya untuk perilaku
 * yang memang khusus satu peran (mis. BA bekerja di toko hari ininya, TL di toko kunjungannya).
 * Peran Primaderma Center (PDC, migrasi 068) adalah unit terpisah: tidak melihat data toko lapangan (Region_scope::city_ids).
 */
class Role {

	const BA             = 'ba';
	const TL             = 'tl';
	const ADMIN          = 'admin';
	const MANAGER_RETAIL = 'manager_retail';
	const BA_PDC         = 'ba_pdc';
	const SUPERVISOR_PDC = 'supervisor_pdc';
	const ADMIN_PDC      = 'admin_pdc';
	/** Analitik gabungan PR 4 (migrasi 119): Direktur & Manager PE tampilan eksekutif, PE Analitik lengkap */
	const DIREKTUR       = 'direktur';
	const MANAGER_PE     = 'manager_pe';
	const PE             = 'pe';

	/** Peran Primaderma Center (migrasi 068, docs/RANCANGAN-PDC.md) */
	const PDC = array(self::BA_PDC, self::SUPERVISOR_PDC, self::ADMIN_PDC);

	/** Peran yang boleh memegang beberapa kota (user_cities): TL (migrasi 042) & BA (migrasi 065) */
	const MULTI_CITY = array(self::TL, self::BA);

	/** @param array $user akun (kolom role = roles.kode) */
	public static function is(array $user, $role)
	{
		return isset($user['role']) && $user['role'] === $role;
	}

	/** @param array $user akun (kolom role = roles.kode) — peran Primaderma Center? */
	public static function is_pdc(array $user)
	{
		return isset($user['role']) && in_array($user['role'], self::PDC, TRUE);
	}
}

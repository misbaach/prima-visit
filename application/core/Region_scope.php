<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__.'/Role.php';

/**
 * Kebijakan wilayah akun — fungsi murni tanpa database, diuji di tools/tests/unit/region_scope.php. Dipindah dari User_model
 * (refactor Tahap 3, 8 Des 2026). Hasilnya dipasang MY_Controller ke MY_Model::$wilayah untuk membatasi kueri.
 * - Nasional (permission wilayah.nasional, Admin & MR bawaan — migrasi 059): semua kota (NULL).
 * - Team Leader: kota yang dipegangnya (user_cities, bisa lebih dari satu — migrasi 042).
 * - BA: tidak dibatasi per wilayah, melainkan per akun (scope_ba) — NULL.
 * - Lainnya: kota utama akunnya. Fail-closed (F1): tanpa kota → array() (tidak ada data), bukan semua kota.
 * - Manager Retail di halaman pantau BA: BA di kota yang belum punya TL aktif (kotanya dihitung User_model).
 * - Peran Primaderma Center (Role::PDC, migrasi 068): tidak ada data lapangan (array()), walau diberi wilayah.nasional.
 */
class Region_scope {

	const NATIONWIDE_PERM = 'wilayah.nasional';

	/** Satu-satunya keputusan "boleh melihat semua kota" */
	public static function is_nationwide(array $perms)
	{
		return in_array(self::NATIONWIDE_PERM, $perms, TRUE);
	}

	/**
	 * @param array $user  akun (role, kota_id, kota_ids)
	 * @param array $perms permission efektif (Permission_model::effective)
	 * @return int[]|NULL kota yang boleh diakses; NULL = semua
	 */
	public static function city_ids(array $user, array $perms)
	{
		if (Role::is_pdc($user)) return array();
		if (self::is_nationwide($perms)) return NULL;
		if ($user['role'] === Role::TL) return $user['kota_ids'];
		if ($user['role'] === Role::BA) return NULL;
		return $user['kota_id'] ? array((int) $user['kota_id']) : array();
	}

	/** Kota tugas akun: user_cities (TL & BA multi-kota) atau kota utama. @return int[] */
	public static function cities_of(array $user)
	{
		if ( ! empty($user['kota_ids'])) return $user['kota_ids'];
		return $user['kota_id'] ? array((int) $user['kota_id']) : array();
	}

	/** BA yang dipantau Manager Retail = BA di kota tanpa TL aktif (bukan semua BA di wilayahnya) */
	public static function watches_cities_without_tl(array $user)
	{
		return $user['role'] === Role::MANAGER_RETAIL;
	}

	/**
	 * Info wilayah untuk tampilan (label & filter kota).
	 * @param int[]|NULL $city_ids wilayah aktif (MY_Model::wilayah)
	 * @return array|NULL kota_id (0 bila lebih dari satu), kota_ids, nama, tanpa_tl; NULL = nasional
	 */
	public static function info(array $user, $city_ids, $without_tl = FALSE)
	{
		if ($city_ids === NULL) return NULL;
		$base = array('kota_id' => count($city_ids) === 1 ? $city_ids[0] : 0, 'kota_ids' => $city_ids);
		if ($without_tl) return $base + array('nama' => 'kota tanpa TL', 'tanpa_tl' => TRUE);
		return $base + array('nama' => $city_ids ? $user['kota'] : NULL);
	}
}

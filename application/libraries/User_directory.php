<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Susunan halaman Pengguna & Role (revisi UI 26 Des 2026, docs/keputusan/2026-12-26-revisi-ui-pengguna.md) — tanpa database:
 * urutan & bagian (unit) tiap role, daftar dikelompokkan per role, akun ganda (nama sama, aktif di lebih dari satu email),
 * label wilayah, dan akun yang wilayahnya wajib tetapi belum diatur (Team Leader & Beauty Advisor tanpa kota).
 */
class User_directory {

	/** Urutan kelompok di daftar & tab Role; role lain (dibuat Admin) menyusul di belakang */
	const ORDER = array(Role::DIREKTUR, Role::MANAGER_PE, Role::PE, Role::MANAGER_RETAIL, Role::TL, Role::BA, Role::SUPERVISOR_PDC,
		Role::ADMIN_PDC, Role::BA_PDC, Role::ADMIN);
	const UNITS = array('retail' => 'Retail', 'pdc' => 'Primaderma Center', 'semua' => 'Semua bagian');

	/** @return string retail | pdc | semua */
	public static function unit($role)
	{
		if (in_array($role, array(Role::ADMIN, Role::DIREKTUR, Role::MANAGER_PE, Role::PE), TRUE)) return 'semua';
		return in_array($role, Role::PDC, TRUE) ? 'pdc' : 'retail';
	}

	/** @param array $roles Permission_model::roles @return string[] kode role sesuai ORDER */
	public static function role_order(array $roles)
	{
		$known = array_values(array_intersect(self::ORDER, array_keys($roles)));
		return array_merge($known, array_values(array_diff(array_keys($roles), self::ORDER)));
	}

	/** @return array<string, array[]> kode role => akun (urut nama), hanya role yang punya akun */
	public static function groups(array $users, array $roles)
	{
		$out = array();
		foreach (self::role_order($roles) as $role){
			$mine = array_values(array_filter($users, function ($u) use ($role) { return $u['role'] === $role; }));
			usort($mine, function ($a, $b) { return strcmp($a['nama_lengkap'], $b['nama_lengkap']); });
			if ($mine) $out[$role] = $mine;
		}
		return $out;
	}

	/** @return array<string, array[]> nama => akun aktif bernama sama (≥ 2 email), akun terlama dulu */
	public static function duplicates(array $users)
	{
		$by = array();
		foreach ($users as $u){
			if ($u['status_aktif']) $by[self::_key($u['nama_lengkap'])][] = $u;
		}
		$out = array();
		foreach ($by as $list){
			if (count($list) < 2) continue;
			usort($list, function ($a, $b) { return strcmp($a['dibuat_pada'], $b['dibuat_pada']) ?: $a['id'] - $b['id']; });
			$out[$list[0]['nama_lengkap']] = $list;
		}
		return $out;
	}

	/** Akun aktif yang wajib punya kota (Team Leader & Beauty Advisor) tetapi belum diatur @return array<string, array[]> role => akun */
	public static function missing_area(array $users)
	{
		$out = array();
		foreach ($users as $u){
			if ($u['status_aktif'] && self::needs_area($u)) $out[$u['role']][] = $u;
		}
		return $out;
	}

	public static function needs_area(array $u)
	{
		return in_array($u['role'], Role::MULTI_CITY, TRUE) && ! $u['kota_ids'];
	}

	/** @return string label kolom Wilayah ('' = belum diatur, untuk TL & BA tanpa kota) */
	public static function area_label(array $u)
	{
		if (self::needs_area($u)) return '';
		return (string) $u['kota'] !== '' ? (string) $u['kota'] : 'Semua wilayah';
	}

	protected static function _key($name)
	{
		return preg_replace('/\s+/u', ' ', mb_strtoupper(trim((string) $name)));
	}
}

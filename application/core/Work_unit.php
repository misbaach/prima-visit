<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Unit kerja untuk navigasi (keputusan 14 Des 2026, docs/keputusan/2026-12-14-pemilih-unit.md): Retail (toko lapangan) dan
 * Primaderma Center. Akun dengan akses dua unit (Admin, PE) memakai pemilih unit di header — sidebar, beranda &
 * menu bawah mengikuti unit aktif; peran satu unit tidak melihat pemilih. Unit aktif dibaca dari halaman yang dibuka (grup
 * menu di config/menu.php: halaman di bawah /pdc = Primaderma Center), halaman umum (Data Customer, Pengguna, …) memakai unit
 * terakhir (users.unit_terakhir, migrasi 072). Hanya navigasi: izin & batas wilayah tetap di permission dan Region_scope.
 */
class Work_unit {

	const RETAIL = 'retail';
	const PDC    = 'pdc';
	const LABELS = array(self::RETAIL => 'Retail', self::PDC => 'Primaderma Center');
	/** Beranda tiap unit */
	const HOME   = array(self::RETAIL => 'dashboard', self::PDC => 'pdc');
	/** Akun lapangan dengan salah satu izin ini juga memegang unit Primaderma Center (Admin: pdc.toko; PE: pdc.sales — migrasi 120) */
	const PDC_PERMS = array('pdc.toko', 'pdc.sales');

	/** @return string[] unit yang boleh dibuka akun ini, Retail lebih dulu */
	public static function available(array $user, array $perms)
	{
		if (Role::is_pdc($user)) return array(self::PDC);
		return array_intersect(self::PDC_PERMS, $perms) ? array(self::RETAIL, self::PDC) : array(self::RETAIL);
	}

	/**
	 * @param string[]    $available  Work_unit::available
	 * @param string|NULL $page_unit  unit halaman yang dibuka (NULL = halaman umum / beranda)
	 * @param string|NULL $remembered unit terakhir akun
	 */
	public static function active(array $available, $page_unit, $remembered)
	{
		if (in_array($page_unit, $available, TRUE)) return $page_unit;
		return in_array($remembered, $available, TRUE) ? $remembered : $available[0];
	}
}

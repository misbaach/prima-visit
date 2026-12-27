<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Kanal penjualan Analitik gabungan (keputusan 27 Des 2026, docs/keputusan/2026-12-27-analitik-gabungan.md): Retail (LogBook BA),
 * Primaderma Center (kasir Jubelio), Shopee & Tokopedia (Jubelio). Kanal yang boleh dilihat = izin analitik.retail / .pdc / .online;
 * pilihan di bilah kanal: Semua | Offline | Online (grup yang hanya punya satu kanal ikut tampil bila ada grup lain), sub-pilihan
 * kanal di dalam grup yang berisi ≥ 2 kanal. Kelas murni (tanpa database), diuji di tools/tests/unit/sales_channel.php.
 */
class Sales_channel {

	/** kanal => [label, grup, izin] */
	const CHANNELS = array(
		'retail'    => array('Retail', 'offline', 'analitik.retail'),
		'pdc'       => array('Primaderma Center', 'offline', 'analitik.pdc'),
		'shopee'    => array('Shopee', 'online', 'analitik.online'),
		'tokopedia' => array('Tokopedia', 'online', 'analitik.online'),
	);
	const GROUPS = array('offline' => 'Offline', 'online' => 'Online');
	/** Warna: Offline = keluarga mint (Retail tua, PDC muda), Online = keluarga mawar (Shopee tua, Tokopedia muda) */
	const COLORS = array('retail' => 'bg-brand-mint-700', 'pdc' => 'bg-brand-mint-400', 'shopee' => 'bg-brand-pink-700',
		'tokopedia' => 'bg-brand-pink-400', 'offline' => 'bg-brand-mint-700', 'online' => 'bg-brand-pink-700');
	const ALL    = 'semua';

	/** @return string[] kanal yang boleh dilihat, urut CHANNELS */
	public static function allowed(array $perms)
	{
		return array_keys(array_filter(self::CHANNELS, function ($c) use ($perms) { return in_array($c[2], $perms, TRUE); }));
	}

	/**
	 * @param string   $pick    semua | grup | kanal (dari ?kanal=); tidak dikenal / tidak boleh → semua
	 * @param string[] $allowed self::allowed
	 * @return array pick (yang berlaku), channels (kanal terpilih)
	 */
	public static function resolve($pick, array $allowed)
	{
		if (isset(self::GROUPS[$pick])) $channels = array_values(array_intersect($allowed, self::of_group($pick)));
		elseif (isset(self::CHANNELS[$pick])) $channels = array_values(array_intersect($allowed, array($pick)));
		if (empty($channels)) return array('pick' => self::ALL, 'channels' => $allowed);
		return array('pick' => $pick, 'channels' => $channels);
	}

	/**
	 * Pilihan bilah kanal. @return array tabs (kunci => label: semua + grup; kosong bila hanya satu grup), subs (kanal di grup
	 *         terpilih bila ≥ 2 kanal, atau di satu-satunya grup), group (grup yang sedang dibuka | NULL)
	 */
	public static function options($pick, array $allowed)
	{
		$groups = self::groups($allowed);
		$tabs   = array(self::ALL => 'Semua');
		foreach ($groups as $g) {
			$in = array_values(array_intersect($allowed, self::of_group($g)));
			$tabs[$g] = count($in) === 1 ? self::label($in[0]) : self::GROUPS[$g];   // grup satu kanal: nama kanalnya (mis. Admin PDC)
		}
		$tabs   = count($groups) > 1 ? $tabs : array();
		$group  = count($groups) === 1 ? $groups[0] : self::group_of($pick);
		$subs   = $group ? array_values(array_intersect($allowed, self::of_group($group))) : array();
		return array('tabs' => $tabs, 'subs' => count($subs) > 1 ? $subs : array(), 'group' => $group);
	}

	/** @return string|NULL grup dari pilihan (grup sendiri atau grup kanalnya); semua → NULL */
	public static function group_of($pick)
	{
		if (isset(self::GROUPS[$pick])) return $pick;
		return isset(self::CHANNELS[$pick]) ? self::CHANNELS[$pick][1] : NULL;
	}

	/** @return string[] kanal dalam satu grup */
	public static function of_group($group)
	{
		return array_keys(array_filter(self::CHANNELS, function ($c) use ($group) { return $c[1] === $group; }));
	}

	/** @return string[] grup dari kanal-kanal, urut kemunculan */
	public static function groups(array $channels)
	{
		return array_values(array_unique(array_map(function ($c) { return self::CHANNELS[$c][1]; }, $channels)));
	}

	/** @param string $berlaku penanda berlaku untuk: semua | offline | online @return string[] kanal terpilih yang terkena penanda */
	public static function scope($berlaku, array $channels)
	{
		return $berlaku === self::ALL ? $channels : array_values(array_intersect($channels, self::of_group($berlaku)));
	}

	public static function label($channel)
	{
		return self::CHANNELS[$channel][0];
	}
}

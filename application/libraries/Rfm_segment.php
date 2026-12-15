<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Segmen pelanggan Primaderma Center (RFM sederhana, keputusan 15 Des 2026 — docs/keputusan/2026-12-15-pelanggan-pdc.md).
 * Ambang dari pola belanja POS asli: 75% pelanggan yang kembali belanja melakukannya dalam 60 hari.
 * - Belanja terakhir ≤ 60 hari: Setia (≥ 3 hari belanja), Potensial (2 hari belanja), Baru (1 hari belanja)
 * - Perlu perhatian 61–120 hari, Hampir hilang 121–240 hari, Tidak aktif > 240 hari
 * "Hari belanja" = tanggal berbeda (beberapa transaksi di hari yang sama dihitung sekali). Label dipakai status_badge().
 */
class Rfm_segment {

	const ACTIVE_DAYS = 60;
	const WATCH_DAYS  = 120;
	const LOSING_DAYS = 240;
	const LOYAL_DAYS  = 3;   // hari belanja minimal untuk Setia

	/** kode => [label, keterangan] — urutan tampil */
	const SEGMENTS = array(
		'setia'         => array('Setia', '≥ 3 hari belanja, terakhir ≤ 60 hari'),
		'potensial'     => array('Potensial', '2 hari belanja, terakhir ≤ 60 hari'),
		'baru'          => array('Baru', 'Baru sekali belanja, ≤ 60 hari lalu'),
		'perhatian'     => array('Perlu perhatian', 'Tidak belanja 61–120 hari'),
		'hampir_hilang' => array('Hampir hilang', 'Tidak belanja 121–240 hari'),
		'tidak_aktif'   => array('Tidak aktif', 'Tidak belanja > 240 hari'),
	);

	/**
	 * @param int $shop_days hari belanja (tanggal berbeda); $since hari sejak belanja terakhir
	 * @return string kode segmen
	 */
	public static function of($shop_days, $since)
	{
		if ($since > self::LOSING_DAYS) return 'tidak_aktif';
		if ($since > self::WATCH_DAYS) return 'hampir_hilang';
		if ($since > self::ACTIVE_DAYS) return 'perhatian';
		if ($shop_days >= self::LOYAL_DAYS) return 'setia';
		return $shop_days >= 2 ? 'potensial' : 'baru';
	}

	/** Ekspresi SQL yang sama dengan of() — $days & $since nama kolom/ekspresi tepercaya (bukan masukan pengguna) */
	public static function sql($days, $since)
	{
		return 'CASE WHEN '.$since.' > '.self::LOSING_DAYS." THEN 'tidak_aktif'"
			.' WHEN '.$since.' > '.self::WATCH_DAYS." THEN 'hampir_hilang' WHEN ".$since.' > '.self::ACTIVE_DAYS." THEN 'perhatian'"
			.' WHEN '.$days.' >= '.self::LOYAL_DAYS." THEN 'setia' WHEN ".$days." >= 2 THEN 'potensial' ELSE 'baru' END";
	}

	public static function label($kode)
	{
		return isset(self::SEGMENTS[$kode]) ? self::SEGMENTS[$kode][0] : '';
	}
}

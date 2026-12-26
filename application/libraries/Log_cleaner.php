<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Rotasi log (Cron::rapikan_log, tiap malam) — tanpa CodeIgniter agar bisa diuji unit:
 * - log aplikasi log-YYYY-MM-DD.php yang lebih lama dari $keep_days hari dihapus (log bisa memuat data customer);
 * - keluaran cron (*.log: cron, ufi, jubelio, migrate, …) yang melewati $max byte dipangkas, menyisakan $keep byte terakhir
 *   mulai dari awal baris. Cron per jam berjalan di menit lain (:15, :25), jadi tidak ada yang sedang menulis saat dipangkas.
 */
class Log_cleaner {

	/**
	 * @param int $today unix time hari ini
	 * @return array dihapus, dipangkas (jumlah berkas)
	 */
	public static function clean($dir, $today, $keep_days, $max, $keep)
	{
		$dir = rtrim(str_replace('\\', '/', $dir), '/');
		if ( ! is_dir($dir)) return array('dihapus' => 0, 'dipangkas' => 0);
		return array('dihapus' => self::_expire($dir, date('Y-m-d', strtotime('-'.(int) $keep_days.' days', $today))),
			'dipangkas' => self::_trim_all($dir, $max, $keep));
	}

	/** Hapus log-<tanggal>.php sebelum $cutoff (Y-m-d) */
	protected static function _expire($dir, $cutoff)
	{
		$n = 0;
		foreach (glob($dir.'/log-*.php') ?: array() as $path){
			if (preg_match('/^log-(\d{4}-\d{2}-\d{2})\.php$/', basename($path), $m) && $m[1] < $cutoff && unlink($path)) $n++;
		}
		return $n;
	}

	protected static function _trim_all($dir, $max, $keep)
	{
		$n = 0;
		foreach (glob($dir.'/*.log') ?: array() as $path){
			if (filesize($path) > $max && self::_trim($path, $keep)) $n++;
		}
		return $n;
	}

	/** Sisakan $keep byte terakhir, dimulai dari baris utuh */
	protected static function _trim($path, $keep)
	{
		$fh = fopen($path, 'rb');
		fseek($fh, -$keep, SEEK_END);
		$tail = (string) stream_get_contents($fh);
		fclose($fh);
		$cut  = strpos($tail, "\n");
		$note = '['.date('Y-m-d H:i:s').'] (log lama dipangkas otomatis — tersisa bagian terbaru)'.PHP_EOL;
		return file_put_contents($path, $note.($cut === FALSE ? $tail : substr($tail, $cut + 1)), LOCK_EX) !== FALSE;
	}
}

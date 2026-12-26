<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Pemeriksaan berkas untuk Kesehatan sistem (System_health_model) — tanpa CodeIgniter agar bisa diuji unit.
 * Yang dibaca hanya nama, waktu ubah & ukuran berkas; isi backup tidak dibuka dan pesan log tidak dikembalikan
 * (log bisa memuat data customer), hanya jumlahnya.
 * Hasil cek: status 'ok' | 'warn' | 'off' (tidak dipantau di mesin ini), sebab, waktu (Y-m-d H:i:s) & ukuran berkas.
 */
class Health_files {

	/** Galat aplikasi di log CI: galat PHP (Severity), galat query & koneksi database */
	const APP_ERROR = '/^ERROR - .*--> (Severity: |Query error|Unable to connect)/';

	/** @return string|NULL folder pertama yang ada */
	public static function dir(array $dirs)
	{
		foreach ($dirs as $dir){
			if (is_dir($dir)) return rtrim(str_replace('\\', '/', $dir), '/');
		}
		return NULL;
	}

	/** @return array|NULL berkas terbaru yang cocok salah satu pola: nama, mtime, ukuran */
	public static function newest($dir, array $patterns)
	{
		$best = NULL;
		foreach ($patterns as $pattern){
			foreach (glob($dir.'/'.$pattern) ?: array() as $path){
				$mtime = filemtime($path);
				if ($best !== NULL && $mtime <= $best['mtime']) continue;
				$best = array('nama' => basename($path), 'mtime' => $mtime, 'ukuran' => filesize($path));
			}
		}
		return $best;
	}

	/**
	 * Backup terbaru di folder: belum ada (wajib = warn, tidak wajib = off), berkas kosong (dump gagal), terlambat, atau ok.
	 * @param int $now unix time
	 */
	public static function backup($dir, array $patterns, $now, array $limit, $required = TRUE)
	{
		if ($dir === NULL) return self::_row('off', 'tanpa_folder');
		$file = self::newest($dir, $patterns);
		if ($file === NULL) return self::_row($required ? 'warn' : 'off', 'belum_ada');
		$why = $file['ukuran'] < $limit['min_bytes'] ? 'kosong' : ($now - $file['mtime'] > $limit['telat_jam'] * 3600 ? 'telat' : 'ok');
		return self::_row($why === 'ok' ? 'ok' : 'warn', $why, $file);
	}

	/** Salinan rclone: log tidak ada = tidak dipakai di mesin ini; log basi = cron berhenti; ERROR pada jalan terakhir = gagal */
	public static function rclone($dir, $file, $now, $late_hours)
	{
		$path = $dir === NULL ? NULL : $dir.'/'.$file;
		if ($path === NULL || ! is_file($path)) return self::_row('off', 'tanpa_log');
		$info = array('nama' => $file, 'mtime' => filemtime($path), 'ukuran' => filesize($path));
		if ($now - $info['mtime'] > $late_hours * 3600) return self::_row('warn', 'telat', $info);
		$failed = self::_rclone_errors($path, $info['mtime']) > 0;
		return self::_row($failed ? 'warn' : 'ok', $failed ? 'galat' : 'ok', $info);
	}

	/** @return int baris ERROR rclone bertanggal sama dengan tulisan terakhir log (8 KB terakhir) */
	protected static function _rclone_errors($path, $mtime)
	{
		$prefix = date('Y/m/d', $mtime);
		$lines  = preg_split('/\R/', self::tail($path, 8192));
		$errors = function ($l) use ($prefix) { return strpos($l, $prefix) === 0 && preg_match('/ ERROR :|Failed to/', $l); };
		return count(array_filter($lines, $errors));
	}

	/** @return int jumlah galat aplikasi di log-<tanggal>.php (tanpa 404 & catatan tugas seperti stok menipis) */
	public static function app_errors($log_dir, $date)
	{
		$path = rtrim($log_dir, '/\\').'/log-'.$date.'.php';
		if ( ! is_file($path)) return 0;
		$count = 0;
		$fh    = fopen($path, 'rb');
		while (($line = fgets($fh)) !== FALSE) $count += preg_match(self::APP_ERROR, $line);
		fclose($fh);
		return $count;
	}

	/** @return string paling banyak $bytes byte terakhir berkas */
	public static function tail($path, $bytes)
	{
		$size = filesize($path);
		$fh   = fopen($path, 'rb');
		fseek($fh, max(0, $size - $bytes));
		$data = stream_get_contents($fh);
		fclose($fh);
		return (string) $data;
	}

	protected static function _row($status, $why, ?array $file = NULL)
	{
		return array('status' => $status, 'sebab' => $why, 'waktu' => $file ? date('Y-m-d H:i:s', $file['mtime']) : NULL,
			'ukuran' => $file ? (int) $file['ukuran'] : NULL);
	}
}

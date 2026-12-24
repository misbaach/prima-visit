<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__.'/Http_stream.php';

/**
 * Cek koneksi server ke situs Mark-Vu (Analisis Kulit Retail Tahap 0, docs/keputusan/2026-12-24-markvu-retail.md):
 * `php index.php cron markvu_cek`. Hanya alamat tanpa data customer — berkas bahasa situs laporan, API data dengan kode
 * pemeriksaan kosong, halaman depan server foto — lewat stream HTTPS PHP (jalur hosting cPanel tanpa curl), sertifikat diperiksa.
 * Yang dicetak: status HTTP, lama, dan bentuk jawaban (JSON + jumlah kunci / ukuran), tidak pernah isinya.
 */
class Markvu_probe {

	const HOST    = 'https://aisiausa.umersoft.com';
	const TARGETS = array(
		'Situs laporan (port 8861)' => self::HOST.':8861/i18n/lang_sy.json',
		'API data (port 8871)'      => self::HOST.':8871/api/AisiaO1/GetSkinMeasurement?cfxh=00000000-0000-0000-0000-000000000000',
		'Server foto (port 443)'    => 'https://android-o1-images-usa.oss-accelerate.aliyuncs.com/',
	);
	const TIMEOUT = 20;

	/**
	 * @param callable|NULL $send function ($url) → [status HTTP, isi]; bawaan Http_stream (uji memakai pengganti tanpa jaringan)
	 * @return string[] satu baris per alamat + kesimpulan
	 */
	public function run(callable $send = NULL)
	{
		$send   = $send ?: array(__CLASS__, 'send');
		$failed = array();
		$lines  = array();
		foreach (self::TARGETS as $label => $url){
			list($ok, $lines[]) = self::check($label, $url, $send);
			if ( ! $ok) $failed[] = $label;
		}
		$lines[] = self::verdict($failed);
		return $lines;
	}

	/** @return array [TRUE bila ada jawaban HTTP apa pun, baris keterangan] */
	public static function check($label, $url, callable $send)
	{
		$start = microtime(TRUE);
		try{
			list($status, $body) = call_user_func($send, $url);
		}
		catch (Throwable $e){
			return array(FALSE, $label.': GAGAL — '.$e->getMessage());
		}
		$sec = number_format(microtime(TRUE) - $start, 1, ',', '');
		return array(TRUE, $label.': OK — HTTP '.$status.', '.$sec.' dtk, '.self::shape($body));
	}

	/** Bentuk jawaban tanpa isinya */
	public static function shape($body)
	{
		$json = json_decode((string) $body, TRUE);
		return is_array($json) ? 'JSON '.count($json).' kunci' : strlen((string) $body).' bita bukan JSON';
	}

	/** @param string[] $failed label alamat yang gagal */
	public static function verdict(array $failed)
	{
		if ( ! $failed) return 'Kesimpulan: server bisa terhubung ke Mark-Vu — laporan dapat diambil oleh server.';
		return 'Kesimpulan: server TIDAK bisa terhubung ke '.implode(', ', $failed).' — bagian itu perlu diambil lewat tablet BA.';
	}

	public static function send($url)
	{
		return Http_stream::send('Mark-Vu', $url, array('method' => 'GET', 'timeout' => self::TIMEOUT,
			'header' => "User-Agent: PrimaField-cek/1\r\nAccept: application/json"));
	}
}

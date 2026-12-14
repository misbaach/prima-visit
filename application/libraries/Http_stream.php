<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Permintaan HTTPS lewat stream bawaan PHP (allow_url_fopen), dipakai Ufi_api & Jubelio_api bila curl_exec dinonaktifkan
 * hosting. Sertifikat & nama host selalu diperiksa.
 * Penyebab asli galat koneksi (DNS, waktu habis, sertifikat) ditangkap dengan penangan galat sementara: error_get_last()
 * kosong di aplikasi karena penangan galat CodeIgniter "menelan" peringatan ber-@ (log server 14 Des 2026: "tanpa jawaban").
 */
class Http_stream {

	/** kata kunci pesan PHP → keterangan singkat untuk Admin */
	const HINTS = array('getaddrinfo' => 'DNS gagal', 'timed out' => 'waktu habis', 'refused' => 'koneksi ditolak',
		'certificate' => 'sertifikat HTTPS', 'SSL' => 'sertifikat HTTPS');

	/**
	 * @param string $label awal pesan galat, mis. 'Jubelio'
	 * @param array  $http  opsi konteks 'http' (method, header, content, timeout)
	 * @return array [kode status HTTP, isi jawaban]; RuntimeException "<label> tidak bisa dihubungi (…): <penyebab>"
	 */
	public static function send($label, $url, array $http)
	{
		$ctx = stream_context_create(array('http' => $http + array('ignore_errors' => TRUE),
			'ssl' => array('verify_peer' => TRUE, 'verify_peer_name' => TRUE)));
		$cause = NULL;
		set_error_handler(function ($no, $message) use (&$cause) { $cause = $message; return TRUE; });
		try{ $raw = file_get_contents($url, FALSE, $ctx); }
		finally{ restore_error_handler(); }
		$status = isset($http_response_header) ? self::status_of($http_response_header) : 0;
		if ($raw === FALSE || ! $status) throw new RuntimeException($label.' tidak bisa dihubungi'.self::reason($cause));
		return array($status, $raw);
	}

	/** @param string[] $headers baris header jawaban stream; @return int kode status terakhir (setelah pengalihan), 0 bila tidak ada */
	public static function status_of(array $headers)
	{
		$status = 0;
		foreach ($headers as $line) if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) $status = (int) $m[1];
		return $status;
	}

	/** @return string ' (keterangan): pesan PHP tanpa URL', atau ': tanpa jawaban' bila PHP tidak memberi alasan */
	public static function reason($message)
	{
		if ( ! $message) return ': tanpa jawaban';
		$message = preg_replace('/^\w+\([^)]*\):\s*(Failed to open stream:\s*)?/i', '', $message);
		foreach (self::HINTS as $key => $hint) if (stripos($message, $key) !== FALSE) return ' ('.$hint.'): '.substr($message, 0, 300);
		return ': '.substr($message, 0, 300);
	}
}

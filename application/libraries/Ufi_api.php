<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Penghubung API data pabrik (United Farmatic, koleksi "module ba"): POST JSON ke <base_url><endpoint>, hasilnya daftar baris.
 * Pengaturan di app.local.php → $app_local['ufi_api'] (base_url, token → header BZ-TOKEN, session_token → header sessionToken).
 * Env PF_UFI_API_BASE menimpa base_url. Uji otomatis memakai file://<folder>/ berisi <endpoint>.json, jadi tidak pernah
 * memanggil API sungguhan. Sertifikat HTTPS selalu diperiksa.
 * Tanpa curl (hosting cPanel 8 Des 2026: curl_exec dinonaktifkan penyedia) → cadangan stream HTTPS bawaan PHP (allow_url_fopen).
 */
class Ufi_api {

	const DEFAULT_BASE = 'https://ufiapi.unitedfarmatic.com/api/ba-modules-report/';
	const TIMEOUT      = 60;

	/** @var array base_url, token, session_token */
	protected $config;

	public function __construct(array $config = array())
	{
		$defaults     = array('base_url' => self::DEFAULT_BASE, 'token' => '', 'session_token' => '');
		$this->config = array_merge($defaults, array_filter($config, 'strlen'));
		if (getenv('PF_UFI_API_BASE')) $this->config['base_url'] = getenv('PF_UFI_API_BASE');
	}

	/**
	 * @param string $endpoint mis. 'store', 'employee', 'visit_store'
	 * @return array daftar baris (array asosiatif); RuntimeException bila gagal dihubungi atau jawabannya bukan daftar
	 */
	public function fetch($endpoint, array $body = array())
	{
		$base = rtrim($this->config['base_url'], '/').'/';
		$raw  = strpos($base, 'file://') === 0
			? $this->_read_file(substr($base, 7).$endpoint.'.json')
			: $this->_post($base.$endpoint, $body);
		$data = json_decode($raw, TRUE);
		if ( ! is_array($data) || ($data && array_keys($data) !== range(0, count($data) - 1))){
			throw new RuntimeException('API '.$endpoint.': jawaban bukan daftar data.');
		}
		return $data;
	}

	protected function _read_file($path)
	{
		if ( ! is_file($path)) throw new RuntimeException('API (berkas uji) tidak ditemukan: '.basename($path));
		return (string) file_get_contents($path);
	}

	protected function _post($url, array $body)
	{
		return function_exists('curl_exec') ? $this->_post_curl($url, $body) : $this->_post_stream($url, $body);
	}

	/**
	 * Cadangan bila curl_exec tidak tersedia: stream HTTPS PHP, sertifikat & nama host tetap diverifikasi.
	 * Butuh allow_url_fopen = On (PHP Selector → Options).
	 */
	protected function _post_stream($url, array $body)
	{
		if ( ! filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)){
			throw new RuntimeException('API tidak bisa dihubungi: curl & allow_url_fopen nonaktif di PHP server '
				.'(aktifkan allow_url_fopen di Select PHP Version → Options).');
		}
		$http = array('method' => 'POST', 'header' => implode("\r\n", $this->_headers()), 'content' => json_encode((object) $body),
			'timeout' => self::TIMEOUT, 'ignore_errors' => TRUE);
		$ctx  = stream_context_create(array('http' => $http, 'ssl' => array('verify_peer' => TRUE, 'verify_peer_name' => TRUE)));
		$raw  = @file_get_contents($url, FALSE, $ctx);
		$status = isset($http_response_header) ? self::status_of($http_response_header) : 0;
		if ($raw === FALSE || ! $status) throw new RuntimeException('API tidak bisa dihubungi: '.self::_last_error());
		if ($status !== 200) throw new RuntimeException('API menjawab HTTP '.$status.'.');
		return $raw;
	}

	/** @param string[] $headers baris header jawaban stream; @return int kode status terakhir (setelah pengalihan), 0 bila tidak ada */
	public static function status_of(array $headers)
	{
		$status = 0;
		foreach ($headers as $line) if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) $status = (int) $m[1];
		return $status;
	}

	protected static function _last_error()
	{
		$e = error_get_last();
		return $e ? preg_replace('/^file_get_contents\([^)]*\):\s*/', '', $e['message']) : 'tanpa jawaban';
	}

	protected function _post_curl($url, array $body)
	{
		$ch = curl_init($url);
		curl_setopt_array($ch, array(
			CURLOPT_POST => TRUE, CURLOPT_POSTFIELDS => json_encode((object) $body), CURLOPT_RETURNTRANSFER => TRUE,
			CURLOPT_TIMEOUT => self::TIMEOUT, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_SSL_VERIFYPEER => TRUE, CURLOPT_SSL_VERIFYHOST => 2,
			CURLOPT_HTTPHEADER => $this->_headers(),
		));
		$raw    = curl_exec($ch);
		$status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
		$error  = curl_error($ch);
		curl_close($ch);
		if ($raw === FALSE) throw new RuntimeException('API tidak bisa dihubungi: '.$error);
		if ($status !== 200) throw new RuntimeException('API menjawab HTTP '.$status.'.');
		return $raw;
	}

	protected function _headers()
	{
		$headers = array('Content-Type: application/json', 'Accept: application/json', 'User-Agent: PrimaField-sinkron/1.0');
		if ($this->config['token'] !== '') $headers[] = 'BZ-TOKEN: '.$this->config['token'];
		if ($this->config['session_token'] !== '') $headers[] = 'sessionToken: '.$this->config['session_token'];
		return $headers;
	}
}

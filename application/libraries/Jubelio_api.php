<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Penghubung API Jubelio (hanya-baca) untuk sinkron penjualan POS Primaderma Center (migrasi 069).
 * Login POST <base>login {email, password} → token (header Authorization: Bearer), lalu GET JSON. Pengaturan: config/jubelio.php.
 * Uji otomatis memakai base file://<folder>/ berisi <path dengan "/" → "_">.json (mis. sales_orders_completed.json,
 * sales_orders_501.json), jadi tidak pernah memanggil API sungguhan. Sertifikat HTTPS selalu diperiksa.
 * Tanpa curl (hosting cPanel: curl_exec dinonaktifkan) → stream HTTPS bawaan PHP (allow_url_fopen), sama dengan Ufi_api.
 * Galat sesaat (tidak bisa dihubungi / DNS / waktu habis, HTTP 429 / 502 / 503 / 504) dicoba ulang SEKALI setelah jeda
 * (config retry_wait, detik); galat lain (mis. login salah) langsung dilaporkan.
 */
class Jubelio_api {

	const TIMEOUT   = 60;
	const PAGE_SIZE = 100;
	const RETRY_STATUS = array(429, 502, 503, 504);

	/** @var array base_url, email, password, retry_wait */
	protected $config;
	/** @var string|NULL token login (berlaku selama satu sinkron) */
	protected $token;

	public function __construct(array $config = array())
	{
		$defaults = array('base_url' => 'https://api2.jubelio.com/', 'email' => '', 'password' => '', 'retry_wait' => 5);
		$this->config = array_merge($defaults, $config);
	}

	/** @return array jawaban JSON; RuntimeException bila gagal dihubungi atau bukan JSON */
	public function get($path, array $query = array())
	{
		$base = rtrim($this->config['base_url'], '/').'/';
		if (strpos($base, 'file://') === 0) return $this->_decode($path, $this->_read_file(substr($base, 7), $path));
		$url = $base.ltrim($path, '/').($query ? '?'.http_build_query($query) : '');
		list($status, $raw) = $this->_send('GET', $url, $this->_auth());
		if ($status === 401){
			$this->token = NULL;
			list($status, $raw) = $this->_send('GET', $url, $this->_auth());
		}
		if ($status !== 200) throw new RuntimeException('Jubelio '.$path.' menjawab HTTP '.$status.'.');
		return $this->_decode($path, $raw);
	}

	/**
	 * Baca semua halaman daftar (page, pageSize; jawaban {data, totalCount}), tiap baris diteruskan ke $each.
	 * @return int jumlah baris yang dibaca; berhenti di $max_pages halaman (pengaman)
	 */
	public function each_row($path, array $query, callable $each, $max_pages = 300)
	{
		$seen = 0;
		for ($page = 1; $page <= $max_pages; $page++){
			$res  = $this->get($path, array('page' => $page, 'pageSize' => self::PAGE_SIZE) + $query);
			$rows = isset($res['data']) && is_array($res['data']) ? $res['data'] : array();
			foreach ($rows as $row) $each($row);
			$seen += count($rows);
			if ( ! $rows || $seen >= (int) (isset($res['totalCount']) ? $res['totalCount'] : 0)) break;
		}
		return $seen;
	}

	/** @return string[] header permintaan ber-token (login sekali per sinkron) */
	protected function _auth()
	{
		if ($this->token === NULL) $this->token = $this->_login();
		return array('Authorization: Bearer '.$this->token, 'Accept: application/json');
	}

	protected function _login()
	{
		if ($this->config['email'] === '' || $this->config['password'] === ''){
			throw new RuntimeException('Akun Jubelio belum diisi (application/config/jubelio.local.php).');
		}
		$body = json_encode(array('email' => $this->config['email'], 'password' => $this->config['password']));
		$url  = rtrim($this->config['base_url'], '/').'/login';
		list($status, $raw) = $this->_send('POST', $url, array('Content-Type: application/json'), $body);
		$data = json_decode((string) $raw, TRUE);
		if ($status !== 200 || empty($data['token'])){
			throw new RuntimeException('Login Jubelio gagal (HTTP '.$status.'). Periksa akun di jubelio.local.php.');
		}
		return (string) $data['token'];
	}

	protected function _decode($path, $raw)
	{
		$data = json_decode((string) $raw, TRUE);
		if ( ! is_array($data)) throw new RuntimeException('Jubelio '.$path.': jawaban bukan JSON.');
		return $data;
	}

	protected function _read_file($folder, $path)
	{
		$file = $folder.str_replace('/', '_', trim($path, '/')).'.json';
		if ( ! is_file($file)) throw new RuntimeException('Jubelio (berkas uji) tidak ditemukan: '.basename($file));
		return (string) file_get_contents($file);
	}

	/** @return array [kode status HTTP, isi jawaban]; galat sesaat dicoba ulang sekali */
	protected function _send($method, $url, array $headers, $body = NULL)
	{
		$curl = function_exists('curl_exec');
		if ( ! $curl && ! filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)){
			throw new RuntimeException('Jubelio tidak bisa dihubungi: curl & allow_url_fopen nonaktif di PHP server.');
		}
		$args = array($method, $url, array_merge($headers, array('User-Agent: PrimaField-sinkron/1.0')), $body);
		try{
			$result = $this->_transport($curl, $args);
			if ( ! in_array($result[0], self::RETRY_STATUS, TRUE)) return $result;
		}
		catch (RuntimeException $e){   // tidak bisa dihubungi (DNS, koneksi putus, waktu habis)
		}
		sleep((int) $this->config['retry_wait']);
		return $this->_transport($curl, $args);
	}

	/** @param array $args method, url, headers, body */
	protected function _transport($curl, array $args)
	{
		return $curl ? $this->_send_curl(...$args) : $this->_send_stream(...$args);
	}

	protected function _send_stream($method, $url, array $headers, $body)
	{
		$http = array('method' => $method, 'header' => implode("\r\n", $headers), 'timeout' => self::TIMEOUT, 'ignore_errors' => TRUE);
		if ($body !== NULL) $http['content'] = $body;
		$ctx = stream_context_create(array('http' => $http, 'ssl' => array('verify_peer' => TRUE, 'verify_peer_name' => TRUE)));
		$raw = @file_get_contents($url, FALSE, $ctx);
		$status = isset($http_response_header) ? self::_status($http_response_header) : 0;
		if ($raw === FALSE || ! $status) throw new RuntimeException('Jubelio tidak bisa dihubungi.');
		return array($status, $raw);
	}

	/** @param string[] $headers baris header jawaban stream; @return int kode status terakhir (setelah pengalihan) */
	protected static function _status(array $headers)
	{
		$status = 0;
		foreach ($headers as $line) if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) $status = (int) $m[1];
		return $status;
	}

	protected function _send_curl($method, $url, array $headers, $body)
	{
		$ch = curl_init($url);
		curl_setopt_array($ch, array(CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => TRUE, CURLOPT_TIMEOUT => self::TIMEOUT,
			CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_SSL_VERIFYPEER => TRUE, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_HTTPHEADER => $headers));
		if ($body !== NULL) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
		$raw    = curl_exec($ch);
		$status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
		$error  = curl_error($ch);
		curl_close($ch);
		if ($raw === FALSE) throw new RuntimeException('Jubelio tidak bisa dihubungi: '.$error);
		return array($status, $raw);
	}
}

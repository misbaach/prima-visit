<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Laporan cek kulit Mark-Vu (Analisis Kulit Retail, docs/keputusan/2026-12-24-markvu-retail.md) — fungsi murni tanpa database,
 * diuji di tools/tests/unit/markvu_laporan.php.
 * - parse_link: tautan dari QR alat → kode pemeriksaan (cfxh), kode toko vendor (jgbm), tautan baku.
 * - normalize: jawaban API vendor (GetReportResultItemNewVersion + GetSkinMeasurement, diambil TABLET karena server cPanel tidak
 *   bisa membuka port 8871 — hasil Tahap 0) → ringkasan yang disimpan. Kiriman tablet tidak dipercaya begitu saja: kode harus
 *   cocok dengan tautan, angka dibatasi, teks dipotong & tanpa tag, foto hanya dari server foto Mark-Vu.
 * Arti kode vendor (dibaca dari tampilan laporan Mark-Vu): xb 1 = laki-laki, lainnya perempuan; jcz = nilai 0–100;
 * dlcfgjz = tingkat 1 (merah, paling bermasalah) … 5 (hijau, paling baik).
 */
class Markvu_report {

	const HOST       = 'aisiausa.umersoft.com';
	const LINK_PORT  = 8861;
	const API        = 'https://aisiausa.umersoft.com:8871/api/AisiaO1/';
	const PHOTO_HOST = 'android-o1-images-usa.oss-accelerate.aliyuncs.com';
	const UUID       = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';
	const MAX_JSON   = 524288;   // batas satu jawaban API yang dikirim tablet (laporan asli ±40 KB)
	/** kelompok skor: kunci simpan => [kunci laporan, daftar] */
	const GROUPS  = array('permukaan' => array('sc', 'ScoresSc'), 'dalam' => array('bc', 'ScoresBc'));
	const DETAILS = array('minyak_t' => 'PzTItem', 'minyak_u' => 'PzUItem', 'warna' => 'FsItem');
	const TEXTS   = array('kesimpulan' => 'zhcfjg', 'perhatian' => 'zhcfzysx', 'saran' => 'zhcfhfjy');
	const LEVELS  = array(1 => 'Sangat perlu perawatan', 2 => 'Perlu perawatan', 3 => 'Cukup', 4 => 'Baik', 5 => 'Sangat baik');
	const MAX_ITEMS  = 12;
	const MAX_PHOTOS = 20;

	/**
	 * @param string $url isi QR / tautan yang ditempel
	 * @return array|NULL cfxh, jgbm (huruf kecil), tautan (bentuk baku); NULL bila bukan tautan laporan Mark-Vu
	 */
	public static function parse_link($url)
	{
		$p = parse_url(trim((string) $url));
		if ( ! $p || strtolower(isset($p['scheme']) ? $p['scheme'] : '') !== 'https') return NULL;
		$port = isset($p['port']) ? (int) $p['port'] : 443;
		if (strtolower(isset($p['host']) ? $p['host'] : '') !== self::HOST || $port !== self::LINK_PORT) return NULL;
		parse_str(isset($p['query']) ? $p['query'] : '', $q);
		$cfxh = strtolower(isset($q['cfxh']) ? (string) $q['cfxh'] : '');
		$jgbm = strtolower(isset($q['jgbm']) ? (string) $q['jgbm'] : '');
		if ( ! preg_match(self::UUID, $cfxh) || ! preg_match(self::UUID, $jgbm)) return NULL;
		$query = http_build_query(array('activeKey' => 2, 'jgbm' => $jgbm, 'cfxh' => $cfxh, 'xtyy' => 'Indonesia'));
		return array('cfxh' => $cfxh, 'jgbm' => $jgbm, 'tautan' => 'https://'.self::HOST.':'.self::LINK_PORT.'/index.html?'.$query);
	}

	/** @return array alamat API yang dibuka tablet untuk satu pemeriksaan */
	public static function api_urls($cfxh)
	{
		return array('laporan' => self::API.'GetReportResultItemNewVersion?cfxh='.$cfxh.'&xtyy=Indonesia',
			'pengukuran' => self::API.'GetSkinMeasurement?cfxh='.$cfxh);
	}

	/**
	 * @param array  $link    hasil parse_link
	 * @param string $report  JSON jawaban GetReportResultItemNewVersion
	 * @param string $measure JSON jawaban GetSkinMeasurement
	 * @return array tanggal, nomor_cek, skor, usia_kulit, masalah_utama, profil, permukaan, dalam, rincian, teks, foto
	 */
	public static function normalize(array $link, $report, $measure)
	{
		$r = self::_api_data($report);
		$m = self::_api_data($measure);
		self::_assert_same($link, $r, $m);
		return array(
			'tanggal'       => self::_date($m, 'cfrq', 'Tanggal pemeriksaan di laporan tidak terbaca.'),
			'nomor_cek'     => self::text($m, 'cfh', 30),
			'skor'          => self::number($r, 'zhjcz', 0, 100),
			'usia_kulit'    => self::number($r, 'PredictAge', 1, 120),
			'masalah_utama' => self::text(self::_arr($r, 'SeriousProblem'), 'SkinIndicators', 100),
			'profil'        => self::profile(self::_arr($r, 'Hyxx')),
		) + self::_scores($r) + array('rincian' => self::_details($r), 'teks' => self::_texts($r), 'foto' => self::photos($r));
	}

	/** @return array isi api_data dari jawaban vendor; Domain_exception bila bukan jawaban sukses */
	protected static function _api_data($json)
	{
		$json = (string) $json;
		if (strlen($json) > self::MAX_JSON) throw new Domain_exception('Laporan Mark-Vu terlalu besar. Pindai ulang QR-nya.');
		$data = self::_data(json_decode($json, TRUE));
		$missing = 'Laporan Mark-Vu tidak ditemukan. Pastikan QR berasal dari alat Mark-Vu lalu pindai ulang.';
		if ($data === NULL) throw new Domain_exception($missing);
		return $data;
	}

	/** @param mixed $answer jawaban vendor yang sudah di-decode @return array|NULL isi api_data; NULL bila bukan jawaban sukses */
	protected static function _data($answer)
	{
		$ok = is_array($answer) && ! empty($answer['success']) && isset($answer['api_data']) && is_array($answer['api_data']);
		return $ok ? $answer['api_data'] : NULL;
	}

	/** Kode di jawaban harus sama dengan tautan (data dikirim tablet — tidak boleh tertukar dengan pemeriksaan lain) */
	protected static function _assert_same(array $link, array $r, array $m)
	{
		$same = strtolower(self::text($m, 'cfxh', 36)) === $link['cfxh'] && strtolower(self::text($r, 'Jgbm', 36)) === $link['jgbm']
			&& self::text($r, 'cfh', 30) !== '' && self::text($r, 'cfh', 30) === self::text($m, 'cfh', 30);
		if ( ! $same) throw new Domain_exception('Isi laporan tidak cocok dengan QR yang dipindai. Pindai ulang QR-nya.');
	}

	/** Profil customer yang diketik di alat (bisa kosong/salah — diperiksa BA sebelum disimpan) */
	public static function profile(array $h)
	{
		$xb = self::text($h, 'xb', 2);
		return array(
			'nama'          => self::text($h, 'xm', 150),
			'no_hp'         => preg_replace('/\D/', '', self::text($h, 'sjhm', 25)),
			'gender'        => $xb === '' ? NULL : ($xb === '1' ? 'Laki-laki' : 'Perempuan'),
			'tanggal_lahir' => self::_birth(self::text($h, 'csrq', 10)),
		);
	}

	/** @return array permukaan, dalam: daftar skor (kode, nama, nilai, tingkat, keterangan) */
	protected static function _scores(array $r)
	{
		$out = array();
		foreach (self::GROUPS as $key => $path){
			$list = self::_arr(self::_arr($r, $path[0]), $path[1]);
			$out[$key] = array_values(array_filter(array_map(array(__CLASS__, 'score'), array_slice($list, 0, self::MAX_ITEMS))));
		}
		return $out;
	}

	/** @return array|NULL satu skor; NULL bila nama/nilai tidak ada */
	public static function score($item)
	{
		$item = is_array($item) ? $item : array();
		$row  = array('kode' => preg_replace('/\D/', '', self::text($item, 'jclx', 10)), 'nama' => self::text($item, 'jcmc', 60),
			'nilai' => self::number($item, 'jcz', 0, 100), 'tingkat' => self::number($item, 'dlcfgjz', 1, 5),
			'keterangan' => self::text($item, 'jcqjmc', 60));
		return $row['nama'] === '' || $row['nilai'] === NULL ? NULL : $row;
	}

	/** @return array minyak_t, minyak_u, warna: nama, nilai, tingkat, ringkas, uraian, perhatian (yang ada saja) */
	protected static function _details(array $r)
	{
		$out = array();
		foreach (self::DETAILS as $key => $src){
			$x = self::_arr($r, $src);
			$row = array('nama' => self::text($x, 'Jcmc', 60), 'nilai' => self::number($x, 'jcz', 0, 100),
				'tingkat' => self::number($x, 'dlcfgjz', 1, 5), 'ringkas' => self::text($x, 'Rcqj', 100),
				'uraian' => self::text($x, 'ResultDesc', 2000), 'perhatian' => self::text($x, 'Attention', 2000));
			if ($row['nama'] !== '') $out[$key] = $row;
		}
		return $out;
	}

	protected static function _texts(array $r)
	{
		$out = array();
		foreach (self::TEXTS as $key => $src) $out[$key] = self::text($r, $src, 3000);
		return $out;
	}

	/**
	 * Foto laporan (diunduh server — Tahap 2, Markvu_photo_model): wajah cahaya putih, rincian (sebum T/U, warna), tiap dimensi.
	 * @return array[] url (hanya https di server foto Mark-Vu, tanpa duplikat), label
	 */
	public static function photos(array $r)
	{
		$list = array(array(isset($r['WhiteImage']) ? $r['WhiteImage'] : NULL, 'Wajah (cahaya putih)'));
		foreach (self::DETAILS as $src) $list[] = self::_photo(self::_arr($r, $src), 'Image', 'Jcmc');
		foreach (self::_arr($r, 'Dimension') as $d) if (is_array($d)) $list[] = self::_photo($d, 'yx_dz', 'jcmc');
		$out = array();
		foreach ($list as $p){
			if (self::photo_url($p[0]) && ! isset($out[$p[0]])) $out[$p[0]] = array('url' => $p[0], 'label' => $p[1] ?: 'Foto analisis');
		}
		return array_slice(array_values($out), 0, self::MAX_PHOTOS);
	}

	/** @return array [alamat foto | NULL, label] dari satu item laporan */
	protected static function _photo(array $item, $url_key, $label_key)
	{
		return array(isset($item[$url_key]) ? $item[$url_key] : NULL, self::text($item, $label_key, 100));
	}

	/** Alamat foto yang boleh diunduh server: https, host server foto Mark-Vu, ≤ 300 karakter (juga dicek ulang saat mengunduh) */
	public static function photo_url($url)
	{
		return is_string($url) && strlen($url) <= 300 && parse_url($url, PHP_URL_SCHEME) === 'https'
			&& parse_url($url, PHP_URL_HOST) === self::PHOTO_HOST && parse_url($url, PHP_URL_PORT) === NULL;
	}

	/** Teks dari jawaban vendor: string/angka saja, tanpa tag & karakter kendali, dipotong */
	public static function text(array $a, $key, $max)
	{
		$v = isset($a[$key]) && (is_string($a[$key]) || is_int($a[$key]) || is_float($a[$key])) ? (string) $a[$key] : '';
		$v = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', strip_tags($v)));
		return mb_substr($v, 0, $max);
	}

	/** @return int|NULL bilangan bulat dalam batas; NULL bila kosong / bukan angka / di luar batas */
	public static function number(array $a, $key, $min, $max)
	{
		$v = self::text($a, $key, 10);
		if ( ! preg_match('/^\d+$/', $v)) return NULL;
		$n = (int) $v;
		return $n >= $min && $n <= $max ? $n : NULL;
	}

	protected static function _arr(array $a, $key)
	{
		return isset($a[$key]) && is_array($a[$key]) ? $a[$key] : array();
	}

	/** Tanggal pemeriksaan (zona waktu alat bisa lebih maju — boleh sampai besok) */
	protected static function _date(array $a, $key, $error)
	{
		$v = self::text($a, $key, 10);
		$d = DateTime::createFromFormat('!Y-m-d', $v);
		$ok = $d && $d->format('Y-m-d') === $v && $v >= '2020-01-01' && $v <= date('Y-m-d', strtotime('+1 day'));
		if ( ! $ok) throw new Domain_exception($error);
		return $v;
	}

	/** @return string|NULL tanggal lahir yang masuk akal (bukan masa depan, setelah 1900) */
	protected static function _birth($v)
	{
		$d = DateTime::createFromFormat('!Y-m-d', $v);
		return $d && $d->format('Y-m-d') === $v && $v > '1900-01-01' && $v < date('Y-m-d') ? $v : NULL;
	}
}

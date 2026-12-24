<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Markvu_report.php';

/**
 * Laporan lengkap Mark-Vu — Tahap 3A (docs/keputusan/2026-12-24-markvu-retail.md). Fungsi murni tanpa database, diuji di
 * tools/tests/unit/markvu_lengkap.php.
 * Satu cek kulit memotret 3 sisi wajah (depan, kiri, kanan), tiap sisi punya kode pemeriksaan (cfxh) sendiri; QR menunjuk salah
 * satunya. Tablet mengambil semuanya lalu mengirim kiriman `lengkap` (JSON):
 *   sisi = jawaban GetCfxxkByCffz (daftar sisi satu sesi); data[cfxh] = { laporan: GetReportResultItemNewVersion,
 *   baumann: GetJffxResultItems, cahaya: GetFacePhotosNew (sisi depan saja), indikator: { kode: GetPfjcResultItem } }.
 * Kiriman tidak dipercaya begitu saja: sesi (cffz) harus sama dengan QR, kode toko & nomor cek tiap sisi cocok, setiap jawaban
 * indikator/Baumann/foto milik sisinya; angka dibatasi, teks dipotong & tanpa tag, foto hanya dari server foto Mark-Vu.
 * Nama indikator, kategori & jenis cahaya dari peta sendiri (label alat kadang salah bahasa). Rekomendasi produk alat tidak diambil.
 * Foto: sisi depan = wajah + 9 cahaya (1200 px) + gambar tiap indikator (800 px); sisi kiri & kanan = foto wajah saja.
 */
class Markvu_full_report extends Markvu_report {

	const MAX_FULL = 2097152;   // kiriman 3 sisi ±300 KB
	const MISMATCH = 'Data 3 sisi wajah tidak cocok dengan QR yang dipindai. Pindai ulang QR-nya.';
	const SIDES = array('FRONT' => 'depan', 'LEFT' => 'kiri', 'RIGHT' => 'kanan');
	const SIDE_LABELS = array('depan' => 'Depan', 'kiri' => 'Kiri', 'kanan' => 'Kanan');
	const CATEGORIES = array('kualitas' => 'Kualitas kulit', 'jerawat' => 'Jerawat', 'sensitif' => 'Sensitivitas',
		'pigmen' => 'Pigmentasi', 'penuaan' => 'Penuaan', 'fluoresen' => 'Zat fluoresen', 'matahari' => 'Perlindungan matahari');
	/** kode indikator alat => [kategori, nama] */
	const INDICATORS = array(
		1000 => array('kualitas', 'Sebum zona T'), 1001 => array('kualitas', 'Sebum zona U'), 1010 => array('kualitas', 'Pori-pori'),
		1011 => array('kualitas', 'Komedo'), 1018 => array('kualitas', 'Warna ungu (porfirin)'),
		1012 => array('jerawat', 'Jerawat'), 1013 => array('jerawat', 'Jerawat di sinar UV'),
		1023 => array('jerawat', 'Peta panas jerawat'),
		1015 => array('sensitif', 'Sensitivitas'), 1016 => array('sensitif', 'Kemerahan'),
		1017 => array('sensitif', 'Peta panas kemerahan'),
		1006 => array('pigmen', 'Flek gelap'), 1008 => array('pigmen', 'Pigmentasi'), 1022 => array('pigmen', 'Peta panas pigmen'),
		1003 => array('penuaan', 'Kerutan'), 1004 => array('penuaan', 'Tekstur'),
		1019 => array('fluoresen', 'Zat fluoresen'), 1024 => array('matahari', 'Tabir surya'),
	);
	const LIGHTS = array('WHITE' => 'Cahaya putih', 'CROSS_PL' => 'Polarisasi silang', 'HOR_PL' => 'Polarisasi sejajar',
		'UV' => 'Sinar UV', 'WOOD' => 'Lampu Wood', 'BLACK' => 'Cahaya hitam', 'BROWN' => 'Lapisan cokelat', 'ERYTHROID' => 'Lapisan merah',
		'HEAT' => 'Peta panas');
	/** huruf skala Baumann => arti */
	const BAUMANN = array('O' => 'Berminyak', 'D' => 'Kering', 'S' => 'Sensitif', 'R' => 'Tahan iritasi', 'P' => 'Berpigmen',
		'N' => 'Tidak berpigmen', 'W' => 'Rentan kerut', 'T' => 'Kencang');
	/** daftar tingkat di laporan sisi: kunci simpan => kunci laporan */
	const LISTS = array('jenis_kulit' => 'SkinTypeList', 'jerawat' => 'AcneTypeList', 'sensitif' => 'SensitiveTypeList',
		'pigmen' => 'ColorSpotType', 'penuaan' => 'AgingTypeList', 'serius' => 'SeriousTypeList', 'sedang' => 'ModerateTypeList');
	const PROBLEMS = array('serius' => 'SeriousProblem', 'sedang' => 'ModerateProblem', 'umum' => 'ModerateGeneralProblem');
	const VENDOR_CODES = array('jclx', 'wtsx', 'fz', 'sfJcz');
	const PHOTO_SIDE     = 1200;
	const INDICATOR_SIDE = 800;
	const MAX_FULL_PHOTOS = 40;
	const MAX_HISTORY     = 20;

	/**
	 * @param array  $link    hasil parse_link
	 * @param string $measure JSON GetSkinMeasurement sisi QR (sudah diperiksa Markvu_report::normalize)
	 * @param string $json    kiriman tablet
	 * @return array sisi (depan | kiri | kanan => ringkasan sisi), foto[] (url, label, sisi, jenis, kode, ukuran)
	 */
	public static function read(array $link, $measure, $json)
	{
		$json = (string) $json;
		$in = strlen($json) <= self::MAX_FULL ? json_decode($json, TRUE) : NULL;
		if ( ! is_array($in)) throw new Domain_exception('Laporan lengkap Mark-Vu tidak terbaca. Pindai ulang QR-nya.');
		$cffz = strtolower(self::text(self::_api_data($measure), 'cffz', 36));
		$data = self::_arr($in, 'data');
		$out = array('sisi' => array(), 'foto' => array());
		foreach (self::_side_list($in, $link, $cffz) as $s){
			list($side, $photos) = self::_side($link, $s, self::_arr($data, $s['cfxh']));
			if ($side === NULL) continue;   // laporan sisi ini tidak terambil tablet
			$out['sisi'][$s['sisi']] = $side;
			$out['foto'] = array_merge($out['foto'], $photos);
		}
		if ( ! in_array($link['cfxh'], array_column($out['sisi'], 'cfxh'), TRUE)) throw new Domain_exception(self::MISMATCH);
		$out['foto'] = self::_unique_photos($out['foto']);
		return $out;
	}

	/** @return string ringkasan untuk pratinjau, mis. "3 sisi wajah · 54 indikator · 30 foto" */
	public static function summary(array $full)
	{
		$indicators = array_sum(array_map(function ($s) { return count($s['indikator']); }, $full['sisi']));
		return count($full['sisi']).' sisi wajah · '.$indicators.' indikator · '.count($full['foto']).' foto';
	}

	/**
	 * Ringkasan utama hasil (Tahap 3B): dari sisi depan bila laporan lengkap memuatnya, selain itu ringkasan sisi QR.
	 * @param array $report Markvu_report::normalize (+ lengkap) @return array skor, usia_kulit, masalah_utama ('' = tidak ada)
	 */
	public static function main(array $report)
	{
		if ( ! isset($report['lengkap']['sisi']['depan'])){
			return array('skor' => $report['skor'], 'usia_kulit' => $report['usia_kulit'], 'masalah_utama' => $report['masalah_utama']);
		}
		$front = $report['lengkap']['sisi']['depan'];
		return array('skor' => $front['skor'], 'usia_kulit' => $front['usia_kulit'], 'masalah_utama' => $front['masalah']['serius']);
	}

	/** @return string[] kode pemeriksaan semua sisi */
	public static function cfxh_list(array $full)
	{
		return array_values(array_column($full['sisi'], 'cfxh'));
	}

	/**
	 * Sisi wajah satu sesi (urut depan, kiri, kanan) — harus satu sesi dengan QR (cffz sama) & memuat QR-nya.
	 * @return array[] sisi, cfxh, nomor_cek
	 */
	protected static function _side_list(array $in, array $link, $cffz)
	{
		$list = self::_data(self::_arr($in, 'sisi'));
		if ($list === NULL || ! preg_match(self::UUID, $cffz)) throw new Domain_exception(self::MISMATCH);
		$out = array();
		foreach (array_slice($list, 0, count(self::SIDES)) as $s){
			$row = self::_side_row(is_array($s) ? $s : array(), $cffz);
			$twice = isset($out[$row['sisi']]) || in_array($row['cfxh'], array_column($out, 'cfxh'), TRUE);
			if ($twice) throw new Domain_exception(self::MISMATCH);
			$out[$row['sisi']] = $row;
		}
		if ( ! in_array($link['cfxh'], array_column($out, 'cfxh'), TRUE)) throw new Domain_exception(self::MISMATCH);
		return array_merge(array_intersect_key(array_flip(self::SIDES), $out), $out);
	}

	protected static function _side_row(array $s, $cffz)
	{
		$cjbw = self::text($s, 'cjbw', 10);
		$row = array('sisi' => isset(self::SIDES[$cjbw]) ? self::SIDES[$cjbw] : '', 'cfxh' => strtolower(self::text($s, 'cfxh', 36)),
			'nomor_cek' => self::text($s, 'cfh', 30));
		$ok = $row['sisi'] !== '' && preg_match(self::UUID, $row['cfxh']) && strtolower(self::text($s, 'cffz', 36)) === $cffz;
		if ( ! $ok || $row['nomor_cek'] === '') throw new Domain_exception(self::MISMATCH);
		return $row;
	}

	/** @return array [ringkasan sisi | NULL bila laporannya tidak ada, foto[]] */
	protected static function _side(array $link, array $s, array $d)
	{
		$r = self::_data(self::_arr($d, 'laporan'));
		if ($r === NULL) return array(NULL, array());
		$same = strtolower(self::text($r, 'Jgbm', 36)) === $link['jgbm'] && self::text($r, 'cfh', 30) === $s['nomor_cek'];
		if ( ! $same) throw new Domain_exception(self::MISMATCH);
		list($indicators, $images) = self::_indicators($s['cfxh'], self::_arr($d, 'indikator'));
		$side = array('cfxh' => $s['cfxh'], 'nomor_cek' => $s['nomor_cek'], 'skor' => self::number($r, 'zhjcz', 0, 100),
			'usia_kulit' => self::number($r, 'PredictAge', 1, 120), 'masalah' => self::_problems($r)) + self::_scores($r)
			+ array('rincian' => self::_details($r), 'teks' => self::_texts($r), 'daftar' => self::_lists($r),
				'indikator' => $indicators, 'baumann' => self::_baumann($s['cfxh'], self::_arr($d, 'baumann')),
				'riwayat' => self::_history($r), 'kode_alat' => self::_vendor_codes($r));
		return array($side, self::_side_photos($s, $r, self::_arr($d, 'cahaya'), $images));
	}

	/** @return array [kode => indikator (kategori, nama, nilai, tingkat, rentang, uraian, perhatian), kode => alamat gambar] */
	protected static function _indicators($cfxh, array $answers)
	{
		$out = $images = array();
		foreach (self::INDICATORS as $code => $def){
			$x = self::_data(isset($answers[$code]) ? $answers[$code] : NULL);
			if ($x === NULL) continue;   // indikator yang tidak dipakai alat / gagal diambil
			if (strtolower(self::text($x, 'Cfxh', 36)) !== $cfxh) throw new Domain_exception(self::MISMATCH);
			$out[$code] = array('kategori' => $def[0], 'nama' => $def[1], 'nilai' => self::value($x, 'jcz', 100),
				'tingkat' => self::number($x, 'dlcfgjz', 1, 5), 'rentang' => self::text($x, 'Rcqj', 100),
				'uraian' => self::text($x, 'ResultDesc', 2000), 'perhatian' => self::text($x, 'Attention', 2000));
			$images[$code] = isset($x['Image']) ? $x['Image'] : NULL;
		}
		return array($out, $images);
	}

	/** @return array|NULL tipe (mis. OSPW), nama, skala (huruf => nama, nilai, batas), kesimpulan, perhatian, saran */
	protected static function _baumann($cfxh, array $answer)
	{
		$b = self::_data($answer);
		if ($b === NULL) return NULL;
		$scale = array();
		foreach (array_slice(self::_arr($b, 'jffxs'), 0, count(self::BAUMANN)) as $x){
			$x = is_array($x) ? $x : array();
			if (strtolower(self::text($x, 'cfxh', 36)) !== $cfxh) throw new Domain_exception(self::MISMATCH);
			$k = self::text($x, 'fxbj', 1);
			if (isset(self::BAUMANN[$k])) $scale[$k] = array('nama' => self::BAUMANN[$k], 'nilai' => self::value($x, 'jcz', 1000),
				'batas' => self::value($x, 'csz', 1000));
		}
		return array('tipe' => preg_replace('/[^A-Z]/', '', strtoupper(self::text($b, 'wtms', 8))), 'nama' => self::text($b, 'wtmsMc', 100),
			'skala' => $scale, 'kesimpulan' => self::text($b, 'dlcfjg', 3000), 'perhatian' => self::text($b, 'dlcfzysx', 3000),
			'saran' => self::text($b, 'dlcfhfjy', 3000));
	}

	/** @return array jenis_kulit, jerawat, sensitif, pigmen, penuaan, serius, sedang: daftar skor (Markvu_report::score) */
	protected static function _lists(array $r)
	{
		$out = array();
		foreach (self::LISTS as $key => $src){
			$list = array_slice(self::_arr($r, $src), 0, self::MAX_ITEMS);
			$out[$key] = array_values(array_filter(array_map(array(__CLASS__, 'score'), $list)));
		}
		return $out;
	}

	/** @return array serius, sedang, umum: nama masalah kulit menurut alat */
	protected static function _problems(array $r)
	{
		$out = array();
		foreach (self::PROBLEMS as $key => $src) $out[$key] = self::text(self::_arr($r, $src), 'SkinIndicators', 300);
		return $out;
	}

	/** @return array[] skor total cek-cek sebelumnya menurut alat (tanggal, skor) — kode pemeriksaan lain tidak disimpan */
	protected static function _history(array $r)
	{
		$out = array();
		foreach (array_slice(self::_arr($r, 'zhjczList'), 0, self::MAX_HISTORY) as $x){
			$x = is_array($x) ? $x : array();
			$day = substr(self::text($x, 'lrsj', 19), 0, 10);
			$ok = DateTime::createFromFormat('!Y-m-d', $day) && self::number($x, 'zhjcz', 0, 100) !== NULL;
			if ($ok) $out[] = array('tanggal' => $day, 'skor' => self::number($x, 'zhjcz', 0, 100));
		}
		return $out;
	}

	/** Kode klasifikasi alat yang artinya belum diketahui — disimpan apa adanya (pendek) untuk tampilan berikutnya */
	protected static function _vendor_codes(array $r)
	{
		$out = array();
		foreach (self::VENDOR_CODES as $key) $out[$key] = self::text($r, $key, 20);
		return $out;
	}

	/** @return array[] foto sisi ini: wajah; sisi depan + 9 cahaya & gambar tiap indikator */
	protected static function _side_photos(array $s, array $r, array $light_answer, array $images)
	{
		$side = $s['sisi'];
		$name = self::SIDE_LABELS[$side].' · ';
		$white = isset($r['WhiteImage']) ? $r['WhiteImage'] : NULL;
		$list = array(self::_photo_row($white, $name.'Wajah', array('sisi' => $side, 'jenis' => 'wajah', 'kode' => NULL)));
		if ($side !== 'depan') return $list;
		foreach (array_slice(self::_arr((array) self::_data($light_answer), 'Yxcjs'), 0, 2 * count(self::LIGHTS)) as $x){
			$x = is_array($x) ? $x : array();
			if (strtolower(self::text($x, 'cfxh', 36)) !== $s['cfxh']) throw new Domain_exception(self::MISMATCH);
			$g = self::text($x, 'gplx', 10);
			$info = array('sisi' => $side, 'jenis' => 'cahaya', 'kode' => $g);
			if (isset(self::LIGHTS[$g])) $list[] = self::_photo_row(isset($x['yx_dz']) ? $x['yx_dz'] : NULL, $name.self::LIGHTS[$g], $info);
		}
		foreach ($images as $code => $url){
			$info = array('sisi' => $side, 'jenis' => 'indikator', 'kode' => (string) $code, 'ukuran' => self::INDICATOR_SIDE);
			$list[] = self::_photo_row($url, $name.self::INDICATORS[$code][1], $info);
		}
		return $list;
	}

	/** @param array $info sisi, jenis, kode (+ ukuran; bawaan PHOTO_SIDE) */
	protected static function _photo_row($url, $label, array $info)
	{
		return array('url' => $url, 'label' => $label) + $info + array('ukuran' => self::PHOTO_SIDE);
	}

	/** Hanya alamat server foto Mark-Vu, tanpa duplikat (gambar yang sama dipakai dua indikator cukup sekali), dibatasi */
	protected static function _unique_photos(array $list)
	{
		$out = array();
		foreach ($list as $p) if (self::photo_url($p['url']) && ! isset($out[$p['url']])) $out[$p['url']] = $p;
		return array_slice(array_values($out), 0, self::MAX_FULL_PHOTOS);
	}

	/** @return int|NULL angka 0…$max (pecahan dibulatkan); NULL bila kosong / bukan angka / di luar batas */
	public static function value(array $a, $key, $max)
	{
		$v = self::text($a, $key, 12);
		if ( ! preg_match('/^\d+(\.\d+)?$/', $v)) return NULL;
		$n = (int) round((float) $v);
		return $n <= $max ? $n : NULL;
	}
}

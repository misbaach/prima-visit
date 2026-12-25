<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Cocokkan teks wilayah pengiriman marketplace (Jubelio shipping_province / shipping_city / shipping_area) ke tabel wil_* —
 * Pembeli Online PDC (migrasi 110, keputusan 25 Des 2026). Tanpa database (uji unit tools/tests/unit/region_match.php):
 * data provinsi & kabupaten diberikan saat dibuat, kecamatan dibaca per kabupaten lewat $kecamatan(kode) lalu disimpan.
 * Kota: nama lengkap ("Kab. Bandung" = "Kabupaten Bandung", "Kota Adm. Jakarta Selatan" = "Kota Administrasi Jakarta Selatan")
 * dulu; bila tidak ada, nama tanpa "Kabupaten/Kota" ("Bandung") yang hanya satu; bila masih lebih dari satu, kabupaten yang
 * memiliki kecamatan itu. Provinsi (bila cocok) membatasi pilihan. Tidak yakin = NULL (teks aslinya tetap tersimpan & tampil).
 */
class Region_match {

	const ALIAS = array('kab' => 'kabupaten', 'kec' => 'kecamatan', 'adm' => '', 'administrasi' => '');

	/** @var array kode kabupaten => array(provinsi_kode, nama lengkap ternormalisasi, nama tanpa jenis) */
	protected $cities = array();
	/** @var array nama provinsi ternormalisasi => kode */
	protected $provinces = array();
	/** @var array kode kabupaten => array(nama kecamatan ternormalisasi => kode) */
	protected $districts = array();
	/** @var callable kode kabupaten → array(kode => nama kecamatan) */
	protected $loader;

	/**
	 * @param array    $provinsi  baris (kode, nama)
	 * @param array    $kabupaten baris (kode, provinsi_kode, nama)
	 * @param callable $kecamatan kode kabupaten → array(kode kecamatan => nama)
	 */
	public function __construct(array $provinsi, array $kabupaten, callable $kecamatan)
	{
		foreach ($provinsi as $p) $this->provinces[self::province_key($p['nama'])] = $p['kode'];
		foreach ($kabupaten as $k){
			$full = self::norm($k['nama']);
			$this->cities[$k['kode']] = array($k['provinsi_kode'], $full, self::bare($full));
		}
		$this->loader = $kecamatan;
	}

	/** @return array kabupaten_kode, kecamatan_kode — NULL bila tidak cocok dengan yakin */
	public function match($provinsi, $kota, $kecamatan)
	{
		$city = $this->city($provinsi, $kota, $kecamatan);
		return array('kabupaten_kode' => $city, 'kecamatan_kode' => $city === NULL ? NULL : $this->district($city, $kecamatan));
	}

	/** @return string|NULL kode kabupaten/kota */
	public function city($provinsi, $kota, $kecamatan = '')
	{
		$name = self::norm($kota);
		if ($name === '') return NULL;
		$key  = self::province_key($provinsi);
		$prov = isset($this->provinces[$key]) ? $this->provinces[$key] : NULL;
		$full = $this->_candidates(1, $name, $prov);
		if (count($full) === 1) return $full[0];
		$bare = $this->_candidates(2, self::bare($name), $prov);
		if (count($bare) <= 1) return $bare ? $bare[0] : NULL;
		$hits = array_values(array_filter($bare, function ($kode) use ($kecamatan) {
			return $this->district($kode, $kecamatan) !== NULL;
		}));
		return count($hits) === 1 ? $hits[0] : NULL;
	}

	/** @return string|NULL kode kecamatan di kabupaten itu */
	public function district($kabupaten_kode, $kecamatan)
	{
		if ( ! isset($this->districts[$kabupaten_kode])){
			$this->districts[$kabupaten_kode] = array();
			foreach (call_user_func($this->loader, $kabupaten_kode) as $kode => $nama){
				$this->districts[$kabupaten_kode][self::bare(self::norm($nama))] = $kode;
			}
		}
		$name = self::bare(self::norm($kecamatan));
		return $name !== '' && isset($this->districts[$kabupaten_kode][$name]) ? $this->districts[$kabupaten_kode][$name] : NULL;
	}

	/** Huruf kecil, tanpa isi kurung & tanda baca, "Kab." → "kabupaten", "Adm./Administrasi" dibuang */
	public static function norm($text)
	{
		$text  = preg_replace('/\([^)]*\)/', ' ', strtolower(trim((string) $text)));
		$words = preg_split('/[^a-z0-9]+/', $text, -1, PREG_SPLIT_NO_EMPTY);
		$words = array_map(function ($w) { return isset(self::ALIAS[$w]) ? self::ALIAS[$w] : $w; }, $words);
		return implode(' ', array_filter($words, 'strlen'));
	}

	/** Nama ternormalisasi tanpa kata jenis di depan (kabupaten / kota / kecamatan) */
	public static function bare($norm)
	{
		return preg_replace('/^(kabupaten|kota|kecamatan) /', '', $norm);
	}

	/** "Daerah Khusus Ibukota Jakarta" = "DKI Jakarta", "Daerah Istimewa Yogyakarta" = "DI Yogyakarta" = "D.I. Yogyakarta" */
	public static function province_key($text)
	{
		$alias = array('/^daerah khusus ibukota /' => 'dki ', '/^d k i /' => 'dki ', '/^daerah istimewa /' => 'di ', '/^d i /' => 'di ');
		return preg_replace(array_keys($alias), array_values($alias), self::norm($text));
	}

	/** @return string[] kode kabupaten yang namanya (kolom 1 = lengkap, 2 = tanpa jenis) sama, di provinsi itu bila diketahui */
	protected function _candidates($field, $name, $prov)
	{
		$found = array();
		foreach ($this->cities as $kode => $c){
			if ($c[$field] === $name && ($prov === NULL || $c[0] === $prov)) $found[] = $kode;
		}
		return $found;
	}
}

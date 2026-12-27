<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Cocokkan teks wilayah pengiriman marketplace (Jubelio shipping_province / shipping_city / shipping_area) ke tabel wil_* —
 * Pembeli Online PDC (migrasi 110, keputusan 25 Des 2026). Tanpa database (uji unit tools/tests/unit/region_match.php):
 * data provinsi & kabupaten diberikan saat dibuat, kecamatan dibaca per kabupaten lewat $kecamatan(kode) lalu disimpan.
 * Kota: nama lengkap ("Kab. Bandung" = "Kabupaten Bandung", "Kota Adm. Jakarta Selatan" = "Kota Administrasi Jakarta Selatan")
 * dulu; bila tidak ada, nama tanpa "Kabupaten/Kota" ("Bandung") yang hanya satu; bila masih lebih dari satu, kabupaten yang
 * memiliki kecamatan itu. Provinsi (bila cocok) membatasi pilihan. Tidak yakin = NULL (teks aslinya tetap tersimpan & tampil).
 * Revisi UI PR D (27 Des 2026): nama dibandingkan tanpa spasi ("Gunung Kidul" = "Gunungkidul"), akhiran kode kurir di kecamatan
 * dibuang ("Lengkong-BDO"), "Trenggalek Kota" = "Trenggalek", provinsi salah ketik dikenali dari kata terakhir bila hanya satu
 * ("D.Il. Yogyakarta"), dan kota yang bukan nama kabupaten (ibu kota kabupaten "Kepanjen", "Jakarta") dicari lewat kecamatan di
 * provinsi itu: kabupaten yang memiliki kecamatan pengiriman, lalu yang memiliki kecamatan bernama kota itu — masing-masing hanya
 * bila tepat satu.
 */
class Region_match {

	const ALIAS = array('kab' => 'kabupaten', 'kec' => 'kecamatan', 'adm' => '', 'administrasi' => '');
	const POINTS = array('', 'barat', 'timur', 'utara', 'selatan', 'tengah', 'tenggara', 'daya');

	/** @var array kode kabupaten => array(provinsi_kode, nama lengkap tanpa spasi, nama tanpa jenis & spasi) */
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
			$this->cities[$k['kode']] = array($k['provinsi_kode'], self::tight($full), self::tight(self::bare($full)));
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
		$prov = $this->province($provinsi);
		$full = $this->_candidates(1, self::tight($name), $prov);
		if (count($full) === 1) return $full[0];
		$bare = $this->_candidates(2, self::tight(self::bare($name)), $prov);
		if (count($bare) === 1) return $bare[0];
		if ( ! $bare) return $prov === NULL ? NULL : $this->_by_district($prov, $kota, $kecamatan);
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
				$this->districts[$kabupaten_kode][self::tight(self::bare(self::norm($nama)))] = $kode;
			}
		}
		$name = self::tight(self::bare(self::norm(preg_replace('/\s*-\s*[a-z]{2,4}\s*$/i', '', (string) $kecamatan))));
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

	/** Nama ternormalisasi tanpa kata jenis di depan (kabupaten / kota / kecamatan) atau di belakang ("trenggalek kota") */
	public static function bare($norm)
	{
		return preg_replace(array('/^(kabupaten|kota|kecamatan) /', '/ (kabupaten|kota)$/'), '', $norm);
	}

	/** Tanpa spasi: "gunung kidul" = "gunungkidul" */
	public static function tight($norm)
	{
		return str_replace(' ', '', $norm);
	}

	/**
	 * @return string|NULL kode provinsi — nama persis (alias DKI / DI), atau satu-satunya provinsi dengan kata terakhir sama; kata arah
	 *                     tidak dipakai ("Nusa Tenggara" bukan Sulawesi Tenggara)
	 */
	public function province($text)
	{
		$key = self::province_key($text);
		if (isset($this->provinces[$key])) return $this->provinces[$key];
		$last = substr(strrchr(' '.$key, ' '), 1);
		$hits = in_array($last, self::POINTS, TRUE) ? array() : array_filter($this->provinces, function ($name) use ($last) {
			return substr(strrchr(' '.$name, ' '), 1) === $last;
		}, ARRAY_FILTER_USE_KEY);
		return count($hits) === 1 ? reset($hits) : NULL;
	}

	/** "Daerah Khusus Ibukota Jakarta" = "DKI Jakarta", "Daerah Istimewa Yogyakarta" = "DI Yogyakarta" = "D.I. Yogyakarta" */
	public static function province_key($text)
	{
		$alias = array('/^daerah khusus ibukota /' => 'dki ', '/^d k i /' => 'dki ', '/^daerah istimewa /' => 'di ', '/^d i /' => 'di ');
		return preg_replace(array_keys($alias), array_values($alias), self::norm($text));
	}

	/**
	 * Kota bukan nama kabupaten: satu-satunya kabupaten di provinsi itu yang memiliki kecamatan pengiriman, bila tidak ada yang
	 * memiliki kecamatan bernama kota itu. Tanpa irisan keduanya — kecamatan salah ketik ("Purwosari" untuk Purwoasri) bisa menunjuk
	 * kabupaten yang salah.
	 */
	protected function _by_district($prov, $kota, $kecamatan)
	{
		$in  = array_keys(array_filter($this->cities, function ($c) use ($prov) { return $c[0] === $prov; }));
		$has = function ($name) use ($in) {
			return array_values(array_filter($in, function ($kode) use ($name) { return $this->district($kode, $name) !== NULL; }));
		};
		foreach (array($kecamatan, $kota) as $name) {
			$hits = $has($name);
			if (count($hits) === 1) return $hits[0];
		}
		return NULL;
	}

	/** @return string[] kode kabupaten yang namanya (kolom 1 = lengkap, 2 = tanpa jenis; tanpa spasi) sama, di provinsi itu bila ada */
	protected function _candidates($field, $name, $prov)
	{
		$found = array();
		foreach ($this->cities as $kode => $c){
			if ($c[$field] === $name && ($prov === NULL || $c[0] === $prov)) $found[] = $kode;
		}
		return $found;
	}
}

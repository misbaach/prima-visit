<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'models/Retail_product_analytics_model.php';

/**
 * Analitik toko & wilayah Retail (/analitik/toko, Tahap C — keputusan 24 Des 2026 §6, docs/keputusan/2026-12-24-analitik-retail.md)
 * dari ringkasan per LogBook (logbooks.pertama, membeli, nilai, sample). Wilayah & saringan sama dengan Tahap A (_scope_sql).
 * - Hari kerja = hari BA di toko yang berisi LogBook (visits); kunjungan = LogBook; konversi = LogBook membeli ÷ LogBook.
 * - Penanda: Menurun = nilai turun ≥ DROP % dan periode lalu ≥ DROP_MIN kunjungan; Sepi = toko aktif (= punya BA aktif, aturan
 *   Store_ba_model) tanpa LogBook di periode. Urutan Nilai | Kunjungan berganti di browser tanpa muat ulang (rank per baris).
 * - Asal customer: kecamatan di data customer; "kota sama" = kabupaten "Kabupaten <kota>" / "Kota <kota>" (cara migrasi 016).
 */
class Retail_store_analytics_model extends Retail_product_analytics_model {

	const STORE_SORTS = array('nilai' => 'Nilai', 'kunjungan' => 'Kunjungan');
	const DROP        = 30;
	const DROP_MIN    = 5;
	const METRICS     = array('hari', 'kunjungan', 'baru', 'beli', 'nilai', 'sample');
	const METRIC_SQL  = 'COUNT(DISTINCT v.id) hari, COUNT(*) kunjungan, SUM(l.pertama) baru, SUM(l.membeli) beli,
		COALESCE(SUM(l.nilai), 0) nilai, COALESCE(SUM(l.sample), 0) sample';
	/** BA aktif yang ditugaskan (store_ba) — definisi toko aktif Store_ba_model */
	const BA_SQL      = "(SELECT COUNT(*) FROM store_ba sb JOIN users u ON u.id = sb.user_id AND u.status_aktif = 1
		JOIN roles r ON r.id = u.role_id AND r.kode = '".Role::BA."' WHERE sb.store_id = s.id)";

	/**
	 * Tabel toko (toko aktif + toko nonaktif yang punya LogBook di periode). @param string $sort kunci STORE_SORTS
	 * @return array rows (store_row + rank: posisi per kunci STORE_SORTS), totals, kota (group_rows)
	 */
	public function board(array $p, array $f, $sort)
	{
		$now  = $this->metrics($p['dari'], $p['sampai'], $f);
		$prev = $this->metrics($p['prev_dari'], $p['prev_sampai'], $f);
		$rows = array();
		foreach ($this->stores_in($f) as $s) {
			if ((int) $s['aktif'] || isset($now[$s['id']])) $rows[] = self::store_row($s, $now, $prev);
		}
		$rows = self::ranked($rows, $sort);
		return array('rows' => $rows, 'totals' => self::totals_of($rows), 'kota' => self::group_rows($rows, 'kota'));
	}

	/** @return array toko Retail di wilayah & saringan: id, nama, kota, retailer, aktif, ba (BA aktif ditugaskan) */
	public function stores_in(array $f)
	{
		return $this->db->select('s.id, s.nama_toko nama, s.kota_id, c.nama_kota kota,
			COALESCE(r.nama_retailer, \'Tanpa retailer\') retailer, s.status_aktif aktif, '.self::BA_SQL.' ba', FALSE)
			->from('stores s')->join('cities c', 'c.id = s.kota_id')->join('retailers r', 'r.id = s.retailer_id', 'left')
			->where($this->_scope_sql($f), NULL, FALSE)->order_by('s.nama_toko')->get()->result_array();
	}

	/** @return array<int, array> id toko => METRICS (+ id) di periode */
	public function metrics($dari, $sampai, array $f)
	{
		$rows = $this->_logbooks($dari, $sampai, $f)->select('s.id, '.self::METRIC_SQL, FALSE)->group_by('s.id')->get()->result_array();
		return array_column(array_map(array('Retail_store_analytics_model', '_ints'), $rows), NULL, 'id');
	}

	/**
	 * @param array $s baris stores_in; $now, $prev hasil metrics()
	 * @return array baris toko: id, nama, kota, retailer, aktif, ba, METRICS, nilai_lalu, kunjungan_lalu, konversi, per_hari,
	 *               per_kunjungan, menurun, sepi
	 */
	public static function store_row(array $s, array $now, array $prev)
	{
		$zero = array_fill_keys(self::METRICS, 0);
		$m    = isset($now[$s['id']]) ? $now[$s['id']] : $zero;
		$was  = isset($prev[$s['id']]) ? $prev[$s['id']] : $zero;
		$row  = array('id' => (int) $s['id'], 'nama' => $s['nama'], 'kota' => $s['kota'], 'retailer' => $s['retailer'],
			'aktif' => (int) $s['aktif'], 'ba' => (int) $s['ba']) + array_intersect_key($m, $zero)
			+ array('nilai_lalu' => $was['nilai'], 'kunjungan_lalu' => $was['kunjungan']);
		return $row + array('konversi' => self::pct_of($m['beli'], $m['kunjungan']), 'per_hari' => self::_per_day($m),
			'per_kunjungan' => $m['kunjungan'] ? $m['nilai'] / $m['kunjungan'] : 0,
			'menurun' => $was['kunjungan'] >= self::DROP_MIN && $was['nilai'] > 0
				&& $m['nilai'] <= $was['nilai'] * (100 - self::DROP) / 100,
			'sepi' => $row['aktif'] === 1 && $m['kunjungan'] === 0);
	}

	/** @return array aktif (toko aktif), sepi, menurun, METRICS, konversi, per_hari, per_toko (nilai ÷ toko aktif) */
	public static function totals_of(array $rows)
	{
		$t = array_fill_keys(self::METRICS, 0) + array('aktif' => 0, 'sepi' => 0, 'menurun' => 0);
		foreach ($rows as $r) {
			foreach (self::METRICS as $k) $t[$k] += $r[$k];
			$t['aktif'] += $r['aktif'];
			$t['sepi'] += (int) $r['sepi'];
			$t['menurun'] += (int) $r['menurun'];
		}
		return $t + array('konversi' => self::pct_of($t['beli'], $t['kunjungan']), 'per_hari' => self::_per_day($t),
			'per_toko' => $t['aktif'] ? $t['nilai'] / $t['aktif'] : NULL);
	}

	/**
	 * @param array $rows store_row; string $sort kunci STORE_SORTS
	 * @return array baris terurut $sort (terbesar dulu, seri → nama) + rank [kunci STORE_SORTS => posisi 1..n] untuk urut di browser
	 */
	public static function ranked(array $rows, $sort)
	{
		$rank = array();
		foreach (array_keys(self::STORE_SORTS) as $k) {
			usort($rows, function ($a, $b) use ($k) { return $b[$k] <=> $a[$k] ?: strcmp($a['nama'], $b['nama']); });
			foreach ($rows as $i => $r) $rank[$r['id']][$k] = $i + 1;
		}
		usort($rows, function ($a, $b) use ($rank, $sort) { return $rank[$a['id']][$sort] <=> $rank[$b['id']][$sort]; });
		return array_map(function ($r) use ($rank) { return $r + array('rank' => $rank[$r['id']]); }, $rows);
	}

	/** @param string $by kota | retailer @return array per kota / retailer: nama + totals_of — nilai terbesar dulu */
	public static function group_rows(array $rows, $by)
	{
		$groups = array();
		foreach ($rows as $r) $groups[$r[$by]][] = $r;
		$out = array();
		foreach ($groups as $name => $list) $out[] = array('nama' => (string) $name, 'toko' => count($list)) + self::totals_of($list);
		usort($out, function ($a, $b) { return $b['nilai'] <=> $a['nilai'] ?: strcmp($a['nama'], $b['nama']); });
		return $out;
	}

	/**
	 * @return array|NULL detail toko di wilayah akun: store (store_row), trend, ba, produk, origin, peluang;
	 *                    NULL = bukan toko Retail di wilayah akun
	 */
	public function store_detail($id, array $p)
	{
		$f     = array('toko' => (int) $id);
		$store = current($this->stores_in($f));
		if ( ! $store) return NULL;
		$now   = $this->metrics($p['dari'], $p['sampai'], $f);
		$row   = self::store_row($store, $now, $this->metrics($p['prev_dari'], $p['prev_sampai'], $f));
		$items = $this->items($p['dari'], $p['sampai'], $f);
		$city  = $this->items($p['dari'], $p['sampai'], array('kota' => (int) $store['kota_id']));
		return array('store' => $row, 'trend' => $this->store_trend($id, $p), 'ba' => $this->store_ba($id, $p['dari'], $p['sampai']),
			'produk' => self::top($items), 'peluang' => self::opportunities($city, $items),
			'origin' => self::origin_of($this->origin_rows($id, $p['dari'], $p['sampai']), $store['kota']));
	}

	/** @return array kunjungan & nilai: [Y-m-d | Y-m => angka], termasuk hari / bulan kosong */
	public function store_trend($id, array $p)
	{
		$col  = $p['grain'] === 'hari' ? 'v.tanggal' : "DATE_FORMAT(v.tanggal, '%Y-%m')";
		$days = $p['grain'] === 'hari' ? date_range($p['dari'], $p['sampai']) : Sales_period::months($p['dari'], $p['sampai']);
		$axis = array_fill_keys($days, 0.0);
		$rows = $this->_logbooks($p['dari'], $p['sampai'], array('toko' => (int) $id))
			->select($col.' d, COUNT(*) kunjungan, COALESCE(SUM(l.nilai), 0) nilai', FALSE)->group_by('d')->get()->result_array();
		return array('kunjungan' => array_map('floatval', array_merge($axis, array_column($rows, 'kunjungan', 'd'))),
			'nilai' => array_map('floatval', array_merge($axis, array_column($rows, 'nilai', 'd'))));
	}

	/** @return array BA yang mencatat LogBook di toko ini + BA aktif yang ditugaskan: id, nama, kunjungan, beli, nilai, ditugaskan */
	public function store_ba($id, $dari, $sampai)
	{
		$rows = $this->db->query("SELECT u.id, u.nama_lengkap nama, COALESCE(m.kunjungan, 0) kunjungan, COALESCE(m.beli, 0) beli,
			COALESCE(m.nilai, 0) nilai, sb.user_id IS NOT NULL ditugaskan FROM users u
			LEFT JOIN (SELECT v.ba_id, COUNT(*) kunjungan, SUM(l.membeli) beli, SUM(l.nilai) nilai
				FROM logbooks l JOIN visits v ON v.id = l.visit_id WHERE v.store_id = ? AND v.tanggal BETWEEN ? AND ? GROUP BY v.ba_id) m
				ON m.ba_id = u.id
			LEFT JOIN store_ba sb ON sb.user_id = u.id AND sb.store_id = ? AND u.status_aktif = 1
			WHERE m.ba_id IS NOT NULL OR sb.user_id IS NOT NULL ORDER BY nilai DESC, kunjungan DESC, nama",
			array((int) $id, $dari, $sampai, (int) $id))->result_array();
		return array_map(array('Retail_store_analytics_model', '_ints'), $rows);
	}

	/** @return array customer unik yang tercatat di LogBook toko ini: kode, kecamatan, kabupaten (NULL = kecamatan belum diisi), n */
	public function origin_rows($id, $dari, $sampai)
	{
		return $this->db->query('SELECT k.kode, k.nama kecamatan, b.nama kabupaten, COUNT(*) n FROM (SELECT DISTINCT l.customer_id c
			FROM logbooks l JOIN visits v ON v.id = l.visit_id
			WHERE v.store_id = ? AND v.tanggal BETWEEN ? AND ? AND l.customer_id IS NOT NULL) x JOIN customers cu ON cu.id = x.c
			LEFT JOIN wil_kecamatan k ON k.kode = cu.kecamatan_kode LEFT JOIN wil_kabupaten b ON b.kode = k.kabupaten_kode
			GROUP BY k.kode, k.nama, b.nama ORDER BY n DESC, kecamatan', array((int) $id, $dari, $sampai))->result_array();
	}

	/**
	 * @param array $rows origin_rows; $kota nama kota toko
	 * @return array total, tanpa (kecamatan kosong), sama, luar (customer), rows (TOP kecamatan: kecamatan, kabupaten, n, sama)
	 */
	public static function origin_of(array $rows, $kota)
	{
		$home = array(mb_strtolower('Kabupaten '.$kota), mb_strtolower('Kota '.$kota));
		$out  = array('total' => 0, 'tanpa' => 0, 'sama' => 0, 'luar' => 0, 'rows' => array());
		foreach ($rows as $r) {
			$n = (int) $r['n'];
			$out['total'] += $n;
			if ($r['kode'] === NULL) { $out['tanpa'] += $n; continue; }
			$same = in_array(mb_strtolower((string) $r['kabupaten']), $home, TRUE);
			$out[$same ? 'sama' : 'luar'] += $n;
			if (count($out['rows']) < self::TOP) {
				$out['rows'][] = array('kecamatan' => $r['kecamatan'], 'kabupaten' => $r['kabupaten'], 'n' => $n, 'sama' => $same);
			}
		}
		return $out;
	}

	/** @param array $city items() kota toko; $sold items() toko @return array TOP terlaris di kota yang belum terjual di toko ini */
	public static function opportunities(array $city, array $sold)
	{
		return array_values(array_filter(self::top($city), function ($r) use ($sold) { return ! isset($sold[$r['k']]); }));
	}

	/** @return array TOP baris items() dengan nilai terbesar */
	public static function top(array $items)
	{
		usort($items, function ($a, $b) { return $b['nilai'] <=> $a['nilai'] ?: strcmp($a['nama'], $b['nama']); });
		return array_slice($items, 0, self::TOP);
	}

	/** @return int|NULL persen dibulatkan; NULL bila penyebut 0 */
	public static function pct_of($n, $of)
	{
		return $of > 0 ? (int) round($n * 100 / $of) : NULL;
	}

	/** Query builder LogBook di periode, toko Retail di wilayah & saringan */
	protected function _logbooks($dari, $sampai, array $f)
	{
		return $this->db->from('logbooks l')->join('visits v', 'v.id = l.visit_id')->join('stores s', 's.id = v.store_id')
			->where('v.tanggal >=', $dari)->where('v.tanggal <=', $sampai)->where($this->_scope_sql($f), NULL, FALSE);
	}

	/** @param array $m kunjungan, hari @return float|NULL kunjungan per hari kerja (1 desimal) */
	protected static function _per_day(array $m)
	{
		return $m['hari'] ? round($m['kunjungan'] / $m['hari'], 1) : NULL;
	}

	protected static function _ints(array $r)
	{
		foreach ($r as $k => $v) if ($k !== 'nama' && is_numeric($v)) $r[$k] = $k === 'nilai' ? (float) $v : (int) $v;
		return $r;
	}
}

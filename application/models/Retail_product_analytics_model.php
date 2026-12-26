<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Sales_period.php';

/**
 * Analitik produk Retail (/analitik, Tahap A — keputusan 24 Des 2026, docs/keputusan/2026-12-24-analitik-retail.md) dari produk
 * dibeli di LogBook (logbook_items jenis Purchase) toko Retail (stores.unit = lapangan) di wilayah akun + saringan kota / retailer
 * / toko (Retail_area_filter). Tanggal = hari kerja (visits.tanggal), sama dengan Laporan Penjualan.
 * - Nilai = qty × harga saat dicatat (harga produk sekarang bila salinan harga kosong) — rumus Target & KPI / Laporan Penjualan.
 * - Beli ulang: dari pembeli periode ini, berapa % yang membeli produk itu di ≥ 2 hari berbeda sampai akhir periode (riwayat sejak
 *   awal data, saringan sama); jeda = rata-rata hari antar pembelian = Σ (terakhir − pertama) ÷ Σ (hari beli − 1). Tanpa window function.
 * - Melambat: periode lalu terjual ≥ SLOW_MIN pcs dan unit periode ini turun ≥ SLOW_DROP %.
 * - Sering dibeli bersama: pasangan produk dalam satu LogBook, minimal PAIR_MIN LogBook.
 */
class Retail_product_analytics_model extends MY_Model {

	const SORTS       = array('nilai' => 'Nilai', 'qty' => 'Unit');
	const RANK_ID     = 'k';   // kolom kunci baris untuk ranked() (Retail_store_analytics_model: id)
	const SLOW_MIN    = 5;
	const SLOW_DROP   = 50;
	const PAIRS       = 10;
	const PAIR_MIN    = 3;
	const TOP         = 10;
	const SAMPLE_DAYS = 30;
	const FEW         = 5;   // penyebut < FEW: persentase diberi tanda "data sedikit"
	const NUMBERS     = array('qty', 'nilai', 'kunjungan', 'pembeli', 'toko');
	const VALUE_SQL   = 'li.jumlah * COALESCE(li.harga_satuan, p.harga, 0)';
	const _JOINS      = 'logbook_items li JOIN logbooks l ON l.id = li.logbook_id JOIN visits v ON v.id = l.visit_id
		JOIN stores s ON s.id = v.store_id JOIN products p ON p.id = li.produk_id';
	const AGES        = array('Di bawah 25 tahun' => array(0, 24), '25–34 tahun' => array(25, 34), '35–44 tahun' => array(35, 44),
		'45 tahun ke atas' => array(45, 200));
	/** rincian detail produk: tabel gabung, syarat gabung, kolom, kolom GROUP BY, batas baris */
	const BREAKDOWNS  = array(
		'kota' => array('cities c', 'c.id = s.kota_id', 'c.id, c.nama_kota nama, COUNT(DISTINCT v.store_id) toko', 'c.id', 100),
		'toko' => array('cities c', 'c.id = s.kota_id', 's.id, s.nama_toko nama, c.nama_kota kota, COUNT(DISTINCT l.id) kunjungan',
			's.id, c.id', self::TOP),
		'ba'   => array('users u', 'u.id = v.ba_id', 'u.id, u.nama_lengkap nama, COUNT(DISTINCT l.id) kunjungan', 'u.id', self::TOP),
	);

	/**
	 * Tabel semua produk periode itu. @param string $sort kunci SORTS
	 * @return array rows (ranked: + rank per kunci SORTS), slow (melambat), totals, names (id => nama), store_total (toko aktif di
	 *               wilayah & saringan)
	 */
	public function board(array $p, array $f, $sort)
	{
		$now  = $this->items($p['dari'], $p['sampai'], $f);
		$prev = $this->items($p['prev_dari'], $p['prev_sampai'], $f);
		$rep  = $this->repeat($p['dari'], $p['sampai'], $f);
		$rows = array();
		foreach ($now as $k => $r) $rows[] = $r + self::_prev($prev, $k) + self::_repeat_of($rep, $k);
		return array('rows' => self::ranked($rows, $sort, self::SORTS), 'slow' => self::slowing($now, $prev),
			'totals' => $this->totals($p['dari'], $p['sampai'], $f, $now),
			'names' => array_column($now, 'nama', 'k'), 'store_total' => $this->active_stores($f));
	}

	/**
	 * @param array $rows baris tabel (kunci static::RANK_ID, nama, angka per kunci $sorts); string $sort kunci $sorts
	 * @return array baris terurut $sort (terbesar dulu, seri → nama) + rank [kunci $sorts => posisi 1..n] — tab urutan di browser
	 *               menyusun ulang baris tanpa muat ulang (assets/js/analitik-urut.js), hasilnya sama dengan ?urut=
	 */
	public static function ranked(array $rows, $sort, array $sorts)
	{
		$id   = static::RANK_ID;
		$rank = array();
		foreach (array_keys($sorts) as $k) {
			usort($rows, function ($a, $b) use ($k) { return $b[$k] <=> $a[$k] ?: strcmp($a['nama'], $b['nama']); });
			foreach ($rows as $i => $r) $rank[$r[$id]][$k] = $i + 1;
		}
		usort($rows, function ($a, $b) use ($rank, $sort, $id) { return $rank[$a[$id]][$sort] <=> $rank[$b[$id]][$sort]; });
		return array_map(function ($r) use ($rank, $id) { return $r + array('rank' => $rank[$r[$id]]); }, $rows);
	}

	/** @return array<int, array> id => k (id produk), kode, nama, qty, nilai, kunjungan, pembeli, toko */
	public function items($dari, $sampai, array $f, $id = NULL)
	{
		$rows = $this->_lines($dari, $sampai, $f, $id)->select('p.id k, p.kode_barang kode, p.nama_produk nama, SUM(li.jumlah) qty,
			SUM('.self::VALUE_SQL.') nilai, COUNT(DISTINCT l.id) kunjungan, COUNT(DISTINCT l.customer_id) pembeli,
			COUNT(DISTINCT v.store_id) toko', FALSE)->group_by('p.id')->get()->result_array();
		return array_column(array_map(array('Retail_product_analytics_model', '_numbers'), $rows), NULL, 'k');
	}

	/**
	 * @return array qty, nilai, jenis (produk berbeda), kunjungan (LogBook berisi pembelian — kolom ringkasan logbooks.membeli, tanpa
	 *               join item), per_kunjungan (nilai rata-rata)
	 */
	public function totals($dari, $sampai, array $f, array $items)
	{
		$visits = $this->db->from('logbooks l')->join('visits v', 'v.id = l.visit_id')->join('stores s', 's.id = v.store_id')
			->where('l.membeli', 1)->where('v.tanggal >=', $dari)->where('v.tanggal <=', $sampai)
			->where($this->_scope_sql($f), NULL, FALSE)->count_all_results();
		$value  = array_sum(array_column($items, 'nilai'));
		return array('qty' => array_sum(array_column($items, 'qty')), 'nilai' => $value, 'jenis' => count($items),
			'kunjungan' => $visits, 'per_kunjungan' => $visits ? $value / $visits : 0);
	}

	/** @return int toko Retail aktif di wilayah akun yang cocok dengan saringan (penyebut "dijual di n dari m toko") */
	public function active_stores(array $f)
	{
		return $this->db->from('stores s')->where('s.status_aktif', 1)->where($this->_scope_sql($f), NULL, FALSE)->count_all_results();
	}

	/** @return array<int, array> id produk => ulang (% | NULL), jeda (hari | NULL); $id = satu produk saja (lihat docblock kelas) */
	public function repeat($dari, $sampai, array $f, $id = NULL)
	{
		$one  = $id === NULL ? '' : ' AND li.produk_id = '.(int) $id;
		$rows = $this->db->query('SELECT k, COUNT(*) pembeli, SUM(hari > 1) ulang, SUM(rentang) rentang, SUM(hari - 1) jarak FROM (
			SELECT li.produk_id k, l.customer_id c, COUNT(DISTINCT v.tanggal) hari, DATEDIFF(MAX(v.tanggal), MIN(v.tanggal)) rentang,
			MAX(v.tanggal) akhir FROM '.self::_JOINS." WHERE li.jenis_item = 'Purchase' AND l.customer_id IS NOT NULL
			AND v.tanggal <= ? AND ".$this->_scope_sql($f).$one.' GROUP BY k, c HAVING akhir >= ?) x GROUP BY k',
			array($sampai, $dari))->result_array();
		return array_column(array_map(array('Retail_product_analytics_model', 'repeat_row'), $rows), NULL, 'k');
	}

	/** @param array $r k, pembeli, ulang, rentang, jarak (baris kueri repeat) @return array k, ulang, jeda, basis (pembeli) */
	public static function repeat_row(array $r)
	{
		$buyers = (int) $r['pembeli'];
		return array('k' => (int) $r['k'], 'basis' => $buyers, 'ulang' => $buyers ? (int) round($r['ulang'] * 100 / $buyers) : NULL,
			'jeda' => (int) $r['jarak'] > 0 ? (int) round($r['rentang'] / $r['jarak']) : NULL);
	}

	/** @return array produk melambat: k, kode, nama, qty, qty_lalu, turun (%) — turun terbesar dulu */
	public static function slowing(array $now, array $prev)
	{
		$out = array();
		foreach ($prev as $k => $p) {
			$qty = isset($now[$k]) ? $now[$k]['qty'] : 0.0;
			if ($p['qty'] < self::SLOW_MIN || $qty > $p['qty'] * (100 - self::SLOW_DROP) / 100) continue;
			$out[] = array('k' => $k, 'kode' => $p['kode'], 'nama' => $p['nama'], 'qty' => $qty, 'qty_lalu' => $p['qty'],
				'turun' => (int) round(($p['qty'] - $qty) * 100 / $p['qty']));
		}
		usort($out, function ($a, $b) { return $b['turun'] <=> $a['turun'] ?: $b['qty_lalu'] <=> $a['qty_lalu']; });
		return $out;
	}

	/**
	 * Pasangan produk dalam satu LogBook (self-join item, satu kali pindai periode); $id = hanya pasangan produk itu (ka = $id).
	 * @return array ka, kb, n (LogBook) — terbanyak dulu
	 */
	public function pairs($dari, $sampai, array $f, $id = NULL, $limit = self::PAIRS)
	{
		$on = $id === NULL ? 'b.produk_id > li.produk_id' : 'li.produk_id = '.(int) $id.' AND b.produk_id <> li.produk_id';
		return $this->db->query('SELECT li.produk_id ka, b.produk_id kb, COUNT(DISTINCT li.logbook_id) n FROM logbook_items li
			JOIN logbook_items b ON b.logbook_id = li.logbook_id AND b.jenis_item = li.jenis_item AND '.$on.'
			JOIN logbooks l ON l.id = li.logbook_id JOIN visits v ON v.id = l.visit_id JOIN stores s ON s.id = v.store_id
			WHERE li.jenis_item = \'Purchase\' AND v.tanggal BETWEEN ? AND ? AND '.$this->_scope_sql($f).'
			GROUP BY ka, kb HAVING n >= '.self::PAIR_MIN.' ORDER BY n DESC, ka, kb LIMIT '.(int) $limit, array($dari, $sampai))
			->result_array();
	}

	/**
	 * @return array|NULL detail satu produk Jual: item, prev, repeat, trend, kota, toko, ba, profile, pairs, samples, names;
	 *                    NULL = bukan produk Jual
	 */
	public function detail($id, array $p, array $f)
	{
		$product = $this->db->select('id k, kode_barang kode, nama_produk nama')->where(array('id' => (int) $id, 'jenis' => 'Jual'))
			->get('products')->row_array();
		if ( ! $product) return NULL;
		$now   = $this->items($p['dari'], $p['sampai'], $f, $id);
		$item  = isset($now[$id]) ? $now[$id] : self::_numbers($product + array_fill_keys(self::NUMBERS, 0));
		$pairs = $this->pairs($p['dari'], $p['sampai'], $f, $id, self::TOP);
		$out   = array('item' => $item, 'prev' => self::_prev($this->items($p['prev_dari'], $p['prev_sampai'], $f, $id), $id),
			'repeat' => self::_repeat_of($this->repeat($p['dari'], $p['sampai'], $f, $id), $id),
			'trend' => $this->trend($id, $p, $f), 'profile' => $this->profile($id, $p['dari'], $p['sampai'], $f),
			'pairs' => $pairs, 'names' => $this->names(array_column($pairs, 'kb')),
			'samples' => $this->samples_before($id, $p['dari'], $p['sampai'], $f));
		foreach (array_keys(self::BREAKDOWNS) as $by) $out[$by] = $this->breakdown($by, $id, $p['dari'], $p['sampai'], $f);
		return $out;
	}

	/** @return array<int, string> id produk => nama, hanya untuk $ids (pasangan di detail — bukan pindai semua produk) */
	public function names(array $ids)
	{
		if ( ! $ids) return array();
		$rows = $this->db->select('id, nama_produk')->where_in('id', array_map('intval', $ids))->get('products')->result_array();
		return array_column($rows, 'nama_produk', 'id');
	}

	/** @return array unit & nilai: [Y-m-d | Y-m => angka], termasuk hari / bulan kosong */
	public function trend($id, array $p, array $f)
	{
		$col  = $p['grain'] === 'hari' ? 'v.tanggal' : "DATE_FORMAT(v.tanggal, '%Y-%m')";
		$days = $p['grain'] === 'hari' ? date_range($p['dari'], $p['sampai']) : Sales_period::months($p['dari'], $p['sampai']);
		$axis = array_fill_keys($days, 0.0);
		$rows = $this->_lines($p['dari'], $p['sampai'], $f, $id)
			->select($col.' d, SUM(li.jumlah) qty, SUM('.self::VALUE_SQL.') nilai', FALSE)->group_by('d')->get()->result_array();
		return array('qty' => array_map('floatval', array_merge($axis, array_column($rows, 'qty', 'd'))),
			'nilai' => array_map('floatval', array_merge($axis, array_column($rows, 'nilai', 'd'))));
	}

	/**
	 * @param string $by kunci BREAKDOWNS (kota | toko | ba)
	 * @return array id, nama, qty, nilai (+ toko | kota, kunjungan) — nilai terbesar dulu
	 */
	public function breakdown($by, $id, $dari, $sampai, array $f)
	{
		list($table, $on, $cols, $group, $limit) = self::BREAKDOWNS[$by];
		return $this->_lines($dari, $sampai, $f, $id)->join($table, $on)
			->select($cols.', SUM(li.jumlah) qty, SUM('.self::VALUE_SQL.') nilai', FALSE)->group_by($group)
			->order_by('nilai DESC, qty DESC, nama')->limit($limit)->get()->result_array();
	}

	/** @return array profil pembeli produk ini di periode (Retail_product_analytics_model::profile_of) */
	public function profile($id, $dari, $sampai, array $f)
	{
		$rows = $this->_lines($dari, $sampai, $f, $id)->join('customers cu', 'cu.id = l.customer_id')
			->select('cu.id, cu.gender, cu.tanggal_lahir, cu.tipe_kulit, cu.kebutuhan_kulit')->group_by('cu.id')->get()->result_array();
		return self::profile_of($rows, date('Y-m-d'));
	}

	/**
	 * @param array $rows customer unik: gender, tanggal_lahir, tipe_kulit, kebutuhan_kulit (dipisah koma)
	 * @return array total, gender, usia, kulit (label => jumlah, terbanyak dulu; 'Belum diisi' di akhir), kebutuhan (5 teratas)
	 */
	public static function profile_of(array $rows, $today)
	{
		$out = array('total' => count($rows), 'gender' => array(), 'usia' => array(), 'kulit' => array(), 'kebutuhan' => array());
		foreach ($rows as $r) {
			self::_tally($out['gender'], $r['gender']);
			self::_tally($out['usia'], self::age_group($r['tanggal_lahir'], $today));
			self::_tally($out['kulit'], $r['tipe_kulit']);
			$needs = array_filter(array_map('trim', explode(',', (string) $r['kebutuhan_kulit'])), 'strlen');
			foreach ($needs as $need) self::_tally($out['kebutuhan'], $need);
		}
		foreach (array('gender', 'usia', 'kulit', 'kebutuhan') as $k) $out[$k] = self::_ranked($out[$k]);
		$out['kebutuhan'] = array_slice($out['kebutuhan'], 0, 5, TRUE);
		return $out;
	}

	/** @return string|NULL label AGES dari tanggal lahir (umur pada $today); NULL = belum diisi */
	public static function age_group($born, $today)
	{
		if ( ! $born) return NULL;
		$age = (int) date_diff(date_create($born), date_create($today))->y;
		foreach (self::AGES as $label => $range) if ($age >= $range[0] && $age <= $range[1]) return $label;
		return NULL;
	}

	/**
	 * Sample yang diberikan ≤ SAMPLE_DAYS hari sebelum (s.d. hari itu) pembelian PERTAMA produk ini oleh customer — hanya customer yang
	 * pembelian pertamanya (di wilayah & saringan) jatuh di periode; sample dari toko Retail mana pun.
	 * @return array baru (customer yang pertama kali membeli di periode), rows (k, nama, pembeli — 5 teratas)
	 */
	public function samples_before($id, $dari, $sampai, array $f)
	{
		$first = 'SELECT l.customer_id c, MIN(v.tanggal) pertama FROM '.self::_JOINS." WHERE li.jenis_item = 'Purchase'
			AND li.produk_id = ".(int) $id.' AND l.customer_id IS NOT NULL AND '.$this->_scope_sql($f)
			.' GROUP BY c HAVING pertama BETWEEN ? AND ?';
		$new   = (int) $this->db->query("SELECT COUNT(*) n FROM ($first) f", array($dari, $sampai))->row('n');
		$rows  = $new ? $this->db->query("SELECT ps.id k, ps.nama_produk nama, COUNT(DISTINCT f.c) pembeli FROM ($first) f
			JOIN logbooks l2 ON l2.customer_id = f.c JOIN visits v2 ON v2.id = l2.visit_id
			JOIN logbook_items li2 ON li2.logbook_id = l2.id AND li2.jenis_item = 'Sample' JOIN products ps ON ps.id = li2.produk_id
			WHERE v2.tanggal BETWEEN DATE_SUB(f.pertama, INTERVAL ".self::SAMPLE_DAYS.' DAY) AND f.pertama
			GROUP BY ps.id ORDER BY pembeli DESC, nama LIMIT 5', array($dari, $sampai))->result_array() : array();
		return array('baru' => $new, 'rows' => $rows);
	}

	/** Syarat toko: unit Retail, wilayah akun (MY_Model::$wilayah), saringan kota / retailer / toko — dipakai builder & SQL mentah */
	protected function _scope_sql(array $f)
	{
		$w = array("s.unit = '".self::UNIT_FIELD."'");
		if (self::$wilayah !== NULL) $w[] = 's.kota_id IN ('.self::_in().')';
		foreach (array('kota' => 's.kota_id', 'retailer' => 's.retailer_id', 'toko' => 's.id') as $k => $col) {
			if ( ! empty($f[$k])) $w[] = $col.' = '.(int) $f[$k];
		}
		return implode(' AND ', $w);
	}

	/** Query builder baris produk dibeli dalam periode; $id = satu produk */
	protected function _lines($dari, $sampai, array $f, $id = NULL)
	{
		$this->db->from('logbook_items li')->join('logbooks l', 'l.id = li.logbook_id')->join('visits v', 'v.id = l.visit_id')
			->join('stores s', 's.id = v.store_id')->join('products p', 'p.id = li.produk_id')->where('li.jenis_item', 'Purchase')
			->where('v.tanggal >=', $dari)->where('v.tanggal <=', $sampai)->where($this->_scope_sql($f), NULL, FALSE);
		if ($id !== NULL) $this->db->where('li.produk_id', (int) $id);
		return $this->db;
	}

	protected static function _prev(array $prev, $k)
	{
		return array('qty_lalu' => isset($prev[$k]) ? $prev[$k]['qty'] : 0.0, 'nilai_lalu' => isset($prev[$k]) ? $prev[$k]['nilai'] : 0.0);
	}

	protected static function _repeat_of(array $rep, $k)
	{
		$none = array('ulang' => NULL, 'jeda' => NULL, 'basis' => 0);
		return isset($rep[$k]) ? array_intersect_key($rep[$k], $none) : $none;
	}

	protected static function _numbers(array $r)
	{
		foreach (self::NUMBERS as $n) $r[$n] = (float) $r[$n];
		$r['k'] = (int) $r['k'];
		return $r;
	}

	protected static function _tally(array &$counts, $label)
	{
		$label = $label === NULL || $label === '' ? 'Belum diisi' : $label;
		$counts[$label] = (isset($counts[$label]) ? $counts[$label] : 0) + 1;
	}

	/** @return array terbanyak dulu (sama banyak: abjad), "Belum diisi" selalu terakhir */
	protected static function _ranked(array $counts)
	{
		uksort($counts, function ($a, $b) use ($counts) {
			return array($a === 'Belum diisi', $counts[$b], $a) <=> array($b === 'Belum diisi', $counts[$a], $b);
		});
		return $counts;
	}
}

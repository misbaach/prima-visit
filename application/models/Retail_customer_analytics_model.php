<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'models/Retail_store_analytics_model.php';
require_once APPPATH.'models/Customer_model.php';
require_once APPPATH.'libraries/Retail_customer_filter.php';

/**
 * Analitik pelanggan Retail (/analitik/pelanggan, tahap D — keputusan 25 Des 2026 §4,
 * docs/keputusan/2026-12-25-analitik-retail-lanjutan.md). Kunjungan = LogBook ber-customer di toko Retail; dihitung per tanggal
 * (beberapa LogBook sehari = satu hari datang). Wilayah & saringan sama dengan tahap A–C (_scope_sql).
 * - Kohort: bulan kunjungan PERTAMA di Retail (toko mana pun) yang jatuh di toko dalam saringan; "datang lagi ≤ N hari" = hari
 *   kunjungan kedua (toko Retail mana pun), "membeli ≤ N hari" = kunjungan berikutnya yang membeli. Hanya customer yang jendela N
 *   harinya sudah lewat (cara Pdc_retention_model).
 * - Tren: customer yang datang di bulan itu = Baru (kunjungan pertama bulan itu) / Loyal (≥ LOYAL hari datang s.d. akhir bulan) /
 *   Kembali (sisanya).
 * - Kinerja: kohort, tren & customer baru memakai tonggak per customer dari history() — riwayat dibaca sekali tanpa GROUP BY/urutan di
 *   MySQL, dihitung di PHP (milestones()); dulu self-join tabel turunan ±4 dtk di 92 rb LogBook.
 * - Profil × produk: pembeli periode per gender / usia / tipe kulit / kebutuhan kulit + PICKS produk yang paling banyak dibeli.
 * - Belanja di > 1 toko: pembeli periode yang sepanjang riwayatnya membeli (logbooks.membeli) di ≥ 2 toko Retail.
 * - Ajak kembali: pencarian Retail_customer_filter; dipakai juga Retail_followup_campaign_model.
 */
class Retail_customer_analytics_model extends Retail_store_analytics_model {

	const WINDOWS    = array(30, 60, 90);
	const MONTHS     = 12;
	const LOYAL      = 3;
	const PICKS      = 3;
	const NEEDS      = 6;
	const PAIRS_MAX  = 10;
	const LIST_MAX   = 50;
	const DIMENSIONS = array('gender' => 'Gender', 'usia' => 'Kelompok usia', 'kulit' => 'Tipe kulit', 'kebutuhan' => 'Kebutuhan kulit');
	/** LogBook di toko Retail mana pun (tanpa batas wilayah) */
	const VISITS     = 'logbooks l JOIN visits v ON v.id = l.visit_id
		JOIN stores s ON s.id = v.store_id AND s.unit = \''.self::UNIT_FIELD.'\'';
	/** TO_DAYS('1970-01-01') — tanggal ↔ nomor hari MySQL */
	const EPOCH_DAYS = 719528;

	/** @return array semua bagian tab Pelanggan untuk periode, saringan wilayah $f & saringan customer $c */
	public function report(array $p, array $f, array $c, $today)
	{
		$found = $this->finder($p['dari'], $p['sampai'], $f, $c, $today);
		$hist  = $this->history($f);
		$cohorts = self::cohorts_of($hist, $p['sampai'], $today);
		list($now, $prev) = $this->summaries($p, $f, $hist);
		return array('ringkasan' => $now, 'ringkasan_lalu' => $prev, 'kohort' => $cohorts,
			'kohort_total' => self::cohort_total($cohorts), 'tren' => $this->visit_trend($p['sampai'], $f, $hist),
			'profil' => $this->profile_products($p['dari'], $p['sampai'], $f, $today),
			'multi' => $this->multi_store($p['dari'], $p['sampai'], $f), 'cari_total' => count($found),
			'cari' => array_slice($found, 0, self::LIST_MAX), 'produk_opsi' => $this->product_options(),
			'data_awal' => $this->data_start());
	}

	/**
	 * @param array $hist history() — hari Retail pertama tiap customer
	 * @return array[] [periode ini, periode lalu] masing-masing summary_of()
	 */
	public function summaries(array $p, array $f, array $hist)
	{
		$days = function ($a, $b) {
			return 'COUNT(DISTINCT CASE WHEN v.tanggal BETWEEN '.$this->db->escape($a).' AND '.$this->db->escape($b).' THEN v.tanggal END)';
		};
		$rows = $this->_logbooks(min($p['dari'], $p['prev_dari']), max($p['sampai'], $p['prev_sampai']), $f)
			->select('l.customer_id c, '.$days($p['dari'], $p['sampai']).' hari, '
				.$days($p['prev_dari'], $p['prev_sampai']).' lhari', FALSE)
			->where('l.customer_id IS NOT NULL', NULL, FALSE)->group_by('l.customer_id')->get()->result_array();
		return array(self::summary_of($rows, $hist, 'hari', $p['dari']), self::summary_of($rows, $hist, 'lhari', $p['prev_dari']));
	}

	/**
	 * Riwayat Retail semua toko & sepanjang waktu dalam satu lintasan (tanpa GROUP BY/urutan di MySQL — itu yang mahal).
	 * @return array<int, array> customer => milestones()
	 */
	public function history(array $f)
	{
		$q = $this->db->query('SELECT l.customer_id c, TO_DAYS(v.tanggal) d, l.membeli b, ('.$this->_scope_sql($f).') m
			FROM '.self::VISITS.' WHERE l.customer_id IS NOT NULL');
		$days = array();
		while ($r = $q->unbuffered_row('array')) {
			$bit = &$days[(int) $r['c']][(int) $r['d']];
			$bit = (int) $bit | ($r['b'] ? 1 : 0) | ($r['m'] ? 2 : 0);
			unset($bit);
		}
		$q->free_result();
		return array_map(array('Retail_customer_analytics_model', 'milestones'), $days);
	}

	/** @return array per bulan (MONTHS bulan s.d. $sampai, lama dulu): bulan, datang, baru, kembali, loyal — $hist = history() */
	public function visit_trend($sampai, array $f, array $hist)
	{
		list($from, $to) = self::months_window($sampai);
		$seen = $this->db->query($this->_seen($from, $to, $f))->result_array();
		return self::trend_rows(self::trend_counts($seen, $hist), Sales_period::months($from, $to));
	}

	/** @return array per DIMENSIONS: daftar kelompok (profile_products_of) dari pembeli periode */
	public function profile_products($dari, $sampai, array $f, $today)
	{
		$rows = $this->_lines($dari, $sampai, $f)->join('customers cu', 'cu.id = l.customer_id')
			->select('cu.id, cu.gender, cu.tanggal_lahir, cu.tipe_kulit, cu.kebutuhan_kulit, p.id k, p.nama_produk nama')
			->group_by('cu.id, p.id')->get()->result_array();
		return self::profile_products_of($rows, $today);
	}

	/**
	 * @return array pembeli (customer membeli di periode & saringan), multi (yang membeli di ≥ 2 toko Retail sepanjang riwayat),
	 *               pasangan (PAIRS_MAX: a, b, n), daftar (LIST_MAX: id, kode, nama, toko, nama_toko)
	 */
	public function multi_store($dari, $sampai, array $f)
	{
		$buyers = $this->_logbooks($dari, $sampai, $f)->distinct()->select('l.customer_id')->where('l.membeli', 1)
			->where('l.customer_id IS NOT NULL', NULL, FALSE)->get_compiled_select();
		$rows = $this->db->query('SELECT DISTINCT l.customer_id c, v.store_id t FROM '.self::VISITS.'
			JOIN ('.$buyers.') b ON b.customer_id = l.customer_id WHERE l.membeli = 1')->result_array();
		$sets = array();
		foreach ($rows as $r) $sets[$r['c']][] = (int) $r['t'];
		$multi = array_filter($sets, function ($t) { return count($t) >= 2; });
		$names = $this->_store_names($multi);
		return array('pembeli' => count($sets), 'multi' => count($multi), 'pasangan' => self::store_pairs($multi, $names),
			'daftar' => $this->_multi_list($multi, $names));
	}

	/**
	 * Ajak kembali: customer yang datang di periode & saringan wilayah, cocok dengan saringan customer $c.
	 * @return array[] id, kode, nama_customer, no_hp, terakhir (kunjungan Retail terakhir), hari (hari datang di Retail), nilai
	 *                 (periode), jangan_hubungi_pada — paling lama tidak datang dulu
	 */
	public function finder($dari, $sampai, array $f, array $c, $today)
	{
		$seen  = $this->_logbooks($dari, $sampai, $f)->select('l.customer_id c, COALESCE(SUM(l.nilai), 0) nilai', FALSE)
			->where('l.customer_id IS NOT NULL', NULL, FALSE)->group_by('l.customer_id')->get_compiled_select();
		$where = Retail_customer_filter::where($c, $today, $this->db);
		$buy   = $c['produk'] ? $this->_lines($dari, $sampai, $f, $c['produk'])->select('l.customer_id')->get_compiled_select() : '';
		if ($buy !== '') $where[] = 'x.c IN ('.$buy.')';
		return $this->db->query('SELECT cu.id, cu.kode, cu.nama_customer, cu.no_hp, r.terakhir, r.hari, x.nilai, k.jangan_hubungi_pada
			FROM ('.$seen.') x JOIN customers cu ON cu.id = x.c
			JOIN (SELECT l.customer_id c, MAX(v.tanggal) terakhir, COUNT(DISTINCT v.tanggal) hari FROM '.self::VISITS.'
				WHERE l.customer_id IS NOT NULL GROUP BY l.customer_id) r ON r.c = x.c
			LEFT JOIN pdc_customer_contact k ON k.customer_id = cu.id'.($where ? ' WHERE '.implode(' AND ', $where) : '').'
			ORDER BY r.terakhir, cu.nama_customer, cu.id')->result_array();
	}

	/** @return array<int, string> produk Jual (aktif & nonaktif) untuk saringan "membeli produk" */
	public function product_options()
	{
		$rows = $this->db->select('id, nama_produk')->where('jenis', 'Jual')->order_by('status_aktif DESC, nama_produk')->get('products')
			->result_array();
		return array_column($rows, 'nama_produk', 'id');
	}

	/** @return string|NULL tanggal LogBook Retail paling awal — customer bulan itu belum tentu benar-benar baru */
	public function data_start()
	{
		return $this->db->query('SELECT MIN(v.tanggal) awal FROM '.self::VISITS)->row('awal');
	}

	/** @return string[] [awal bulan pertama, akhir bulan $sampai] jendela MONTHS bulan */
	public static function months_window($sampai)
	{
		$first = date('Y-m-01', strtotime(substr($sampai, 0, 7).'-01 -'.(self::MONTHS - 1).' months'));
		return array($first, date('Y-m-t', strtotime($sampai)));
	}

	/** Tambah rate_N (datang lagi) & beli_rate_N (membeli) dalam persen bulat; NULL bila belum ada yang layak */
	public static function with_rates(array $r)
	{
		foreach (self::WINDOWS as $n) {
			$r['rate_'.$n] = self::pct_of((int) $r['kembali_'.$n], (int) $r['layak_'.$n]);
			$r['beli_rate_'.$n] = self::pct_of((int) $r['beli_'.$n], (int) $r['layak_'.$n]);
		}
		return $r;
	}

	/** @return array jumlah semua kohort (baru, layak_N, kembali_N, beli_N) + rate */
	public static function cohort_total(array $cohorts)
	{
		$keys = array('baru');
		foreach (self::WINDOWS as $n) array_push($keys, 'layak_'.$n, 'kembali_'.$n, 'beli_'.$n);
		$sum = array_fill_keys($keys, 0);
		foreach ($cohorts as $c) foreach ($keys as $k) $sum[$k] += (int) $c[$k];
		return self::with_rates($sum);
	}

	/** @param array $rows bulan => datang, baru, loyal; $months sumbu bulan @return array semua bulan (0 bila kosong) + kembali */
	public static function trend_rows(array $rows, array $months)
	{
		return array_map(function ($m) use ($rows) {
			$r = isset($rows[$m]) ? $rows[$m] : array('datang' => 0, 'baru' => 0, 'loyal' => 0);
			list($n, $new, $loyal) = array((int) $r['datang'], (int) $r['baru'], (int) $r['loyal']);
			return array('bulan' => $m, 'datang' => $n, 'baru' => $new, 'kembali' => $n - $new - $loyal, 'loyal' => $loyal);
		}, $months);
	}

	/**
	 * @param array<int, int> $days hari (TO_DAYS) => bit 1 membeli, bit 2 LogBook di toko dalam saringan
	 * @return array [pertama, kedua, ketiga (hari datang ke-LOYAL), beli (hari membeli pertama sesudah hari pertama), mine (hari
	 *               pertama di toko dalam saringan)] — nomor hari, NULL bila belum
	 */
	public static function milestones(array $days)
	{
		ksort($days);
		$d = array_keys($days);
		$buy = NULL;
		foreach (array_slice($d, 1) as $x) if ($days[$x] & 1) { $buy = $x; break; }
		$nth = function ($i) use ($d) { return isset($d[$i]) ? $d[$i] : NULL; };
		return array($d[0], $nth(1), $nth(self::LOYAL - 1), $buy, (bool) ($days[$d[0]] & 2));
	}

	/**
	 * Kohort: customer yang hari Retail pertamanya dalam jendela MONTHS bulan s.d. $sampai DAN di toko dalam saringan.
	 * @return array terbaru dulu: bulan, baru, layak_N, kembali_N, beli_N + rate (with_rates)
	 */
	public static function cohorts_of(array $hist, $sampai, $today)
	{
		list($from, $to) = array_map(array('Retail_customer_analytics_model', 'day_of'), self::months_window($sampai));
		$rows = array();
		foreach ($hist as $h) {
			if ( ! $h[4] || $h[0] < $from || $h[0] > $to) continue;
			$m = self::month_of($h[0]);
			$rows[$m] = self::_cohort_add(isset($rows[$m]) ? $rows[$m] : self::_cohort_zero($m), $h, self::day_of($today));
		}
		krsort($rows);
		return array_map(array('Retail_customer_analytics_model', 'with_rates'), array_values($rows));
	}

	/**
	 * @param array $seen c, bulan (datang di toko dalam saringan); $hist customer => milestones()
	 * @return array bulan => datang, baru (bulan hari Retail pertama), loyal (bukan bulan pertama & hari ke-LOYAL ≤ bulan itu)
	 */
	public static function trend_counts(array $seen, array $hist)
	{
		$out = array();
		foreach ($seen as $s) {
			list($m, $h) = array($s['bulan'], $hist[$s['c']]);
			$first = self::month_of($h[0]);
			if ( ! isset($out[$m])) $out[$m] = array('datang' => 0, 'baru' => 0, 'loyal' => 0);
			$out[$m]['datang']++;
			$out[$m]['baru'] += (int) ($m === $first);
			$out[$m]['loyal'] += (int) ($m > $first && $h[2] !== NULL && self::month_of($h[2]) <= $m);
		}
		return $out;
	}

	/** @return int nomor hari ala TO_DAYS() untuk tanggal Y-m-d */
	public static function day_of($date)
	{
		return intdiv(strtotime($date.' 00:00:00 UTC'), 86400) + self::EPOCH_DAYS;
	}

	/** @return string Y-m dari nomor hari TO_DAYS() */
	public static function month_of($day)
	{
		static $memo = array();
		return isset($memo[$day]) ? $memo[$day] : ($memo[$day] = gmdate('Y-m', ($day - self::EPOCH_DAYS) * 86400));
	}

	/**
	 * @param array $rows c + kolom $col (hari datang di periode); $hist customer => milestones(); $dari awal periode
	 * @return array dilayani (customer unik), baru (hari Retail pertama di periode), kembali, rata_hari (1 desimal; NULL bila kosong)
	 */
	public static function summary_of(array $rows, array $hist, $col, $dari)
	{
		list($n, $new, $days, $from) = array(0, 0, 0, self::day_of($dari));
		foreach ($rows as $r) {
			if ( ! $r[$col]) continue;
			$n++;
			$days += $r[$col];
			$new += (int) ($hist[$r['c']][0] >= $from);
		}
		return array('dilayani' => $n, 'baru' => $new, 'kembali' => $n - $new, 'rata_hari' => $n ? round($days / $n, 1) : NULL);
	}

	/**
	 * @param array<int, int[]> $multi customer => id toko tempat membeli; $names id toko => nama
	 * @return array PAIRS_MAX pasangan toko (a = id lebih kecil) paling banyak pembeli bersamanya: a, b, n
	 */
	public static function store_pairs(array $multi, array $names)
	{
		$count = array();
		foreach ($multi as $stores) {
			sort($stores);
			foreach ($stores as $i => $a) foreach (array_slice($stores, $i + 1) as $b) {
				$count[$a.'-'.$b] = (isset($count[$a.'-'.$b]) ? $count[$a.'-'.$b] : 0) + 1;
			}
		}
		$out = array();
		foreach ($count as $k => $n) {
			list($a, $b) = explode('-', $k);
			$out[] = array('a' => $names[$a], 'b' => $names[$b], 'n' => $n);
		}
		usort($out, function ($x, $y) { return array($y['n'], $x['a'], $x['b']) <=> array($x['n'], $y['a'], $y['b']); });
		return array_slice($out, 0, self::PAIRS_MAX);
	}

	/**
	 * @param array $rows customer × produk dibeli: id, gender, tanggal_lahir, tipe_kulit, kebutuhan_kulit, k (id produk), nama
	 * @return array per DIMENSIONS: kelompok (label, pembeli, produk: PICKS × [nama, pembeli, persen]) — terbanyak dulu,
	 *               "Belum diisi" terakhir; kebutuhan NEEDS teratas
	 */
	public static function profile_products_of(array $rows, $today)
	{
		$tally = array_fill_keys(array_keys(self::DIMENSIONS), array());
		$names = array();
		foreach ($rows as $r) {
			$names[(int) $r['k']] = $r['nama'];
			foreach (self::groups_of($r, $today) as $dim => $labels) foreach ($labels as $label) {
				$tally[$dim][$label]['c'][$r['id']] = TRUE;
				$tally[$dim][$label]['p'][(int) $r['k']][$r['id']] = TRUE;
			}
		}
		$out = array_map(function ($groups) use ($names) { return self::_group_list($groups, $names); }, $tally);
		$out['kebutuhan'] = array_slice($out['kebutuhan'], 0, self::NEEDS);
		return $out;
	}

	/** @return array<string, string[]> label kelompok per DIMENSIONS untuk satu customer ('Belum diisi' bila kosong) */
	public static function groups_of(array $r, $today)
	{
		$none  = 'Belum diisi';
		$needs = array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $r['kebutuhan_kulit'])), 'strlen')));
		return array('gender' => array($r['gender'] ?: $none), 'usia' => array(self::age_group($r['tanggal_lahir'], $today) ?: $none),
			'kulit' => array($r['tipe_kulit'] ?: $none), 'kebutuhan' => $needs ?: array($none));
	}

	/** @return string SQL customer × bulan (Y-m) yang datang di toko dalam saringan antara $from–$to */
	protected function _seen($from, $to, array $f)
	{
		return $this->_logbooks($from, $to, $f)->distinct()->select("l.customer_id c, DATE_FORMAT(v.tanggal, '%Y-%m') bulan", FALSE)
			->where('l.customer_id IS NOT NULL', NULL, FALSE)->get_compiled_select();
	}

	/** @return array baris kohort kosong: bulan, baru, layak_N, kembali_N, beli_N */
	protected static function _cohort_zero($month)
	{
		$r = array('bulan' => $month, 'baru' => 0);
		foreach (self::WINDOWS as $n) $r += array('layak_'.$n => 0, 'kembali_'.$n => 0, 'beli_'.$n => 0);
		return $r;
	}

	/** @param array $h milestones() @param int $today nomor hari @return array $r + satu customer kohort */
	protected static function _cohort_add(array $r, array $h, $today)
	{
		$r['baru']++;
		foreach (self::WINDOWS as $n) {
			if ($h[0] > $today - $n) continue;
			$r['layak_'.$n]++;
			$r['kembali_'.$n] += (int) ($h[1] !== NULL && $h[1] - $h[0] <= $n);
			$r['beli_'.$n] += (int) ($h[3] !== NULL && $h[3] - $h[0] <= $n);
		}
		return $r;
	}

	/** @param array<int, int[]> $multi customer => id toko @return array<int, string> id toko => nama */
	protected function _store_names(array $multi)
	{
		$ids = $multi ? array_unique(array_merge(...array_values($multi))) : array();
		if ( ! $ids) return array();
		return array_column($this->db->select('id, nama_toko')->where_in('id', $ids)->get('stores')->result_array(), 'nama_toko', 'id');
	}

	/** @return array LIST_MAX customer multi-toko (toko terbanyak, lalu nama): id, kode, nama, toko, nama_toko (urut abjad) */
	protected function _multi_list(array $multi, array $names)
	{
		$list = array();
		foreach (array_chunk(array_keys($multi), 1000) as $ids) {
			foreach ($this->db->select('id, kode, nama_customer nama')->where_in('id', $ids)->get('customers')->result_array() as $cu) {
				$shops = array_map(function ($t) use ($names) { return $names[$t]; }, $multi[$cu['id']]);
				sort($shops);
				$list[] = $cu + array('toko' => count($shops), 'nama_toko' => implode(', ', $shops));
			}
		}
		usort($list, function ($a, $b) { return array($b['toko'], $a['nama']) <=> array($a['toko'], $b['nama']); });
		return array_slice($list, 0, self::LIST_MAX);
	}

	/** @param array $groups label => c (customer set), p (produk => customer set) @return array kelompok terurut (profile_products_of) */
	protected static function _group_list(array $groups, array $names)
	{
		$out = array();
		foreach ($groups as $label => $g) {
			$n = count($g['c']);
			$out[] = array('label' => (string) $label, 'pembeli' => $n, 'produk' => self::_picks($g['p'], $names, $n));
		}
		usort($out, function ($a, $b) {
			$none = 'Belum diisi';
			return array($a['label'] === $none, $b['pembeli'], $a['label']) <=> array($b['label'] === $none, $a['pembeli'], $b['label']);
		});
		return $out;
	}

	/** @param array $items id produk => customer set @return array PICKS produk terbanyak pembelinya: nama, pembeli, persen (dari $n) */
	protected static function _picks(array $items, array $names, $n)
	{
		$counts = array_map('count', $items);
		uksort($counts, function ($a, $b) use ($counts, $names) { return $counts[$b] <=> $counts[$a] ?: strcmp($names[$a], $names[$b]); });
		$top = array();
		foreach (array_slice($counts, 0, self::PICKS, TRUE) as $k => $buyers) {
			$top[] = array('nama' => $names[$k], 'pembeli' => $buyers, 'persen' => self::pct_of($buyers, $n));
		}
		return $top;
	}
}

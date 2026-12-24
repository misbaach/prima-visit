<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'models/Retail_product_analytics_model.php';

/**
 * Analitik sample & tester Retail (/analitik/sample, Tahap B — keputusan 24 Des 2026 §5, docs/keputusan/2026-12-24-analitik-retail.md).
 * Wilayah & saringan sama dengan Tahap A (_scope_sql: toko tempat sample diberikan).
 * - Pemberian = satu LogBook berisi item Sample (per produk sample: LogBook × produk). Langsung membeli = LogBook itu juga membeli.
 * - Membeli ≤ 30 hari = customer yang sama membeli di LogBook toko Retail mana pun pada hari pemberian s.d. 30 hari sesudahnya;
 *   hanya dihitung dari pemberian yang "matang" (tanggal ≤ hari ini − 30), sisanya "masih berjalan".
 * - Produk aslinya = products.produk_jual_id (migrasi 107, diisi di Data Master); tanpa tautan = tidak dihitung (NULL).
 * - Pcs per 1 pembeli = pcs sample pemberian matang ÷ pemberian matang yang diikuti pembelian (makin kecil makin efisien).
 */
class Retail_sample_analytics_model extends Retail_product_analytics_model {

	const AFTER = 3;   // produk Jual teratas yang dibeli sesudah sample
	/** agregat per pemberian (dihitung per LogBook — satu LogBook dengan 2 produk sample tetap 1 pemberian di ringkasan / BA / toko) */
	const AGG    = 'SUM(g.pcs) pcs, COUNT(DISTINCT g.lb) pemberian, COUNT(DISTINCT IF(g.langsung = 1, g.lb, NULL)) langsung,
		COUNT(DISTINCT IF(g.matang, g.lb, NULL)) matang, COUNT(DISTINCT IF(g.matang AND g.beli, g.lb, NULL)) beli,
		SUM(IF(g.matang, g.pcs, 0)) pcs_matang';
	/** rincian: tabel gabung, kolom tambahan, GROUP BY */
	const GROUPS = array(
		'produk' => array('products p ON p.id = g.k LEFT JOIN products pj ON pj.id = p.produk_jual_id',
			'p.id, p.kode_barang kode, p.nama_produk nama, pj.nama_produk asli_nama, SUM(g.matang AND g.asli) asli,
			SUM(g.matang AND g.asli IS NOT NULL) asli_basis', 'p.id'),
		'ba'     => array('users u ON u.id = g.ba', 'u.id, u.nama_lengkap nama', 'u.id'),
		'toko'   => array('stores s ON s.id = g.toko JOIN cities c ON c.id = s.kota_id', 's.id, s.nama_toko nama, c.nama_kota kota',
			's.id, c.id'),
	);

	/**
	 * @param string $today Y-m-d (batas matang = $today − SAMPLE_DAYS)
	 * @return array total, compare, produk, ba, toko (rate_row; BA & toko paling boros dulu), after (id sample => 3 produk Jual),
	 *               tester, stock, unlinked, ripe (pemberian s.d. tanggal ini sudah matang)
	 */
	public function report(array $p, array $f, $today)
	{
		$ripe  = date('Y-m-d', strtotime($today.' -'.self::SAMPLE_DAYS.' days'));
		$gifts = $this->_gifts_sql($p['dari'], $p['sampai'], $f, $ripe);
		$out   = array('total' => self::rate_row($this->db->query('SELECT '.self::AGG.', COUNT(DISTINCT g.c) customer FROM ('.$gifts.') g')
			->row_array()), 'compare' => $this->compare($p, $f, $gifts), 'after' => $this->after($gifts), 'ripe' => $ripe,
			'tester' => $this->tester($p, $f), 'stock' => $this->stock($p, $f, $gifts), 'unlinked' => $this->unlinked());
		foreach (array_keys(self::GROUPS) as $by) $out[$by] = $this->breakdown_gifts($by, $gifts);
		$out['ba']   = array_slice(self::wasteful($out['ba']), 0, self::TOP);
		$out['toko'] = array_slice(self::wasteful($out['toko']), 0, self::TOP);
		return $out;
	}

	/** @param string $by kunci GROUPS @return array rate_row per produk sample / BA / toko — pcs terbanyak dulu */
	public function breakdown_gifts($by, $gifts)
	{
		list($join, $cols, $group) = self::GROUPS[$by];
		$rows = $this->db->query("SELECT $cols, ".self::AGG." FROM ($gifts) g JOIN $join GROUP BY $group ORDER BY pcs DESC, nama")
			->result_array();
		return array_map(array('Retail_sample_analytics_model', 'rate_row'), $rows);
	}

	/**
	 * Pembanding: % langsung membeli pada kunjungan dengan sample vs kunjungan tanpa sample & tester, per customer baru / lama.
	 * @return array 1 (baru) | 0 (lama) => sample, tanpa: [n, beli, pct|NULL]
	 */
	public function compare(array $p, array $f, $gifts)
	{
		$with    = $this->db->query("SELECT g.baru, COUNT(DISTINCT g.lb) n, COUNT(DISTINCT IF(g.langsung = 1, g.lb, NULL)) beli
			FROM ($gifts) g GROUP BY g.baru")->result_array();
		$without = $this->_visits($p, $f)->where('l.sample', 0)->where('l.tester', 0)
			->select('l.pertama baru, COUNT(*) n, SUM(l.membeli) beli', FALSE)->group_by('l.pertama')->get()->result_array();
		return self::compare_rows($with, $without);
	}

	/** @param array $with, $without baris baru, n, beli @return array lihat compare() */
	public static function compare_rows(array $with, array $without)
	{
		$out = array();
		foreach (array(1, 0) as $baru) {
			foreach (array('sample' => $with, 'tanpa' => $without) as $k => $rows) {
				$hit = array_values(array_filter($rows, function ($r) use ($baru) { return (int) $r['baru'] === $baru; }));
				$n   = $hit ? (int) $hit[0]['n'] : 0;
				$buy = $hit ? (int) $hit[0]['beli'] : 0;
				$out[$baru][$k] = array('n' => $n, 'beli' => $buy, 'pct' => self::pct($buy, $n));
			}
		}
		return $out;
	}

	/** @return array<int, array> id produk sample => [j, nama, n] — produk Jual yang paling sering dibeli ≤ 30 hari sesudahnya */
	public function after($gifts)
	{
		$rows = $this->db->query("SELECT g.k, li3.produk_id j, pj.nama_produk nama, COUNT(DISTINCT g.lb) n FROM ($gifts) g
			JOIN logbooks l3 ON l3.customer_id = g.c JOIN visits v3 ON v3.id = l3.visit_id JOIN stores s3 ON s3.id = v3.store_id
			JOIN logbook_items li3 ON li3.logbook_id = l3.id AND li3.jenis_item = 'Purchase' JOIN products pj ON pj.id = li3.produk_id
			WHERE s3.unit = '".self::UNIT_FIELD."' AND v3.tanggal BETWEEN g.t AND DATE_ADD(g.t, INTERVAL ".self::SAMPLE_DAYS.' DAY)
			GROUP BY g.k, li3.produk_id ORDER BY g.k, n DESC, nama')->result_array();
		$out  = array();
		foreach ($rows as $r) {
			if ( ! isset($out[$r['k']]) || count($out[$r['k']]) < self::AFTER) $out[$r['k']][] = array_diff_key($r, array('k' => 1));
		}
		return $out;
	}

	/**
	 * Tester: kunjungan memakai tester vs tidak (% membeli) + per produk tester (% membeli produk aslinya di kunjungan yang sama).
	 * @return array pakai, tanpa ([n, beli, pct]), rows (k, kode, nama, asli_nama, kunjungan, beli, asli, asli_basis, pct, asli_pct)
	 */
	public function tester(array $p, array $f)
	{
		$split = array_column($this->_visits($p, $f)->select('l.tester > 0 pakai, COUNT(*) n, SUM(l.membeli) beli', FALSE)
			->group_by('pakai')->get()->result_array(), NULL, 'pakai');
		$side  = function ($k) use ($split) {
			$n = isset($split[$k]) ? (int) $split[$k]['n'] : 0;
			$b = isset($split[$k]) ? (int) $split[$k]['beli'] : 0;
			return array('n' => $n, 'beli' => $b, 'pct' => self::pct($b, $n));
		};
		return array('pakai' => $side(1), 'tanpa' => $side(0), 'rows' => $this->_tester_rows($p, $f));
	}

	/**
	 * Stok sample per toko: masuk (Penambahan Manual) di periode, terpakai di LogBook periode, sisa stok sekarang (store_stocks).
	 * @return array id, nama, kota, masuk, pakai, sisa — selisih masuk − terpakai terbesar dulu
	 */
	public function stock(array $p, array $f, $gifts)
	{
		$sample = "JOIN products p ON p.id = x.produk_id AND p.jenis = 'Sample'";
		$moves  = 'SELECT x.store_id id, x.jumlah masuk, 0 pakai, 0 sisa FROM stock_movements x '.$sample."
			WHERE x.jenis_pergerakan = 'Masuk'
			AND x.sumber = 'Penambahan Manual' AND x.waktu >= ? AND x.waktu < DATE_ADD(?, INTERVAL 1 DAY)";
		return $this->db->query("SELECT s.id, s.nama_toko nama, c.nama_kota kota, SUM(u.masuk) masuk, SUM(u.pakai) pakai, SUM(u.sisa) sisa
			FROM ($moves UNION ALL SELECT g.toko, 0, g.pcs, 0 FROM ($gifts) g
				UNION ALL SELECT x.store_id, 0, 0, x.stok FROM store_stocks x $sample) u
			JOIN stores s ON s.id = u.id JOIN cities c ON c.id = s.kota_id WHERE ".$this->_scope_sql($f).' GROUP BY s.id, c.id
			HAVING SUM(u.masuk) > 0 OR SUM(u.pakai) > 0 OR SUM(u.sisa) <> 0 ORDER BY SUM(u.masuk) - SUM(u.pakai) DESC, nama',
			array($p['dari'], $p['sampai']))->result_array();
	}

	/** @return int produk Sample / Tester aktif yang belum ditautkan ke produk Jual (catatan ke Data Master) */
	public function unlinked()
	{
		return $this->db->where_in('jenis', array('Sample', 'Tester'))->where(array('status_aktif' => 1, 'produk_jual_id' => NULL))
			->count_all_results('products');
	}

	/**
	 * @param array $r pcs, pemberian, langsung, matang, beli, pcs_matang (+ asli, asli_basis) — baris agregat AGG
	 * @return array + langsung_pct, beli_pct (NULL = semua masih berjalan), per_pembeli (NULL = belum ada pembeli), asli_pct
	 */
	public static function rate_row(array $r)
	{
		foreach (array('pcs', 'pemberian', 'langsung', 'matang', 'beli', 'pcs_matang') as $k) $r[$k] = (int) $r[$k];
		$asli = isset($r['asli_basis']) ? (int) $r['asli_basis'] : 0;
		return $r + array('langsung_pct' => self::pct($r['langsung'], $r['pemberian']), 'beli_pct' => self::pct($r['beli'], $r['matang']),
			'per_pembeli' => $r['beli'] ? round($r['pcs_matang'] / $r['beli'], 1) : NULL,
			'asli_pct' => self::pct(isset($r['asli']) ? (int) $r['asli'] : 0, $asli));
	}

	/** Paling boros dulu: pcs per pembeli terbesar (matang tanpa pembeli = paling boros), lalu pcs; semua masih berjalan di akhir */
	public static function wasteful(array $rows)
	{
		$waste = function ($r) { return ! $r['matang'] ? -1 : ($r['beli'] ? $r['pcs_matang'] / $r['beli'] : INF); };
		usort($rows, function ($a, $b) use ($waste) { return $waste($b) <=> $waste($a) ?: $b['pcs'] <=> $a['pcs']; });
		return $rows;
	}

	/** @return int|NULL persen dibulatkan; NULL bila penyebut 0 */
	public static function pct($n, $of)
	{
		return $of > 0 ? (int) round($n * 100 / $of) : NULL;
	}

	/**
	 * SQL pemberian sample (LogBook × produk sample) di periode & wilayah: lb, k, t (tanggal), pcs, c, baru, toko, ba, langsung,
	 * matang, beli (≤ 30 hari, termasuk kunjungan itu), asli (membeli produk aslinya ≤ 30 hari; NULL = sample belum ditautkan).
	 */
	protected function _gifts_sql($dari, $sampai, array $f, $ripe)
	{
		$buy = "SELECT 1 FROM logbooks l2 JOIN visits v2 ON v2.id = l2.visit_id JOIN stores s2 ON s2.id = v2.store_id
			WHERE l2.customer_id = l.customer_id AND s2.unit = '".self::UNIT_FIELD."'
			AND v2.tanggal BETWEEN v.tanggal AND DATE_ADD(v.tanggal, INTERVAL ".self::SAMPLE_DAYS.' DAY)';
		return 'SELECT l.id lb, li.produk_id k, v.tanggal t, SUM(li.jumlah) pcs, l.customer_id c, l.pertama baru, v.store_id toko,
			v.ba_id ba, l.membeli langsung, (v.tanggal <= '.$this->db->escape($ripe).') matang,
			(l.membeli = 1 OR EXISTS('.$buy.' AND l2.membeli = 1)) beli,
			IF(p.produk_jual_id IS NULL, NULL, EXISTS('.$buy.' AND '.self::_own_sql('l2').')) asli
			FROM '.self::_JOINS." WHERE li.jenis_item = 'Sample' AND v.tanggal BETWEEN ".$this->db->escape($dari).' AND '
			.$this->db->escape($sampai).' AND '.$this->_scope_sql($f).' GROUP BY l.id, li.produk_id';
	}

	/** @return array per produk tester (lihat tester()) — kunjungan terbanyak dulu */
	protected function _tester_rows(array $p, array $f)
	{
		$uses = 'SELECT l.id lb, li.produk_id k, l.membeli, IF(p.produk_jual_id IS NULL, NULL, '.self::_own_sql('l').') asli
			FROM '.self::_JOINS." WHERE li.jenis_item = 'Tester' AND v.tanggal BETWEEN ? AND ? AND ".$this->_scope_sql($f)
			.' GROUP BY l.id, li.produk_id';
		$rows = $this->db->query("SELECT t.k, p.kode_barang kode, p.nama_produk nama, pj.nama_produk asli_nama, COUNT(*) kunjungan,
			SUM(t.membeli) beli, SUM(t.asli) asli, SUM(t.asli IS NOT NULL) asli_basis FROM ($uses) t JOIN products p ON p.id = t.k
			LEFT JOIN products pj ON pj.id = p.produk_jual_id GROUP BY t.k ORDER BY kunjungan DESC, nama", array($p['dari'], $p['sampai']))
			->result_array();
		return array_map(function ($r) {
			return $r + array('pct' => self::pct((int) $r['beli'], (int) $r['kunjungan']),
				'asli_pct' => self::pct((int) $r['asli'], (int) $r['asli_basis']));
		}, $rows);
	}

	/** @param string $lb alias LogBook @return string EXISTS: LogBook itu membeli produk Jual asli dari produk p (sample / tester) */
	protected static function _own_sql($lb)
	{
		return "EXISTS(SELECT 1 FROM logbook_items li2 WHERE li2.logbook_id = $lb.id AND li2.jenis_item = 'Purchase'
			AND li2.produk_id = p.produk_jual_id)";
	}

	/** Query builder LogBook (kunjungan customer) di periode & wilayah */
	protected function _visits(array $p, array $f)
	{
		return $this->db->from('logbooks l')->join('visits v', 'v.id = l.visit_id')->join('stores s', 's.id = v.store_id')
			->where('v.tanggal >=', $p['dari'])->where('v.tanggal <=', $p['sampai'])->where($this->_scope_sql($f), NULL, FALSE);
	}
}

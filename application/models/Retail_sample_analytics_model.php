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
 * Kinerja (uji data besar 24 Des 2026): pemberian & pembelian customer penerima masing-masing dibaca SEKALI, lalu penanda 30 hari,
 * rincian per produk / BA / toko, dan produk sesudahnya dihitung di PHP (dulu kueri pemberian ber-EXISTS diulang di 7 kueri).
 */
class Retail_sample_analytics_model extends Retail_product_analytics_model {

	const AFTER  = 3;   // produk Jual teratas yang dibeli sesudah sample
	/** rincian: kolom kunci di baris pemberian, label (kunci keluaran => kolom pemberian) */
	const GROUPS = array(
		'produk' => array('k', array('kode' => 'kode', 'nama' => 'nama', 'asli_nama' => 'asli_nama')),
		'ba'     => array('ba', array('nama' => 'ba_nama')),
		'toko'   => array('toko', array('nama' => 'toko_nama', 'kota' => 'kota')),
	);

	/**
	 * @param string $today Y-m-d (batas matang = $today − SAMPLE_DAYS)
	 * @return array total, compare, produk, ba, toko (rate_row; BA & toko paling boros dulu), after (id sample => 3 produk Jual),
	 *               tester, stock, unlinked, ripe (pemberian s.d. tanggal ini sudah matang)
	 */
	public function report(array $p, array $f, $today)
	{
		$ripe  = date('Y-m-d', strtotime($today.' -'.self::SAMPLE_DAYS.' days'));
		$gifts = self::flag($this->gifts($p['dari'], $p['sampai'], $f), $this->purchases($p['dari'], $p['sampai'], $f), $ripe);
		$out   = array('total' => self::summarize($gifts), 'compare' => $this->compare($p, $f, $gifts), 'after' => self::after_of($gifts),
			'ripe' => $ripe, 'tester' => $this->tester($p, $f), 'stock' => $this->stock($p, $f), 'unlinked' => $this->unlinked());
		foreach (array_keys(self::GROUPS) as $by) $out[$by] = self::group_gifts($gifts, $by);
		$out['ba']   = array_slice(self::wasteful($out['ba']), 0, self::TOP);
		$out['toko'] = array_slice(self::wasteful($out['toko']), 0, self::TOP);
		return $out;
	}

	/**
	 * Pemberian sample (LogBook × produk sample) di periode & wilayah, pcs dijumlah per pemberian.
	 * @return array lb, k, kode, nama, j (produk Jual aslinya | NULL), asli_nama, t, pcs, c, baru, langsung, toko, toko_nama, kota,
	 *               ba, ba_nama
	 */
	public function gifts($dari, $sampai, array $f)
	{
		$rows = $this->db->query('SELECT l.id lb, li.produk_id k, p.kode_barang kode, p.nama_produk nama, p.produk_jual_id j,
			pj.nama_produk asli_nama, v.tanggal t, li.jumlah pcs, l.customer_id c, l.pertama baru, l.membeli langsung, v.store_id toko,
			s.nama_toko toko_nama, ct.nama_kota kota, v.ba_id ba, u.nama_lengkap ba_nama FROM '.self::_JOINS.'
			LEFT JOIN products pj ON pj.id = p.produk_jual_id JOIN cities ct ON ct.id = s.kota_id JOIN users u ON u.id = v.ba_id
			WHERE li.jenis_item = \'Sample\' AND v.tanggal BETWEEN ? AND ? AND '.$this->_scope_sql($f), array($dari, $sampai))
			->result_array();
		$out  = array();
		foreach ($rows as $r) {
			$key = $r['lb'].':'.$r['k'];
			if (isset($out[$key])) $out[$key]['pcs'] += (int) $r['pcs'];
			else $out[$key] = array('pcs' => (int) $r['pcs']) + $r;
		}
		return array_values($out);
	}

	/**
	 * Pembelian customer penerima sample di toko Retail mana pun, hari pertama periode s.d. SAMPLE_DAYS sesudah akhir periode —
	 * berangkat dari daftar customer penerima (indeks logbooks.customer_id), bukan memindai semua pembelian di rentang itu.
	 * @return array c, t, k, nama — baris unik (customer, tanggal, produk), urut customer & tanggal
	 */
	public function purchases($dari, $sampai, array $f)
	{
		$who = 'SELECT DISTINCT l.customer_id c FROM '.self::_JOINS." WHERE li.jenis_item = 'Sample' AND v.tanggal BETWEEN ? AND ? AND "
			.$this->_scope_sql($f);
		return $this->db->query("SELECT DISTINCT l.customer_id c, v.tanggal t, li.produk_id k, p.nama_produk nama FROM ($who) b
			JOIN logbooks l ON l.customer_id = b.c JOIN visits v ON v.id = l.visit_id JOIN stores s ON s.id = v.store_id
			JOIN logbook_items li ON li.logbook_id = l.id JOIN products p ON p.id = li.produk_id
			WHERE li.jenis_item = 'Purchase' AND s.unit = '".self::UNIT_FIELD."' AND v.tanggal BETWEEN ? AND DATE_ADD(?, INTERVAL "
			.self::SAMPLE_DAYS.' DAY) ORDER BY c, t', array($dari, $sampai, $dari, $sampai))->result_array();
	}

	/**
	 * Penanda per pemberian: matang (t ≤ $ripe), beli (langsung atau membeli ≤ SAMPLE_DAYS hari, termasuk hari itu), asli (membeli
	 * produk aslinya; NULL = sample belum ditautkan), after (id produk dibeli di jendela itu => nama).
	 * @param array $gifts gifts(); $buys purchases()
	 */
	public static function flag(array $gifts, array $buys, $ripe)
	{
		$by = array();
		foreach ($buys as $b) $by[$b['c']][] = $b;
		foreach ($gifts as $i => $g) {
			$after = self::_window($g['t'], isset($by[$g['c']]) ? $by[$g['c']] : array());
			$gifts[$i] += array('matang' => $g['t'] <= $ripe, 'beli' => (int) $g['langsung'] === 1 || $after !== array(), 'after' => $after,
				'asli' => $g['j'] === NULL ? NULL : isset($after[$g['j']]));
		}
		return $gifts;
	}

	/** @return array rate_row dari pemberian (pemberian, langsung, matang, beli = LogBook unik) + customer (unik) */
	public static function summarize(array $gifts)
	{
		$set = array('pemberian' => array(), 'langsung' => array(), 'matang' => array(), 'beli' => array(), 'customer' => array());
		$sum = array('pcs' => 0, 'pcs_matang' => 0, 'asli' => 0, 'asli_basis' => 0);
		foreach ($gifts as $g) {
			$on = array('pemberian' => TRUE, 'langsung' => (int) $g['langsung'] === 1, 'matang' => $g['matang'],
				'beli' => $g['matang'] && $g['beli']);
			foreach (array_keys(array_filter($on)) as $k) $set[$k][$g['lb']] = TRUE;
			$set['customer'][$g['c']] = TRUE;
			$sum['pcs'] += $g['pcs'];
			$sum['pcs_matang'] += $g['matang'] ? $g['pcs'] : 0;
			$sum['asli'] += (int) ($g['matang'] && $g['asli']);
			$sum['asli_basis'] += (int) ($g['matang'] && $g['asli'] !== NULL);
		}
		return self::rate_row(array_map('count', $set) + $sum);
	}

	/** @param string $by kunci GROUPS @return array id + label + summarize per produk sample / BA / toko — pcs terbanyak dulu */
	public static function group_gifts(array $gifts, $by)
	{
		list($key, $labels) = self::GROUPS[$by];
		$buckets = array();
		foreach ($gifts as $g) $buckets[$g[$key]][] = $g;
		$out = array();
		foreach ($buckets as $id => $list) {
			$first = $list[0];
			$out[] = array('id' => (int) $id) + array_map(function ($col) use ($first) { return $first[$col]; }, $labels)
				+ self::summarize($list);
		}
		usort($out, function ($a, $b) { return $b['pcs'] <=> $a['pcs'] ?: strcmp($a['nama'], $b['nama']); });
		return $out;
	}

	/** @return array<int, array> id produk sample => [j, nama, n] — AFTER produk Jual yang paling sering dibeli ≤ 30 hari sesudahnya */
	public static function after_of(array $gifts)
	{
		$count = array();
		foreach ($gifts as $g) {
			foreach ($g['after'] as $j => $nama) {
				if ( ! isset($count[$g['k']][$j])) $count[$g['k']][$j] = array('j' => (int) $j, 'nama' => $nama, 'n' => 0);
				$count[$g['k']][$j]['n']++;
			}
		}
		foreach ($count as $k => $rows) {
			usort($rows, function ($a, $b) { return $b['n'] <=> $a['n'] ?: strcmp($a['nama'], $b['nama']); });
			$count[$k] = array_slice($rows, 0, self::AFTER);
		}
		return $count;
	}

	/**
	 * Pembanding: % langsung membeli pada kunjungan dengan sample vs kunjungan tanpa sample & tester, per customer baru / lama.
	 * @return array 1 (baru) | 0 (lama) => sample, tanpa: [n, beli, pct|NULL]
	 */
	public function compare(array $p, array $f, array $gifts)
	{
		$with = array();
		foreach (array(1, 0) as $baru) {
			$mine   = array_filter($gifts, function ($g) use ($baru) { return (int) $g['baru'] === $baru; });
			$buying = array_filter($mine, function ($g) { return (int) $g['langsung'] === 1; });
			$with[] = array('baru' => $baru, 'n' => count(array_unique(array_column($mine, 'lb'))),
				'beli' => count(array_unique(array_column($buying, 'lb'))));
		}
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
	public function stock(array $p, array $f)
	{
		$sample = "JOIN products p ON p.id = x.produk_id AND p.jenis = 'Sample'";
		$moves  = 'SELECT x.store_id id, x.jumlah masuk, 0 pakai, 0 sisa FROM stock_movements x '.$sample."
			WHERE x.jenis_pergerakan = 'Masuk' AND x.sumber = 'Penambahan Manual' AND x.waktu >= ?
			AND x.waktu < DATE_ADD(?, INTERVAL 1 DAY)";
		$used   = 'SELECT v.store_id, 0, li.jumlah, 0 FROM '.self::_JOINS." WHERE li.jenis_item = 'Sample' AND v.tanggal BETWEEN ? AND ?";
		return $this->db->query("SELECT s.id, s.nama_toko nama, c.nama_kota kota, SUM(u.masuk) masuk, SUM(u.pakai) pakai, SUM(u.sisa) sisa
			FROM ($moves UNION ALL $used UNION ALL SELECT x.store_id, 0, 0, x.stok FROM store_stocks x $sample) u
			JOIN stores s ON s.id = u.id JOIN cities c ON c.id = s.kota_id WHERE ".$this->_scope_sql($f).' GROUP BY s.id, c.id
			HAVING SUM(u.masuk) > 0 OR SUM(u.pakai) > 0 OR SUM(u.sisa) <> 0 ORDER BY SUM(u.masuk) - SUM(u.pakai) DESC, nama',
			array($p['dari'], $p['sampai'], $p['dari'], $p['sampai']))->result_array();
	}

	/** @return int produk Sample / Tester aktif yang belum ditautkan ke produk Jual (catatan ke Data Master) */
	public function unlinked()
	{
		return $this->db->where_in('jenis', array('Sample', 'Tester'))->where(array('status_aktif' => 1, 'produk_jual_id' => NULL))
			->count_all_results('products');
	}

	/**
	 * @param array $r pcs, pemberian, langsung, matang, beli, pcs_matang (+ asli, asli_basis, customer)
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

	/** @param array $buys pembelian satu customer (urut tanggal) @return array id produk => nama yang dibeli $t s.d. $t + SAMPLE_DAYS */
	protected static function _window($t, array $buys)
	{
		$end = date('Y-m-d', strtotime($t.' +'.self::SAMPLE_DAYS.' days'));
		$out = array();
		foreach ($buys as $b) {
			if ($b['t'] > $end) break;
			if ($b['t'] >= $t) $out[$b['k']] = $b['nama'];
		}
		return $out;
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

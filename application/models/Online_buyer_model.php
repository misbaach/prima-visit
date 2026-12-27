<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Online_buyer_filter.php';

/**
 * Daftar Pembeli Online PDC (/pdc/online, migrasi 110 — docs/keputusan/2026-12-25-pembeli-online-pdc.md §6): semua pembeli yang cocok
 * Online_buyer_filter → daftar 20 per halaman, ekspor, pilihan saringan; ringkasan = pesanan di periode (Sales_period) dari pembeli itu.
 * Alias: o (online_orders), b (online_buyers), h (hari belanja berbeda & pesanan borongan per pembeli). Pesanan tanpa ID pembeli tidak
 * ikut. Omzet = nilai barang (tanpa ongkir). Jarak biasanya = rentang hari pertama–terakhir ÷ (hari belanja − 1); dipakai daftar &
 * profil (cycle) agar angkanya sama.
 */
class Online_buyer_model extends MY_Model {

	const PER_PAGE    = 20;
	const SORTS       = array('terakhir' => 'b.pesanan_terakhir DESC', 'belanja' => 'b.total_belanja DESC',
		'pesanan' => 'b.jumlah_pesanan DESC');
	const EXPORT      = array('Platform', 'Username', 'Nama', 'ID Pembeli', 'Provinsi', 'Kota', 'Kecamatan', 'Jumlah Pesanan',
		'Total Belanja (Rp)', 'Pesanan Pertama', 'Pesanan Terakhir', 'Pesanan di Periode', 'Belanja di Periode (Rp)', 'Customer Tertaut');
	/** Per pembeli: hari belanja berbeda & pesanan borongan (satu baris barang ≥ 3 pcs) */
	const DAYS_SQL    = '(SELECT o.online_buyer_id, COUNT(DISTINCT DATE(o.tanggal)) hari, COUNT(DISTINCT i.salesorder_id) borong
		FROM online_orders o LEFT JOIN online_order_items i ON i.salesorder_id = o.salesorder_id AND i.qty >= 3
		WHERE o.online_buyer_id IS NOT NULL GROUP BY o.online_buyer_id) h';
	const GAP_SQL     = 'ROUND(DATEDIFF(DATE(b.pesanan_terakhir), DATE(b.pesanan_pertama)) / NULLIF(h.hari - 1, 0))';
	/** %1$s = jarak biasanya, %2$s = hari sejak belanja terakhir; menghilang butuh ≥ 3 hari belanja (≥ 2 jarak) */
	const SEGMENT_SQL = array('waktunya' => '%2$s BETWEEN %1$s AND 2 * %1$s', 'menghilang' => 'h.hari >= 3 AND %2$s > 2 * %1$s');
	/** Kemungkinan reseller: borongan di ≥ 2 pesanan, belum diputuskan tim PDC (migrasi 113) */
	const RESELLER_SQL = "CASE WHEN b.reseller = 'ya' THEN 'ya' WHEN b.reseller IS NULL AND h.borong >= 2 THEN 'mungkin' END";

	/**
	 * @return array pembeli, baru (pesanan pertama di periode), kembali (pesanan pertama sebelum periode), lama (_loyal), pesanan,
	 *               omzet, rata
	 */
	public function summary($dari, $sampai, array $f)
	{
		$from = $this->db->escape($dari.' 00:00:00');
		$r = $this->_base($dari, $sampai, $f)->select('COUNT(DISTINCT b.id) pembeli, COUNT(*) pesanan,
			COALESCE(SUM(o.nilai_barang), 0) omzet, COUNT(DISTINCT CASE WHEN b.pesanan_pertama >= '.$from.' THEN b.id END) baru', FALSE)
			->get()->row_array();
		$n = (int) $r['pesanan'];
		return array('pembeli' => (int) $r['pembeli'], 'baru' => (int) $r['baru'], 'kembali' => $r['pembeli'] - $r['baru'],
			'lama' => $this->_loyal($dari, $sampai, $f), 'pesanan' => $n, 'omzet' => (float) $r['omzet'],
			'rata' => $n ? $r['omzet'] / $n : 0.0);
	}

	/** @return int jumlah pembeli yang cocok saringan (seumur, tidak terbatas periode) */
	public function count($dari, $sampai, array $f)
	{
		return (int) $this->_buyers($dari, $sampai, $f)->count_all_results();
	}

	/**
	 * $limit NULL = semua (ekspor).
	 * @return array id, platform, buyer_id, username, nama, provinsi, kota, kecamatan, kabupaten_kode, jumlah_pesanan, total_belanja,
	 *               pesanan_pertama, pesanan_terakhir, customer_id, customer_kode, jarak (hari | NULL), hari (hari belanja berbeda),
	 *               status (waktunya | menghilang | NULL), tanda_reseller (ya | mungkin | NULL), pesanan_periode, belanja_periode
	 */
	public function buyers($dari, $sampai, array $f, $sort = 'terakhir', $offset = 0, $limit = self::PER_PAGE)
	{
		$period = '(SELECT online_buyer_id, COUNT(*) n, SUM(nilai_barang) v FROM online_orders WHERE tanggal BETWEEN '
			.$this->db->escape($dari.' 00:00:00').' AND '.$this->db->escape($sampai.' 23:59:59').' GROUP BY online_buyer_id) p';
		$this->_buyers($dari, $sampai, $f)->join('customers c', 'c.id = b.customer_id', 'left')
			->join($period, 'p.online_buyer_id = b.id', 'left', FALSE)
			->select('b.id, b.platform, b.buyer_id, b.username, b.nama, b.provinsi, b.kota, b.kecamatan, b.kabupaten_kode,
				b.jumlah_pesanan, b.total_belanja, b.pesanan_pertama, b.pesanan_terakhir, b.customer_id, c.kode customer_kode,
				'.self::GAP_SQL.' jarak, h.hari, '.$this->_status().' status, '.self::RESELLER_SQL.' tanda_reseller,
				COALESCE(p.n, 0) pesanan_periode, COALESCE(p.v, 0) belanja_periode', FALSE)
			->order_by(self::SORTS[isset(self::SORTS[$sort]) ? $sort : 'terakhir'].', b.id DESC', '', FALSE);
		if ($limit !== NULL) $this->db->limit((int) $limit, (int) $offset);
		return $this->db->get()->result_array();
	}

	/** @return array jarak (hari | NULL), status (waktunya | menghilang | NULL), borong (pesanan ≥ 3 pcs), tanda_reseller — profil */
	public function cycle($id)
	{
		return $this->db->select(self::GAP_SQL.' jarak, '.$this->_status().' status, COALESCE(h.borong, 0) borong, '
			.self::RESELLER_SQL.' tanda_reseller', FALSE)->from('online_buyers b')
			->join(self::DAYS_SQL, 'h.online_buyer_id = b.id', 'left', FALSE)->where('b.id', (int) $id)->get()->row_array();
	}

	/** @return int[] id pembeli reseller & kemungkinan reseller — tidak dihitung di Pola produk kecuali diikutkan */
	public function reseller_ids()
	{
		return array_map('intval', array_column($this->db->select('b.id')->from('online_buyers b')
			->join(self::DAYS_SQL, 'h.online_buyer_id = b.id', 'left', FALSE)->where(self::RESELLER_SQL.' IS NOT NULL', NULL, FALSE)
			->get()->result_array(), 'id'));
	}

	/** @return array baris Excel (EXPORT), urut seperti daftar */
	public function export($dari, $sampai, array $f, $sort)
	{
		$day = function ($t) { return $t ? substr($t, 0, 10) : ''; };
		return array_map(function ($b) use ($day) {
			return array(Online_buyer_filter::PLATFORMS[$b['platform']], (string) $b['username'], (string) $b['nama'], $b['buyer_id'],
				(string) $b['provinsi'], (string) $b['kota'], (string) $b['kecamatan'], (int) $b['jumlah_pesanan'],
				(int) $b['total_belanja'],
				$day($b['pesanan_pertama']), $day($b['pesanan_terakhir']), (int) $b['pesanan_periode'], (int) $b['belanja_periode'],
				(string) $b['customer_kode']);
		}, $this->buyers($dari, $sampai, $f, $sort, 0, NULL));
	}

	/** @return array kode barang => nama (semua barang yang pernah terjual online) */
	public function items()
	{
		$rows = $this->db->select('kode_barang, MAX(nama_barang) nama', FALSE)->where('kode_barang <>', '')->group_by('kode_barang')
			->get('online_order_items')->result_array();
		return array_column($rows, 'nama', 'kode_barang');
	}

	/**
	 * Pembeli per domisili (seumur, kode wil_*); pembeli tanpa kode wilayah tidak ikut. Urut nama di tiap tingkat.
	 * @return array kode provinsi => [nama, n, anak => kode kota => [nama, n, anak => kode kecamatan => [nama, n, anak]]]
	 */
	public function region_tree()
	{
		$rows  = $this->db->query('SELECT kabupaten_kode kab, kecamatan_kode kec, COUNT(*) n FROM online_buyers
			WHERE kabupaten_kode IS NOT NULL GROUP BY kabupaten_kode, kecamatan_kode')->result_array();
		$names = $this->_wil_names(array_column($rows, 'kab'), array_filter(array_column($rows, 'kec')));
		$tree  = array();
		foreach ($rows as $r) self::_add($tree, array_filter(array(substr($r['kab'], 0, 2), $r['kab'], $r['kec'])), (int) $r['n'], $names);
		return self::_sorted($tree);
	}

	protected static function _add(array &$level, array $path, $n, array $names)
	{
		$k = array_shift($path);
		if ( ! isset($level[$k])) $level[$k] = array('nama' => isset($names[$k]) ? $names[$k] : $k, 'n' => 0, 'anak' => array());
		$level[$k]['n'] += $n;
		if ($path) self::_add($level[$k]['anak'], $path, $n, $names);
	}

	protected static function _sorted(array $level)
	{
		uasort($level, function ($a, $b) { return strnatcasecmp($a['nama'], $b['nama']); });
		foreach ($level as $k => $node) $level[$k]['anak'] = self::_sorted($node['anak']);
		return $level;
	}

	/** @return array kode wil_* (provinsi, kota, kecamatan) => nama */
	protected function _wil_names(array $kab, array $kec)
	{
		$get = function ($table, array $codes) {
			if ( ! $codes) return array();
			return array_column($this->db->select('kode, nama')->where_in('kode', array_values(array_unique($codes)))->get($table)
				->result_array(), 'nama', 'kode');
		};
		return array_column($this->db->select('kode, nama')->get('wil_provinsi')->result_array(), 'nama', 'kode')
			+ $get('wil_kabupaten', $kab) + $get('wil_kecamatan', $kec);
	}

	/** @return CI_DB_query_builder pesanan di periode yang cocok saringan, bergabung dengan pembelinya */
	protected function _base($dari, $sampai, array $f)
	{
		$this->db->from('online_orders o')->join('online_buyers b', 'b.id = o.online_buyer_id')
			->join(self::DAYS_SQL, 'h.online_buyer_id = b.id', 'left', FALSE)
			->where('o.tanggal >=', $dari.' 00:00:00')->where('o.tanggal <=', $sampai.' 23:59:59');
		if ($f['kanal'] !== '') $this->db->where('o.platform', $f['kanal']);
		if ($w = $this->_order_where($f)) $this->db->where($w, NULL, FALSE);
		return $this->_buyer_where($dari, $sampai, $f);
	}

	/**
	 * Pelanggan lama (kartu "Apakah pembeli kembali belanja?", PR F): pembeli periode ini yang sampai akhir periode sudah ≥ 2 pesanan —
	 * pernah belanja sebelum periode, atau ≥ 2 pesanan di dalamnya.
	 * @return int
	 */
	protected function _loyal($dari, $sampai, array $f)
	{
		$sql = $this->_base($dari, $sampai, $f)->select('b.id')->group_by('b.id')->having('MIN(b.pesanan_pertama) < '
			.$this->db->escape($dari.' 00:00:00').' OR COUNT(*) >= 2', NULL, FALSE)->get_compiled_select();
		return (int) $this->db->query('SELECT COUNT(*) n FROM ('.$sql.') x')->row()->n;
	}

	/** @return CI_DB_query_builder pembeli (seumur) yang cocok saringan; saringan toko & barang = punya pesanan seperti itu */
	protected function _buyers($dari, $sampai, array $f)
	{
		$this->db->from('online_buyers b')->join(self::DAYS_SQL, 'h.online_buyer_id = b.id', 'left', FALSE);
		if ($f['kanal'] !== '') $this->db->where('b.platform', $f['kanal']);
		$w = $this->_order_where($f);
		if ($w !== '') $this->db->where('b.id IN (SELECT o.online_buyer_id FROM online_orders o WHERE '.$w.')', NULL, FALSE);
		return $this->_buyer_where($dari, $sampai, $f);
	}

	/** @return string syarat pesanan (alias o) untuk saringan toko & barang, '' bila tidak ada */
	protected function _order_where(array $f)
	{
		$w = array();
		if ($f['toko'] !== '') $w[] = 'o.toko = '.$this->db->escape($f['toko']);
		if ($f['barang'] !== '') $w[] = 'EXISTS (SELECT 1 FROM online_order_items i WHERE i.salesorder_id = o.salesorder_id
			AND i.kode_barang = '.$this->db->escape($f['barang']).')';
		return implode(' AND ', $w);
	}

	protected function _buyer_where($dari, $sampai, array $f)
	{
		$this->_region($f);
		$this->_totals($f);
		$this->_segment($f['pembeli'], $dari, $sampai);
		if ($f['tautan'] !== '') $this->db->where('b.customer_id IS '.($f['tautan'] === 'ya' ? 'NOT ' : '').'NULL', NULL, FALSE);
		if ($f['q'] !== '') $this->_search($f['q']);
		return $this->db;
	}

	/** Kode provinsi (2 digit) / kota (00.00) / kecamatan — salah satu cocok */
	protected function _region(array $f)
	{
		if ($f['wil'] === '') return;
		$or = array_map(function ($c) {
			if (strlen($c) === 2) return 'b.kabupaten_kode LIKE '.$this->db->escape($c.'.%');
			return (strlen($c) === 5 ? 'b.kabupaten_kode = ' : 'b.kecamatan_kode = ').$this->db->escape($c);
		}, explode(',', $f['wil']));
		$this->db->where('('.implode(' OR ', $or).')', NULL, FALSE);
	}

	/** Saringan ringkasan seumur pembeli */
	protected function _totals(array $f)
	{
		if ($f['pesanan'] !== ''){
			list(, $lo, $hi) = Online_buyer_filter::ORDERS[$f['pesanan']];
			$this->db->where('b.jumlah_pesanan >=', $lo);
			if ($hi !== NULL) $this->db->where('b.jumlah_pesanan <=', $hi);
		}
		if ($f['min'] !== '') $this->db->where('b.total_belanja >=', (int) $f['min']);
		if ($f['max'] !== '') $this->db->where('b.total_belanja <=', (int) $f['max']);
		if ($f['diam'] !== '') $this->db->where('b.pesanan_terakhir <', date('Y-m-d H:i:s', strtotime('-'.(int) $f['diam'].' days')));
	}

	protected function _segment($key, $dari, $sampai)
	{
		if ($key === 'ulang') $this->db->where('b.jumlah_pesanan >=', 2);
		if ($key === 'baru') $this->db->where('b.jumlah_pesanan', 1);
		if ($key === 'pertama') $this->db->where('b.pesanan_pertama >=', $dari.' 00:00:00')
			->where('b.pesanan_pertama <=', $sampai.' 23:59:59');
		if (isset(self::SEGMENT_SQL[$key])) $this->db->where($this->_segment_sql($key), NULL, FALSE);
		if ($key === 'reseller') $this->db->where(self::RESELLER_SQL.' IS NOT NULL', NULL, FALSE);
	}

	protected function _segment_sql($key)
	{
		return sprintf(self::SEGMENT_SQL[$key], self::GAP_SQL, 'DATEDIFF('.$this->db->escape(date('Y-m-d')).', DATE(b.pesanan_terakhir))');
	}

	protected function _status()
	{
		return "CASE WHEN {$this->_segment_sql('menghilang')} THEN 'menghilang' WHEN {$this->_segment_sql('waktunya')} THEN 'waktunya' END";
	}

	/** Username / nama (sebagian), ID pembeli, atau nomor pesanan (persis) */
	protected function _search($q)
	{
		$like = $this->db->escape('%'.$this->db->escape_like_str($q).'%');
		$same = $this->db->escape($q);
		$this->db->where("(b.username LIKE $like ESCAPE '!' OR b.nama LIKE $like ESCAPE '!' OR b.buyer_id = $same
			OR b.id IN (SELECT online_buyer_id FROM online_orders WHERE salesorder_no = $same AND online_buyer_id IS NOT NULL))",
			NULL, FALSE);
	}
}

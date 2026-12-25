<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Online_buyer_filter.php';

/**
 * Daftar Pembeli Online PDC (/pdc/online, migrasi 110 — docs/keputusan/2026-12-25-pembeli-online-pdc.md §6): pembeli yang punya
 * pesanan di periode (Sales_period) dan cocok Online_buyer_filter → ringkasan, daftar 20 per halaman, ekspor, pilihan saringan.
 * Alias: o (online_orders), b (online_buyers). Pesanan tanpa ID pembeli tidak ikut (tidak punya pembeli). Omzet = nilai barang
 * (tanpa ongkir). Angka di daftar = ringkasan seumur pembeli; pesanan & belanja di periode ikut untuk ekspor.
 */
class Online_buyer_model extends MY_Model {

	const PER_PAGE = 20;
	const SORTS    = array('terakhir' => 'b.pesanan_terakhir DESC', 'belanja' => 'b.total_belanja DESC',
		'pesanan' => 'b.jumlah_pesanan DESC');
	const EXPORT   = array('Platform', 'Username', 'Nama', 'ID Pembeli', 'Provinsi', 'Kota', 'Kecamatan', 'Jumlah Pesanan',
		'Total Belanja (Rp)', 'Pesanan Pertama', 'Pesanan Terakhir', 'Pesanan di Periode', 'Belanja di Periode (Rp)', 'Customer Tertaut');

	/** @return array pembeli, baru (pesanan pertama di periode), ulang (≥ 2 pesanan seumur), pesanan, omzet, rata (per pesanan) */
	public function summary($dari, $sampai, array $f)
	{
		$from = $this->db->escape($dari.' 00:00:00');
		$r = $this->_base($dari, $sampai, $f)->select('COUNT(DISTINCT b.id) pembeli, COUNT(*) pesanan,
			COALESCE(SUM(o.nilai_barang), 0) omzet, COUNT(DISTINCT CASE WHEN b.pesanan_pertama >= '.$from.' THEN b.id END) baru,
			COUNT(DISTINCT CASE WHEN b.jumlah_pesanan >= 2 THEN b.id END) ulang', FALSE)->get()->row_array();
		$n = (int) $r['pesanan'];
		return array('pembeli' => (int) $r['pembeli'], 'baru' => (int) $r['baru'], 'ulang' => (int) $r['ulang'], 'pesanan' => $n,
			'omzet' => (float) $r['omzet'], 'rata' => $n ? $r['omzet'] / $n : 0.0);
	}

	/**
	 * $limit NULL = semua (ekspor).
	 * @return array id, platform, buyer_id, username, nama, provinsi, kota, kecamatan, kecamatan_kode, jumlah_pesanan, total_belanja,
	 *               pesanan_pertama, pesanan_terakhir, customer_id, customer_kode, pesanan_periode, belanja_periode
	 */
	public function buyers($dari, $sampai, array $f, $sort = 'terakhir', $offset = 0, $limit = self::PER_PAGE)
	{
		$this->_base($dari, $sampai, $f)->join('customers c', 'c.id = b.customer_id', 'left')
			->select('b.id, b.platform, b.buyer_id, b.username, b.nama, b.provinsi, b.kota, b.kecamatan, b.kabupaten_kode, b.kecamatan_kode,
				b.jumlah_pesanan, b.total_belanja, b.pesanan_pertama, b.pesanan_terakhir, b.customer_id, c.kode customer_kode,
				COUNT(*) pesanan_periode, SUM(o.nilai_barang) belanja_periode', FALSE)
			->group_by('b.id')->order_by(self::SORTS[isset(self::SORTS[$sort]) ? $sort : 'terakhir'].', b.id DESC', '', FALSE);
		if ($limit !== NULL) $this->db->limit((int) $limit, (int) $offset);
		return $this->db->get()->result_array();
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

	/** @return array kode barang => nama (barang yang terjual online di periode) */
	public function items($dari, $sampai)
	{
		$rows = $this->db->select('i.kode_barang, MAX(i.nama_barang) nama', FALSE)->from('online_order_items i')
			->join('online_orders o', 'o.salesorder_id = i.salesorder_id')->where('o.tanggal >=', $dari.' 00:00:00')
			->where('o.tanggal <=', $sampai.' 23:59:59')->where('i.kode_barang <>', '')->group_by('i.kode_barang')->get()->result_array();
		return array_column($rows, 'nama', 'kode_barang');
	}

	/** @return string|NULL nama barang online untuk kode itu (saringan barang di luar periode) */
	public function item_name($kode)
	{
		return $this->db->select_max('nama_barang')->where('kode_barang', (string) $kode)->get('online_order_items')->row('nama_barang');
	}

	/**
	 * Pilihan wilayah domisili yang punya pembeli (kode wil_*), berjenjang mengikuti saringan.
	 * @return array provinsi, kota (bila provinsi dipilih), kecamatan (bila kota dipilih) — masing-masing kode => nama
	 */
	public function regions(array $f)
	{
		$prov = $this->db->query('SELECT p.kode, p.nama FROM wil_provinsi p
			JOIN (SELECT DISTINCT LEFT(kabupaten_kode, 2) k FROM online_buyers WHERE kabupaten_kode IS NOT NULL) x ON x.k = p.kode
			ORDER BY p.nama')->result_array();
		$kota = $f['provinsi'] === '' ? array() : $this->db->query('SELECT k.kode, k.nama FROM wil_kabupaten k WHERE k.provinsi_kode = ?
			AND EXISTS (SELECT 1 FROM online_buyers b WHERE b.kabupaten_kode = k.kode) ORDER BY k.nama', array($f['provinsi']))
			->result_array();
		$kec  = $f['kota'] === '' ? array() : $this->db->query('SELECT k.kode, k.nama FROM wil_kecamatan k WHERE k.kabupaten_kode = ?
			AND EXISTS (SELECT 1 FROM online_buyers b WHERE b.kecamatan_kode = k.kode) ORDER BY k.nama', array($f['kota']))->result_array();
		return array('provinsi' => array_column($prov, 'nama', 'kode'), 'kota' => array_column($kota, 'nama', 'kode'),
			'kecamatan' => array_column($kec, 'nama', 'kode'));
	}

	/** @return CI_DB_query_builder pesanan di periode yang cocok saringan, bergabung dengan pembelinya */
	protected function _base($dari, $sampai, array $f)
	{
		$this->db->from('online_orders o')->join('online_buyers b', 'b.id = o.online_buyer_id')
			->where('o.tanggal >=', $dari.' 00:00:00')->where('o.tanggal <=', $sampai.' 23:59:59');
		if ($f['kanal'] !== '') $this->db->where('o.platform', $f['kanal']);
		if ($f['toko'] !== '') $this->db->where('o.toko', $f['toko']);
		if ($f['barang'] !== '') $this->db->where('EXISTS (SELECT 1 FROM online_order_items i WHERE i.salesorder_id = o.salesorder_id
			AND i.kode_barang = '.$this->db->escape($f['barang']).')', NULL, FALSE);
		$this->_region($f);
		$this->_buyer($f, $dari);
		if ($f['q'] !== '') $this->_search($f['q']);
		return $this->db;
	}

	protected function _region(array $f)
	{
		if ($f['kecamatan'] !== '') $this->db->where('b.kecamatan_kode', $f['kecamatan']);
		elseif ($f['kota'] !== '') $this->db->where('b.kabupaten_kode', $f['kota']);
		elseif ($f['provinsi'] !== '') $this->db->like('b.kabupaten_kode', $f['provinsi'].'.', 'after');
	}

	/** Saringan ringkasan seumur pembeli */
	protected function _buyer(array $f, $dari)
	{
		if ($f['pesanan'] !== ''){
			list(, $lo, $hi) = Online_buyer_filter::ORDERS[$f['pesanan']];
			$this->db->where('b.jumlah_pesanan >=', $lo);
			if ($hi !== NULL) $this->db->where('b.jumlah_pesanan <=', $hi);
		}
		if ($f['min'] !== '') $this->db->where('b.total_belanja >=', (int) $f['min']);
		if ($f['max'] !== '') $this->db->where('b.total_belanja <=', (int) $f['max']);
		if ($f['diam'] !== '') $this->db->where('b.pesanan_terakhir <', date('Y-m-d H:i:s', strtotime('-'.(int) $f['diam'].' days')));
		if ($f['pembeli'] === 'baru') $this->db->where('b.pesanan_pertama >=', $dari.' 00:00:00');
		if ($f['pembeli'] === 'ulang') $this->db->where('b.jumlah_pesanan >=', 2);
		if ($f['tautan'] !== '') $this->db->where('b.customer_id IS '.($f['tautan'] === 'ya' ? 'NOT ' : '').'NULL', NULL, FALSE);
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

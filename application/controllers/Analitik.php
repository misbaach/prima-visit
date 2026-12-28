<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Sales_period.php';
require_once APPPATH.'libraries/Retail_area_filter.php';

/**
 * Analitik Retail (/analitik, keputusan 24 Des 2026 — docs/keputusan/2026-12-24-analitik-retail.md), izin performa.view (TL,
 * Manager Retail, Admin) dalam wilayah akun. Tahap A: analitik produk dari LogBook — semua produk (urut nilai / unit), produk
 * melambat, sering dibeli bersama, detail per produk (/analitik/produk/<id>: grafik, per kota / toko / BA, profil pembeli, pasangan,
 * sample sebelum pembelian pertama), ekspor Excel (/analitik/ekspor, izin laporan.export, tercatat di Log Ekspor).
 * Tahap B: sample & tester (/analitik/sample) — efektivitas sample per produk / BA / toko, tester, stok sample per toko.
 * Tahap C: toko & wilayah — tabel toko kini di tab Toko & tim (Analitik_laporan::tim, PR 8A), ekspor (/analitik/ekspor_toko) &
 * detail toko (/analitik/toko/<id>) tetap di sini: grafik, BA, produk terlaris, asal customer, peluang produk.
 * Tahap D–G (keputusan 25 Des 2026 — docs/keputusan/2026-12-25-analitik-retail-lanjutan.md): Pelanggan (/analitik/pelanggan —
 * kohort, baru vs loyal, profil × produk, belanja di > 1 toko, Ajak kembali), Produktivitas BA (peta panas 07–22, topik edukasi —
 * kini di tab Toko & tim), Follow up (kembali membeli ≤ 14 hari — kini di tab Follow up & kampanye), Stok (/analitik/stok —
 * kecepatan keluar, stok diam, lama permohonan). Buat follow up massal: Analitik_follow_up.
 * Periode = Sales_period (sama dengan Analitik PDC); saringan kota / retailer / toko = Retail_area_filter.
 *
 * @property Retail_product_analytics_model $retail_product_analytics_model
 * @property Retail_sample_analytics_model  $retail_sample_analytics_model
 * @property Retail_store_analytics_model   $retail_store_analytics_model
 * @property Retail_customer_analytics_model $retail_customer_analytics_model
 * @property Retail_stock_analytics_model    $retail_stock_analytics_model
 * @property Master_model                   $master_model
 */
class Analitik extends MY_Controller {

	const PERM          = 'performa.view';
	const EXPORT_PERM   = 'laporan.export';
	const EXPORT_HEADER = array('Kode', 'Produk', 'Unit', 'Nilai (Rp)', 'Kontribusi (%)', 'Kunjungan', 'Pembeli', 'Toko',
		'Unit periode lalu', 'Nilai periode lalu (Rp)', 'Beli ulang (%)', 'Jeda beli ulang (hari)');
	const STORE_HEADER  = array('Toko', 'Kota', 'Retailer', 'Status', 'BA ditugaskan', 'Hari kerja', 'Kunjungan',
		'Kunjungan per hari kerja', 'Customer baru', 'Konversi (%)', 'Nilai (Rp)', 'Nilai periode lalu (Rp)', 'Nilai per kunjungan (Rp)',
		'Sample (pcs)', 'Penanda');
	const STOCK_HEADER  = array('Toko', 'Kota', 'Produk', 'Jenis', 'Stok (pcs)', 'Keluar di periode (pcs)', 'Keluar per hari',
		'Sisa hari', 'Nilai stok (Rp)');

	protected $stores;

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(self::PERM);
		$this->load->model(array('retail_product_analytics_model', 'master_model'));
	}

	public function index()
	{
		list($p, $f) = $this->_scope();
		$sort = $this->_sort();
		$m    = $this->retail_product_analytics_model;
		$this->render('analitik/produk', array('period' => $p, 'f' => $f, 'query' => $this->_query($p, $f), 'sort' => $sort,
			'pairs' => $m->pairs($p['dari'], $p['sampai'], $f), 'can_export' => $this->can(self::EXPORT_PERM))
			+ $m->board($p, $f, $sort) + Retail_area_filter::options($this->_stores(), $f),
			array('title' => 'Analitik', 'active' => 'analitik', 'breadcrumbs' => array('Analitik' => NULL)));
	}

	/** Detail satu produk Jual */
	public function produk($id = 0)
	{
		list($p, $f) = $this->_scope();
		$d = $this->retail_product_analytics_model->detail((int) $id, $p, $f);
		if ( ! $d) show_404();
		$this->load->helper('chart');
		$query = $this->_query($p, $f);
		$name  = nama_ringkas($d['item']['nama']);
		$this->render('analitik/produk_detail', array('period' => $p, 'f' => $f, 'query' => $query, 'id' => (int) $id) + $d
			+ Retail_area_filter::options($this->_stores(), $f), array('title' => $name, 'active' => 'analitik',
				'breadcrumbs' => array('Analitik' => 'analitik?'.http_build_query($query), $name => NULL)));
	}

	/** Tahap B: sample & tester */
	public function sample()
	{
		list($p, $f) = $this->_scope();
		$this->load->model('retail_sample_analytics_model');
		$this->render('analitik/sample', array('period' => $p, 'f' => $f, 'query' => $this->_query($p, $f),
			'can_master' => $this->can('master.produk')) + $this->retail_sample_analytics_model->report($p, $f, date('Y-m-d'))
			+ Retail_area_filter::options($this->_stores(), $f), array('title' => 'Sample & tester', 'active' => 'analitik',
				'breadcrumbs' => array('Analitik' => 'analitik?'.http_build_query($this->_query($p, $f)), 'Sample & tester' => NULL)));
	}

	/** Detail satu toko Retail di wilayah akun (404 bila di luar); tabel toko = tab Toko & tim */
	public function toko($id = 0)
	{
		$this->load->model('retail_store_analytics_model');
		list($p, $f) = $this->_scope();
		$d = $this->retail_store_analytics_model->store_detail((int) $id, $p);
		if ( ! $d) show_404();
		$this->load->helper('chart');
		$query = $this->_query($p, $f);
		$qs    = '?'.http_build_query($query);
		$this->render('analitik/toko_detail', array('period' => $p, 'f' => $f, 'query' => $query, 'id' => (int) $id) + $d,
			array('title' => $d['store']['nama'], 'active' => 'analitik', 'breadcrumbs' => array('Analitik' => 'analitik/laporan'.$qs,
				'Toko & tim' => 'analitik/laporan/tim'.$qs, $d['store']['nama'] => NULL)));
	}

	/** Tahap D: pelanggan & retensi + pencarian Ajak kembali (saringan Retail_customer_filter) */
	public function pelanggan()
	{
		$this->load->model('retail_customer_analytics_model');
		list($p, $f) = $this->_scope();
		$c = Retail_customer_filter::parse($this->input->get() ?: array());
		$data = $this->retail_customer_analytics_model->report($p, $f, $c, date('Y-m-d'));
		$this->_tab('pelanggan', 'Pelanggan', $p, $f, $data + array('c' => $c,
			'can_campaign' => $this->can('followup.analitik'), 'can_customer' => $this->can('customer.view')));
	}

	/** Tahap G: stok */
	public function stok()
	{
		$this->load->model('retail_stock_analytics_model');
		list($p, $f) = $this->_scope();
		$jenis = input_str($this->input->get('jenis'));
		$jenis = isset(Retail_stock_analytics_model::KINDS[$jenis]) ? $jenis : '';
		$this->_tab('stok', 'Stok', $p, $f, $this->retail_stock_analytics_model->report($p, $f, date('Y-m-d H:i:s'), $jenis)
			+ array('can_requests' => $this->can_any(Permission_model::REQUEST_ACCESS), 'jenis' => $jenis,
				'can_export' => $this->can(self::EXPORT_PERM)));
	}

	/** Excel stok per toko × produk dengan periode & saringan yang sama */
	public function ekspor_stok()
	{
		$this->require_perm(self::EXPORT_PERM);
		$this->load->model('retail_stock_analytics_model');
		list($p, $f) = $this->_scope();
		$rows = $this->retail_stock_analytics_model->speed($p, $f, date('Y-m-d'));
		$this->xlsx('analitik_stok_'.$p['dari'].'_'.$p['sampai'], self::STOCK_HEADER, self::stock_rows($rows), 'Analitik stok Retail');
	}

	/** @param array $rows Retail_stock_analytics_model::speed @return array baris Excel (urutan STOCK_HEADER), per toko lalu produk */
	private static function stock_rows(array $rows)
	{
		usort($rows, function ($a, $b) { return strcmp($a['toko'], $b['toko']) ?: strcmp($a['nama'], $b['nama']); });
		return array_map(function ($r) {
			return array($r['toko'], $r['kota'], $r['nama'], $r['jenis'], $r['stok'], $r['keluar'], $r['per_hari'],
				$r['sisa'] === NULL ? '' : $r['sisa'], (int) round(max(0, $r['stok']) * $r['harga']));
		}, $rows);
	}

	/** Excel tabel toko dengan periode, saringan & urutan yang sama */
	public function ekspor_toko()
	{
		$this->require_perm(self::EXPORT_PERM);
		$this->load->model('retail_store_analytics_model');
		list($p, $f) = $this->_scope();
		$board = $this->retail_store_analytics_model->board($p, $f, $this->_sort(Retail_store_analytics_model::STORE_SORTS));
		$this->xlsx('analitik_toko_'.$p['dari'].'_'.$p['sampai'], self::STORE_HEADER, self::store_rows($board['rows']),
			'Analitik toko Retail');
	}

	/** @return array baris Excel per toko (urutan STORE_HEADER) */
	public static function store_rows(array $rows)
	{
		return array_map(function ($r) {
			$flags = array_keys(array_filter(array('Menurun' => $r['menurun'], 'Sepi' => $r['sepi'])));
			return array($r['nama'], $r['kota'], $r['retailer'], $r['aktif'] ? 'Aktif' : 'Nonaktif', $r['ba'], $r['hari'], $r['kunjungan'],
				$r['per_hari'] === NULL ? '' : $r['per_hari'], $r['baru'], $r['konversi'] === NULL ? '' : $r['konversi'], (int) $r['nilai'],
				(int) $r['nilai_lalu'], (int) round($r['per_kunjungan']), $r['sample'], implode(', ', $flags));
		}, $rows);
	}

	/** Excel tabel Semua produk dengan periode, saringan & urutan yang sama */
	public function ekspor()
	{
		$this->require_perm(self::EXPORT_PERM);
		list($p, $f) = $this->_scope();
		$board = $this->retail_product_analytics_model->board($p, $f, $this->_sort());
		$this->xlsx('analitik_produk_'.$p['dari'].'_'.$p['sampai'], self::EXPORT_HEADER,
			self::export_rows($board['rows'], $board['totals']['nilai']), 'Analitik produk Retail');
	}

	/** @return array baris Excel per produk (urutan EXPORT_HEADER) */
	public static function export_rows(array $rows, $total)
	{
		return array_map(function ($r) use ($total) {
			return array($r['kode'], $r['nama'], $r['qty'], (int) $r['nilai'], $total > 0 ? round($r['nilai'] * 100 / $total, 1) : 0,
				$r['kunjungan'], $r['pembeli'], $r['toko'], $r['qty_lalu'], (int) $r['nilai_lalu'],
				$r['ulang'] === NULL ? '' : $r['ulang'], $r['jeda'] === NULL ? '' : $r['jeda']);
		}, $rows);
	}

	/** @return array [periode (Sales_period::resolve), saringan (Retail_area_filter::parse)] */
	protected function _scope()
	{
		$get = function ($k) { return input_str($this->input->get($k)); };
		return array(Sales_period::resolve($get('periode'), $get('dari'), $get('sampai'), date('Y-m-d')),
			Retail_area_filter::parse($this->input->get() ?: array(), $this->_stores()));
	}

	/** @return array toko Retail di wilayah akun (aktif & nonaktif — riwayat tetap terbaca) */
	protected function _stores()
	{
		if ($this->stores === NULL) $this->stores = array_values($this->master_model->stores());
		return $this->stores;
	}

	/** @param array|NULL $sorts kunci => label (bawaan: urutan tabel produk) @return string kunci urut ('nilai' bila tidak dikenal) */
	protected function _sort(array $sorts = NULL)
	{
		$sort  = input_str($this->input->get('urut'));
		$sorts = $sorts ?: Retail_product_analytics_model::SORTS;
		return isset($sorts[$sort]) ? $sort : 'nilai';
	}

	/** Tampilkan satu tab tahap D–G: periode, saringan & remah roti sama dengan tab lain */
	protected function _tab($tab, $title, array $p, array $f, array $data)
	{
		$query = $this->_query($p, $f);
		$this->render('analitik/'.$tab, array('period' => $p, 'f' => $f, 'query' => $query) + $data
			+ Retail_area_filter::options($this->_stores(), $f), array('title' => $title, 'active' => 'analitik',
				'breadcrumbs' => array('Analitik' => 'analitik?'.http_build_query($query), $title => NULL)));
	}

	/** @return array query periode + saringan (dibawa ke tautan detail, Kembali & ekspor) */
	protected function _query(array $p, array $f)
	{
		return Sales_period::query($p) + Retail_area_filter::query($f);
	}
}

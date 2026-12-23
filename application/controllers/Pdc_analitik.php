<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Sales_period.php';
require_once APPPATH.'libraries/Pdc_order_filter.php';

/**
 * Analitik Primaderma Center (/pdc/analitik, keputusan 23 Des 2026 — docs/keputusan/2026-12-23-analitik-pdc.md), izin pdc.sales
 * (Admin, Admin & Supervisor PDC). Tahap A: analitik barang — semua barang (urut nominal / qty keluar), barang melambat, sering
 * dibeli bersama, detail per barang (/pdc/analitik/barang?b=<kunci>). Periode sama dengan Penjualan (Sales_period).
 * Tahap B: tab Transaksi (/pdc/analitik/transaksi) — filter Pdc_order_filter, ringkasan, peta panas hari × jam, sebaran nominal,
 * daftar transaksi / pelanggan (?lihat=pelanggan), ekspor Excel (/pdc/analitik/ekspor, izin pdc.export, tercatat di Log Ekspor).
 * Tahap E: tab Pelanggan (/pdc/analitik/pelanggan) — retensi: kohort bulan belanja pertama (kembali ≤ 30/60/90 hari), nilai
 * pelanggan menurut frekuensi, perpindahan segmen selama periode (Pdc_retention_model, keputusan 2026-12-23-kampanye-retensi-pdc).
 * Tahap F: tab Kulit (/pdc/analitik/kulit[?b=<kunci barang>]) — progres kulit sebelum–sesudah per produk yang dibeli di antara dua
 * cek LineVu (Pdc_skin_progress_model, keputusan 2026-12-23-progres-siklus-ringkasan-pdc). Semua data, tanpa periode.
 *
 * @property Pdc_item_analytics_model  $pdc_item_analytics_model
 * @property Pdc_order_analytics_model $pdc_order_analytics_model
 * @property Pdc_retention_model       $pdc_retention_model
 * @property Pdc_skin_progress_model   $pdc_skin_progress_model
 * @property Pdc_salesman_model        $pdc_salesman_model
 */
class Pdc_analitik extends MY_Controller {

	const PERM        = 'pdc.sales';
	const EXPORT_PERM = 'pdc.export';
	const LISTS       = array('transaksi' => 'Transaksi', 'pelanggan' => 'Pelanggan');

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(self::PERM);
		$this->load->model(array('pdc_item_analytics_model', 'pdc_order_analytics_model', 'pdc_salesman_model', 'pdc_retention_model'));
	}

	public function index()
	{
		$p    = $this->_period();
		$sort = input_str($this->input->get('urut'));
		$sort = isset(Pdc_item_analytics_model::SORTS[$sort]) ? $sort : 'nilai';
		$m    = $this->pdc_item_analytics_model;
		$this->render('pdc/analitik_barang', array('period' => $p, 'query' => Sales_period::query($p), 'sort' => $sort,
			'pairs' => $m->pairs($p['dari'], $p['sampai'])) + $m->board($p, $sort),
			array('title' => 'Analitik', 'active' => 'pdc_analitik', 'breadcrumbs' => array('Analitik' => NULL)));
	}

	/** Detail satu barang: ?b=<kode Jubelio | #nama> */
	public function barang()
	{
		$p   = $this->_period();
		$key = input_str($this->input->get('b'));
		$d   = $key === '' ? NULL : $this->pdc_item_analytics_model->detail($key, $p);
		if ( ! $d) show_404();
		$this->load->helper('chart');
		$query = Sales_period::query($p);
		$this->render('pdc/analitik_barang_detail', array('period' => $p, 'query' => $query, 'key' => $key) + $d,
			array('title' => nama_ringkas($d['item']['nama']), 'active' => 'pdc_analitik', 'breadcrumbs' => array(
				'Analitik' => 'pdc/analitik?'.http_build_query($query), nama_ringkas($d['item']['nama']) => NULL)));
	}

	/** Tab Transaksi: filter dari query string, daftar ?lihat=transaksi|pelanggan (20 per halaman) */
	public function transaksi()
	{
		list($p, $f, $list) = array($this->_period(), Pdc_order_filter::parse($this->input->get() ?: array()), $this->_list());
		$m      = $this->pdc_order_analytics_model;
		$sum    = $m->summary($p['dari'], $p['sampai'], $f);
		$paging = $this->paginate($sum[$list === 'pelanggan' ? 'pelanggan' : 'transaksi'], Pdc_order_analytics_model::PER_PAGE);
		$rows   = $list === 'pelanggan' ? $m->customers($p['dari'], $p['sampai'], $f, $paging['offset'])
			: $m->orders($p['dari'], $p['sampai'], $f, $paging['offset']);
		$query  = Sales_period::query($p);
		$this->render('pdc/analitik_transaksi', array('period' => $p, 'query' => $query, 'f' => $f, 'list' => $list, 'sum' => $sum,
			'rows' => $rows, 'can_export' => $this->can(self::EXPORT_PERM), 'can_followup' => $this->can('pdc.serve'))
			+ $this->_insight($p, $f) + $this->_options($p, $f) + $paging,
			array('title' => 'Analitik transaksi', 'active' => 'pdc_analitik',
				'breadcrumbs' => array('Analitik' => NULL)));   // tab seperti Barang: tanpa tombol Kembali
	}

	/** Tab Pelanggan: retensi & nilai pelanggan; periode = pelanggan baru/kembali, kohort (12 bulan s.d. akhir periode) & segmen */
	public function pelanggan()
	{
		$p       = $this->_period();
		$m       = $this->pdc_retention_model;
		$cohorts = $m->cohorts($p['sampai'], date('Y-m-d'));
		$matrix  = $m->movement($p['dari'], $p['sampai']);
		$this->render('pdc/analitik_pelanggan', array('period' => $p, 'query' => Sales_period::query($p), 'cohorts' => $cohorts,
			'cohort_total' => Pdc_retention_model::cohort_total($cohorts), 'buyers' => $m->buyers($p['dari'], $p['sampai']),
			'prev' => $m->buyers($p['prev_dari'], $p['prev_sampai']), 'frequency' => $m->frequency(), 'matrix' => $matrix,
			'moves' => Pdc_retention_model::movement_summary($matrix), 'data_start' => $m->data_start()),
			array('title' => 'Analitik pelanggan', 'active' => 'pdc_analitik', 'breadcrumbs' => array('Analitik' => NULL)));
	}

	/** Tab Kulit: rekap per produk; ?b=<kunci> = detail satu produk (per metrik + daftar pasangan cek) */
	public function kulit()
	{
		$this->load->model('pdc_skin_progress_model');
		$pairs = $this->pdc_skin_progress_model->pairs();
		$key   = input_str($this->input->get('b'));
		$has   = function ($p) use ($key) { return isset($p['items'][$key]); };
		$mine  = $key === '' ? array() : array_values(array_filter($pairs, $has));
		if ($key !== '' && ! $mine) show_404();
		$name  = $mine ? nama_ringkas($mine[0]['items'][$key]) : '';
		$query = Sales_period::query($this->_period());
		$back  = 'pdc/analitik/kulit?'.http_build_query($query);
		$crumb = $name === '' ? array('Analitik' => NULL) : array('Analitik' => $back, $name => NULL);
		$this->render($mine ? 'pdc/analitik_kulit_detail' : 'pdc/analitik_kulit', array('query' => $query, 'key' => $key, 'name' => $name,
			'board' => Pdc_skin_progress_model::board($pairs), 'mine' => $mine,
			'detail' => $mine ? Pdc_skin_progress_model::stats($mine) : NULL),
			array('title' => $name !== '' ? $name : 'Analitik kulit', 'active' => 'pdc_analitik', 'breadcrumbs' => $crumb));
	}

	/** Excel hasil filter: satu baris per transaksi, atau per pelanggan bila ?lihat=pelanggan */
	public function ekspor()
	{
		$this->require_perm(self::EXPORT_PERM);
		list($p, $f, $list) = array($this->_period(), Pdc_order_filter::parse($this->input->get() ?: array()), $this->_list());
		$m    = $this->pdc_order_analytics_model;
		$file = 'analitik_pdc_'.$list.'_'.$p['dari'].'_'.$p['sampai'];
		if ($list === 'pelanggan'){
			return $this->xlsx($file, Pdc_order_analytics_model::EXPORT_CUSTOMERS, $m->export_customers($p['dari'], $p['sampai'], $f),
				'Analitik pelanggan PDC');
		}
		$this->xlsx($file, Pdc_order_analytics_model::EXPORT_ORDERS, $m->export_orders($p['dari'], $p['sampai'], $f),
			'Analitik transaksi PDC');
	}

	/** @return array prev (ringkasan periode lalu, filter sama), all (periode ini tanpa filter), heatmap, buckets */
	protected function _insight(array $p, array $f)
	{
		$m = $this->pdc_order_analytics_model;
		return array('prev' => $m->summary($p['prev_dari'], $p['prev_sampai'], $f),
			'all' => Pdc_order_filter::query($f) ? $m->summary($p['dari'], $p['sampai'], Pdc_order_filter::parse(array())) : NULL,
			'heatmap' => $m->heatmap($p['dari'], $p['sampai'], $f), 'buckets' => $m->buckets($p['dari'], $p['sampai'], $f));
	}

	/** @return array pilihan barang (periode ini + yang sedang dipilih) & penjual, chips filter aktif */
	protected function _options(array $p, array $f)
	{
		$items = array_map(function ($i) { return nama_ringkas($i['nama']); },
			$this->pdc_item_analytics_model->items($p['dari'], $p['sampai']));
		if ($f['barang'] !== '' && ! isset($items[$f['barang']])){
			$items[$f['barang']] = nama_ringkas((string) $this->pdc_item_analytics_model->name_of($f['barang']));
		}
		natcasesort($items);
		$people = $this->pdc_salesman_model->people();
		$pick   = function (array $list, $k) { return isset($list[$k]) ? $list[$k] : ''; };
		return array('items' => $items, 'people' => $people, 'chips' => Pdc_order_filter::chips($f,
			array('barang' => $pick($items, $f['barang']), 'penjual' => $pick($people, $f['penjual']))));
	}

	protected function _list()
	{
		$list = input_str($this->input->get('lihat'));
		return isset(self::LISTS[$list]) ? $list : 'transaksi';
	}

	protected function _period()
	{
		$get = function ($k) { return input_str($this->input->get($k)); };
		return Sales_period::resolve($get('periode'), $get('dari'), $get('sampai'), date('Y-m-d'));
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Sales_period.php';

/**
 * Penjualan Primaderma Center (/pdc/penjualan, migrasi 073, keputusan 14 Des 2026): omzet, transaksi, customer, tren,
 * barang terlaris, customer belanja terbesar & daftar transaksi POS Jubelio per periode, dibanding periode sebelumnya
 * yang sama panjang (Sales_period). Lihat: pdc.sales (Admin, Admin & Supervisor PDC); ekspor: pdc.export (Admin & Admin PDC).
 * Kinerja per penjual (migrasi 078): omzet, transaksi, pelanggan & follow up per penjual Jubelio / akun yang ditautkan.
 * Revisi UI 17 Des 2026: ringkasan hanya 5 transaksi terbaru, daftar lengkap per halaman di /pdc/penjualan/transaksi.
 *
 * @property Pdc_sales_model    $pdc_sales_model
 * @property Pdc_salesman_model $pdc_salesman_model
 */
class Pdc_penjualan extends MY_Controller {

	const PERM        = 'pdc.sales';
	const EXPORT_PERM = 'pdc.export';
	const LINK_PERM   = 'pdc.settings';   // tautan penjual Jubelio ↔ akun (/pdc/penjual, migrasi 078)
	const PAGE        = array('title' => 'Penjualan Primaderma Center', 'active' => 'pdc_penjualan',
		'breadcrumbs' => array('Penjualan' => NULL));
	const LATEST      = 5;   // transaksi terbaru di halaman ringkasan
	const EXPORT_HEADER = array('Tanggal', 'Jam', 'No. Order', 'Kode Customer', 'Pembeli', 'Kode Barang', 'Nama Barang', 'Qty',
		'Harga (Rp)', 'Diskon (Rp)', 'Jumlah (Rp)', 'Total Order (Rp)');

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(self::PERM);
		$this->load->model('pdc_sales_model');
	}

	public function index()
	{
		$p = $this->_period();
		$m = $this->pdc_sales_model;
		list($now, $prev) = array($m->totals($p['dari'], $p['sampai']), $m->totals($p['prev_dari'], $p['prev_sampai']));
		$this->load->model('pdc_salesman_model');
		$this->load->helper('chart');
		$this->render('pdc/penjualan', array(
			'period' => $p, 'query' => self::_query($p), 'now' => $now, 'prev' => $prev, 'last' => $m->last_order(),
			'insight' => Sales_period::insight($now, $prev), 'trend' => $m->trend($p['dari'], $p['sampai'], $p['grain']),
			'items'  => $m->top_items($p['dari'], $p['sampai']), 'buyers' => $m->top_buyers($p['dari'], $p['sampai']),
			'orders' => array_slice($m->orders($p['dari'], $p['sampai'], 0), 0, self::LATEST),
			'kinerja' => $this->pdc_salesman_model->performance($p),
			'can_export' => $this->can(self::EXPORT_PERM), 'can_link' => $this->can(self::LINK_PERM),
		), self::PAGE);
	}

	/** Semua transaksi periode itu, 20 per halaman (terbaru di atas) */
	public function transaksi()
	{
		$p      = $this->_period();
		$query  = self::_query($p);
		$total  = $this->pdc_sales_model->totals($p['dari'], $p['sampai'])['transaksi'];
		$paging = $this->paginate($total, Pdc_sales_model::PER_PAGE);
		$this->render('pdc/penjualan_transaksi', array('period' => $p, 'query' => $query, 'total' => $total,
			'orders' => $this->pdc_sales_model->orders($p['dari'], $p['sampai'], $paging['offset'])) + $paging,
			array('title' => 'Transaksi', 'active' => 'pdc_penjualan',
				'breadcrumbs' => array('Penjualan' => 'pdc/penjualan?'.http_build_query($query), 'Transaksi' => NULL)));
	}

	/** Excel satu baris per barang, periode sama dengan halaman (tercatat di Log Ekspor) */
	public function ekspor()
	{
		$this->require_perm(self::EXPORT_PERM);
		$p    = $this->_period();
		$rows = array_map(function ($r) {
			return array(substr($r['tanggal'], 0, 10), substr($r['tanggal'], 11, 5), $r['salesorder_no'], (string) $r['kode'],
				(string) $r['pembeli'], (string) $r['kode_barang'], (string) $r['nama_barang'], (float) $r['qty'], (int) $r['harga'],
				(int) $r['diskon'], (int) $r['jumlah'], (int) $r['grand_total']);
		}, $this->pdc_sales_model->export_rows($p['dari'], $p['sampai']));
		$this->xlsx('penjualan_pdc_'.$p['dari'].'_'.$p['sampai'], self::EXPORT_HEADER, $rows, 'Penjualan Primaderma Center');
	}

	/** @return array periode dari ?periode=bulan|bulan-lalu|3-bulan|12-bulan|pilih (&dari=&sampai=) */
	protected function _period()
	{
		$get = function ($k) { return input_str($this->input->get($k)); };
		return Sales_period::resolve($get('periode'), $get('dari'), $get('sampai'), date('Y-m-d'));
	}

	/** @return array query string periode (tautan ekspor, Lihat semua transaksi, Kembali) */
	protected static function _query(array $p)
	{
		return $p['kode'] === Sales_period::CUSTOM
			? array('periode' => Sales_period::CUSTOM, 'dari' => $p['dari'], 'sampai' => $p['sampai'])
			: array('periode' => $p['kode']);
	}
}

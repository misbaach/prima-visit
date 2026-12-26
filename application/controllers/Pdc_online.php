<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Sales_period.php';
require_once APPPATH.'libraries/Online_buyer_filter.php';

/**
 * Pembeli Online Primaderma Center (/pdc/online, migrasi 110 — docs/keputusan/2026-12-25-pembeli-online-pdc.md §6), izin pdc.online
 * (Admin, Admin & Supervisor PDC). Pembeli Shopee & Tokopedia dari sinkron Jubelio (Jubelio_online_sync_model): ringkasan periode
 * dibanding periode sebelumnya, saringan (Online_buyer_filter), daftar 20 per halaman, ekspor Excel (izin pdc.export, tercatat di
 * Log Ekspor — untuk broadcast di dalam aplikasi marketplace), profil /pdc/online/{id} + tautkan / lepas tautan ke customer.
 *
 * @property Online_buyer_model   $online_buyer_model
 * @property Online_profile_model $online_profile_model
 * @property Customer_model       $customer_model
 * @property Pdc_buyer_model      $pdc_buyer_model
 * @property Jubelio_online_sync_model $jubelio_online_sync_model
 */
class Pdc_online extends MY_Controller {

	const PERM        = 'pdc.online';
	const EXPORT_PERM = 'pdc.export';
	const SYNC_PERM   = 'pdc.sync';   // tombol Sinkron sekarang
	const SORTS       = array('terakhir' => 'Pesanan terakhir', 'belanja' => 'Total belanja', 'pesanan' => 'Jumlah pesanan');

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(self::PERM);
		$this->load->model(array('online_buyer_model', 'online_profile_model'));
	}

	public function index()
	{
		list($p, $f, $sort) = array($this->_period(), $this->_filter(), $this->_sort());
		$m      = $this->online_buyer_model;
		$sum    = $m->summary($p['dari'], $p['sampai'], $f);
		$paging = $this->paginate($sum['pembeli'], Online_buyer_model::PER_PAGE);
		$this->render('pdc/online', array('period' => $p, 'query' => Sales_period::query($p), 'f' => $f, 'sort' => $sort, 'sum' => $sum,
			'prev' => $m->summary($p['prev_dari'], $p['prev_sampai'], $f), 'can_export' => $this->can(self::EXPORT_PERM),
			'rows' => $m->buyers($p['dari'], $p['sampai'], $f, $sort, $paging['offset']))
			+ $this->_options($p, $f) + $paging + $this->_sync_state(),
			array('title' => 'Pembeli Online', 'active' => 'pdc_online', 'breadcrumbs' => array('Pembeli Online' => NULL)));
	}

	/** @return array sync (kesehatan sinkron online — Jubelio_sync_model::health), can_sync, can_settings (tautan detail) */
	protected function _sync_state()
	{
		$this->load->model('jubelio_online_sync_model');
		return array('sync' => $this->jubelio_online_sync_model->health(), 'can_sync' => $this->can(self::SYNC_PERM),
			'can_settings' => $this->can('pdc.settings'));
	}

	/** Profil satu pembeli; ?q= mencari customer untuk ditautkan (minimal 3 karakter) */
	public function lihat($id = 0)
	{
		$b = $this->online_profile_model->find($id);
		if ( ! $b) show_404();
		$m      = $this->online_profile_model;
		$orders = $m->orders($b['id']);
		$q      = input_str($this->input->get('q'));
		$this->load->model('pdc_buyer_model');
		$this->render('pdc/online_profil', array('b' => $b, 'orders' => $orders, 'top' => $m->top_items($b['id']), 'q' => $q,
			'gap' => Online_profile_model::average_gap(array_column($orders, 'tanggal')),
			'candidates' => mb_strlen($q) >= 3 ? $this->pdc_buyer_model->candidates($q) : array()),
			array('title' => Online_profile_model::name($b), 'active' => 'pdc_online',
				'breadcrumbs' => array('Pembeli Online' => 'pdc/online', Online_profile_model::name($b) => NULL)));
	}

	/** POST id, customer_id */
	public function tautkan()
	{
		$this->require_post();
		$b = $this->online_profile_model->find($this->input->post('id'));
		$this->load->model('customer_model');
		$c = $b ? $this->customer_model->find($this->input->post('customer_id')) : NULL;
		if ( ! $c) return $this->json_error('Pembeli atau customer tidak ditemukan.', array(), 404);
		$this->online_profile_model->link($b['id'], $c['id'], $this->user['id']);
		$this->json_ok(Online_profile_model::name($b).' ditautkan ke '.$c['nama_customer'].'.',
			array('redirect' => site_url('pdc/online/'.$b['id'])));
	}

	/** POST id */
	public function lepas()
	{
		$this->require_post();
		$b = $this->online_profile_model->find($this->input->post('id'));
		if ( ! $b) return $this->json_error('Pembeli tidak ditemukan.', array(), 404);
		$this->online_profile_model->unlink($b['id'], $this->user['id']);
		$this->json_ok('Tautan '.Online_profile_model::name($b).' dilepas.', array('redirect' => site_url('pdc/online/'.$b['id'])));
	}

	/** POST: sinkron pesanan online Shopee & Tokopedia sekarang tanpa menunggu Cron per jam (izin pdc.sync — Admin & Admin PDC) */
	public function sinkron()
	{
		$this->require_perm(self::SYNC_PERM);
		$this->require_post();
		$this->load->model('jubelio_online_sync_model');
		@set_time_limit(150);
		try{
			$text = $this->jubelio_online_sync_model->run_now();
		}
		catch (Throwable $e){
			return $this->json_error('Sinkron pesanan online gagal: '.$e->getMessage(), array(), 502);
		}
		$this->json_ok('Sinkron pesanan online selesai. '.$text, array('reload' => TRUE));
	}

	/** Excel hasil saringan (semua halaman), urut seperti daftar */
	public function ekspor()
	{
		$this->require_perm(self::EXPORT_PERM);
		list($p, $f, $sort) = array($this->_period(), $this->_filter(), $this->_sort());
		$this->xlsx('pembeli_online_'.$p['dari'].'_'.$p['sampai'], Online_buyer_model::EXPORT,
			$this->online_buyer_model->export($p['dari'], $p['sampai'], $f, $sort), 'Pembeli online PDC');
	}

	/** @return array stores, items, regions, chips */
	protected function _options(array $p, array $f)
	{
		$m     = $this->online_buyer_model;
		$items = array_map('nama_ringkas', $m->items($p['dari'], $p['sampai']));
		if ($f['barang'] !== '' && ! isset($items[$f['barang']])) $items[$f['barang']] = nama_ringkas((string) $m->item_name($f['barang']));
		natcasesort($items);
		$regions = $m->regions($f);
		$pick    = function (array $list, $k) { return isset($list[$k]) ? $list[$k] : ''; };
		return array('stores' => $this->_stores(), 'items' => $items, 'regions' => $regions, 'chips' => Online_buyer_filter::chips($f,
			array('barang' => $pick($items, $f['barang']), 'provinsi' => $pick($regions['provinsi'], $f['provinsi']),
				'kota' => $pick($regions['kota'], $f['kota']), 'kecamatan' => $pick($regions['kecamatan'], $f['kecamatan']))));
	}

	/** @return string[] nama toko online (config jubelio.kanal_online) */
	protected function _stores()
	{
		$this->config->load('jubelio', TRUE);
		return array_keys($this->config->item('jubelio', 'jubelio')['kanal_online']);
	}

	protected function _filter()
	{
		return Online_buyer_filter::parse($this->input->get() ?: array(), $this->_stores());
	}

	protected function _sort()
	{
		$sort = input_str($this->input->get('urut'));
		return isset(self::SORTS[$sort]) ? $sort : 'terakhir';
	}

	protected function _period()
	{
		$get = function ($k) { return input_str($this->input->get($k)); };
		return Sales_period::resolve($get('periode'), $get('dari'), $get('sampai'), date('Y-m-d'));
	}
}

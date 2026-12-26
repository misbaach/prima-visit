<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Sales_period.php';
require_once APPPATH.'libraries/Online_buyer_filter.php';
require_once APPPATH.'core/Online_sync_state.php';

/**
 * Pembeli Online Primaderma Center (/pdc/online, migrasi 110 — docs/keputusan/2026-12-25-pembeli-online-pdc.md §6), izin pdc.online
 * (Admin, Admin & Supervisor PDC). Pembeli Shopee & Tokopedia dari sinkron Jubelio (Jubelio_online_sync_model): segmen berjumlah,
 * saringan (Online_buyer_filter), daftar 20 / 50 / 100 per halaman, ekspor Excel (izin pdc.export, tercatat di Log Ekspor — untuk
 * broadcast di dalam aplikasi marketplace), profil /pdc/online/{id} + tautkan / lepas tautan ke customer + putusan reseller
 * (migrasi 113).
 *
 * @property Online_buyer_model   $online_buyer_model
 * @property Online_profile_model $online_profile_model
 * @property Customer_model       $customer_model
 * @property Pdc_buyer_model      $pdc_buyer_model
 * @property Jubelio_online_sync_model $jubelio_online_sync_model
 */
class Pdc_online extends MY_Controller {

	use Online_sync_state;

	const PERM        = 'pdc.online';
	const EXPORT_PERM = 'pdc.export';
	const SYNC_PERM   = 'pdc.sync';   // tombol Sinkron sekarang
	const SORTS       = array('terakhir' => 'Terbaru', 'belanja' => 'Belanja terbesar', 'pesanan' => 'Paling sering');
	const PER_PAGE    = array(20, 50, 100);   // ?per=, bawaan 50
	const COUNTED     = array('', 'waktunya', 'menghilang');   // segmen yang tombolnya memuat jumlah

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
		$total  = $m->count($p['dari'], $p['sampai'], $f);
		$per    = (int) $this->input->get('per');
		$paging = $this->paginate($total, in_array($per, self::PER_PAGE, TRUE) ? $per : 50);
		$this->render('pdc/online', array('period' => $p, 'query' => Sales_period::query($p), 'f' => $f, 'sort' => $sort,
			'can_export' => $this->can(self::EXPORT_PERM), 'total' => $total, 'seg_n' => $this->_segment_counts($p, $f),
			'rows' => $m->buyers($p['dari'], $p['sampai'], $f, $sort, $paging['offset'], $paging['per_page']))
			+ $this->_options($f) + $paging + $this->_sync_state(),
			array('title' => 'Pembeli Online', 'active' => 'pdc_online', 'breadcrumbs' => array('Pembeli Online' => NULL)));
	}

	/** Profil satu pembeli; ?barang= menyaring riwayat (barang milik pembeli itu); ?q= mencari customer untuk ditautkan (≥ 3 karakter) */
	public function lihat($id = 0)
	{
		$b = $this->online_profile_model->find($id);
		if ( ! $b) show_404();
		$m      = $this->online_profile_model;
		$top    = $m->top_items($b['id']);
		$barang = input_str($this->input->get('barang'));
		if ( ! in_array($barang, array_column($top, 'kode_barang'), TRUE)) $barang = '';
		$q      = input_str($this->input->get('q'));
		$this->load->model('pdc_buyer_model');
		$this->render('pdc/online_profil', array('b' => $b, 'orders' => $m->orders($b['id'], $barang), 'top' => $top, 'barang' => $barang,
			'months' => $m->monthly($b['id']), 'cycle' => $this->online_buyer_model->cycle($b['id']), 'q' => $q,
			'candidates' => mb_strlen($q) >= 3 ? $this->pdc_buyer_model->candidates($q) : array()),
			array('title' => Online_profile_model::name($b), 'active' => 'pdc_online',
				'breadcrumbs' => array('Pembeli Online' => 'pdc/online', Online_profile_model::name($b) => NULL)));
	}

	/** POST id, putusan (ya | bukan) — putusan reseller tim PDC (migrasi 113) */
	public function reseller()
	{
		$this->require_post();
		$b = $this->online_profile_model->find($this->input->post('id'));
		$v = $this->input->post('putusan');
		if ( ! $b || ! in_array($v, array('ya', 'bukan'), TRUE)) return $this->json_error('Pembeli atau putusan tidak sah.', array(), 422);
		$this->online_profile_model->set_reseller($b['id'], $v, $this->user['id']);
		$this->json_ok(Online_profile_model::name($b).($v === 'ya' ? ' ditandai reseller.' : ' ditandai bukan reseller.'),
			array('reload' => TRUE));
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

	/** @return int[] segmen (COUNTED) => jumlah pembeli dengan saringan lain yang sedang aktif */
	protected function _segment_counts(array $p, array $f)
	{
		$n = array();
		foreach (self::COUNTED as $s) $n[$s] = $this->online_buyer_model->count($p['dari'], $p['sampai'], array('pembeli' => $s) + $f);
		return $n;
	}

	/** @return array stores, items, tree (Online_buyer_model::region_tree), chips */
	protected function _options(array $f)
	{
		$items = array_map('nama_ringkas', $this->online_buyer_model->items());
		natcasesort($items);
		$tree  = $this->online_buyer_model->region_tree();
		return array('stores' => $this->_stores(), 'items' => $items, 'tree' => $tree, 'chips' => Online_buyer_filter::chips($f,
			array('barang' => isset($items[$f['barang']]) ? $items[$f['barang']] : '', 'wil' => self::_wil_label($tree, $f['wil']))));
	}

	/** @return string nama daerah terpilih: dua pertama + "+N lainnya" */
	protected static function _wil_label(array $tree, $wil)
	{
		$flat = function (array $level) use (&$flat) {
			$out = array();
			foreach ($level as $k => $n) $out += array($k => $n['nama']) + $flat($n['anak']);
			return $out;
		};
		$all   = $flat($tree);
		$names = array_map(function ($c) use ($all) { return isset($all[$c]) ? $all[$c] : $c; }, array_filter(explode(',', $wil)));
		return implode(', ', array_slice($names, 0, 2)).(count($names) > 2 ? ' +'.(count($names) - 2).' lainnya' : '');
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

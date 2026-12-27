<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Sales_period.php';
require_once APPPATH.'libraries/Online_buyer_filter.php';
require_once APPPATH.'core/Online_sync_state.php';

/**
 * Laporan Pembeli Online (/pdc/online/laporan, seri v2 PR 4 — dulu tab Online Analitik PDC, docs/keputusan/2026-12-26-pembeli-online-v2.md
 * §2 no. 9), izin pdc.online (Admin, Admin & Supervisor PDC). Periode dibanding periode sebelumnya; ?kanal=shopee|tokopedia;
 * ?banding=toko menampilkan peta jam kasir PDC (POS) di sampingnya; peta area ?provinsi=32[&kota=32.73] & ?area=<urut>.
 *
 * @property Online_analytics_model    $online_analytics_model
 * @property Online_buyer_model        $online_buyer_model
 * @property Pdc_order_analytics_model $pdc_order_analytics_model
 */
class Pdc_online_laporan extends MY_Controller {

	use Online_sync_state;

	const GONE_TOP = 5;

	public function __construct()
	{
		parent::__construct();
		$this->require_perm('pdc.online');
		$this->load->model(array('online_analytics_model', 'online_buyer_model', 'online_profile_model', 'online_marker_model'));
	}

	public function index()
	{
		$p = $this->_period();
		$f = $this->_filter();
		$d = $this->_data($p, $f) + $this->_gone($p, $f);
		$d['advice'] = Online_analytics_model::advice($d['sum'], $d['prev'], $d['due'], $d['gone'],
			Online_analytics_model::peak_text($d['heat'], 'pesanan'));
		$this->render('pdc/online_laporan', array('period' => $p, 'query' => Sales_period::query($p), 'f' => $f) + $d
			+ $this->_markers($p, $f) + $this->_sync_state(), array('title' => 'Laporan pembeli online', 'active' => 'pdc_online',
			'breadcrumbs' => array('Pembeli Online' => 'pdc/online', 'Laporan' => NULL)));
	}

	/** POST jenis, judul, mulai, sampai (opsional, promo & kampanye), kode_barang (opsional) — penanda grafik sebelum / sesudah */
	public function penanda()
	{
		$this->require_post();
		$keys  = array('jenis', 'judul', 'mulai', 'sampai', 'kode_barang');
		$in    = array_combine($keys, array_map(function ($k) { return input_str($this->input->post($k)); }, $keys));
		$items = $this->online_buyer_model->items();
		$bad   = Online_marker_model::invalid($in, $items);
		if ($bad) return $this->json_error('Periksa kembali isian yang ditandai.', $bad);
		$this->online_marker_model->add(array('jenis' => $in['jenis'], 'judul' => $in['judul'], 'mulai' => $in['mulai'],
			'sampai' => $in['sampai'] ?: NULL, 'kode_barang' => $in['kode_barang'] ?: NULL), $this->user['id']);
		$this->json_ok('Penanda "'.$in['judul'].'" disimpan.', array('reload' => TRUE));
	}

	/** POST id */
	public function hapus_penanda()
	{
		$this->require_post();
		$this->online_marker_model->drop($this->input->post('id'));
		$this->json_ok('Penanda dihapus.', array('reload' => TRUE));
	}

	/**
	 * @return array markers (di periode), marker (?penanda=, bawaan penanda terbaru yang sudah mulai), hari (?hari=, DAYS), abaikan,
	 * cmp (Online_marker_model::compare | NULL), marker_items, gap (Online_marker_model::gap bila periode sampai ke hari sepi | NULL)
	 */
	protected function _markers(array $p, array $f)
	{
		$m     = $this->online_marker_model;
		$list  = $m->in_period($p['dari'], $p['sampai']);
		$begun = array_filter($list, function ($x) { return $x['mulai'] <= date('Y-m-d'); });
		$mark  = $m->find($this->input->get('penanda')) ?: (reset($begun) ?: NULL);
		$days  = in_array((int) $this->input->get('hari'), Online_marker_model::DAYS, TRUE) ? (int) $this->input->get('hari') : $m::DAY;
		$skip  = $this->input->get('abaikan') === '1';
		$gap   = $m->gap(date('Y-m-d'));
		$this->load->helper('chart');
		return array('markers' => $list, 'marker' => $mark, 'hari' => $days, 'abaikan' => $skip,
			'cmp' => $mark ? $m->compare($mark, $f['kanal'], $days, $skip, date('Y-m-d'), $gap) : NULL,
			'marker_items' => array_map('nama_ringkas', $this->online_buyer_model->items()),
			'gap' => $gap && $p['sampai'] >= $gap['dari'] ? $gap : NULL);
	}

	/** Alamat lama tab Online Analitik PDC (rilis v2026.12.18) → Laporan, saringan ikut */
	public function pindah()
	{
		$q = $this->input->server('QUERY_STRING');
		redirect('pdc/online/laporan'.($q ? '?'.$q : ''), 'location', 301);
	}

	/** @return array sum & prev (ringkasan periode ini & lalu), heat, pos, areas, crumbs, trend, items, mulai (awal data online) */
	protected function _data(array $p, array $f)
	{
		$m    = $this->online_analytics_model;
		$kf   = Online_buyer_filter::parse(array('kanal' => $f['kanal']));
		$area = input_str($this->input->get('area'));
		return array('sum' => $this->online_buyer_model->summary($p['dari'], $p['sampai'], $kf),
			'prev' => $this->online_buyer_model->summary($p['prev_dari'], $p['prev_sampai'], $kf),
			'heat' => $m->heatmap($p['dari'], $p['sampai'], $f['kanal']), 'pos' => $f['banding'] ? $this->_pos_heat($p) : NULL,
			'areas' => $m->areas($p['dari'], $p['sampai'], $f['kanal'], $f['provinsi'], $f['kota'], $area),
			'crumbs' => $m->area_names($f['provinsi'], $f['kota']), 'trend' => $m->trend($p['sampai'], $f['kanal']),
			'items' => $m->top_items($p['dari'], $p['sampai'], $f['kanal']), 'mulai' => $m->first_order());
	}

	/** @return array gone (jumlah pembeli mulai menghilang, hari ini), gone_rows (belanja terbesar dulu), due (waktunya belanja lagi) */
	protected function _gone(array $p, array $f)
	{
		$seg = function ($s) use ($f) { return Online_buyer_filter::parse(array('kanal' => $f['kanal'], 'pembeli' => $s)); };
		$m   = $this->online_buyer_model;
		return array('gone' => $m->count($p['dari'], $p['sampai'], $seg('menghilang')), 'due' => $m->count($p['dari'], $p['sampai'],
			$seg('waktunya')), 'gone_rows' => $m->buyers($p['dari'], $p['sampai'], $seg('menghilang'), 'belanja', 0, self::GONE_TOP));
	}

	/** @return array kanal, provinsi, kota (Online_buyer_filter) + banding (toko | '') */
	protected function _filter()
	{
		$in = $this->input->get() ?: array();
		$r  = Online_buyer_filter::region($in);
		return array('kanal' => Online_buyer_filter::parse($in)['kanal'], 'provinsi' => $r['provinsi'], 'kota' => $r['kota'],
			'banding' => $this->input->get('banding') === 'toko' ? 'toko' : '');
	}

	/** @return array peta jam kasir PDC (semua transaksi POS periode ini) untuk pilihan Bandingkan dengan toko fisik */
	protected function _pos_heat(array $p)
	{
		$this->load->model('pdc_order_analytics_model');
		$grid = $this->pdc_order_analytics_model->heatmap($p['dari'], $p['sampai'], Pdc_order_filter::parse(array()));
		return array('hours' => range(0, 23)) + $grid;
	}

	protected function _period()
	{
		$get = function ($k) { return input_str($this->input->get($k)); };
		return Sales_period::resolve($get('periode'), $get('dari'), $get('sampai'), date('Y-m-d'));
	}
}

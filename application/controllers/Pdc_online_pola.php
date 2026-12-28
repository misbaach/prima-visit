<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'core/Online_sync_state.php';

/**
 * Pola produk Pembeli Online (seri v2 PR 3 — docs/keputusan/2026-12-26-pembeli-online-v2.md), izin pdc.online; sejak PR 7B Analitik
 * gabungan menjadi tab Siklus & paket Analitik PDC (/pdc/analitik/laporan/siklus), alamat lama /pdc/online/pola dialihkan.
 * Siklus beli ulang per barang + pembeli yang perlu diingatkan, produk pembuka, sering dibeli bersama, usulan paket (migrasi 114).
 * Tabel siklus: ?urut= (Online_pattern_model::SORTS), ?cek=1 hanya keyakinan rendah, 15 barang dulu, ?semua=1 menampilkan semuanya.
 * Pembeli reseller (ditandai & kemungkinan) tidak dihitung kecuali ?reseller=1 — borongan mereka mengaburkan pola pemakaian.
 *
 * @property Online_pattern_model $online_pattern_model
 * @property Online_buyer_model   $online_buyer_model */
class Pdc_online_pola extends MY_Controller {

	use Online_sync_state;

	const BASE = 'pdc/analitik/laporan/siklus';
	const CRUMB = array('Analitik' => 'pdc/analitik/laporan');

	public function __construct()
	{
		parent::__construct();
		$this->require_perm('pdc.online');
		$this->load->model(array('online_pattern_model', 'online_buyer_model'));
	}

	public function index()
	{
		$m    = $this->online_pattern_model;
		$skip = $this->_skip();
		$urut = input_str($this->input->get('urut'));
		$urut = isset(Online_pattern_model::SORTS[$urut]) ? $urut : 'ingatkan';
		$this->render('pdc/online_pola', array('cycles' => $m->cycles($skip), 'urut' => $urut,
			'semua' => $this->input->get('semua') === '1', 'cek' => $this->input->get('cek') === '1', 'openers' => $m->openers($skip),
			'pairs' => $m->pairs($skip), 'bundles' => $m->bundles(), 'mulai' => $m->first_buyer())
			+ $this->_common() + $this->_sync_state(), array('title' => 'Siklus & paket', 'active' => 'pdc_analitik',
			'breadcrumbs' => self::CRUMB + array('Siklus & paket' => NULL)));
	}

	/** ?kode= — sebaran jarak beli ulang & pembeli yang perlu diingatkan untuk satu barang */
	public function produk()
	{
		$kode  = input_str($this->input->get('kode'));
		$items = $this->_items();
		if ( ! isset($items[$kode])) show_404();
		$rows  = $this->online_pattern_model->cycles($this->_skip(), $kode);
		$this->load->model('online_profile_model');   // nama pembeli di view
		// barang yang hanya dibeli reseller: belum ada baris
		$c     = isset($rows[$kode]) ? $rows[$kode] : Online_pattern_model::cycle_row(array(), array(), NULL, date('Y-m-d'));
		$this->render('pdc/online_pola_produk', array('kode' => $kode, 'c' => $c,
			'buyers' => $this->online_pattern_model->buyers(array_keys($c['ingatkan']))) + $this->_common($items),
			array('title' => $items[$kode], 'active' => 'pdc_analitik',
				'breadcrumbs' => self::CRUMB + array('Siklus & paket' => self::BASE, $items[$kode] => NULL)));
	}

	/** Alamat lama /pdc/online/pola[/produk] → tab Siklus & paket, query ikut */
	public function pindah($page = '')
	{
		$q = $this->input->server('QUERY_STRING');
		redirect(self::BASE.($page === 'produk' ? '/produk' : '').($q ? '?'.$q : ''), 'location', 301);
	}

	/** POST kode_a, kode_b — usulan paket dari pasangan yang sering dibeli bersama */
	public function paket()
	{
		$this->require_post();
		$items = $this->_items();
		list($a, $b) = array(input_str($this->input->post('kode_a')), input_str($this->input->post('kode_b')));
		if ($a === $b || ! isset($items[$a], $items[$b])){
			return $this->json_error('Pilih dua barang berbeda yang pernah terjual online.', array(), 422);
		}
		$this->online_pattern_model->add_bundle($a, $b, $this->user['id']);
		$this->json_ok('Usulan paket '.$items[$a].' + '.$items[$b].' dicatat.', array('reload' => TRUE));
	}

	/** POST id */
	public function hapus_paket()
	{
		$this->require_post();
		$this->online_pattern_model->drop_bundle($this->input->post('id'));
		$this->json_ok('Usulan paket dihapus.', array('reload' => TRUE));
	}

	/** @return int[] id pembeli yang tidak dihitung: reseller, kecuali ?reseller=1 */
	protected function _skip()
	{
		return $this->input->get('reseller') === '1' ? array() : $this->online_buyer_model->reseller_ids();
	}

	protected function _common(array $items = array())
	{
		return array('items' => $items ?: $this->_items(), 'reseller' => $this->input->get('reseller') === '1',
			'can_settings' => $this->can('pdc.settings'));
	}

	/** @return array kode barang => nama ringkas (semua barang yang pernah terjual online) */
	protected function _items()
	{
		return array_map('nama_ringkas', $this->online_buyer_model->items());
	}
}

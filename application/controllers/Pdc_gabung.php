<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Pelanggan ganda Primaderma Center (/pdc/gabung, migrasi 079, keputusan 16 Des 2026 —
 * docs/keputusan/2026-12-16-gabung-pelanggan-pdc.md): Supervisor PDC, Admin PDC & Admin (pdc.merge) menggabungkan dua
 * customer yang sebenarnya orang yang sama — dari kandidat nama sama atau dari profil pelanggan (cari). Customer dengan
 * riwayat retail (LogBook / analisis kulit) hanya Admin. Membatalkan penggabungan: Admin & Admin PDC.
 *
 * @property Customer_merge_model $customer_merge_model
 * @property Pdc_buyer_model      $pdc_buyer_model
 */
class Pdc_gabung extends MY_Controller {

	const PERM = 'pdc.merge';
	const UNDOERS = array(Role::ADMIN, Role::ADMIN_PDC);
	const TABS = array('kandidat' => 'Kandidat ganda', 'riwayat' => 'Riwayat gabung');
	const RETAIL_ONLY_ADMIN = 'Pelanggan ini punya riwayat retail (LogBook / analisis kulit) — hanya Admin yang bisa menggabungkan.';

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(self::PERM);
		$this->load->model('customer_merge_model');
	}

	public function index()
	{
		$tab = $this->input->get('tab') === 'riwayat' ? 'riwayat' : 'kandidat';
		list($m, $q) = array($this->customer_merge_model, input_str($this->input->get('q')));
		$total  = $tab === 'riwayat' ? $m->history_count() : 0;
		$paging = $this->paginate($total, Customer_merge_model::PER_PAGE) + array('total' => $total);
		$this->render('pdc/gabung', array('tab' => $tab, 'q' => $q, 'groups' => $tab === 'kandidat' ? $m->candidates($q) : array(),
			'rows' => $tab === 'riwayat' ? $m->history($paging['offset']) : array(), 'can_undo' => $this->_can_undo()) + $paging,
			array('title' => 'Pelanggan ganda', 'active' => 'pdc_gabung'));
	}

	/** Bandingkan dua customer berdampingan lalu pilih yang dipertahankan */
	public function banding($a = 0, $b = 0)
	{
		$pair = array($this->customer_merge_model->profile($a), $this->customer_merge_model->profile($b));
		if ( ! $pair[0] || ! $pair[1] || $pair[0]['id'] === $pair[1]['id']) show_404();
		$order = function ($c) { return array((string) $c['bergabung_pada'], (int) $c['id']); };
		usort($pair, function ($x, $y) use ($order) { return $order($x) <=> $order($y); });
		$retail = $pair[0]['retail'] || $pair[1]['retail'];
		$this->render('pdc/gabung_banding', array('pair' => $pair, 'retail' => (bool) $retail, 'hint' => self::phone_hint($pair),
			'can_merge' => ! $retail || Role::is($this->user, Role::ADMIN)),
			array('title' => 'Bandingkan pelanggan', 'active' => 'pdc_gabung',
				'breadcrumbs' => array('Pelanggan ganda' => 'pdc/gabung', 'Bandingkan' => NULL)));
	}

	/**
	 * Tambah pasangan ganda sendiri (keputusan 20 Des 2026) — untuk orang sama yang nama & nomornya berbeda, jadi tidak muncul
	 * sebagai kandidat: cari pelanggan pertama (?q=), lalu cari/<id>?dari=tambah untuk pelanggan kedua, lalu bandingkan.
	 */
	public function tambah()
	{
		$q = input_str($this->input->get('q'));
		$this->render('pdc/gabung_cari', array('c' => NULL, 'q' => $q, 'found' => $this->_search($q, 0), 'from_add' => FALSE),
			array('title' => 'Tambah pasangan ganda', 'active' => 'pdc_gabung',
				'breadcrumbs' => array('Pelanggan ganda' => 'pdc/gabung', 'Tambah pasangan' => NULL)));
	}

	/** Dari profil pelanggan (atau langkah 2 Tambah pasangan, ?dari=tambah): cari pelanggan lain (?q=) yang mungkin orang yang sama */
	public function cari($id = 0)
	{
		$c = $this->customer_merge_model->profile($id);
		if ( ! $c) show_404();
		$q = input_str($this->input->get('q'));
		$from_add = $this->input->get('dari') === 'tambah';
		$trail = $from_add ? array('Pelanggan ganda' => 'pdc/gabung', 'Tambah pasangan' => 'pdc/gabung/tambah')
			: array('Data Customer' => 'customer', $c['nama_customer'] => 'customer/lihat/'.$c['id']);
		$this->render('pdc/gabung_cari', array('c' => $c, 'q' => $q, 'found' => $this->_search($q, $c['id']), 'from_add' => $from_add),
			array('title' => 'Cari pelanggan ganda', 'active' => 'pdc_gabung', 'breadcrumbs' => $trail + array('Gabung' => NULL)));
	}

	/** @return array[] maks. 10 customer yang cocok dengan $q (≥ 3 huruf: nama, kode, nomor HP), tanpa customer $except */
	protected function _search($q, $except)
	{
		if (strlen($q) < 3) return array();
		$this->load->model('pdc_buyer_model');
		$found = $this->pdc_buyer_model->candidates($q);
		return array_values(array_filter($found, function ($r) use ($except) { return (int) $r['id'] !== (int) $except; }));
	}

	/** POST utama, ganda */
	public function simpan()
	{
		$this->require_post();
		$m = $this->customer_merge_model;
		list($u, $g) = array((int) $this->input->post('utama'), (int) $this->input->post('ganda'));
		if (($m->has_retail($u) || $m->has_retail($g)) && ! Role::is($this->user, Role::ADMIN)){
			return $this->json_error(self::RETAIL_ONLY_ADMIN, array(), 403);
		}
		$m->merge($u, $g, $this->user['id']);
		$this->json_ok('Pelanggan digabung. Nomor lamanya kini tercatat sebagai nomor lain.',
			array('redirect' => site_url('customer/lihat/'.$u)));
	}

	/** POST id — Admin & Admin PDC */
	public function batal()
	{
		$this->require_post();
		if ( ! $this->_can_undo()) return $this->json_error('Hanya Admin atau Admin PDC yang bisa membatalkan penggabungan.', array(), 403);
		$g = $this->customer_merge_model->undo($this->input->post('id'), $this->user['id']);
		$this->json_ok('Penggabungan dibatalkan — '.$g['nama_customer'].' kembali sebagai pelanggan sendiri.', array('reload' => TRUE));
	}

	/** POST kunci, nama — kelompok kandidat bukan orang yang sama */
	public function lewati()
	{
		$this->require_post();
		$kunci = (string) $this->input->post('kunci');
		if ( ! preg_match('/^[a-f0-9]{32}$/', $kunci)) return $this->json_error('Kelompok tidak valid.', array(), 422);
		$this->customer_merge_model->skip($kunci, input_str($this->input->post('nama')), $this->user['id']);
		$this->json_ok('Ditandai bukan orang yang sama.', array('reload' => TRUE));
	}

	/** @param array[] $pair dua pelanggan (no_hp) @return string|NULL peringatan bila nomor HP-nya hanya beda satu digit */
	public static function phone_hint(array $pair)
	{
		list($a, $b) = array($pair[0]['no_hp'], $pair[1]['no_hp']);
		if (hp_gap($a, $b) !== 1) return NULL;
		return 'Nomor HP hanya beda satu digit'.(hp_gap_at_end($a, $b) ? ' di akhir' : '')
			.', kemungkinan salah ketik. Konfirmasi nomor yang aktif sebelum menggabungkan.';
	}

	protected function _can_undo()
	{
		return in_array($this->user['role'], self::UNDOERS, TRUE);
	}
}

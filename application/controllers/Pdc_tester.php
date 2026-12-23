<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Tester Primaderma Center (/pdc/tester, migrasi 081 — izin pdc.tester: Admin & semua peran PDC; revisi 23 Des 2026, migrasi 095 —
 * docs/keputusan/2026-12-23-revisi-tester-pdc.md). Tab Dipajang (filter Perlu tindakan / Exp ≤ 30 hari / Belum dicek, pilih banyak →
 * tandai sudah dicek / tarik), Tanpa tester (barang terjual 90 hari tanpa tester layak: pajang atau tandai tidak perlu tester),
 * Ditarik. Pajang beberapa tester sekaligus (exp per barang, kondisi awal bersama), ganti tester, riwayat per tester.
 *
 * @property Pdc_tester_model $pdc_tester_model
 * @property Pdc_item_model   $pdc_item_model
 */
class Pdc_tester extends MY_Controller {

	const PERM = 'pdc.tester';
	const MAX_ITEMS = 50;

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(self::PERM);
		$this->load->model(array('pdc_tester_model', 'pdc_item_model'));
	}

	/** GET tab (dipajang | tanpa | ditarik), f (filter chip), q (cari), lihat=tidak_perlu (tab tanpa) */
	public function index()
	{
		$f = $this->_filters();
		$m = $this->pdc_tester_model;
		$data = array('f' => $f, 'stats' => $m->stats(), 'cover' => $m->coverage(), 'missing_counts' => $m->missing_counts(),
			'catalog' => $m->catalog(), 'skips' => $m->skips()) + $this->_tab_data($f);
		$this->render('pdc/tester', $data, array('title' => 'Tester', 'active' => 'pdc_tester'));
	}

	/** @return array tab, chip, q, lihat — perlu=1 (tautan lama) = filter Perlu tindakan */
	protected function _filters()
	{
		$tab  = input_str($this->input->get('tab'));
		$tab  = isset(Pdc_tester_model::TABS[$tab]) ? $tab : 'dipajang';
		$chip = $this->input->get('perlu') === '1' ? 'perlu' : input_str($this->input->get('f'));
		$chips = $tab === 'tanpa' ? Pdc_tester_model::MISSING : ($tab === 'dipajang' ? Pdc_tester_model::CHIPS : array('' => ''));
		return array('tab' => $tab, 'chip' => isset($chips[$chip]) ? $chip : '',
			'q' => mb_substr(trim(input_str($this->input->get('q'))), 0, 60),
			'lihat' => $tab === 'tanpa' && $this->input->get('lihat') === 'tidak_perlu' ? 'tidak_perlu' : '');
	}

	/** Isi tab: daftar tester (berhalaman) atau daftar barang tanpa tester */
	protected function _tab_data(array $f)
	{
		if ($f['tab'] === 'tanpa') return array('missing' => $this->pdc_tester_model->missing($f));
		$q     = array('status' => $f['tab'], 'chip' => $f['chip'], 'q' => $f['q']);
		$total = $this->pdc_tester_model->count($q);
		$pager = $this->paginate($total, Pdc_tester_model::PER_PAGE) + array('total' => $total);
		return array('rows' => $this->pdc_tester_model->search($q, $pager['offset'])) + $pager;
	}

	public function lihat($id = 0)
	{
		$t = $this->pdc_tester_model->find($id);
		if ( ! $t) show_404();
		$this->render('pdc/tester_lihat', array('t' => $t), array('title' => $t['nama_barang'], 'active' => 'pdc_tester',
			'breadcrumbs' => array('Tester' => 'pdc/tester', 'Riwayat tester' => NULL)));
	}

	/** POST items[n][kode_barang], items[n][exp] (hari ini atau nanti) + isi, wadah, kualitas, catatan (berlaku untuk semuanya) */
	public function simpan()
	{
		$this->require_post();
		if ( ! $this->validate($this->_condition_rules())) return;
		list($items, $errors) = $this->_items();
		if ($errors) return $this->json_error(reset($errors), $errors);
		$this->pdc_tester_model->put_many($items, $this->_condition(), $this->user['id']);
		$this->json_ok(count($items) === 1 ? 'Tester dipajang: '.$items[0]['nama_barang'].'.' : count($items).' tester dipajang.',
			array('reload' => TRUE));
	}

	/** @return array [items (kode_barang, nama_barang, exp), errors per isian items[n][exp]] */
	protected function _items()
	{
		$raw = array_slice(array_values((array) $this->input->post('items')), 0, self::MAX_ITEMS);
		$items = $errors = array();
		foreach ($raw as $i => $it) {
			$kode = trim((string) (isset($it['kode_barang']) ? $it['kode_barang'] : ''));
			if (isset($items[$kode])) continue;
			$exp  = (string) (isset($it['exp']) ? $it['exp'] : '');
			$nama = $kode === '' ? NULL : $this->pdc_item_model->sold($kode);
			$error = $nama === NULL ? 'Barang tidak ditemukan di transaksi Jubelio.' : $this->_exp_error($exp, TRUE);
			if ($error) $errors['items['.$i.'][exp]'] = $error;
			else $items[$kode] = array('kode_barang' => $kode, 'nama_barang' => $nama, 'exp' => $exp);
		}
		if ( ! $raw) $errors['items'] = 'Pilih minimal satu barang.';
		return array(array_values($items), $errors);
	}

	/** POST id, exp, isi, wadah, kualitas, catatan — ubah exp & kondisi (Edit) */
	public function cek()
	{
		$this->require_post();
		if ( ! $this->validate(array('exp' => array('Exp', 'required|callback__valid_date')) + $this->_condition_rules())) return;
		$this->pdc_tester_model->check((int) $this->input->post('id'), $this->_condition(), $this->user['id']);
		$this->json_ok('Kondisi tester dicatat.', array('reload' => TRUE));
	}

	/** POST ids[] — tandai sudah dicek tanpa mengubah exp & kondisi */
	public function cek_massal()
	{
		$this->require_post();
		$ids = $this->_ids();
		if ( ! $ids) return $this->json_error('Pilih tester dulu.');
		$this->pdc_tester_model->check_many($ids, $this->user['id']);
		$n = count($ids);
		$this->json_ok($n === 1 ? 'Tester ditandai sudah dicek.' : $n.' tester ditandai sudah dicek.', array('reload' => TRUE));
	}

	/** POST ids[], alasan */
	public function tarik()
	{
		$this->require_post();
		if ( ! $this->validate(array('alasan' => array('Alasan', 'trim|required|min_length[3]|max_length[255]')))) return;
		$ids = $this->_ids();
		if ( ! $ids) return $this->json_error('Pilih tester dulu.');
		$this->pdc_tester_model->pull_many($ids, trim($this->input->post('alasan')), $this->user['id']);
		$n = count($ids);
		$this->json_ok($n === 1 ? 'Tester ditarik dari pajangan.' : $n.' tester ditarik dari pajangan.', array('reload' => TRUE));
	}

	/** POST id, exp (tester baru), isi, wadah, kualitas, catatan — tester lama ditarik "Diganti tester baru" */
	public function ganti()
	{
		$this->require_post();
		if ( ! $this->validate(array('exp' => array('Exp', 'required|callback__future_date')) + $this->_condition_rules())) return;
		$this->pdc_tester_model->replace((int) $this->input->post('id'), $this->_condition(), $this->user['id']);
		$this->json_ok('Tester diganti dengan yang baru.', array('reload' => TRUE));
	}

	/** POST kode_barang — barang keluar dari daftar Tanpa tester & hitungan cakupan */
	public function tidak_perlu()
	{
		$this->require_post();
		$kode = trim((string) $this->input->post('kode_barang'));
		$nama = $kode === '' ? NULL : $this->pdc_item_model->sold($kode);
		if ($nama === NULL) return $this->json_error('Barang tidak ditemukan di transaksi Jubelio.', array(), 404);
		$this->pdc_tester_model->skip($kode, $nama, $this->user['id']);
		$this->json_ok($nama.' ditandai tidak perlu tester.', array('reload' => TRUE));
	}

	/** POST kode_barang — batalkan "tidak perlu tester" */
	public function perlu_lagi()
	{
		$this->require_post();
		$this->pdc_tester_model->unskip(trim((string) $this->input->post('kode_barang')));
		$this->json_ok('Barang kembali dihitung di cakupan tester.', array('reload' => TRUE));
	}

	/** @return int[] id unik dari POST ids[] (atau id) */
	protected function _ids()
	{
		$ids = array_merge((array) $this->input->post('ids'), (array) $this->input->post('id'));
		return array_slice(array_values(array_unique(array_filter(array_map('intval', $ids)))), 0, self::MAX_ITEMS * 4);
	}

	/** Aturan isi / wadah / kualitas (pilihan tester retail) + catatan */
	protected function _condition_rules()
	{
		$rules = array('catatan' => array('Catatan', 'trim|max_length[255]'));
		foreach (Tester_condition_model::OPTIONS as $aspect => $weights) {
			$rules[$aspect] = array(ucfirst($aspect), 'required|in_list['.implode(',', array_keys($weights)).']');
		}
		return $rules;
	}

	/** @return array exp, isi, wadah, kualitas, catatan dari POST (sudah divalidasi; exp kosong untuk pajang banyak) */
	protected function _condition()
	{
		$d = array_filter($this->input->post(array('exp', 'isi', 'wadah', 'kualitas')), function ($v) { return $v !== NULL; });
		return $d + array('catatan' => trim((string) $this->input->post('catatan')) ?: NULL);
	}

	/** @return string|NULL pesan galat exp (NULL = sah); $future: tidak boleh sebelum hari ini */
	protected function _exp_error($date, $future)
	{
		$ok = (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date) && date('Y-m-d', strtotime($date)) === $date;
		if ( ! $ok) return 'Tanggal exp tidak valid.';
		return $future && $date < date('Y-m-d') ? 'Tester yang sudah lewat exp tidak perlu dipajang.' : NULL;
	}

	public function _valid_date($date)
	{
		$error = $this->_exp_error($date, FALSE);
		if ($error) $this->form_validation->set_message('_valid_date', $error);
		return $error === NULL;
	}

	public function _future_date($date)
	{
		$error = $this->_exp_error($date, TRUE);
		if ($error) $this->form_validation->set_message('_future_date', $error);
		return $error === NULL;
	}
}

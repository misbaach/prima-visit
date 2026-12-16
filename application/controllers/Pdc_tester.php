<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Tester Primaderma Center (/pdc/tester, migrasi 081 — izin pdc.tester: Admin & semua peran PDC). Tab Dipajang / Ditarik,
 * filter "Perlu tindakan" (exp ≤ 30 hari, kondisi bermasalah, belum dicek 14 hari); pajang tester baru, cek kondisi & exp,
 * tarik (dengan alasan); riwayat per tester. Bagian "Tester perlu tindakan" juga tampil di Tugas Hari Ini.
 *
 * @property Pdc_tester_model $pdc_tester_model
 * @property Pdc_item_model   $pdc_item_model
 */
class Pdc_tester extends MY_Controller {

	const PERM = 'pdc.tester';

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(self::PERM);
		$this->load->model(array('pdc_tester_model', 'pdc_item_model'));
	}

	/** GET tab (dipajang | ditarik), perlu=1 */
	public function index()
	{
		$tab = (string) $this->input->get('tab');
		$f   = array('status' => isset(Pdc_tester_model::TABS[$tab]) ? $tab : 'dipajang', 'perlu' => $this->input->get('perlu') === '1');
		$f['perlu'] = $f['perlu'] && $f['status'] === 'dipajang';
		$total = $this->pdc_tester_model->count($f);
		$pager = $this->paginate($total, Pdc_tester_model::PER_PAGE) + array('total' => $total);
		$this->render('pdc/tester', array('f' => $f, 'rows' => $this->pdc_tester_model->search($f, $pager['offset']),
			'due' => $this->pdc_tester_model->due_count(), 'catalog' => $this->pdc_tester_model->catalog()) + $pager,
			array('title' => 'Tester', 'active' => 'pdc_tester'));
	}

	public function lihat($id = 0)
	{
		$t = $this->pdc_tester_model->find($id);
		if ( ! $t) show_404();
		$this->render('pdc/tester_lihat', array('t' => $t), array('title' => $t['nama_barang'], 'active' => 'pdc_tester',
			'breadcrumbs' => array('Tester' => 'pdc/tester', 'Riwayat tester' => NULL)));
	}

	/** POST kode_barang, exp (hari ini atau nanti), isi, wadah, kualitas, catatan */
	public function simpan()
	{
		$this->require_post();
		$rules = array('kode_barang' => array('Barang', 'required|max_length[60]'), 'exp' => array('Exp', 'required|callback__future_date'))
			+ $this->_condition_rules();
		if ( ! $this->validate($rules)) return;
		$kode = (string) $this->input->post('kode_barang');
		$nama = $this->pdc_item_model->sold($kode);
		if ($nama === NULL) return $this->json_error('Barang tidak ditemukan di transaksi Jubelio.',
			array('kode_barang' => 'Pilih barang dari daftar.'));
		$this->pdc_tester_model->put(array('kode_barang' => $kode, 'nama_barang' => $nama) + $this->_condition(), $this->user['id']);
		$this->json_ok('Tester dipajang: '.$nama.'.', array('reload' => TRUE));
	}

	/** POST id, exp, isi, wadah, kualitas, catatan */
	public function cek()
	{
		$this->require_post();
		if ( ! $this->validate(array('exp' => array('Exp', 'required|callback__valid_date')) + $this->_condition_rules())) return;
		$this->pdc_tester_model->check((int) $this->input->post('id'), $this->_condition(), $this->user['id']);
		$this->json_ok('Kondisi tester dicatat.', array('reload' => TRUE));
	}

	/** POST id, alasan */
	public function tarik()
	{
		$this->require_post();
		if ( ! $this->validate(array('alasan' => array('Alasan', 'trim|required|min_length[3]|max_length[255]')))) return;
		$this->pdc_tester_model->pull((int) $this->input->post('id'), trim($this->input->post('alasan')), $this->user['id']);
		$this->json_ok('Tester ditarik dari pajangan.', array('reload' => TRUE));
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

	/** @return array exp, isi, wadah, kualitas, catatan dari POST (sudah divalidasi) */
	protected function _condition()
	{
		$d = $this->input->post(array('exp', 'isi', 'wadah', 'kualitas'));
		return $d + array('catatan' => trim((string) $this->input->post('catatan')) ?: NULL);
	}

	public function _valid_date($date)
	{
		$ok = (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date) && strtotime($date) !== FALSE
			&& date('Y-m-d', strtotime($date)) === $date;
		if ( ! $ok) $this->form_validation->set_message('_valid_date', 'Tanggal exp tidak valid.');
		return $ok;
	}

	public function _future_date($date)
	{
		if ( ! $this->_valid_date($date)) {
			$this->form_validation->set_message('_future_date', 'Tanggal exp tidak valid.');
			return FALSE;
		}
		if ($date >= date('Y-m-d')) return TRUE;
		$this->form_validation->set_message('_future_date', 'Tester yang sudah lewat exp tidak perlu dipajang.');
		return FALSE;
	}
}

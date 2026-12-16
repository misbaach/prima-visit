<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Penjual Jubelio Primaderma Center (/pdc/penjual, migrasi 078, keputusan 16 Des 2026 —
 * docs/keputusan/2026-12-16-kinerja-penjual-pdc.md): Admin & Admin PDC (pdc.settings) menautkan penjual/kasir Jubelio ke akun
 * Prima Field peran PDC. Tautan menggabungkan angka penjualan dengan follow up akun itu di bagian Kinerja per penjual
 * (halaman Penjualan). Penjual muncul sendiri dari detail order saat sinkron.
 *
 * @property Pdc_salesman_model $pdc_salesman_model
 */
class Pdc_penjual extends MY_Controller {

	const PERM = 'pdc.settings';

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(self::PERM);
		$this->load->model('pdc_salesman_model');
	}

	public function index()
	{
		$this->load->model('jubelio_order_model');
		$this->render('pdc/penjual', array('rows' => $this->pdc_salesman_model->salesmen(),
			'accounts' => $this->pdc_salesman_model->accounts(), 'unread' => $this->jubelio_order_model->unread_salesmen_count()),
			array('title' => 'Penjual Jubelio', 'active' => 'pdc_penjualan',
				'breadcrumbs' => array('Penjualan' => 'pdc/penjualan', 'Penjual Jubelio' => NULL)));
	}

	/** POST salesmen_id, user_id (kosong = lepas tautan) */
	public function simpan()
	{
		$this->require_post();
		$s = $this->pdc_salesman_model->find($this->input->post('salesmen_id'));
		if ( ! $s) return $this->json_error('Penjual tidak ditemukan.', array(), 404);
		$uid = (int) $this->input->post('user_id');
		$acc = array_column($this->pdc_salesman_model->accounts(), 'nama_lengkap', 'id');
		if ($uid && ! isset($acc[$uid])){
			return $this->json_error('Pilih akun aktif peran Primaderma Center.', array('user_id' => 'Akun tidak valid.'));
		}
		$this->pdc_salesman_model->link($s['salesmen_id'], $uid ?: NULL, $this->user['id']);
		$this->json_ok($uid ? $s['nama'].' ditautkan ke '.$acc[$uid].'.' : 'Tautan '.$s['nama'].' dilepas.', array('reload' => TRUE));
	}
}

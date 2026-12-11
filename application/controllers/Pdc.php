<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Primaderma Center / PDC (migrasi 068, docs/RANCANGAN-PDC.md) — halaman Admin: toko PDC & tim PDC.
 * Akun berperan PDC melihat isi yang sama sebagai Dashboard (Dashboard::_pdc_home), tanpa form toko.
 *
 * @property Pdc_model    $pdc_model
 * @property Master_model $master_model
 */
class Pdc extends MY_Controller {

	const PERM  = 'pdc.toko';
	const PAGE  = array('title' => 'Primaderma Center', 'active' => 'pdc');
	const RULES = array(
		'nama_toko'   => array('Nama toko', 'trim|required|max_length[150]'),
		'kode'        => array('Kode singkat', 'trim|required|max_length[20]'),
		'kota_id'     => array('Kota', 'required|is_natural_no_zero'),
		'retailer_id' => array('Retailer', 'required|is_natural_no_zero'),
		'alamat'      => array('Alamat', 'trim|max_length[500]'),
	);

	public function __construct()
	{
		parent::__construct();
		$this->load->model('pdc_model');
	}

	public function index()
	{
		$this->require_perm(self::PERM);
		$this->load->model('master_model');
		$form = array('cities' => $this->master_model->cities(), 'retailers' => $this->master_model->retailers(TRUE), 'can_manage' => TRUE);
		$this->render('pdc/index', $this->pdc_model->overview() + $form, self::PAGE);
	}

	public function simpan_toko()
	{
		$this->require_perm(self::PERM);
		$this->require_post();
		if ( ! $this->validate(self::RULES)) return;
		$created = $this->pdc_model->save_store($this->input->post());
		$this->json_ok($created ? 'Toko Primaderma Center dibuat.' : 'Data toko Primaderma Center disimpan.', array('reload' => TRUE));
	}
}

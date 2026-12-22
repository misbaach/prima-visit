<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Primaderma Center / PDC (migrasi 068, docs/RANCANGAN-PDC.md) — beranda unit Primaderma Center (Work_unit).
 * Sejak 22 Des 2026 (docs/keputusan/2026-12-22-beranda-pdc.md) beranda = ringkasan modul lain menurut izin akun (Pdc_home_model):
 * angka utama, "Perlu tindakan hari ini", grafik omzet toko per bulan, dan kartu ringkas. Status & tombol sinkron Jubelio ada di
 * Pengaturan → Sinkronisasi (tombol untuk izin pdc.sync, POST di sini).
 * Informasi toko & tim pindah ke Pengaturan → Toko & Tim (Pdc_template::toko); simpan toko tetap di sini (izin pdc.toko, Admin).
 *
 * @property Pdc_model          $pdc_model
 * @property Pdc_home_model     $pdc_home_model
 * @property Jubelio_sync_model $jubelio_sync_model
 */
class Pdc extends MY_Controller {

	const PERM  = 'pdc.toko';
	const SYNC_PERM = 'pdc.sync';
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
		if ( ! in_array(Work_unit::PDC, $this->units(), TRUE)) $this->require_perm(self::PERM);
		$this->load->model('pdc_home_model');
		$this->load->helper('chart');
		$can = array();
		foreach (Pdc_home_model::PERMS as $perm) $can[$perm] = $this->can($perm);
		$data = $this->pdc_home_model->build($can, $this->user['id']) + array('can' => $can, 'store' => $this->pdc_model->store());
		$this->render('pdc/index', $data, self::PAGE);
	}

	public function simpan_toko()
	{
		$this->require_perm(self::PERM);
		$this->require_post();
		if ( ! $this->validate(self::RULES)) return;
		$created = $this->pdc_model->save_store($this->input->post());
		$this->json_ok($created ? 'Toko Primaderma Center dibuat.' : 'Data toko Primaderma Center disimpan.', array('reload' => TRUE));
	}

	/** POST: sinkron penjualan POS Jubelio sekarang tanpa menunggu Cron per jam (Admin & Admin PDC) */
	public function sinkron()
	{
		$this->require_perm(self::SYNC_PERM);
		$this->require_post();
		$this->load->model('jubelio_sync_model');
		@set_time_limit(300);
		try{
			$text = $this->jubelio_sync_model->run();
		}
		catch (Throwable $e){
			return $this->json_error('Sinkron Jubelio gagal: '.$e->getMessage(), array(), 502);
		}
		$this->json_ok('Sinkron Jubelio selesai. '.$text, array('reload' => TRUE));
	}
}

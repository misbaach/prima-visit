<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Penugasan BA (penugasan-ba): BA yang bertugas di tiap toko → status aktif toko otomatis (Store_ba_model, migrasi 066).
 * Admin, Manager Retail & Team Leader (izin penugasan.ba; TL hanya toko & BA di kotanya). Impor Excel & unduh templat hanya
 * untuk pemegang wilayah.nasional karena menyentuh semua toko.
 *
 * @property Store_ba_model $store_ba_model
 * @property User_model     $user_model
 * @property Xlsx_reader    $xlsx_reader
 */
class Penugasan_ba extends MY_Controller {

	const PERM = 'penugasan.ba';

	public function index()
	{
		$this->require_perm(self::PERM);
		$this->load->model(array('store_ba_model', 'master_model'));
		$this->render('penugasan_ba/index', array(
			'stores'     => $this->store_ba_model->overview(),
			'bas'        => $this->user_model->bas(TRUE),
			'cities'     => array_column($this->master_model->cities(), 'nama_kota'),
			'can_import' => $this->can('wilayah.nasional'),
		), array('title' => 'Penugasan BA', 'active' => 'penugasan_ba'));
	}

	public function simpan()
	{
		$this->require_perm(self::PERM);
		$this->require_post();
		$this->load->model('store_ba_model');
		$ids   = $this->input->post('ba_ids');
		$added = $this->store_ba_model->assign((int) $this->input->post('store_id'), is_array($ids) ? $ids : array(), $this->user['id']);
		$this->json_ok('Penugasan BA disimpan.'.($added ? ' Kota tugas BA ditambahkan: '.implode('; ', $added).'.' : ''));
	}

	public function impor()
	{
		$this->require_perm(array(self::PERM));
		$this->require_perm('wilayah.nasional');
		$this->require_post();
		$file = isset($_FILES['berkas']['error']) && ! is_array($_FILES['berkas']['error']) ? $_FILES['berkas'] : NULL;
		if ( ! $file || $file['error'] !== UPLOAD_ERR_OK || ! preg_match('/\.xlsx$/i', (string) $file['name'])){
			return $this->json_error('Pilih berkas Excel (.xlsx).', array('berkas' => 'Pilih berkas Excel (.xlsx).'));
		}
		$this->load->library('xlsx_reader');
		$this->load->model('store_ba_model');
		$r = $this->store_ba_model->import($this->xlsx_reader->rows($file['tmp_name']), $this->user['id']);
		$this->json_ok('Impor selesai: '.$r['toko'].' toko diproses.', array('notice' => array('title' => 'Hasil impor penugasan BA',
			'html' => $this->load->view('penugasan_ba/_laporan', array('r' => $r), TRUE))));
	}

	/** Templat impor = semua toko + email BA yang sedang ditugaskan (diunduh, diubah, lalu diimpor lagi) */
	public function templat()
	{
		$this->require_perm(self::PERM);
		$this->require_perm('wilayah.nasional');
		$this->load->model('store_ba_model');
		$header = array_merge(array('No', Store_ba_model::COL_KODE, Store_ba_model::COL_NAMA, Store_ba_model::COL_KOTA, 'Status di Pabrik'),
			Store_ba_model::COL_BA, array('Catatan'));
		$this->xlsx('penugasan-ba-toko', $header, $this->store_ba_model->template_rows(), 'Penugasan BA');
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Pilih toko hari ini (BA; Team Leader tidak memilih — posisinya dari Kunjungan TL). Halaman ini terbuka otomatis saat pertama membuka aplikasi tiap hari
 * (Session_guard::require_today_store) dan lewat chip "Toko hari ini" di header untuk ganti toko di tengah hari.
 * @property Daily_store_model $daily_store_model
 * @property Visit_model       $visit_model
 */
class Toko_hari_ini extends MY_Controller {

	public function index()
	{
		if ( ! Daily_store_model::applies_to($this->user)) redirect('dashboard');
		$this->_remember_return(input_str($this->input->get('kembali')));
		$stores = $this->daily_store_model->stores_for($this->user);
		$today  = $this->daily_store_model->today($this->user['id']);
		$this->render('toko_hari_ini/index', array(
			'stores' => $stores, 'today_row' => $today, 'pilihan' => $today ? (int) $today['store_id'] : $this->_suggestion($stores),
			'lanjut' => (string) $this->session->userdata('after_today_store'),
		), array('title' => 'Toko Hari Ini', 'active' => 'toko_hari_ini', 'breadcrumbs' => FALSE));
	}

	public function pilih()
	{
		$this->require_post();
		if ( ! Daily_store_model::applies_to($this->user)) return $this->json_error('Pilihan toko hari ini hanya untuk Beauty Advisor.', array(), 403);
		$row  = $this->daily_store_model->choose($this->user, (int) $this->input->post('store_id'));
		$next = (string) $this->session->userdata('after_today_store');
		$this->session->unset_userdata('after_today_store');
		$this->json_ok('Toko hari ini: '.$row['nama_toko'].'. Selamat bertugas!', array('redirect' => site_url($next !== '' ? $next : 'dashboard')));
	}

	/** Halaman asal tautan "Ganti" (path internal saja, mis. logbook/tambah) — dibuka lagi setelah memilih */
	protected function _remember_return($path)
	{
		if (preg_match('#^[a-z][a-z0-9_/-]{0,80}$#', $path)) $this->session->set_userdata('after_today_store', $path);
	}

	/** Saran: toko yang terakhir dipilih, lalu (BA) toko LogBook terakhir; harus masih ada di daftar */
	protected function _suggestion(array $stores)
	{
		$id = $this->daily_store_model->last_id($this->user['id']);
		if ( ! $id && $this->is_role(Role::BA)){
			$this->load->model('visit_model');
			$id = $this->visit_model->last_store_id($this->user['id']);
		}
		return isset($stores[$id]) ? $id : 0;
	}
}

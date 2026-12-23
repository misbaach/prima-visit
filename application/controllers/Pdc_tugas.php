<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Tugas Hari Ini Primaderma Center (/pdc/tugas, migrasi 075): follow up jatuh tempo + tugas otomatis (ulang tahun 7 hari,
 * perlu perhatian 61–120 hari, lengkapi data) untuk seluruh tim PDC. Migrasi 088: aturan "N hari setelah belanja", sapa pelanggan
 * baru & hampir habis langsung menjadi follow up dari penjualan (dibuat juga saat halaman ini dibuka).
 * Tiap tugas: "Follow up" (modal pesan) atau
 * "Lewati" (tidak muncul lagi untuk kunci yang sama). Tiap bagian 5 teratas; ?bagian=<jenis> menampilkan semuanya.
 * Migrasi 081: bagian "Tester perlu tindakan" (izin pdc.tester) — tindakannya di halaman Tester.
 * Revisi UI 17 Des 2026: 3 teratas per bagian, "Lewati" tanpa memuat ulang + toast "Urungkan" (POST urungkan).
 *
 * @property Pdc_followup_model      $pdc_followup_model
 * @property Pdc_followup_auto_model $pdc_followup_auto_model
 * @property Pdc_task_model          $pdc_task_model
 * @property Pdc_skin_suggestion_model $pdc_skin_suggestion_model
 */
class Pdc_tugas extends MY_Controller {

	const PERM = 'pdc.serve';
	const DUE_LIMIT = 10;

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(self::PERM);
		$this->load->model(array('pdc_followup_model', 'pdc_followup_auto_model', 'pdc_task_model'));
		$this->load->helper('pdc');
	}

	public function index()
	{
		$this->pdc_followup_auto_model->generate();
		$groups = $this->pdc_task_model->groups();
		$only   = input_str($this->input->get('bagian'));
		$only   = isset($groups[$only]) ? $only : '';
		$tasks  = $this->_tasks($groups, $only);
		$data   = array('only' => $only, 'tasks' => $tasks, 'kulit' => $this->_skin($tasks),
			'due' => $only ? array() : $this->pdc_followup_model->due(self::DUE_LIMIT),
			'due_total' => $only ? 0 : $this->pdc_followup_model->due_count(), 'testers' => $only ? NULL : $this->_testers());
		$this->render('pdc/tugas', $data + $this->_form(), self::_page($only ? $groups[$only][0] : ''));
	}

	/** @return array grup => rows (3 teratas, atau semua untuk ?bagian=), total, group */
	protected function _tasks(array $groups, $only)
	{
		$tasks = array();
		foreach ($groups as $type => $g) {
			if ($only && $only !== $type) continue;
			$tasks[$type] = array('rows' => $this->pdc_task_model->of_type($type, $only ? NULL : Pdc_task_model::LIMIT),
				'total' => $this->pdc_task_model->count_type($type), 'group' => $g);
		}
		return $tasks;
	}

	/** Saran produk dari hasil cek kulit untuk pelanggan yang tampil (migrasi 092): customer_id => Pdc_skin_suggestion_model */
	protected function _skin(array $tasks)
	{
		$ids = array();
		foreach ($tasks as $type => $t) if ($type !== 'lengkapi') $ids = array_merge($ids, array_column($t['rows'], 'id'));
		$this->load->model('pdc_skin_suggestion_model');
		return $this->pdc_skin_suggestion_model->for_customers($ids);
	}

	/** Judul & jejak: satu bagian (?bagian=) berada di bawah Tugas Hari Ini, jadi punya tombol Kembali */
	protected static function _page($title)
	{
		$page = array('title' => 'Tugas Hari Ini', 'active' => 'pdc_tugas');
		if ($title === '') return $page;
		return array('title' => $title, 'breadcrumbs' => array('Tugas Hari Ini' => 'pdc/tugas', $title => NULL)) + $page;
	}

	/** @return array|NULL rows (5 teratas) & total tester perlu tindakan; NULL bila tanpa izin pdc.tester */
	protected function _testers()
	{
		if ( ! $this->can('pdc.tester')) return NULL;
		$this->load->model('pdc_tester_model');
		$f = array('status' => 'dipajang', 'chip' => 'due');   // perlu tindakan + belum dicek (revisi 23 Des 2026)
		return array('rows' => $this->pdc_tester_model->search($f, 0, Pdc_task_model::LIMIT),
			'total' => $this->pdc_tester_model->due_count());
	}

	/** Data modal follow up (template aktif & nama panggilan akun ini) */
	protected function _form()
	{
		return array('fu_templates' => $this->pdc_followup_model->templates(TRUE),
			'fu_ba' => Wa_message::panggilan($this->user['nama_lengkap']));
	}

	/** POST customer_id, jenis, kunci — hanya tugas yang sedang tampil */
	public function lewati()
	{
		$this->require_post();
		$p = $this->input->post(array('customer_id', 'jenis', 'kunci'));
		if ( ! $this->pdc_task_model->valid($p['jenis']) || ! $this->pdc_task_model->exists($p['jenis'], $p['customer_id'], $p['kunci'])) {
			return $this->json_error('Tugas ini sudah tidak ada. Muat ulang halaman.', array(), 409);
		}
		$this->pdc_task_model->skip($p['jenis'], $p['customer_id'], $p['kunci'], $this->user['id']);
		$this->json_ok('Tugas dilewati.');
	}

	/** POST customer_id, jenis, kunci — batalkan "Lewati" yang dilakukan akun ini (toast Urungkan) */
	public function urungkan()
	{
		$this->require_post();
		$p = $this->input->post(array('customer_id', 'jenis', 'kunci'));
		$m = $this->pdc_task_model;
		if ( ! $m->valid($p['jenis']) || ! $m->unskip($p['jenis'], $p['customer_id'], $p['kunci'], $this->user['id'])) {
			return $this->json_error('Tugas ini tidak bisa dikembalikan. Muat ulang halaman.', array(), 409);
		}
		$this->json_ok('Tugas dikembalikan.');
	}
}

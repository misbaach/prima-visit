<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Tugas Hari Ini Primaderma Center (/pdc/tugas, migrasi 075): follow up jatuh tempo + tugas otomatis (ulang tahun 7 hari,
 * sapa pelanggan baru, aturan "N hari setelah belanja" (migrasi 076), perlu perhatian 61–120 hari) untuk seluruh tim PDC.
 * Tiap tugas: "Follow up" (modal pesan) atau
 * "Lewati" (tidak muncul lagi untuk kunci yang sama). Tiap bagian 5 teratas; ?bagian=<jenis> menampilkan semuanya.
 * Migrasi 081: bagian "Tester perlu tindakan" (izin pdc.tester) — tindakannya di halaman Tester.
 *
 * @property Pdc_followup_model $pdc_followup_model
 * @property Pdc_task_model     $pdc_task_model
 */
class Pdc_tugas extends MY_Controller {

	const PERM = 'pdc.serve';
	const DUE_LIMIT = 10;

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(self::PERM);
		$this->load->model(array('pdc_followup_model', 'pdc_task_model'));
		$this->load->helper('pdc');
	}

	public function index()
	{
		$groups = $this->pdc_task_model->groups();
		$only   = input_str($this->input->get('bagian'));
		$only   = isset($groups[$only]) ? $only : '';
		$tasks  = array();
		foreach ($groups as $type => $g) {
			if ($only && $only !== $type) continue;
			$tasks[$type] = array('rows' => $this->pdc_task_model->of_type($type, $only ? NULL : Pdc_task_model::LIMIT),
				'total' => $this->pdc_task_model->count_type($type), 'group' => $g);
		}
		$due = $only ? array() : $this->pdc_followup_model->due(self::DUE_LIMIT);
		$this->render('pdc/tugas', array('only' => $only, 'tasks' => $tasks, 'due' => $due,
			'due_total' => $only ? 0 : $this->pdc_followup_model->due_count(),
			'testers' => $only ? NULL : $this->_testers()) + $this->_form(),
			array('title' => 'Tugas Hari Ini', 'active' => 'pdc_tugas'));
	}

	/** @return array|NULL rows (5 teratas) & total tester perlu tindakan; NULL bila tanpa izin pdc.tester */
	protected function _testers()
	{
		if ( ! $this->can('pdc.tester')) return NULL;
		$this->load->model('pdc_tester_model');
		$f = array('status' => 'dipajang', 'perlu' => TRUE);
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
		$this->json_ok('Tugas dilewati.', array('reload' => TRUE));
	}
}

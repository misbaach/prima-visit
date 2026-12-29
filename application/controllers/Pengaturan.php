<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Pengaturan aplikasi (Admin, izin akses.users). Sejak 24 Des 2026 (docs/keputusan/2026-12-24-sidebar.md) halaman utama berisi
 * kartu bagian Umum (Settings_hub) yang membuka tiga halaman:
 * - Email & SMTP: email tujuan surat permohonan (distributor bawaan untuk Produk Jual, pabrik / gudang untuk Tester & Sample),
 *   status SMTP & email uji
 * - Sinkron data pabrik: status terakhir tiap jenis + tombol sinkron
 * - Kode pabrik: kode karyawan & toko dari absensi/jadwal pabrik ditautkan ke akun & toko (Ufi_kode_model, migrasi 123)
 * - Kesehatan sistem: tugas harian, sinkron, backup, salinan Drive & galat aplikasi (System_health_model, 26 Des 2026)
 * Bagian Umum hanya di unit Retail: membuka /pengaturan dari Primaderma Center memindahkan unit aktif ke Retail.
 * @property Setting_model  $setting_model
 * @property Ufi_sync_model $ufi_sync_model
 * @property Ufi_kode_model $ufi_kode_model
 * @property Settings_hub   $settings_hub
 * @property System_health_model $system_health_model
 */
class Pengaturan extends MY_Controller {

	const PERM  = 'akses.users';
	const PAGES = array('email' => 'Email & SMTP', 'pabrik' => 'Sinkron data pabrik', 'kode' => 'Kode pabrik',
		'kesehatan' => 'Kesehatan sistem');

	public function index()
	{
		$this->require_perm(self::PERM);
		$this->load->library('settings_hub');
		$data = array('general' => $this->settings_hub->general());
		$this->render('pengaturan/index', $data, array('title' => 'Pengaturan', 'active' => 'pengaturan'));
	}

	public function email()
	{
		$this->require_perm(self::PERM);
		$this->load->model('setting_model');
		$this->load->library('request_letter');
		$this->_page('email', array('nilai' => $this->setting_model->all(), 'perubahan' => $this->setting_model->changes(),
			'smtp' => $this->request_letter->smtp_info()));
	}

	public function pabrik()
	{
		$this->require_perm(self::PERM);
		$this->load->model('ufi_sync_model');
		$this->_page('pabrik', array('pabrik' => $this->ufi_sync_model->last_runs()));
	}

	public function kode()
	{
		$this->require_perm(self::PERM);
		$this->load->model('ufi_kode_model');
		$data = array();
		foreach (array_keys(Ufi_kode_model::JENIS) as $jenis){
			$data[$jenis] = array('rows' => $this->ufi_kode_model->codes($jenis), 'options' => $this->ufi_kode_model->options($jenis));
		}
		$this->_page('kode', $data);
	}

	/** POST jenis, kode, target (kosong = lepas tautan) */
	public function simpan_kode()
	{
		$this->require_perm(self::PERM);
		$this->require_post();
		$this->load->model('ufi_kode_model');
		list($jenis, $kode, $target) = array(input_str($this->input->post('jenis')), input_str($this->input->post('kode')),
			(int) $this->input->post('target'));
		if ( ! isset(Ufi_kode_model::JENIS[$jenis]) || ! $this->ufi_kode_model->known($jenis, $kode)){
			return $this->json_error('Kode tidak dikenal.', array(), 404);
		}
		if ($target && ! isset($this->ufi_kode_model->options($jenis)[$target])){
			return $this->json_error('Pilihan tidak tersedia — muat ulang halaman.', array(), 422);
		}
		$changed = $this->ufi_kode_model->save($jenis, $kode, $target ?: NULL, $this->user['id']);
		$this->json_ok(($target ? 'Kode '.$kode.' ditautkan' : 'Tautan kode '.$kode.' dilepas').' · '.$changed.' catatan diperbarui.');
	}

	/** Tugas harian kini satu baris di Kesehatan sistem (26 Des 2026) — alamat lama dialihkan */
	public function harian()
	{
		redirect('pengaturan/kesehatan');
	}

	public function kesehatan()
	{
		$this->require_perm(self::PERM);
		$this->load->model('system_health_model');
		$checks = $this->system_health_model->checks();
		$this->_page('kesehatan', array('cek' => $checks, 'masalah' => count(System_health_model::problems($checks))));
	}

	/** Satu halaman bagian Umum: jejak & Kembali ke Pengaturan (Retail) */
	protected function _page($key, array $data)
	{
		$this->render('pengaturan/'.$key, $data, array('title' => self::PAGES[$key], 'active' => 'pengaturan',
			'breadcrumbs' => array('Pengaturan' => 'pengaturan', self::PAGES[$key] => NULL)));
	}

	/** Kirim email uji ke satu alamat — memastikan pengaturan SMTP (email.local.php) benar tanpa Terminal */
	public function tes_email()
	{
		$this->require_perm(self::PERM);
		$this->require_post();
		if ( ! $this->validate(array('email_uji' => array('Alamat tujuan', 'trim|required|valid_email|max_length[150]')))) return;
		$this->load->library('request_letter');
		$result = $this->request_letter->send_test(array(strtolower($this->input->post('email_uji'))));
		if ($result['status'] === 'Gagal') return $this->json_error($result['pesan'], array(), 502);
		$this->json_ok($result['status'] === 'Terkirim' ? $result['pesan'].' Cek kotak masuk (dan folder spam).' : $result['pesan']);
	}

	/** POST: jalankan semua sinkron data pabrik yang aktif sekarang juga (tanpa menunggu Cron per jam) */
	public function sinkron_pabrik()
	{
		$this->require_perm(self::PERM);
		$this->require_post();
		$this->load->model('ufi_sync_model');
		$done = array();
		foreach (Ufi_sync_model::active() as $jenis){
			$label = Ufi_sync_model::JENIS[$jenis];
			try{
				$done[] = $label.': '.$this->ufi_sync_model->run($jenis);
			}
			catch (Throwable $e){
				return $this->json_error($label.' gagal disinkronkan: '.$e->getMessage(), array(), 502);
			}
		}
		$this->json_ok('Sinkron selesai. '.implode(' ', $done), array('reload' => TRUE));
	}

	public function simpan()
	{
		$this->require_perm(self::PERM);
		$this->require_post();
		$this->load->model('setting_model');
		$this->setting_model->save_emails($this->input->post(Setting_model::KEYS), $this->user['id']);
		$this->json_ok('Pengaturan email disimpan.', array('reload' => TRUE));
	}
}

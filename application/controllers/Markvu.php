<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Markvu_report.php';
require_once APPPATH.'hooks/Security_headers.php';

/**
 * Analisis Kulit Mark-Vu Retail (menu Analisis Kulit, URL analisis-kulit — migrasi 102, docs/keputusan/2026-12-24-markvu-retail.md).
 * Alur: Pindai QR / unggah foto QR / tempel tautan → TABLET mengambil laporan dari API Mark-Vu (server cPanel tidak bisa membuka
 * port 8871 — Tahap 0) → pratinjau (server membaca & memeriksa kiriman, Markvu_report) → simpan (customer via nomor HP; tanpa
 * nomor = Belum terhubung). Halaman pindai saja yang boleh memakai kamera & membuka API Mark-Vu (header keamanan dilonggarkan
 * khusus halaman itu). Izin: markvu.scan (BA, TL, Admin), markvu.view (+ MR), markvu.delete (Admin).
 *
 * @property Markvu_model   $markvu_model
 * @property Customer_model $customer_model
 * @property Master_model   $master_model
 * @property Visit_model    $visit_model
 */
class Markvu extends MY_Controller {

	const BASE = 'analisis-kulit';
	const PAGE = array('title' => 'Analisis Kulit', 'active' => 'analisis_kulit');

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('markvu_model', 'customer_model'));
		$this->load->helper('markvu');
	}

	public function index()
	{
		$this->require_perm('markvu.view');
		$status = input_str($this->input->get('status'));
		$f      = array('q' => trim(input_str($this->input->get('q'))), 'status' => isset(Markvu_model::STATUSES[$status]) ? $status : '');
		$total  = $this->markvu_model->count($f, $this->_scope());
		$page   = $this->paginate($total, Markvu_model::PER_PAGE);
		$rows   = $this->markvu_model->search($f, $this->_scope(), $page['offset']);
		$flags  = array('can_scan' => $this->can('markvu.scan'), 'can_archive' => $this->can('analisis_kulit.view_all'));
		$this->render('markvu/index', compact('rows', 'f', 'total') + $page + $flags, self::PAGE);
	}

	/** Halaman Pindai QR: kamera & koneksi ke API Mark-Vu hanya diizinkan di sini */
	public function pindai()
	{
		$this->require_perm('markvu.scan');
		$this->_allow_scanner();
		$data = array('stores' => $this->_stores(), 'store' => $this->_default_store(), 'gender' => Customer_model::GENDERS,
			'vendor' => base_url('assets/vendor/'));
		$crumbs = array('breadcrumbs' => array('Analisis Kulit' => self::BASE, 'Pindai QR' => NULL));
		$this->render('markvu/pindai', $data, array('title' => 'Pindai QR Mark-Vu') + $crumbs + self::PAGE);
	}

	/** POST tautan + jawaban API (dari tablet) → ringkasan, profil dari alat, customer yang cocok, QR yang sudah disimpan */
	public function pratinjau()
	{
		$this->require_perm('markvu.scan');
		$this->require_post();
		list($link, $report) = $this->_report();
		$hp   = normalize_hp($report['profil']['no_hp']);
		$c    = strlen($hp) >= 10 ? $this->customer_model->basic($hp) : NULL;
		$done = $this->markvu_model->id_of($link['cfxh']);
		$html = $this->load->view('markvu/_hasil', array('d' => $report), TRUE);
		$this->json_ok('Laporan terbaca.', array('profil' => array('no_hp' => $hp) + $report['profil'], 'customer' => $c,
			'sudah' => $done ? site_url(self::BASE.'/lihat/'.$done) : NULL, 'html' => $html));
	}

	/** Nomor HP diketik ulang di form pratinjau → customer lama (atau NULL) */
	public function cari_customer()
	{
		$this->require_perm('markvu.scan');
		$hp = normalize_hp($this->input->get('hp'));
		$this->json(array('ok' => TRUE, 'customer' => strlen($hp) >= 10 ? $this->customer_model->basic($hp) : NULL));
	}

	public function simpan()
	{
		$this->require_perm('markvu.scan');
		$this->require_post();
		if ( ! $this->validate($this->_rules())) return;
		list($link, $report) = $this->_report();
		$id = $this->markvu_model->create($this->_entry($link, $report));
		$this->json_ok('Hasil analisis kulit tersimpan.', array('redirect' => site_url(self::BASE.'/lihat/'.$id)));
	}

	public function lihat($id = 0)
	{
		$this->require_perm('markvu.view');
		$m = $this->markvu_model->find($id, $this->_scope());
		if ( ! $m) return $this->_not_found();
		$nama = $m['customer_id'] ? $m['nama_customer'] : $m['nama'];
		$data = array('m' => $m, 'can_delete' => $this->can('markvu.delete'), 'can_customer' => $this->can('customer.view'));
		$page = array('title' => 'Analisis Kulit '.$nama, 'breadcrumbs' => array('Analisis Kulit' => self::BASE, $nama => NULL));
		$this->render('markvu/lihat', $data, $page + self::PAGE);
	}

	/** Hapus satu hasil (Admin); customer tetap */
	public function hapus($id = 0)
	{
		$this->require_perm('markvu.delete');
		$this->require_post();
		if ( ! $this->markvu_model->delete($id)) return $this->json_error('Hasil tidak ditemukan — mungkin sudah dihapus.', array(), 404);
		$this->json_ok('Hasil analisis kulit dihapus.', array('redirect' => site_url(self::BASE)));
	}

	/* ---------- bantuan ---------- */

	/** NULL = sesuai wilayah akun; BA = toko penugasannya + simpanannya sendiri */
	protected function _scope()
	{
		return $this->is_role(Role::BA) ? array('ba' => (int) $this->user['id']) : NULL;
	}

	/** @return array id => toko aktif yang boleh dipilih: BA toko penugasannya, TL wilayahnya, Admin semua */
	protected function _stores()
	{
		$this->load->model(array('visit_model', 'master_model'));
		$stores = $this->is_role(Role::BA) ? $this->visit_model->ba_stores($this->user) : $this->master_model->visitable_stores();
		return array_filter($stores, function ($s) { return (int) $s['status_aktif'] === 1; });
	}

	/** Toko hari ini BA (atau ?toko=); selain BA belum dipilih */
	protected function _default_store()
	{
		if ( ! $this->is_role(Role::BA)) return NULL;
		return $this->visit_model->store_choice($this->user, $this->input->get('toko'))['store'];
	}

	/** Kamera untuk situs ini & koneksi ke API Mark-Vu — hanya halaman pindai; halaman lain tetap memakai header ketat */
	protected function _allow_scanner()
	{
		$api  = 'https://'.Markvu_report::HOST.':'.parse_url(Markvu_report::API, PHP_URL_PORT);
		$swap = array('Permissions-Policy:' => array('camera=()', 'camera=(self)'),
			'Content-Security-Policy:' => array("connect-src 'self'", "connect-src 'self' $api"));
		foreach (PF_SECURITY_HEADERS as $line){
			foreach ($swap as $name => $s){
				if (strpos($line, $name) === 0) $this->output->set_header(str_replace($s[0], $s[1], $line), TRUE);
			}
		}
	}

	/** @return array [link, report] dari POST tautan, laporan, pengukuran; Domain_exception bila tidak sah */
	protected function _report()
	{
		$link = Markvu_report::parse_link($this->input->post('tautan'));
		if ( ! $link) throw new Domain_exception('Ini bukan QR laporan Mark-Vu. Pindai QR yang muncul di layar alat setelah cek kulit.');
		$report = Markvu_report::normalize($link, (string) $this->input->post('laporan'), (string) $this->input->post('pengukuran'));
		return array($link, $report);
	}

	protected function _entry(array $link, array $report)
	{
		$hp = normalize_hp($this->input->post('no_hp'));
		$customer = $hp === '' ? NULL : array('no_hp' => $hp, 'nama_customer' => $this->input->post('nama'),
			'gender' => $this->input->post('gender'), 'tanggal_lahir' => $this->input->post('tanggal_lahir') ?: NULL);
		return array('link' => $link, 'report' => $report, 'store' => $this->_chosen_store(), 'user_id' => (int) $this->user['id'],
			'nama' => $this->input->post('nama'), 'customer' => $customer, 'lihat_url' => site_url(self::BASE.'/lihat/'));
	}

	protected function _chosen_store()
	{
		$stores = $this->_stores();
		$id     = (int) $this->input->post('store_id');
		$msg    = 'Pilih toko tempat cek kulit.';
		if ( ! isset($stores[$id])) throw new Domain_exception($msg, array('store_id' => $msg));
		return $stores[$id];
	}

	protected function _rules()
	{
		$this->load->library('field_rules');
		$rules = array(
			'nama'          => array('Nama customer', 'trim|required|max_length[150]'),
			'gender'        => array('Gender', 'required|in_list['.implode(',', Customer_model::GENDERS).']'),
			'tanggal_lahir' => array('Tanggal lahir', array($this->field_rules->rule('valid_birth_date'))),
			'persetujuan'   => array('Persetujuan customer', 'callback__consent'),
		);
		// nomor HP boleh kosong (Belum terhubung); aturan callable tetap dijalankan CI walau kosong → hanya bila diisi
		if (trim((string) $this->input->post('no_hp')) !== ''){
			$rules['no_hp'] = array('Nomor HP', array('trim', $this->field_rules->rule('valid_phone')));
		}
		return $rules;
	}

	public function _consent($value)
	{
		if ($value === '1') return TRUE;
		$this->form_validation->set_message('_consent', 'Customer harus menyetujui penyimpanan hasil analisis kulitnya.');
		return FALSE;
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Markvu_full_report.php';
require_once APPPATH.'hooks/Security_headers.php';

/**
 * Analisis Kulit Mark-Vu Retail (menu Analisis Kulit, URL analisis-kulit — migrasi 102, docs/keputusan/2026-12-24-markvu-retail.md).
 * Alur: Pindai QR / unggah foto QR / tempel tautan → TABLET mengambil laporan dari API Mark-Vu (server cPanel tidak bisa membuka
 * port 8871 — Tahap 0) → pratinjau (server membaca & memeriksa kiriman, Markvu_report) → simpan (customer via nomor HP; tanpa
 * nomor = Belum terhubung). Halaman pindai saja yang boleh memakai kamera & membuka API Mark-Vu (header keamanan dilonggarkan
 * khusus halaman itu). Izin: markvu.scan (BA, TL, Admin), markvu.view (+ MR), markvu.delete (Admin).
 * Tahap 1B: hasil yang sudah terhubung ke customer terbuka bagi semua pemegang customer.view (Retail & PDC, lewat tab profil);
 * hasil Belum terhubung bisa dihubungkan (markvu.scan, dalam cakupannya).
 * Tahap 2A: foto laporan diunduh SERVER (Markvu_photo_model) saat halaman hasil dibuka (POST unduh_foto) & lewat cron harian.
 * Tahap 2B (migrasi 104): laporan tidak bisa diambil tablet → simpan tautan saja (simpan_tautan, status Menunggu data);
 * "Ambil ulang" (pindai?ulang=<id>) membaca laporannya lagi & melengkapi baris yang sama (toko & BA asal tetap).
 * Tahap 3A (migrasi 106): tablet juga mengambil laporan lengkap 3 sisi wajah (POST lengkap → Markvu_full_report); hasil lama
 * dilengkapi lewat "Lengkapi laporan" (pindai?lengkapi=<id> → POST lengkapi/<id>).
 *
 * @property Markvu_model   $markvu_model
 * @property Markvu_photo_model $markvu_photo_model
 * @property Customer_model $customer_model
 * @property Master_model   $master_model
 * @property Visit_model    $visit_model
 */
class Markvu extends MY_Controller {

	const BASE = 'analisis-kulit';
	const PAGE = array('title' => 'Analisis Kulit', 'active' => 'analisis_kulit');

	/** Unduh foto bisa lama (server foto vendor): kunci session dilepas agar halaman lain tetap bisa dibuka */
	protected $read_only_session = array('unduh_foto');

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('markvu_model', 'markvu_photo_model', 'customer_model'));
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

	/**
	 * Halaman Pindai QR: kamera & koneksi ke API Mark-Vu hanya diizinkan di sini. ?ulang=<id> = Ambil ulang hasil Menunggu data;
	 * ?lengkapi=<id> = Lengkapi laporan hasil lama (Tahap 3A)
	 */
	public function pindai()
	{
		$this->require_perm('markvu.scan');
		$ulang = $this->_wanted('ulang');
		$lengkapi = $this->_wanted('lengkapi');
		if ($ulang === FALSE || $lengkapi === FALSE) return $this->_not_found();
		$this->_allow_scanner();
		$data = array('stores' => $this->_stores(), 'store' => $this->_default_store(), 'gender' => Customer_model::GENDERS,
			'vendor' => base_url('assets/vendor/'), 'ulang' => $ulang, 'lengkapi' => $lengkapi);
		$crumb = $ulang ? 'Ambil ulang' : ($lengkapi ? 'Lengkapi laporan' : 'Pindai QR');
		$crumbs = array('breadcrumbs' => array('Analisis Kulit' => self::BASE, $crumb => NULL));
		$this->render('markvu/pindai', $data, array('title' => 'Pindai QR Mark-Vu') + $crumbs + self::PAGE);
	}

	/** @return array|NULL|FALSE hasil untuk ?ulang= / ?lengkapi= (NULL = tidak diminta, FALSE = tidak ada dalam cakupan) */
	protected function _wanted($key)
	{
		$id = $this->input->get($key);
		if ($id === NULL) return NULL;
		$m = $key === 'ulang' ? $this->_pending($id) : $this->_incomplete($id);
		return $m ?: FALSE;
	}

	/** POST tautan + jawaban API (dari tablet) → ringkasan, profil dari alat, customer yang cocok, QR yang sudah disimpan */
	public function pratinjau()
	{
		$this->require_perm('markvu.scan');
		$this->require_post();
		list($link, $report) = $this->_report();
		$hp   = normalize_hp($report['profil']['no_hp']);
		$c    = strlen($hp) >= 10 ? $this->customer_model->basic($hp) : NULL;
		$html = $this->load->view('markvu/_hasil', array('d' => $report), TRUE);
		$full = isset($report['lengkap']) ? Markvu_full_report::summary($report['lengkap']) : NULL;
		$this->json_ok('Laporan terbaca.', array('profil' => array('no_hp' => $hp) + $report['profil'], 'customer' => $c,
			'html' => $html, 'lengkap' => $full) + $this->_saved(Markvu_model::cfxh_of(compact('link', 'report'))));
	}

	/**
	 * QR (atau sisi lain sesi yang sama) yang sudah tersimpan: lengkap → sudah (tautan hasil); Menunggu data (selain yang sedang
	 * diambil ulang) → menunggu
	 */
	protected function _saved(array $cfxh)
	{
		$saved = $this->markvu_model->saved($cfxh, (int) $this->input->post('ulang'));
		$pending = $saved && $saved['status'] === Markvu_model::PENDING;
		return array('sudah' => $saved && ! $pending ? site_url(self::BASE.'/lihat/'.$saved['id']) : NULL,
			'menunggu' => $saved && $pending ? site_url(self::BASE.'/pindai?ulang='.$saved['id']) : NULL);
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
		$ulang = $this->input->post('ulang') ? $this->_pending($this->input->post('ulang')) : NULL;
		if ($this->input->post('ulang') && ! $ulang) return $this->json_error('Hasil yang diambil ulang tidak ditemukan.', array(), 404);
		if ($ulang && $ulang['cfxh'] !== $link['cfxh']) throw new Domain_exception('QR ini bukan milik hasil yang sedang diambil ulang.');
		$id = $ulang ? $this->markvu_model->complete($ulang['id'], $this->_entry($link, $report, NULL))
			: $this->markvu_model->create($this->_entry($link, $report, $this->_chosen_store()));
		$this->json_ok('Hasil analisis kulit tersimpan.', array('redirect' => site_url(self::BASE.'/lihat/'.$id)));
	}

	/** Laporan tidak bisa diambil tablet → tautan saja disimpan (Menunggu data), diambil ulang nanti */
	public function simpan_tautan()
	{
		$this->require_perm('markvu.scan');
		$this->require_post();
		$rules = array('nama' => array('Nama customer', 'trim|required|max_length[150]'),
			'persetujuan' => array('Persetujuan customer', 'callback__consent'));
		if ( ! $this->validate($rules)) return;
		$link = Markvu_report::parse_link($this->input->post('tautan'));
		if ( ! $link) throw new Domain_exception('Ini bukan QR laporan Mark-Vu. Pindai QR yang muncul di layar alat setelah cek kulit.');
		$id = $this->markvu_model->create_pending(array('link' => $link, 'store' => $this->_chosen_store(),
			'user_id' => (int) $this->user['id'], 'nama' => $this->input->post('nama'), 'lihat_url' => site_url(self::BASE.'/lihat/')));
		$this->json_ok('Tautan tersimpan — hasil menunggu data dari Mark-Vu.', array('redirect' => site_url(self::BASE.'/lihat/'.$id)));
	}

	/** Lengkapi laporan hasil lama (Tahap 3A): data 3 sisi dari tablet ditambahkan ke hasil yang sama (QR harus sama) */
	public function lengkapi($id = 0)
	{
		$this->require_perm('markvu.scan');
		$this->require_post();
		$m = $this->_incomplete($id);
		if ( ! $m) return $this->json_error('Hasil tidak ditemukan atau laporannya sudah lengkap.', array(), 404);
		list($link, $report) = $this->_report();
		if ($link['cfxh'] !== $m['cfxh']) throw new Domain_exception('QR ini bukan milik hasil yang sedang dilengkapi.');
		if (empty($report['lengkap'])) throw new Domain_exception('Data 3 sisi wajah belum terbaca dari Mark-Vu. Coba lagi.');
		$this->markvu_model->attach_full($m['id'], $report['lengkap'], site_url(self::BASE.'/lihat/'));
		$this->json_ok('Laporan lengkap tersimpan.', array('redirect' => site_url(self::BASE.'/lihat/'.$m['id'])));
	}

	/** Satu hasil: lewat modul (markvu.view, cakupannya) atau lewat profil customer (hasil terhubung, customer.view) */
	public function lihat($id = 0)
	{
		list($m, $module) = $this->_viewable($id);
		if ( ! $m) return $this->_not_found();
		$nama = $m['customer_id'] ? $m['nama_customer'] : $m['nama'];
		$pending = $m['status'] === Markvu_model::PENDING;
		$data = array('m' => $m, 'can_delete' => $this->can('markvu.delete'), 'can_customer' => $this->can('customer.view'),
			'can_link' => ! $pending && ! $m['customer_id'] && $this->can('markvu.scan'), 'pending' => $pending,
			'can_retry' => $pending && $module && $this->can('markvu.scan'), 'gender' => Customer_model::GENDERS,
			'can_complete' => ! $pending && ! $m['lengkap_pada'] && $module && $this->can('markvu.scan'));
		$data += $this->_photos($m['id']);
		$this->render('markvu/lihat', $data, array('title' => 'Analisis Kulit '.$nama) + $this->_crumbs($m, $nama, $module));
	}

	/** Server mengunduh foto yang belum ada, bertahap (dipanggil halaman hasil, diulang selama masih ada yang terunduh) */
	public function unduh_foto($id = 0)
	{
		$this->require_post();
		list($m) = $this->_viewable($id);
		if ( ! $m) return $this->_not_found();
		set_time_limit(180);
		$done = $this->markvu_photo_model->download($m['id'], Markvu_photo_model::PAGE_BATCH);
		$data = $this->_photos($m['id']) + array('m' => $m);
		$this->json_ok('Foto diperbarui.', array('pending' => $data['photo_pending'], 'terunduh' => $done['ok'],
			'html' => $this->load->view('markvu/_foto', $data, TRUE)));
	}

	/**
	 * Lewat modul (markvu.view, cakupannya) atau lewat profil customer (hasil terhubung, customer.view).
	 * @return array [hasil | NULL, TRUE bila lewat modul]
	 */
	protected function _viewable($id)
	{
		$module = $this->can('markvu.view');
		$m = $module ? $this->markvu_model->find($id, $this->_scope()) : NULL;
		if ( ! $m && $this->can('customer.view')) return array($this->markvu_model->find_linked($id), FALSE);
		return array($m, $module);
	}

	protected function _photos($check_id)
	{
		$this->load->helper('analisis_kulit');
		return array('photos' => $this->markvu_photo_model->for_check($check_id),
			'photo_pending' => $this->markvu_photo_model->has_pending($check_id));
	}

	/** Dari modul: Analisis Kulit › nama; dari profil (tanpa menu modul): Data Customer › nama › Mark-Vu */
	protected function _crumbs(array $m, $nama, $module)
	{
		if ($module) return array('breadcrumbs' => array('Analisis Kulit' => self::BASE, $nama => NULL)) + self::PAGE;
		$profile = 'customer/lihat/'.(int) $m['customer_id'];
		return array('active' => 'customer', 'breadcrumbs' => array('Data Customer' => 'customer', $nama => $profile.'?tab=analisis',
			'Mark-Vu '.tanggal_indo($m['tanggal_pemeriksaan'], 'short') => NULL));
	}

	/** Hubungkan hasil Belum terhubung ke customer (nomor HP lama → customer itu; nomor baru → customer baru) */
	public function hubungkan($id = 0)
	{
		$this->require_perm('markvu.scan');
		$this->require_post();
		if ( ! $this->markvu_model->find($id, $this->_scope())) return $this->_not_found();
		if ( ! $this->validate($this->_link_rules())) return;
		$this->markvu_model->link($id, $this->_customer_input(normalize_hp($this->input->post('no_hp'))));
		$this->json_ok('Hasil terhubung ke Data Customer.', array('redirect' => site_url(self::BASE.'/lihat/'.(int) $id)));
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

	/** Hasil Menunggu data dalam cakupan akun (Ambil ulang). @return array|NULL */
	protected function _pending($id)
	{
		$m = ctype_digit((string) $id) ? $this->markvu_model->find($id, $this->_scope()) : NULL;
		return $m && $m['status'] === Markvu_model::PENDING ? $m : NULL;
	}

	/** Hasil lengkap dalam cakupan akun yang belum punya laporan 3 sisi (Lengkapi laporan, Tahap 3A). @return array|NULL */
	protected function _incomplete($id)
	{
		$m = ctype_digit((string) $id) ? $this->markvu_model->find($id, $this->_scope()) : NULL;
		return $m && $m['status'] === Markvu_model::DONE && ! $m['lengkap_pada'] ? $m : NULL;
	}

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

	/**
	 * @return array [link, report] dari POST tautan, laporan, pengukuran (+ lengkap: laporan 3 sisi → report['lengkap'], bila
	 *               tablet berhasil mengambilnya); Domain_exception bila tidak sah
	 */
	protected function _report()
	{
		$link = Markvu_report::parse_link($this->input->post('tautan'));
		if ( ! $link) throw new Domain_exception('Ini bukan QR laporan Mark-Vu. Pindai QR yang muncul di layar alat setelah cek kulit.');
		$measure = (string) $this->input->post('pengukuran');
		$report = Markvu_report::normalize($link, (string) $this->input->post('laporan'), $measure);
		$full = (string) $this->input->post('lengkap');
		if ($full !== '') $report['lengkap'] = Markvu_full_report::read($link, $measure, $full);
		return array($link, $report);
	}

	/** @param array|NULL $store toko pilihan; NULL saat Ambil ulang (toko & BA tetap dari saat tautan disimpan) */
	protected function _entry(array $link, array $report, $store)
	{
		$hp = normalize_hp($this->input->post('no_hp'));
		$customer = $hp === '' ? NULL : $this->_customer_input($hp);
		return array('link' => $link, 'report' => $report, 'store' => $store, 'user_id' => (int) $this->user['id'],
			'nama' => $this->input->post('nama'), 'customer' => $customer, 'lihat_url' => site_url(self::BASE.'/lihat/'));
	}

	protected function _customer_input($hp)
	{
		return array('no_hp' => $hp, 'nama_customer' => $this->input->post('nama'), 'gender' => $this->input->post('gender'),
			'tanggal_lahir' => $this->input->post('tanggal_lahir') ?: NULL);
	}

	protected function _chosen_store()
	{
		$stores = $this->_stores();
		$id     = (int) $this->input->post('store_id');
		$msg    = 'Pilih toko tempat cek kulit.';
		if ( ! isset($stores[$id])) throw new Domain_exception($msg, array('store_id' => $msg));
		return $stores[$id];
	}

	/** Simpan: data customer + persetujuan; nomor HP boleh kosong (Belum terhubung) */
	protected function _rules()
	{
		$rules = $this->_customer_rules() + array('persetujuan' => array('Persetujuan customer', 'callback__consent'));
		// aturan callable tetap dijalankan CI walau kosong → nomor HP hanya diperiksa bila diisi
		if (trim((string) $this->input->post('no_hp')) !== ''){
			$rules['no_hp'] = array('Nomor HP', array('trim', $this->field_rules->rule('valid_phone')));
		}
		return $rules;
	}

	/** Hubungkan: nomor HP wajib (persetujuan sudah dicatat saat simpan) */
	protected function _link_rules()
	{
		$rules = $this->_customer_rules();
		return $rules + array('no_hp' => array('Nomor HP', array('trim', 'required', $this->field_rules->rule('valid_phone'))));
	}

	protected function _customer_rules()
	{
		$this->load->library('field_rules');
		return array(
			'nama'          => array('Nama customer', 'trim|required|max_length[150]'),
			'gender'        => array('Gender', 'required|in_list['.implode(',', Customer_model::GENDERS).']'),
			'tanggal_lahir' => array('Tanggal lahir', array($this->field_rules->rule('valid_birth_date'))),
		);
	}

	public function _consent($value)
	{
		if ($value === '1') return TRUE;
		$this->form_validation->set_message('_consent', 'Customer harus menyetujui penyimpanan hasil analisis kulitnya.');
		return FALSE;
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'core/Domain_exception.php';
require_once APPPATH.'core/Role.php';
require_once APPPATH.'core/Region_scope.php';
require_once APPPATH.'core/Work_unit.php';

/**
 * @property User_model         $user_model
 * @property Permission_model   $permission_model
 * @property Tl_visit_model     $tl_visit_model
 * @property Logbook_model      $logbook_model
 * @property Stock_model        $stock_model
 * @property Session_guard      $session_guard
 * @property Field_rules        $field_rules
 * @property Exporter           $exporter
 * @property Layout             $layout
 * @property CI_Form_validation $form_validation
 */
class MY_Controller extends CI_Controller {

	/** Akun pantau saja (PE, migrasi 120): semua permintaan selain GET ditolak, kecuali aksi di $watch_writes */
	const WATCH_PERM = 'akses.pantau';

	/** @var array */
	protected $user;

	/** @var string[] */
	protected $perms = array();

	/** @var array|NULL */
	protected $region;

	/** @var int[]|NULL */
	protected $region_ids;

	/**
	 * Aksi yang hanya MEMBACA session (mis. menyajikan gambar): kunci file session dilepas segera setelah dibaca,
	 * agar banyak permintaan paralel dari satu pengguna (22 foto di satu halaman) tidak antre satu per satu.
	 * Perubahan session di aksi ini tidak tersimpan — jangan pakai untuk aksi yang menulis session/flashdata.
	 * @var string[]
	 */
	protected $read_only_session = array();

	/** @var string[] aksi yang menulis tapi tetap boleh bagi akun pantau saja (WATCH_PERM) */
	protected $watch_writes = array();

	/** @var string|NULL diisi reject_repeat() */
	protected $repeat_key = NULL;

	public function __construct()
	{
		parent::__construct();
		if (in_array($this->router->fetch_method(), $this->read_only_session, TRUE)) session_write_close();
		$this->load->model(array('user_model', 'permission_model'));
		$this->load->library('session_guard');   // login, versi sesi, wajib ganti sandi, toko hari ini
		$this->user = $this->session_guard->user();
		if ( ! $this->user) $this->_reject_guest();
		$this->session_guard->enforce_password_change($this->user);
		$this->perms = $this->permission_model->effective($this->user);
		$this->_reject_watch_write();
		$this->_apply_region_scope();
		$this->session_guard->require_today_store($this->user, $this->read_only_session);
	}

	public function _remap($method, array $params = array())
	{
		if ( ! $this->_is_action($method)){
			return $this->_not_found();
		}
		try{
			call_user_func_array(array($this, $method), $params);
		}
		catch (Domain_exception $e){
			$this->json(array('ok' => FALSE, 'message' => $e->getMessage(), 'errors' => $e->errors) + $e->data, $e->status);
		}
	}

	protected function _is_action($method)
	{
		if ($method === '' || $method[0] === '_' || method_exists('CI_Controller', $method) || ! method_exists($this, $method)){
			return FALSE;
		}
		$r = new ReflectionMethod($this, $method);
		return $r->isPublic() && ! $r->isStatic();   // public static = fungsi bantu (mis. baris Excel), bukan alamat halaman
	}

	/** Halaman 404 penuh tanpa sidebar (JSON untuk AJAX) — sama untuk "tidak ada" dan "di luar jangkauan" */
	protected function _not_found()
	{
		$this->load->helper('error_page');
		pf_error_page_exit(404);
	}

	/** Tamu / sesi tidak berlaku (Session_guard::user() = NULL): ke halaman login, atau 401 JSON. Boleh ditimpa controller. */
	protected function _reject_guest()
	{
		$this->session->unset_userdata(array('user_id', 'sesi_versi'));
		$this->_exit_if_ajax(array('ok' => FALSE, 'message' => 'Sesi berakhir. Silakan masuk kembali.'), 401);
		if ($this->input->get_request_header('Sec-Fetch-Dest', TRUE) === 'image'){   // <img>: 401 polos, bukan dialihkan ke halaman login
			set_status_header(401);
			exit;
		}
		if ($this->input->method() === 'get') $this->session->set_userdata('redirect_after_login', $this->session_guard->current_path());
		redirect('login');
	}

	protected function _reject_watch_write()
	{
		if ( ! $this->can(self::WATCH_PERM) || $this->input->method() === 'get') return;
		if (in_array($this->router->fetch_method(), $this->watch_writes, TRUE)) return;
		$this->_json_exit(array('ok' => FALSE, 'message' => 'Akun pantau hanya bisa melihat — perubahan tidak disimpan.'), 403);
	}

	/**
	 * Wilayah akun (Region_scope) dipasang ke MY_Model::$wilayah. Halaman pantau BA (LogBook, Performa, Target, Follow up) memakai
	 * wilayah yang sama — Manager Retail nasional (keputusan 24 Des 2026, docs/keputusan/2026-12-24-mr-pantau-nasional.md).
	 */
	protected function _apply_region_scope()
	{
		$this->region_ids = Region_scope::city_ids($this->user, $this->perms);
		MY_Model::set_wilayah($this->region_ids);
		$this->region = Region_scope::info($this->user, MY_Model::wilayah());
	}

	protected function _within_ba_scope(callable $work)
	{
		return MY_Model::within($this->_ba_city_ids(), $work);
	}

	/** @return int[]|NULL kota BA di ringkasan Dashboard (Manager Retail: kota tanpa TL di wilayahnya) */
	protected function _ba_city_ids()
	{
		if ( ! Region_scope::watches_cities_without_tl($this->user)) return $this->region_ids;
		return $this->user_model->cities_without_team_leader($this->region_ids);
	}

	protected function can($perm)
	{
		return in_array($perm, $this->perms, TRUE);
	}

	protected function can_any(array $perms)
	{
		return (bool) array_intersect($perms, $this->perms);
	}

	/** @return string[] unit kerja akun ini (Work_unit: Retail / Primaderma Center) */
	protected function units()
	{
		return Work_unit::available($this->user, $this->perms);
	}

	protected function is_role($role)
	{
		return $this->user['role'] === $role;
	}

	protected function require_perm($perms)
	{
		if ($this->can_any((array) $perms)){
			return;
		}
		$denied = array('ok' => FALSE, 'message' => 'Anda tidak memiliki izin untuk tindakan ini.');
		if ($this->input->method() === 'post') $this->_json_exit($denied, 403);
		$this->_exit_if_ajax($denied, 403);
		$this->load->helper('error_page');
		pf_error_page_exit(403, array('detail' => 'Anda masuk sebagai '.$this->user['nama_lengkap'].' ('.$this->user['role_label'].').'));
	}

	protected function require_post()
	{
		if ($this->input->method() !== 'post'){
			$this->_json_exit(array('ok' => FALSE, 'message' => 'Metode tidak diizinkan.'), 405);
		}
	}

	/**
	 * Ketuk ulang saat sinyal lambat: kiriman yang sama persis ≤ 10 detik setelah berhasil tersimpan ditolak (json_ok mencatatnya).
	 * Sesi file berkunci, jadi dua kiriman bersamaan dari satu sesi diproses berurutan dan yang kedua melihat catatan ini.
	 */
	protected function reject_repeat()
	{
		$files = array_map(function ($f) { return array($f['name'], $f['size']); }, $_FILES);
		$key   = md5($this->uri->uri_string().serialize($this->input->post()).serialize($files));
		$last = $this->session->userdata('kirim_terakhir');
		if ($last && $last[0] === $key && time() - $last[1] < 10){
			$this->_json_exit(array('ok' => FALSE, 'message' => 'Data yang sama baru saja tersimpan.'), 409);
		}
		$this->repeat_key = $key;
	}

	/**
	 * @param array $rules
	 */
	protected function validate(array $rules, array $data = NULL)
	{
		$this->load->library('form_validation');
		$this->form_validation->reset_validation()->set_data($data ?: $this->input->post());
		foreach ($rules as $field => $rule){
			$this->form_validation->set_rules($field, $rule[0], $rule[1]);
		}
		if ($this->form_validation->run()){
			return TRUE;
		}
		$this->json_error('Periksa kembali isian yang ditandai.', $this->form_validation->error_array());
		return FALSE;
	}

	/**
	 * @return array page_no, pages, offset, per_page (untuk partials/pagination)
	 */
	protected function paginate($total, $per_page)
	{
		$pages = max(1, (int) ceil($total / $per_page));
		$page  = min($pages, max(1, (int) $this->input->get('page')));
		return array('page_no' => $page, 'pages' => $pages, 'offset' => ($page - 1) * $per_page, 'per_page' => $per_page);
	}

	protected function _for_field($field, callable $action)
	{
		try{
			return $action();
		}
		catch (Domain_exception $e){
			throw new Domain_exception($e->getMessage(), $e->errors ?: array($field => $e->getMessage()), $e->data, $e->status);
		}
	}

	protected function date_param($name, $default)
	{
		$value = input_str($this->input->get($name));
		return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) ? $value : $default;
	}

	/** @return string bulan Y-m dari GET $name bila termasuk $months bulan terakhir; selain itu bulan ini */
	protected function month_param($name, $months)
	{
		$value  = input_str($this->input->get($name));
		$oldest = date('Y-m', strtotime('first day of -'.((int) $months - 1).' months'));
		return preg_match('/^\d{4}-\d{2}$/', $value) && $value <= date('Y-m') && $value >= $oldest ? $value : date('Y-m');
	}

	/** @return string[] $months bulan terakhir (Y-m), terbaru dulu — pilihan filter bulan */
	protected static function month_options($months)
	{
		$out = array();
		for ($i = 0; $i < $months; $i++) $out[] = date('Y-m', strtotime('first day of -'.$i.' months'));
		return $out;
	}

	protected function json(array $data, $status = 200)
	{
		$this->output->set_status_header($status)
			->set_content_type('application/json', 'utf-8')
			->set_output(json_encode($data));
	}

	protected function json_ok($message, array $extra = array())
	{
		if ($this->repeat_key) $this->session->set_userdata('kirim_terakhir', array($this->repeat_key, time()));
		$this->json(array_merge(array('ok' => TRUE, 'message' => $message), $extra));
	}

	protected function json_error($message, array $errors = array(), $status = 422)
	{
		$this->json(array('ok' => FALSE, 'message' => $message, 'errors' => $errors), $status);
	}

	/** Publik (awalan _ = bukan URL) karena dipakai juga oleh Session_guard */
	public function _json_exit(array $data, $status)
	{
		$this->json($data, $status);
		$this->output->_display();
		exit;
	}

	public function _exit_if_ajax(array $data, $status)
	{
		if ($this->input->is_ajax_request()){
			$this->_json_exit($data, $status);
		}
	}

	/**
	 * Ekspor Excel satu file sekaligus (data kecil); isi di Exporter::xlsx.
	 * @param string $filename nama tanpa .xlsx
	 */
	protected function xlsx($filename, array $header, array $rows, $title = 'Data')
	{
		$this->_exporter()->xlsx(array('file' => $filename, 'header' => $header, 'title' => $title), $rows);
	}

	/**
	 * Ekspor Excel BERTAHAP untuk data yang bisa besar (LogBook, customer, kunjungan, surat, pergerakan stok); isi di Exporter::stream.
	 * @param array $x file (nama tanpa .xlsx), header, title, total (jumlah baris/entri untuk dicek terhadap batas PF_EXPORT_MAX)
	 */
	protected function stream_xlsx(array $x, callable $fetch)
	{
		return $this->_exporter()->stream($x, $fetch);
	}

	/** Exporter dengan konteks permintaan ini: pengguna, controller/method, filter GET (jejak ekspor) */
	protected function _exporter()
	{
		$context = array('user_id' => $this->user['id'], 'jenis' => $this->_export_kind(), 'filter' => (array) $this->input->get());
		$this->load->library('exporter', $context);
		return $this->exporter;
	}

	/** Nama jenis di Log Ekspor: controller/method; ditimpa controller yang dipindah agar namanya tetap (mis. Rekap_stok) */
	protected function _export_kind()
	{
		return $this->router->fetch_class().'/'.$this->router->fetch_method();
	}

	/**
	 * Halaman lengkap (header + view + footer); isi di Layout::render.
	 * @param array $page title, active (kunci menu), breadcrumbs
	 */
	protected function render($view, array $data = array(), array $page = array())
	{
		$this->load->library('layout', array('user' => $this->user, 'perms' => $this->perms, 'region' => $this->region, 'region_ids' => $this->region_ids));
		$this->layout->render($view, $data, $page);
	}
}

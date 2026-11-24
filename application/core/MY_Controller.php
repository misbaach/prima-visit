<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'core/Domain_exception.php';

/**
 * @property User_model         $user_model
 * @property Permission_model   $permission_model
 * @property Tl_visit_model     $tl_visit_model
 * @property Logbook_model      $logbook_model
 * @property Stock_model        $stock_model
 * @property Daily_store_model  $daily_store_model
 * @property Remember           $remember
 * @property Exporter           $exporter
 * @property Layout             $layout
 * @property CI_Form_validation $form_validation
 */
class MY_Controller extends CI_Controller {

	const PASSWORD_CHANGE_PAGES = array('akun/password', 'akun/simpan_password');

	/** Controller yang tetap bisa dibuka BA/TL sebelum memilih toko hari ini */
	const BEFORE_TODAY_STORE = array('toko_hari_ini', 'akun', 'notifikasi', 'foto_produk');

	/** @var array */
	protected $user;

	/** @var string[] */
	protected $perms = array();

	/** @var array|NULL */
	protected $region;

	/** @var int[]|NULL */
	protected $region_ids;

	/** @var bool */
	protected $ba_monitoring = FALSE;

	/**
	 * Aksi yang hanya MEMBACA session (mis. menyajikan gambar): kunci file session dilepas segera setelah dibaca,
	 * agar banyak permintaan paralel dari satu pengguna (22 foto di satu halaman) tidak antre satu per satu.
	 * Perubahan session di aksi ini tidak tersimpan — jangan pakai untuk aksi yang menulis session/flashdata.
	 * @var string[]
	 */
	protected $read_only_session = array();

	public function __construct()
	{
		parent::__construct();
		if (in_array($this->router->fetch_method(), $this->read_only_session, TRUE)) session_write_close();
		$this->load->model(array('user_model', 'permission_model'));
		$this->user = $this->_authenticated_user();
		$this->_enforce_password_change();
		$this->perms = $this->permission_model->effective($this->user);
		$this->_apply_region_scope();
		$this->_require_today_store();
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
		return (new ReflectionMethod($this, $method))->isPublic();
	}

	protected function _not_found()
	{
		$this->output->set_status_header(404);
		$this->render('errors/app/not_found', array(), array('title' => 'Halaman Tidak Ditemukan'));
	}

	protected function _authenticated_user()
	{
		$user_id = (int) $this->session->userdata('user_id');
		$user    = $user_id ? $this->user_model->find($user_id) : $this->_resume_remembered_login();
		if ( ! $user || ! $user['status_aktif'] || ! $this->_same_session_version($user)){
			$this->_reject_guest();
		}
		unset($user['kata_sandi']);
		return $user;
	}

	/**
	 * Sesi berlaku hanya bila versinya sama dengan users.sesi_versi (migrasi 058) — naik setiap kata sandi diganti / direset,
	 * sehingga sesi di perangkat lain keluar. Versi ditulis saat login, saat "ingat saya" dipakai, dan saat ganti sandi sendiri;
	 * sesi tanpa versi (dibuat sebelum aturan ini) tidak diterima (fail-closed).
	 */
	protected function _same_session_version(array $user)
	{
		$version = $this->session->userdata('sesi_versi');
		return $version !== NULL && (int) $version === (int) $user['sesi_versi'];
	}

	protected function _resume_remembered_login()
	{
		$this->load->library('remember');
		$user_id = (int) $this->remember->user_from_cookie();
		$user    = $user_id ? $this->user_model->find($user_id) : NULL;
		if ($user){
			$this->session->sess_regenerate(TRUE);
			$this->session->set_userdata(array('user_id' => $user['id'], 'sesi_versi' => (int) $user['sesi_versi']));
		}
		return $user;
	}

	protected function _reject_guest()
	{
		$this->session->unset_userdata(array('user_id', 'sesi_versi'));
		$this->_exit_if_ajax(array('ok' => FALSE, 'message' => 'Sesi berakhir. Silakan masuk kembali.'), 401);
		if ($this->input->method() === 'get'){
			$query = (string) $this->input->server('QUERY_STRING');
			$this->session->set_userdata('redirect_after_login', uri_string().($query !== '' ? '?'.$query : ''));
		}
		redirect('login');
	}

	protected function _enforce_password_change()
	{
		$page = $this->router->fetch_class().'/'.$this->router->fetch_method();
		if ( ! $this->user['wajib_ganti_sandi'] || in_array($page, self::PASSWORD_CHANGE_PAGES, TRUE)){
			return;
		}
		$this->_exit_if_ajax(array('ok' => FALSE, 'message' => 'Ganti kata sandi Anda terlebih dahulu.', 'redirect' => site_url('akun/password')), 403);
		redirect('akun/password');
	}

	protected function _apply_region_scope()
	{
		$this->region_ids = $this->user_model->region_city_ids($this->user, $this->perms);
		$without_tl = $this->ba_monitoring && $this->is_role('manager_retail');
		MY_Model::set_wilayah($without_tl ? $this->user_model->ba_city_ids($this->user, $this->perms) : $this->region_ids);
		$this->region = $this->user_model->region_info($this->user, MY_Model::wilayah(), $without_tl);
	}

	protected function _within_ba_scope(callable $work)
	{
		return MY_Model::within($this->user_model->ba_city_ids($this->user, $this->perms), $work);
	}

	/** BA & TL wajib memilih toko hari ini dulu (sekali per hari); tanpa toko di kotanya → tidak ditahan */
	protected function _require_today_store()
	{
		if ( ! $this->_needs_today_store()) return;
		$this->_exit_if_ajax(array('ok' => FALSE, 'message' => 'Pilih dulu toko tempatmu bertugas hari ini.', 'redirect' => site_url('toko-hari-ini')), 409);
		if ($this->input->method() !== 'get') $this->_json_exit(array('ok' => FALSE, 'message' => 'Pilih dulu toko tempatmu bertugas hari ini.'), 409);
		$query = (string) $this->input->server('QUERY_STRING');
		$this->session->set_userdata('after_today_store', uri_string().($query !== '' ? '?'.$query : ''));
		redirect('toko-hari-ini');
	}

	protected function _needs_today_store()
	{
		$this->load->model('daily_store_model');
		if ( ! Daily_store_model::applies_to($this->user) || in_array($this->router->fetch_class(), self::BEFORE_TODAY_STORE, TRUE)) return FALSE;
		if (in_array($this->router->fetch_method(), $this->read_only_session, TRUE)) return FALSE;   // foto dsb.
		return ! $this->daily_store_model->today_id($this->user['id']) && $this->daily_store_model->stores_for($this->user);
	}

	protected function can($perm)
	{
		return in_array($perm, $this->perms, TRUE);
	}

	protected function can_any(array $perms)
	{
		return (bool) array_intersect($perms, $this->perms);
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
		$this->output->set_status_header(403);
		$this->render('errors/forbidden', array(), array('title' => 'Akses Ditolak'));
		$this->output->_display();
		exit;
	}

	protected function require_post()
	{
		if ($this->input->method() !== 'post'){
			$this->_json_exit(array('ok' => FALSE, 'message' => 'Metode tidak diizinkan.'), 405);
		}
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

	/* Callback form_validation bersama (LogBook, Analisis Kulit); publik karena dipanggil form_validation, awalan _ = bukan URL */
	public function _valid_phone($hp)
	{
		$digits = normalize_hp($hp);
		if (strlen($digits) >= 10 && strlen($digits) <= 15 && $digits[0] === '0') return TRUE;
		$this->form_validation->set_message('_valid_phone', 'Nomor HP harus 10–15 digit dan diawali 0 atau +62.');
		return FALSE;
	}

	public function _valid_birth_date($date)
	{
		if ($date === NULL || $date === '') return TRUE;
		$parsed = DateTime::createFromFormat('!Y-m-d', $date);
		if ($parsed && $parsed->format('Y-m-d') === $date && $date >= '1900-01-01' && $date <= date('Y-m-d')) return TRUE;
		$this->form_validation->set_message('_valid_birth_date', 'Tanggal lahir tidak valid (tidak boleh setelah hari ini).');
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

	protected function json(array $data, $status = 200)
	{
		$this->output->set_status_header($status)
			->set_content_type('application/json', 'utf-8')
			->set_output(json_encode($data));
	}

	protected function json_ok($message, array $extra = array())
	{
		$this->json(array_merge(array('ok' => TRUE, 'message' => $message), $extra));
	}

	protected function json_error($message, array $errors = array(), $status = 422)
	{
		$this->json(array('ok' => FALSE, 'message' => $message, 'errors' => $errors), $status);
	}

	protected function _json_exit(array $data, $status)
	{
		$this->json($data, $status);
		$this->output->_display();
		exit;
	}

	protected function _exit_if_ajax(array $data, $status)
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
		$this->load->library('exporter', array('user_id' => $this->user['id'], 'jenis' => $this->router->fetch_class().'/'.$this->router->fetch_method(), 'filter' => (array) $this->input->get()));
		return $this->exporter;
	}

	/** Foto WebP yang sudah lolos cek izin; isinya tidak pernah berubah → boleh disimpan lama di browser pengguna (private) */
	protected function send_photo($file)
	{
		$etag = '"'.substr(sha1($file), 0, 16).'"';
		array_map('header_remove', array('Pragma', 'Expires'));   // bawaan session/hook keamanan; foto boleh di-cache
		$this->output->set_header('Cache-Control: private, max-age=2592000, immutable')->set_header('ETag: '.$etag);
		if ($this->input->server('HTTP_IF_NONE_MATCH') === $etag) return $this->output->set_status_header(304);
		$this->output->set_header('Content-Type: image/webp')->set_output(file_get_contents($file));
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

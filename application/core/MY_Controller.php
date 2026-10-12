<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'core/Domain_exception.php';

/**
 * Controller dasar halaman yang membutuhkan login: memastikan pengguna aktif, menerapkan permission & wilayah data,
 * lalu menyediakan helper respons (halaman, JSON, Excel) untuk controller turunan.
 *
 * @property User_model         $user_model
 * @property Permission_model   $permission_model
 * @property Stock_request_model 
 * @property Visit_model        $visit_model
 * @property Logbook_model      $logbook_model
 * @property Stock_model        $stock_model
 * @property Notification_model $notification_model
 * @property Remember           $remember
 * @property CI_Form_validation $form_validation
 */
class MY_Controller extends CI_Controller {

	/** Halaman yang tetap bisa dibuka saat pengguna wajib mengganti kata sandi */
	const PASSWORD_CHANGE_PAGES = array('akun/password', 'akun/simpan_password');

	/** @var array pengguna yang sedang login (tanpa hash kata sandi) */
	protected $user;

	/** @var string[] kode permission efektif (role + pengecualian per akun) */
	protected $perms = array();

	/** @var array|NULL wilayah data pengguna untuk tampilan — lihat User_model::region_info() */
	protected $region;

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('user_model', 'permission_model'));
		$this->user = $this->_authenticated_user();
		$this->_enforce_password_change();
		$this->perms = $this->permission_model->effective($this->user);
		$this->_apply_region_scope();
		$this->_close_stale_visits_daily();
	}

	/**
	 * Jalankan aksi controller. Domain_exception dari model menjadi respons JSON (pesan + status HTTP-nya),
	 * sehingga aksi cukup memanggil model tanpa memeriksa kegagalan satu per satu.
	 */
	public function _remap($method, array $params = array())
	{
		if ( ! $this->_is_action($method))
		{
			return $this->_not_found();
		}
		try
		{
			call_user_func_array(array($this, $method), $params);
		}
		catch (Domain_exception $e)
		{
			$this->json(array('ok' => FALSE, 'message' => $e->getMessage(), 'errors' => $e->errors) + $e->data, $e->status);
		}
	}

	/** Aksi = method publik controller ini, tidak diawali "_" dan bukan bawaan CI_Controller (aturan router CodeIgniter) */
	protected function _is_action($method)
	{
		if ($method === '' || $method[0] === '_' || method_exists('CI_Controller', $method) || ! method_exists($this, $method))
		{
			return FALSE;
		}
		return (new ReflectionMethod($this, $method))->isPublic();
	}

	protected function _not_found()
	{
		$this->output->set_status_header(404);
		$this->render('errors/app/not_found', array(), array('title' => 'Halaman Tidak Ditemukan'));
	}

	/* ------------------------------------------------------------------
	 * Login & akses
	 * ------------------------------------------------------------------ */

	/** Pengguna aktif dari sesi atau cookie "ingat saya"; selain itu request ditolak */
	protected function _authenticated_user()
	{
		$user_id = (int) $this->session->userdata('user_id') ?: $this->_resume_remembered_login();
		$user    = $user_id ? $this->user_model->find($user_id) : NULL;
		if ( ! $user || ! $user['status_aktif'])
		{
			$this->_reject_guest();
		}
		unset($user['kata_sandi']);
		return $user;
	}

	protected function _resume_remembered_login()
	{
		$this->load->library('remember');
		$user_id = (int) $this->remember->user_from_cookie();
		if ($user_id)
		{
			$this->session->sess_regenerate(TRUE);
			$this->session->set_userdata('user_id', $user_id);
		}
		return $user_id;
	}

	/** Sesi habis: AJAX mendapat 401, halaman biasa diarahkan ke login lalu kembali ke URL semula */
	protected function _reject_guest()
	{
		$this->session->unset_userdata('user_id');
		$this->_exit_if_ajax(array('ok' => FALSE, 'message' => 'Sesi berakhir. Silakan masuk kembali.'), 401);
		if ($this->input->method() === 'get')
		{
			$query = (string) $this->input->server('QUERY_STRING');
			$this->session->set_userdata('redirect_after_login', uri_string().($query !== '' ? '?'.$query : ''));
		}
		redirect('login');
	}

	/** Akun berkata sandi bawaan / hasil reset Admin hanya boleh membuka halaman ganti kata sandi */
	protected function _enforce_password_change()
	{
		$page = $this->router->fetch_class().'/'.$this->router->fetch_method();
		if ( ! $this->user['wajib_ganti_sandi'] || in_array($page, self::PASSWORD_CHANGE_PAGES, TRUE))
		{
			return;
		}
		$this->_exit_if_ajax(array('ok' => FALSE, 'message' => 'Ganti kata sandi Anda terlebih dahulu.', 'redirect' => site_url('akun/password')), 403);
		redirect('akun/password');
	}

	/** Batasi data model ke wilayah pengguna (lihat MY_Model) dan simpan ringkasannya untuk tampilan */
	protected function _apply_region_scope()
	{
		MY_Model::set_wilayah($this->user_model->region_city_ids($this->user));
		$this->region = $this->user_model->region_info($this->user, MY_Model::wilayah());
	}

	/** Kunjungan yang lupa di-check-out (dan jadwalnya) ditutup sekali per hari per sesi */
	protected function _close_stale_visits_daily()
	{
		if ($this->session->userdata('autoclose_day') === date('Y-m-d'))
		{
			return;
		}
		$this->load->model('visit_model');
		$this->visit_model->auto_close_stale();
		$this->session->set_userdata('autoclose_day', date('Y-m-d'));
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

	/** Hentikan request bila pengguna tidak punya satu pun permission: AJAX/POST → JSON 403, halaman → "Akses Ditolak" */
	protected function require_perm($perms)
	{
		if ($this->can_any((array) $perms))
		{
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
		if ($this->input->method() !== 'post')
		{
			$this->_json_exit(array('ok' => FALSE, 'message' => 'Metode tidak diizinkan.'), 405);
		}
	}

	/* ------------------------------------------------------------------
	 * Input
	 * ------------------------------------------------------------------ */

	/**
	 * Validasi POST dengan form_validation. Gagal → respons JSON 422 berisi pesan per field (sudah dikirim).
	 *
	 * @param array $rules field => array(label, aturan)
	 */
	protected function validate(array $rules)
	{
		$this->load->library('form_validation');
		$this->form_validation->reset_validation()->set_data($this->input->post());
		foreach ($rules as $field => $rule)
		{
			$this->form_validation->set_rules($field, $rule[0], $rule[1]);
		}
		if ($this->form_validation->run())
		{
			return TRUE;
		}
		$this->json_error('Periksa kembali isian yang ditandai.', $this->form_validation->error_array());
		return FALSE;
	}

	/**
	 * Halaman aktif dari ?page= (dibatasi 1..jumlah halaman).
	 *
	 * @return array page_no, pages (untuk partial pagination), offset (untuk query)
	 */
	protected function paginate($total, $per_page)
	{
		$pages = max(1, (int) ceil($total / $per_page));
		$page  = min($pages, max(1, (int) $this->input->get('page')));
		return array('page_no' => $page, 'pages' => $pages, 'offset' => ($page - 1) * $per_page);
	}

	/** Jalankan $action; Domain_exception tanpa pesan per field ditampilkan di field form $field */
	protected function _for_field($field, callable $action)
	{
		try
		{
			return $action();
		}
		catch (Domain_exception $e)
		{
			throw new Domain_exception($e->getMessage(), $e->errors ?: array($field => $e->getMessage()), $e->data, $e->status);
		}
	}

	/** Tanggal Y-m-d dari query string; $default bila kosong / tidak valid */
	protected function date_param($name, $default)
	{
		$value = (string) $this->input->get($name);
		return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) ? $value : $default;
	}

	/* ------------------------------------------------------------------
	 * Respons
	 * ------------------------------------------------------------------ */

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

	/** Kirim JSON lalu hentikan request (dipakai sebelum controller tujuan berjalan) */
	protected function _json_exit(array $data, $status)
	{
		$this->json($data, $status);
		$this->output->_display();
		exit;
	}

	protected function _exit_if_ajax(array $data, $status)
	{
		if ($this->input->is_ajax_request())
		{
			$this->_json_exit($data, $status);
		}
	}

	/**
	 * Unduh data sebagai file Excel (.xlsx) — lihat libraries/Xlsx_writer.php.
	 * Teks tidak pernah dieksekusi sebagai rumus; angka disimpan sebagai angka; nomor HP "08…" tetap teks.
	 *
	 * @param string $filename nama file tanpa ekstensi
	 * @param array  $header   judul kolom
	 * @param array  $rows     baris data (array nilai berurutan)
	 * @param string $title    nama sheet
	 */
	protected function xlsx($filename, array $header, array $rows, $title = 'Data')
	{
		$this->load->library('xlsx_writer');
		$this->output->set_content_type('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
			->set_header('Content-Disposition: attachment; filename="'.preg_replace('/[^A-Za-z0-9._-]/', '_', $filename).'.xlsx"')
			->set_header('Cache-Control: no-store')
			->set_output($this->xlsx_writer->build($header, $rows, $title));
	}

	/* ------------------------------------------------------------------
	 * Halaman (layout + menu)
	 * ------------------------------------------------------------------ */

	/**
	 * @param string $view
	 * @param array  $data data khusus halaman
	 * @param array  $page title, active (key menu), breadcrumbs
	 */
	protected function render($view, array $data = array(), array $page = array())
	{
		$page   = array_merge(array('title' => 'Prima Field', 'active' => NULL, 'breadcrumbs' => array()), $page);
		$layout = array_merge($this->_layout_user(), $this->_layout_page($page));
		$this->load->view('layouts/header', $layout);
		$this->load->view($view, array_merge($layout, $data));
		$this->load->view('layouts/footer', $layout);
	}

	/** Data layout tentang pengguna yang login */
	protected function _layout_user()
	{
		return array(
			'user'       => $this->user,
			'role'       => $this->user['role'],
			'role_label' => $this->user['role_label'],
			'roles'      => array_column($this->permission_model->roles(), 'nama_role', 'kode'),
			'wilayah'    => $this->region,
			'can_sign'   => $this->can_any(Permission_model::REQUEST_ACCESS),
		);
	}

	/** Data layout tentang halaman: menu, notifikasi, toast */
	protected function _layout_page(array $page)
	{
		$this->load->model('notification_model');
		return array(
			'page'    => $page,
			'title'   => $page['title'],
			'menu'    => $this->_menu($page['active']),
			'notif'   => $this->notification_model->for_user($this->user, $this->perms),
			'today'   => date('Y-m-d'),
			'flash'   => $this->session->flashdata('toast'),
			'preview' => ENVIRONMENT === 'development' && PF_LOCAL_REQUEST, // pemilih akun cepat: hanya dari laptop sendiri
		);
	}

	/** Menu sesuai permission: array datar berisi baris judul kelompok (heading) diikuti itemnya */
	protected function _menu($active)
	{
		$this->config->load('menu', TRUE);
		$menu = array();
		foreach ($this->config->item('groups', 'menu') as $heading => $items)
		{
			$visible = $this->_visible_menu_items($items, $active);
			if ($visible) array_push($menu, array('heading' => $heading), ...$visible);
		}
		return $menu;
	}

	protected function _visible_menu_items(array $items, $active)
	{
		$visible = array();
		foreach ($items as $item)
		{
			if (isset($item['perm']) && ! $this->can_any((array) $item['perm'])) continue;
			$item['active'] = $item['key'] === $active;
			if (isset($item['badge'])) $item['badge'] = $this->_menu_badge($item['badge']);
			$visible[] = $item;
		}
		return $visible;
	}

	protected function _menu_badge($source)
	{
		return $source === 'pending_requests' ? $this->_pending_requests() : 0;
	}

	/** Surat permohonan yang menunggu tindakan pengguna ini: tahap validasinya, atau TTD toko (BA) */
	protected function _pending_requests()
	{
		$this->load->model(array('stock_request_model', 'request_approval_model'));
		$own = $this->can('permohonan.create') ? $this->stock_request_model->count_waiting(array(), $this->user['id']) : 0;
		return $this->stock_request_model->count_waiting(Request_approval_model::steps_for($this->perms)) + $own;
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Kerangka halaman (dipindah dari MY_Controller, REFACTOR_PLAN Langkah 5.2): header + view + footer, jejak navigasi,
 * tombol Kembali, menu per izin + badge, notifikasi, chip "Toko hari ini", pemilih unit kerja (Work_unit: menu & beranda mengikuti
 * unit aktif). Controller memakainya lewat MY_Controller::render().
 * Konteks permintaan diberikan saat dimuat: array('user' => …, 'perms' => …, 'region' => …, 'region_ids' => …).
 */
class Layout {

	/** @var CI_Controller */
	protected $CI;

	/** @var array user, perms, region, region_ids (lihat MY_Controller) */
	protected $ctx;

	public function __construct(array $context = array())
	{
		$this->CI  =& get_instance();
		$this->ctx = $context;
	}

	/**
	 * @param string $view
	 * @param array  $data
	 * @param array  $page title, active (kunci menu), breadcrumbs (lihat _breadcrumbs)
	 */
	public function render($view, array $data = array(), array $page = array())
	{
		$page   = array_merge(array('title' => 'Prima Field', 'active' => NULL, 'breadcrumbs' => array()), $page);
		$page['unit']        = $this->_unit($page['active']);
		$page['breadcrumbs'] = $this->_breadcrumbs($page);
		$this->CI->load->vars('page_back', self::_back_of($page['breadcrumbs']));   // tombol "Kembali" (back_button / page_header)
		$layout = array_merge($this->_layout_user(), MY_Model::within($this->ctx['region_ids'], function () use ($page) { return $this->_layout_page($page); }));
		$this->CI->load->view('layouts/header', $layout);
		$this->CI->load->view($view, array_merge($layout, $data));
		$this->CI->load->view('layouts/footer', $layout);
	}

	protected function _can($perm)
	{
		return in_array($perm, $this->ctx['perms'], TRUE);
	}

	protected function _can_any(array $perms)
	{
		return (bool) array_intersect($perms, $this->ctx['perms']);
	}

	/**
	 * Jejak navigasi: Beranda › grup menu › halaman menu › halaman ini. $page['breadcrumbs'] (opsional) = jejak setelah grup menu,
	 * mis. array('Permohonan Produk' => 'permohonan', 'Surat X' => NULL); FALSE = tanpa jejak. Dashboard tidak punya jejak.
	 */
	protected function _breadcrumbs(array $page)
	{
		$home = Work_unit::HOME[$page['unit']];
		if ($page['breadcrumbs'] === FALSE || $page['active'] === 'dashboard' || uri_string() === $home) return array();
		list($heading, $item) = $this->_menu_entry($page['active']);
		$child = $item && uri_string() !== $item['url'] ? array($item['label'] => $item['url']) : array();
		$trail = $page['breadcrumbs'] ?: $child + array($page['title'] => NULL);
		$group = $heading && ! in_array($heading, array('Utama', 'Primaderma Center'), TRUE) ? array($heading => NULL) : array();
		return array('Beranda' => $home) + $group + $trail;
	}

	/**
	 * Unit kerja aktif (Work_unit): unit halaman ini (grup menunya), halaman umum = unit terakhir. Akun dua unit: unit halaman
	 * yang dibuka diingat (users.unit_terakhir) sebagai beranda setelah login.
	 */
	protected function _unit($active)
	{
		$user  = $this->ctx['user'];
		$units = Work_unit::available($user, $this->ctx['perms']);
		$here  = $this->_group_unit($this->_menu_entry($active)[0]);
		$unit  = Work_unit::active($units, $here, $user['unit_terakhir']);
		$moved = count($units) > 1 && $here === $unit && $unit !== $user['unit_terakhir'];
		if ($moved) $this->CI->user_model->remember_unit($user['id'], $unit);
		return $unit;
	}

	/** @return string|NULL unit pemilik grup menu (config menu group_units); NULL = tampil di semua unit */
	protected function _group_unit($heading)
	{
		$units = $this->CI->config->item('group_units', 'menu');
		return $heading !== NULL && isset($units[$heading]) ? $units[$heading] : NULL;
	}

	/** @return array [judul grup, item menu] untuk kunci menu aktif — [NULL, NULL] bila tidak ada di menu */
	protected function _menu_entry($key)
	{
		$this->CI->config->load('menu', TRUE);
		foreach ($this->CI->config->item('groups', 'menu') as $heading => $items){
			foreach ($items as $item) if ($item['key'] === $key) return array($heading, $item);
		}
		return array(NULL, NULL);
	}

	/** Halaman induk = tautan terakhir di jejak selain Beranda; NULL untuk halaman menu (tanpa tombol Kembali) */
	protected static function _back_of(array $trail)
	{
		$urls = array_values(array_filter(array_slice($trail, 1)));
		return $urls ? end($urls) : NULL;
	}

	protected function _layout_user()
	{
		return array(
			'user'        => $this->ctx['user'],
			'role'        => $this->ctx['user']['role'],
			'role_label'  => $this->ctx['user']['role_label'],
			'roles'       => array_column($this->CI->permission_model->roles(), 'nama_role', 'kode'),
			'wilayah'     => $this->ctx['region'],
			'can_sign'    => $this->_can_any(Permission_model::REQUEST_ACCESS),
			'can_pin'     => $this->_can('permohonan.approve_mr'),   // PIN TTD untuk link persetujuan WhatsApp
			'can_search'  => $this->_can('logbook.view_all'),
			'today_store' => $this->_today_store(),
		);
	}

	/** Chip "Toko hari ini" di header (BA & TL); model dimuat di sini, tidak bergantung pada urutan constructor MY_Controller (F4) */
	protected function _today_store()
	{
		$this->CI->load->model('daily_store_model');
		return Daily_store_model::applies_to($this->ctx['user']) ? $this->CI->daily_store_model->today($this->ctx['user']['id']) : FALSE;
	}

	protected function _layout_page(array $page)
	{
		$this->CI->load->model('notification_model');
		return array(
			'page'    => $page,
			'title'   => $page['title'],
			'menu'    => $this->_menu($page['active'], $page['unit']),
			'unit'    => $page['unit'],
			'units'   => array_intersect_key(Work_unit::LABELS, array_flip(Work_unit::available($this->ctx['user'], $this->ctx['perms']))),
			'notif'   => $this->CI->notification_model->for_user($this->ctx['user'], $this->ctx['perms']),
			'today'   => date('Y-m-d'),
			'flash'   => $this->CI->session->flashdata('toast'),
			'preview' => $this->_quick_login_allowed(),
		);
	}

	protected function _quick_login_allowed()
	{
		if (ENVIRONMENT !== 'development' || ! PF_LOCAL_REQUEST) return FALSE;
		$this->CI->load->model('login_model');
		return Login_model::quick_login_allowed();
	}

	/** Grup milik unit lain disembunyikan (Work_unit); item per izin */
	protected function _menu($active, $unit)
	{
		$this->CI->config->load('menu', TRUE);
		$menu = array();
		foreach ($this->CI->config->item('groups', 'menu') as $heading => $items){
			$owner   = $this->_group_unit($heading);
			$visible = $owner === NULL || $owner === $unit ? $this->_visible_menu_items($items, $active) : array();
			if ($visible) array_push($menu, array('heading' => $heading), ...$visible);
		}
		return $menu;
	}

	protected function _visible_menu_items(array $items, $active)
	{
		$visible = array();
		foreach ($items as $item){
			if (isset($item['perm']) && ! $this->_can_any((array) $item['perm'])) continue;
			$item['active'] = $item['key'] === $active;
			if (isset($item['badge'])) $item['badge'] = $this->_menu_badge($item['badge']);
			$visible[] = $item;
		}
		return $visible;
	}

	protected function _menu_badge($source)
	{
		if ($source === 'pending_selisih') return $this->_pending_selisih();
		if ($source === 'pdc_followup_due') return $this->_pdc_followup_due();
		if ($source === 'pdc_unlinked') return $this->_pdc_unlinked();
		if ($source === 'pdc_tester_due') return $this->_pdc_tester_due();
		if ($source === 'retail_followup_due') return $this->_retail_followup_due();
		if ($source === 'retail_followup_handover') return $this->_retail_followup_handover();
		return $source === 'pending_requests' ? $this->_pending_requests() : 0;
	}

	/** Selisih stok opname yang menunggu cek fisik pemakai (TL: wilayahnya; MR: kota tanpa TL; Admin: semua) — migrasi 067 */
	protected function _pending_selisih()
	{
		$this->CI->load->model('stock_discrepancy_model');
		$m = $this->CI->stock_discrepancy_model;
		return $m->count_pending($m->cities_for($this->ctx['user']));
	}

	/** Follow up WhatsApp PDC yang direncanakan sampai hari ini (Tugas Hari Ini, migrasi 075) */
	protected function _pdc_followup_due()
	{
		$this->CI->load->model('pdc_followup_model');
		return $this->CI->pdc_followup_model->due_count();
	}

	/** Kelompok pembeli PDC tanpa nomor yang belum dikaitkan / ditandai umum — migrasi 077 */
	protected function _pdc_unlinked()
	{
		$this->CI->load->model('pdc_buyer_model');
		return $this->CI->pdc_buyer_model->queue_count();
	}

	/** Tester PDC yang perlu tindakan (exp dekat, kondisi bermasalah, lama tidak dicek) — migrasi 081 */
	protected function _pdc_tester_due()
	{
		$this->CI->load->model('pdc_tester_model');
		return $this->CI->pdc_tester_model->due_count();
	}

	/** Follow up WhatsApp Retail milik BA yang jatuh tempo (hari ini + terlambat) — migrasi 094. Admin hanya memantau: tanpa badge. */
	protected function _retail_followup_due()
	{
		if ( ! $this->_can('followup.manage')) return 0;
		$this->CI->load->model(array('retail_followup_model', 'retail_followup_auto_model'));
		$this->CI->retail_followup_auto_model->daily();   // follow up otomatis hari ini, bila Cron harian belum menjalankannya (096)
		return $this->CI->retail_followup_model->due_count((int) $this->ctx['user']['id']);
	}

	/** Admin (followup.handover): BA nonaktif yang masih punya follow up terbuka — perlu dipindahkan (migrasi 098) */
	protected function _retail_followup_handover()
	{
		if ( ! $this->_can('followup.handover')) return 0;
		$this->CI->load->model('retail_followup_handover_model');
		return $this->CI->retail_followup_handover_model->waiting_count();
	}

	protected function _pending_requests()
	{
		$this->CI->load->model(array('stock_request_model', 'request_approval_model'));
		$own = $this->_can('permohonan.create') ? $this->CI->stock_request_model->count_unreceived($this->ctx['user']['id']) : 0;   // BA: kiriman belum dicatat diterima
		return $this->CI->stock_request_model->count_waiting(Request_approval_model::steps_for($this->ctx['perms'])) + $own;
	}
}

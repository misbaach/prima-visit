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
	 * Jejak navigasi: Beranda › judul bagian menu › halaman menu › halaman ini. $page['breadcrumbs'] (opsional) = jejak setelah
	 * bagian menu, mis. array('Permohonan Produk' => 'permohonan', 'Surat X' => NULL); FALSE = tanpa jejak. Dashboard tanpa jejak.
	 */
	protected function _breadcrumbs(array $page)
	{
		$home = Work_unit::HOME[$page['unit']];
		if ($page['breadcrumbs'] === FALSE || $page['active'] === 'dashboard' || uri_string() === $home) return array();
		list($heading, $item) = self::_find($this->_units()[$page['unit']], $page['active']) ?: array(NULL, NULL);
		$child = $item && uri_string() !== $item['url'] ? array($item['label'] => $item['url']) : array();
		$trail = $page['breadcrumbs'] ?: $child + array($page['title'] => NULL);
		// judul bagian sama dengan label jejak (mis. bagian & halaman PDC "Penjualan"): tautan jejak yang dipakai
		$section = $heading && ! array_key_exists($heading, $trail) ? array($heading => NULL) : array();
		return array('Beranda' => $home) + $section + $trail;
	}

	/**
	 * Unit kerja aktif (Work_unit): unit pemilik item menu halaman ini, halaman umum = unit terakhir. Akun dua unit: unit halaman
	 * yang dibuka diingat (users.unit_terakhir) sebagai beranda setelah login.
	 */
	protected function _unit($active)
	{
		$user  = $this->ctx['user'];
		$units = Work_unit::available($user, $this->ctx['perms']);
		$here  = $this->_key_unit($active);
		$unit  = Work_unit::active($units, $here, $user['unit_terakhir']);
		$moved = count($units) > 1 && $here === $unit && $unit !== $user['unit_terakhir'];
		if ($moved) $this->CI->user_model->remember_unit($user['id'], $unit);
		return $unit;
	}

	/** @return string|NULL unit satu-satunya yang memuat kunci menu ini; ada di kedua unit (halaman umum) / tidak di menu = NULL */
	protected function _key_unit($key)
	{
		$owners = array();
		foreach ($this->_units() as $unit => $sections) if (self::_find($sections, $key)) $owners[] = $unit;
		return count($owners) === 1 ? $owners[0] : NULL;
	}

	/** @return array bagian sidebar per unit (config/menu.php) */
	protected function _units()
	{
		$this->CI->config->load('menu', TRUE);
		return $this->CI->config->item('units', 'menu');
	}

	/** @return array|NULL [judul bagian (NULL = tanpa judul), item] untuk kunci menu di bagian-bagian satu unit */
	protected static function _find(array $sections, $key)
	{
		foreach ($sections as $s) foreach ($s['items'] as $item){
			if ($item['key'] === $key) return array(isset($s['heading']) ? $s['heading'] : NULL, $item);
		}
		return NULL;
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
			'watch'       => $this->_can(MY_Controller::WATCH_PERM),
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
			'search'  => $this->_search($page['unit']),
			'sb_ciut' => $this->CI->input->cookie('pf_sidebar') === 'ciut',   // sidebar desktop ciut (assets/js/sidebar.js)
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

	/** Kotak cari topbar: LogBook (Retail, logbook.view_all) atau Data Customer — keduanya juga menyarankan menu (sidebar.js) */
	protected function _search($unit)
	{
		if ($unit === Work_unit::RETAIL && $this->_can('logbook.view_all'))
			return array('url' => 'logbook', 'target' => 'Riwayat LogBook', 'hint' => 'Cari customer, no. HP, BA, atau menu…');
		if ($this->_can('customer.view'))
			return array('url' => 'customer', 'target' => 'Data Customer', 'hint' => 'Cari customer, no. HP, atau menu…');
		return array('url' => NULL, 'target' => NULL, 'hint' => 'Cari menu…');
	}

	/** Bagian sidebar unit aktif; item per izin, bagian tanpa item yang boleh dibuka tidak tampil */
	protected function _menu($active, $unit)
	{
		$menu = array();
		foreach ($this->_units()[$unit] as $section){
			$items = $this->_visible_menu_items($section['items'], $active);
			if ($items) $menu[] = array('items' => $items) + $section + array('heading' => '', 'icon' => 'dots', 'fold' => FALSE,
				'bottom' => FALSE);
		}
		return $menu;
	}

	protected function _visible_menu_items(array $items, $active)
	{
		$visible = array();
		foreach ($items as $item){
			if (isset($item['perm']) && ! $this->_can_any((array) $item['perm'])) continue;
			if (isset($item['hide']) && $this->_can($item['hide'])) continue;
			$item['active'] = $item['key'] === $active;
			if (isset($item['badge'])) $item['badge'] = $this->_menu_badge($item['badge']);
			if (isset($item['children'])) $item['children'] = self::_mark_child($this->_allowed($item['children']), uri_string());
			$visible[] = $item;
		}
		return $visible;
	}

	/** Submenu yang boleh dibuka (anak tanpa 'perm' ikut induknya) */
	protected function _allowed(array $children)
	{
		return array_values(array_filter($children, function ($c) { return ! isset($c['perm']) || $this->_can_any((array) $c['perm']); }));
	}

	/** Submenu: anak aktif = pola 'match' terpanjang yang sama dengan URL halaman atau menjadi awalannya (pola + '/') */
	protected static function _mark_child(array $children, $uri)
	{
		list($best, $len) = array(-1, 0);
		foreach ($children as $i => $child) foreach ($child['match'] as $m){
			if (($uri === $m || strpos($uri, $m.'/') === 0) && strlen($m) > $len) list($best, $len) = array($i, strlen($m));
		}
		foreach ($children as $i => $child) $children[$i]['active'] = $i === $best;
		return $children;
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

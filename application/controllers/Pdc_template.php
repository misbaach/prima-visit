<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Wa_message.php';

/**
 * Pengaturan Primaderma Center (keputusan 21 Des 2026 — docs/keputusan/2026-12-21-pengaturan-pdc.md; kartu sejak 24 Des 2026 —
 * docs/keputusan/2026-12-24-sidebar.md). Admin & Admin PDC (izin pdc.settings).
 * /pdc/pengaturan = kartu bagian Primaderma Center (Settings_hub::pdc); bagian Umum hanya di Pengaturan Retail (/pengaturan):
 * - Produk: barang Jubelio — lama pakai (080, dasar follow up "Hampir habis"), tautan Master Produk (083) & cara pakai (090).
 * - Sinkronisasi Jubelio: status & tombol sinkron Jubelio + tautan penjual Jubelio ke akun.
 * - Toko & Tim (pindahan dari Beranda PDC, 22 Des 2026): informasi toko PDC (form hanya izin pdc.toko, simpan di Pdc::simpan_toko)
 *   + daftar akun PDC.
 * Di modul Follow up (/pdc/follow-up/template & /aturan, menu Follow up tetap tersorot):
 * - Template WA: template pesan WhatsApp (migrasi 075); tidak dihapus, dinonaktifkan supaya follow up lama tetap menunjuk ke sana.
 * - Aturan: aturan "N hari setelah belanja" (migrasi 076; sejak 088 langsung membuat follow up dari setiap belanja), juga
 *   dinonaktifkan bukan dihapus, + ringkasan pengingat restock per barang + ajakan cek kulit ulang (saran di Tugas Hari Ini, 091)
 *   + saran produk dari hasil cek kulit (status metrik LineVu → produk Master, 092).
 * URL lama (/pdc/template, /pdc/template/lama-pakai, /pdc/pengaturan/aturan) dialihkan; aksi simpan tetap di /pdc/template/....
 *
 * @property Pdc_followup_model  $pdc_followup_model
 * @property Pdc_task_model      $pdc_task_model
 * @property Pdc_item_model      $pdc_item_model
 * @property Pdc_skin_suggestion_model $pdc_skin_suggestion_model
 * @property Pdc_salesman_model  $pdc_salesman_model
 * @property Jubelio_sync_model  $jubelio_sync_model
 * @property Jubelio_online_sync_model $jubelio_online_sync_model
 * @property Pdc_model           $pdc_model
 * @property Master_model        $master_model
 * @property Settings_hub        $settings_hub
 */
class Pdc_template extends MY_Controller {

	const PERM  = 'pdc.settings';
	const SYNC_PERM = 'pdc.sync';
	const MAX_DAYS = 365;
	/** halaman => [judul, view isi, modul induk: follow (menu Follow up) | settings (Pengaturan)] */
	const PAGES = array(
		'template'     => array('Template WA', 'pdc/template', 'follow'),
		'aturan'       => array('Aturan follow up', 'pdc/aturan', 'follow'),
		'produk'       => array('Produk & cara pakai', 'pdc/lama_pakai', 'settings'),
		'sinkronisasi' => array('Sinkronisasi Jubelio', 'pdc/sinkronisasi', 'settings'),
		'toko'         => array('Toko & Tim', 'pdc/toko_tim', 'settings'),
	);
	/** URL lama → URL sekarang */
	const MOVED = array('template' => 'pdc/follow-up/template', 'aturan' => 'pdc/follow-up/aturan', 'produk' => 'pdc/pengaturan/produk');
	const JENIS = array('umum' => 'Umum', 'pemakaian' => 'Tanya hasil pemakaian', 'ulang_tahun' => 'Ulang tahun',
		'baru' => 'Sapa pelanggan baru', 'perhatian' => 'Perlu diajak kembali', 'habis' => 'Pengingat hampir habis',
		'cek_kulit' => 'Ajakan cek kulit ulang', 'siklus' => 'Siklus belanja');

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(self::PERM);
		$this->load->model(array('pdc_followup_model', 'pdc_task_model', 'pdc_item_model', 'pdc_followup_auto_model'));
	}

	/** Kartu Pengaturan PDC (bagian Umum tidak ditampilkan di unit ini) */
	public function index()
	{
		$this->load->library('settings_hub');
		$this->render('pdc/pengaturan', array('cards' => $this->settings_hub->pdc()),
			array('title' => 'Pengaturan', 'active' => 'pdc_pengaturan'));
	}

	/** URL lama sebelum Template WA & Aturan pindah ke Follow up (24 Des 2026) */
	public function pindah($old = '')
	{
		if ( ! isset(self::MOVED[$old])) show_404();
		redirect(self::MOVED[$old], 'location', 301);
	}

	public function template()
	{
		$this->_page('template', array('rows' => $this->pdc_followup_model->templates(FALSE)));
	}

	public function daftar_aturan()
	{
		$this->load->model('pdc_skin_suggestion_model');
		$this->_page('aturan', array('rules' => $this->pdc_task_model->rules(), 'items' => $this->pdc_item_model->summary(),
			'templates' => $this->pdc_followup_model->templates(TRUE), 'skin_days' => $this->pdc_task_model->skin_days(),
			'skin_rules' => $this->pdc_skin_suggestion_model->grouped(), 'products' => $this->pdc_item_model->products()));
	}

	/** POST hasil ("metrik|status", Skin_analysis_model::METRICS & SCALES), produk_id (produk jual Master) — migrasi 092 */
	public function saran_kulit()
	{
		$this->require_post();
		$this->load->model('pdc_skin_suggestion_model');   // juga memuat Skin_analysis_model (METRICS & SCALES)
		$rules = array('hasil' => array('Hasil cek kulit', 'required|callback__skin_result'),
			'produk_id' => array('Produk', 'required|callback__product'));
		if ( ! $this->validate($rules)) return;
		list($metrik, $status) = explode('|', (string) $this->input->post('hasil'), 2);
		$this->pdc_skin_suggestion_model->add(array('metrik' => $metrik, 'status' => $status,
			'produk_id' => (int) $this->input->post('produk_id')), $this->user['id']);
		$this->json_ok('Saran produk ditambahkan.', array('reload' => TRUE));
	}

	/** POST — hapus satu saran produk dari hasil cek kulit */
	public function hapus_saran_kulit($id = 0)
	{
		$this->require_post();
		$this->load->model('pdc_skin_suggestion_model');
		if ($this->pdc_skin_suggestion_model->delete($id)) return $this->json_ok('Saran produk dihapus.', array('reload' => TRUE));
		$this->json_error('Saran sudah tidak ada. Muat ulang halaman.', array(), 404);
	}

	/** "metrik|status": metrik LineVu yang dikenal + status pada skalanya */
	public function _skin_result($value)
	{
		$part = explode('|', (string) $value, 2);
		$def  = isset(Skin_analysis_model::METRICS[$part[0]]) ? Skin_analysis_model::METRICS[$part[0]] : NULL;
		if ($def && isset($part[1]) && in_array($part[1], Skin_analysis_model::SCALES[$def['skala']], TRUE)) return TRUE;
		$this->form_validation->set_message('_skin_result', 'Pilih hasil cek kulit dari daftar.');
		return FALSE;
	}

	/** POST hari: ajakan cek kulit N hari setelah cek kulit LineVu terakhir (kosong = mati) */
	public function cek_kulit()
	{
		$this->require_post();
		$range = 'is_natural_no_zero|greater_than_equal_to['.Pdc_task_model::SKIN_MIN_DAYS.']|less_than_equal_to['.self::MAX_DAYS.']';
		if ( ! $this->validate(array('hari' => array('Hari setelah cek kulit', 'trim|'.$range)))) return;
		$this->pdc_task_model->save_skin_days((int) $this->input->post('hari'), $this->user['id']);
		$this->json_ok('Ajakan cek kulit disimpan.', array('reload' => TRUE));
	}

	public function sinkronisasi()
	{
		$this->load->model(array('jubelio_sync_model', 'jubelio_online_sync_model', 'pdc_salesman_model'));
		$sellers = $this->pdc_salesman_model->salesmen();
		$this->_page('sinkronisasi', array('jubelio' => $this->jubelio_sync_model->status(), 'can_sync' => $this->can(self::SYNC_PERM),
			'online' => $this->jubelio_online_sync_model->status(),
			'sellers' => array('semua' => count($sellers), 'tertaut' => count(array_filter(array_column($sellers, 'user_id'))))));
	}

	/** Toko & Tim: informasi toko PDC + akun PDC; form toko hanya untuk izin pdc.toko (Admin) */
	public function toko()
	{
		$this->load->model(array('pdc_model', 'master_model'));
		$manage = $this->can('pdc.toko');
		$form   = $manage ? array('cities' => $this->master_model->cities(), 'retailers' => $this->master_model->retailers(TRUE)) : array();
		$this->_page('toko', $form + array('store' => $this->pdc_model->store(), 'team' => $this->pdc_model->team(),
			'can_manage' => $manage));
	}

	/** POST id (kosong = baru), nama, jenis, isi, aktif */
	public function simpan()
	{
		$this->require_post();
		$id = (int) $this->input->post('id');
		if ($id && ! $this->pdc_followup_model->template($id)) return $this->json_error('Template tidak ditemukan.', array(), 404);
		$rules = array(
			'nama'  => array('Nama template', 'trim|required|max_length[80]'),
			'jenis' => array('Dipakai untuk', 'required|in_list['.implode(',', array_keys(self::JENIS)).']'),
			'isi'   => array('Isi pesan', 'trim|required|max_length['.Wa_message::MAX_LENGTH.']'),
		);
		if ( ! $this->validate($rules)) return;
		$t = array_map('trim', $this->input->post(array('nama', 'jenis', 'isi'))) + array('aktif' => $this->input->post('aktif') ? 1 : 0);
		$this->pdc_followup_model->save_template($id, $t, $this->user['id']);
		$this->json_ok($id ? 'Template diperbarui.' : 'Template ditambahkan.', array('reload' => TRUE));
	}

	/** POST id (kosong = baru), nama, hari (1–365), template_id, aktif */
	public function aturan()
	{
		$this->require_post();
		$id = (int) $this->input->post('id');
		if ($id && ! $this->pdc_task_model->rule($id)) return $this->json_error('Aturan tidak ditemukan.', array(), 404);
		$rules = array(
			'nama'        => array('Nama aturan', 'trim|required|max_length[80]'),
			'hari'        => array('Hari setelah belanja', 'required|is_natural_no_zero|less_than_equal_to['.self::MAX_DAYS.']'),
			'template_id' => array('Template', 'required|callback__active_template'),
		);
		if ( ! $this->validate($rules)) return;
		$r = array('nama' => trim($this->input->post('nama')), 'hari' => (int) $this->input->post('hari'),
			'template_id' => (int) $this->input->post('template_id'), 'aktif' => $this->input->post('aktif') ? 1 : 0);
		$this->pdc_task_model->save_rule($id, $r, $this->user['id']);
		$this->json_ok($id ? 'Aturan diperbarui.' : 'Aturan ditambahkan.', array('reload' => TRUE));
	}

	/** Daftar barang Jubelio yang pernah dibeli pelanggan + lama pakai, tautan produk & saran; GET q, status (Pdc_item_model::FILTERS) */
	public function lama_pakai()
	{
		$f = array('q' => input_str($this->input->get('q')), 'status' => (string) $this->input->get('status'));
		$f['status'] = isset(Pdc_item_model::FILTERS[$f['status']]) ? $f['status'] : '';
		$total = $this->pdc_item_model->count($f);
		$pager = $this->paginate($total, Pdc_item_model::PER_PAGE) + array('total' => $total);
		$data  = array('f' => $f, 'rows' => $this->pdc_item_model->search($f, $pager['offset']),
			'products' => $this->pdc_item_model->products(), 'items' => $this->pdc_item_model->summary());
		$this->_page('produk', $data + $pager);
	}

	/** POST kode_barang, hari (kosong = tanpa pengingat), produk_id (kosong = belum ditautkan), cara_pakai (kosong = belum diisi) */
	public function simpan_lama_pakai()
	{
		$this->require_post();
		$kode = (string) $this->input->post('kode_barang');
		$nama = $this->pdc_item_model->sold($kode);
		if ($kode === '' || $nama === NULL) return $this->json_error('Barang tidak ditemukan di transaksi Jubelio.', array(), 404);
		$range = 'is_natural_no_zero|greater_than_equal_to['.Pdc_item_model::MIN_DAYS.']|less_than_equal_to['.Pdc_item_model::MAX_DAYS.']';
		$rules = array('hari' => array('Lama pakai', 'trim|'.$range), 'produk_id' => array('Produk', 'trim|callback__product'),
			'cara_pakai' => array('Cara pakai', 'trim|max_length['.Pdc_item_model::USAGE_MAX.']'));
		if ( ! $this->validate($rules)) return;
		$hari = trim((string) $this->input->post('hari'));
		$item = array('kode_barang' => $kode, 'nama_barang' => $nama, 'hari' => $hari === '' ? NULL : (int) $hari,
			'produk_id' => (int) $this->input->post('produk_id') ?: NULL,
			'cara_pakai' => trim(input_str($this->input->post('cara_pakai'))) ?: NULL);
		$this->pdc_item_model->save($item, $this->user['id']);
		$this->json_ok('Barang disimpan.', array('reload' => TRUE));
	}

	/** Produk tautan: kosong boleh; bila diisi harus produk jual di Master Produk */
	public function _product($id)
	{
		if ((string) $id === '' || isset($this->pdc_item_model->products()[(int) $id])) return TRUE;
		$this->form_validation->set_message('_product', 'Pilih produk dari Master Produk.');
		return FALSE;
	}

	/** Satu halaman (self::PAGES): di bawah Follow up atau Pengaturan — jejak & tombol Kembali ke induknya */
	protected function _page($key, array $data)
	{
		list($label, $body, $parent) = self::PAGES[$key];
		$crumb = $parent === 'follow' ? array('Follow up' => 'pdc/follow-up') : array('Pengaturan' => 'pdc/pengaturan');
		$this->render('pdc/pengaturan_isi', $data + array('body' => $body, 'label' => $label), array('title' => $label,
			'active' => $parent === 'follow' ? 'pdc_follow_up' : 'pdc_pengaturan', 'breadcrumbs' => $crumb + array($label => NULL)));
	}

	public function _active_template($id)
	{
		$t = $this->pdc_followup_model->template($id);
		if ($t && $t['aktif']) return TRUE;
		$this->form_validation->set_message('_active_template', 'Pilih template yang aktif.');
		return FALSE;
	}
}

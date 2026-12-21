<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Wa_message.php';

/**
 * Template pesan WhatsApp Primaderma Center (/pdc/template, migrasi 075): Admin & Admin PDC (izin pdc.settings).
 * Template tidak dihapus — dinonaktifkan supaya follow up lama tetap menunjuk ke templatenya. Di halaman yang sama: aturan
 * otomatis "N hari setelah belanja" (migrasi 076; sejak migrasi 088 langsung membuat follow up dari setiap belanja); juga
 * dinonaktifkan, bukan dihapus. Barang Jubelio (/pdc/template/lama-pakai): lama pakai (migrasi 080) — dasar follow up
 * "Hampir habis" — dan tautan ke Master Produk (migrasi 083) — dasar "Produk yang sering dibeli" gabungan retail & PDC di Data Customer.
 *
 * @property Pdc_followup_model $pdc_followup_model
 * @property Pdc_task_model     $pdc_task_model
 * @property Pdc_item_model     $pdc_item_model
 */
class Pdc_template extends MY_Controller {

	const PERM  = 'pdc.settings';
	const MAX_DAYS = 365;
	const JENIS = array('umum' => 'Umum', 'pemakaian' => 'Tanya hasil pemakaian', 'ulang_tahun' => 'Ulang tahun',
		'baru' => 'Sapa pelanggan baru', 'perhatian' => 'Perlu diajak kembali', 'habis' => 'Pengingat hampir habis');

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(self::PERM);
		$this->load->model(array('pdc_followup_model', 'pdc_task_model', 'pdc_item_model', 'pdc_followup_auto_model'));
	}

	public function index()
	{
		$this->render('pdc/template', array('rows' => $this->pdc_followup_model->templates(FALSE),
			'rules' => $this->pdc_task_model->rules(), 'items' => $this->pdc_item_model->summary()),
			array('title' => 'Template pesan WhatsApp', 'active' => 'pdc_template'));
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
			'products' => $this->pdc_item_model->products());
		$this->render('pdc/lama_pakai', $data + $pager, array('title' => 'Barang Jubelio', 'active' => 'pdc_template',
			'breadcrumbs' => array('Template WA' => 'pdc/template', 'Barang Jubelio' => NULL)));
	}

	/** POST kode_barang, hari (kosong = tanpa pengingat), produk_id (kosong = belum ditautkan ke Master Produk) */
	public function simpan_lama_pakai()
	{
		$this->require_post();
		$kode = (string) $this->input->post('kode_barang');
		$nama = $this->pdc_item_model->sold($kode);
		if ($kode === '' || $nama === NULL) return $this->json_error('Barang tidak ditemukan di transaksi Jubelio.', array(), 404);
		$range = 'is_natural_no_zero|greater_than_equal_to['.Pdc_item_model::MIN_DAYS.']|less_than_equal_to['.Pdc_item_model::MAX_DAYS.']';
		$rules = array('hari' => array('Lama pakai', 'trim|'.$range), 'produk_id' => array('Produk', 'trim|callback__product'));
		if ( ! $this->validate($rules)) return;
		$hari = trim((string) $this->input->post('hari'));
		$item = array('kode_barang' => $kode, 'nama_barang' => $nama, 'hari' => $hari === '' ? NULL : (int) $hari,
			'produk_id' => (int) $this->input->post('produk_id') ?: NULL);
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

	public function _active_template($id)
	{
		$t = $this->pdc_followup_model->template($id);
		if ($t && $t['aktif']) return TRUE;
		$this->form_validation->set_message('_active_template', 'Pilih template yang aktif.');
		return FALSE;
	}
}

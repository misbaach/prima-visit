<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Pembeli tanpa nomor Primaderma Center (/pdc/tanpa-nomor, migrasi 077, keputusan 16 Des 2026 —
 * docs/keputusan/2026-12-16-lengkapi-data-pdc.md): order POS yang nomor pembelinya tersamar / tidak valid. Semua peran PDC
 * (pdc.serve) mengaitkannya ke pelanggan yang ada, membuat pelanggan baru dengan nomor asli, atau menandai pembeli umum.
 * Kaitan per kontak Jubelio berlaku juga untuk order berikutnya. Membatalkan kaitan: Admin & Admin PDC.
 * Revisi UI 17 Des 2026: cari nama & urutan di antrean, Tandai umum langsung dari daftar untuk pembeli tanpa kontak.
 *
 * @property Pdc_buyer_model $pdc_buyer_model
 * @property Customer_model  $customer_model
 */
class Pdc_tanpa_nomor extends MY_Controller {

	const PERM = 'pdc.serve';
	const UNLINKERS = array(Role::ADMIN, Role::ADMIN_PDC);
	const NEW_RULES = array('nama_customer' => array('Nama', 'trim|required|max_length[150]'),
		'no_hp' => array('Nomor HP', 'required|callback__valid_hp'));

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(self::PERM);
		$this->load->model('pdc_buyer_model');
	}

	public function index()
	{
		$tab = $this->input->get('tab') === 'diproses' ? 'diproses' : 'antrean';
		$f   = array('q' => input_str($this->input->get('q')), 'urut' => input_str($this->input->get('urut')));
		$m   = $this->pdc_buyer_model;
		$total  = $m->count($tab, $f);
		$paging = $this->paginate($total, Pdc_buyer_model::PER_PAGE);
		$this->render('pdc/tanpa_nomor', array('tab' => $tab, 'f' => $f, 'total' => $total,
			'rows' => $m->search($tab, $paging['offset'], $f),
			'counts' => array('antrean' => $m->count('antrean'), 'diproses' => $m->count('diproses')),
			'can_unlink' => $this->_can_unlink()) + $paging, array('title' => 'Pembeli tanpa nomor', 'active' => 'pdc_tanpa_nomor'));
	}

	/** Halaman satu kelompok pembeli: transaksinya, cari pelanggan untuk dikaitkan (?q=), atau buat pelanggan baru */
	public function kaitkan($key = '')
	{
		$g = $this->pdc_buyer_model->group($key);
		if ( ! $g) show_404();
		$q = input_str($this->input->get('q'));
		$this->render('pdc/tanpa_nomor_kaitkan', array('g' => $g, 'key' => $key, 'q' => $q,
			'candidates' => strlen($q) >= 3 ? $this->pdc_buyer_model->candidates($q) : array()),
			array('title' => 'Kaitkan pembeli', 'active' => 'pdc_tanpa_nomor',
				'breadcrumbs' => array('Pembeli tanpa nomor' => 'pdc/tanpa-nomor', $g['nama'] ?: 'Pembeli' => NULL)));
	}

	/** POST kunci, customer_id */
	public function simpan()
	{
		$this->require_post();
		$g = $this->_open_group();
		if ( ! $g) return;
		$c = $this->customer_model->find($this->input->post('customer_id'));
		if ( ! $c) return $this->json_error('Pelanggan tidak ditemukan.', array(), 404);
		$n = $this->pdc_buyer_model->link($g['kunci'], $c['id'], $this->user['id']);
		$this->json_ok(angka($n).' transaksi dikaitkan ke '.$c['nama_customer'].'.', array('redirect' => site_url('pdc/tanpa-nomor')));
	}

	/** POST kunci, nama_customer, no_hp — nomor yang sudah terdaftar dikaitkan ke pelanggan pemiliknya */
	public function baru()
	{
		$this->require_post();
		$g = $this->_open_group();
		if ( ! $g) return;
		if ( ! $this->validate(self::NEW_RULES)) return;
		$p    = $this->input->post();
		$c    = $this->pdc_buyer_model->link_new($g['kunci'], normalize_hp($p['no_hp']), $p['nama_customer'], $this->user['id']);
		$name = $this->customer_model->find($c['id'])['nama_customer'];
		$this->json_ok($c['baru'] ? 'Pelanggan baru '.$name.' dibuat & dikaitkan.'
			: 'Nomor ini sudah milik '.$name.' — transaksi dikaitkan ke sana.', array('redirect' => site_url('pdc/tanpa-nomor')));
	}

	public function _valid_hp($hp)
	{
		if (preg_match('/^08\d{8,11}$/', normalize_hp($hp))) return TRUE;
		$this->form_validation->set_message('_valid_hp', 'Nomor HP tidak valid (contoh 0812xxxxxxxx).');
		return FALSE;
	}

	/** POST kunci */
	public function umum()
	{
		$this->require_post();
		$g = $this->_open_group();
		if ( ! $g) return;
		$this->pdc_buyer_model->mark_general($g['kunci'], $this->user['id']);
		$this->json_ok('Ditandai pembeli umum.', array('redirect' => site_url('pdc/tanpa-nomor')));
	}

	/** POST kunci — Admin & Admin PDC */
	public function batal()
	{
		$this->require_post();
		if ( ! $this->_can_unlink()) return $this->json_error('Hanya Admin atau Admin PDC yang bisa membatalkan kaitan.', array(), 403);
		$g = $this->pdc_buyer_model->group($this->input->post('kunci'));
		if ( ! $g || ! $g['kaitan']) return $this->json_error('Kaitan ini sudah tidak ada. Muat ulang halaman.', array(), 409);
		$this->pdc_buyer_model->unlink($g['kunci']);
		$this->json_ok('Kaitan dibatalkan — pembeli kembali ke antrean.', array('reload' => TRUE));
	}

	/** Kelompok dari POST kunci yang masih di antrean (belum dikaitkan / ditandai); NULL = respons galat sudah dikirim */
	protected function _open_group()
	{
		$g = $this->pdc_buyer_model->group($this->input->post('kunci'));
		if ($g && ! $g['kaitan'] && ! $g['customer_id']) return $g;
		$this->json_error('Pembeli ini sudah diproses. Muat ulang halaman.', array(), 409);
		return NULL;
	}

	protected function _can_unlink()
	{
		return in_array($this->user['role'], self::UNLINKERS, TRUE);
	}
}

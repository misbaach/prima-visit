<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * LogBook: input oleh BA saat kunjungan, riwayat (BA: miliknya; TL/Admin: wilayahnya), ekspor Excel,
 * dan pencarian customer lama untuk isi otomatis form.
 *
 * @property Logbook_model  $logbook_model
 * @property Customer_model $customer_model
 * @property Area_model     $area_model
 * @property Master_model   $master_model
 */
class Logbook extends MY_Controller {

	const PER_PAGE     = 15;
	const EXPORT_LIMIT = 10000;

	const EXPORT_HEADER = array('ID', 'Tanggal', 'Jam', 'Beauty Advisor', 'Toko', 'Customer', 'No. HP', 'Gender', 'Tanggal Lahir', 'Umur', 'Tipe Kulit',
		'Kebutuhan Kulit', 'Kebutuhan Lain', 'Skincare Sebelumnya', 'Detail Alamat', 'Kecamatan', 'Kabupaten/Kota', 'Provinsi', 'Topik Edukasi', 'Produk',
		'Follow-up', 'Catatan Follow-up');

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('logbook_model', 'stock_model', 'visit_model', 'area_model', 'customer_model'));
	}

	public function index()
	{
		$this->require_perm(array('logbook.view_own', 'logbook.view_all'));
		$filter = $this->_filters();
		$query  = $filter + array('scope_ba' => $this->_scope_ba());
		$total  = $this->logbook_model->search_count($query);
		$paging = $this->paginate($total, self::PER_PAGE);
		$rows   = $this->logbook_model->search($query + array('limit' => self::PER_PAGE, 'offset' => $paging['offset']));
		$this->render('logbook/index', array('rows' => $rows, 'f' => $filter, 'total' => $total) + $paging + $this->_filter_options(),
			array('title' => 'Riwayat LogBook', 'active' => 'logbook'));
	}

	public function export()
	{
		$this->require_perm('laporan.export');
		$filter = $this->_filters();
		$rows   = $this->logbook_model->search($filter + array('scope_ba' => $this->_scope_ba(), 'limit' => self::EXPORT_LIMIT));
		$this->xlsx('logbook_'.$filter['dari'].'_'.$filter['sampai'], self::EXPORT_HEADER, array_map(array($this, '_export_row'), $rows), 'LogBook');
	}

	public function tambah()
	{
		$this->require_perm('logbook.create');
		$visit = $this->visit_model->today_card($this->user['id']);
		$this->render('logbook/tambah', array(
			'visit'    => $visit,
			'products' => $this->stock_model->logbook_products(isset($visit['store_id']) ? $visit['store_id'] : 0),
			'provinsi' => $this->area_model->provinces(),
			'opsi'     => array('gender' => Customer_model::GENDERS, 'tipe_kulit' => Customer_model::SKIN_TYPES, 'kebutuhan' => Customer_model::SKIN_NEEDS),
			'topics'   => Logbook_model::TOPICS,
		), array('title' => 'Input LogBook', 'active' => 'logbook_add', 'breadcrumbs' => array('Kunjungan Hari Ini' => 'kunjungan', 'Input LogBook' => NULL)));
	}

	public function simpan()
	{
		$this->require_perm('logbook.create');
		$this->require_post();
		if ( ! $this->validate($this->_form_rules())) return;
		$items  = $this->input->post('items');
		$result = $this->logbook_model->create($this->user['id'], $this->_entry(), is_array($items) ? $items : array());
		$this->json_ok('LogBook '.$this->input->post('nama_customer').' tersimpan.', $result);
	}

	/** Customer lama berdasarkan nomor HP (isi otomatis form + riwayat); NULL bila nomor belum lengkap / belum pernah tercatat */
	public function cari_customer()
	{
		$this->require_perm('logbook.create');
		$hp = normalize_hp($this->input->get('hp'));
		$this->json(array('ok' => TRUE, 'customer' => strlen($hp) < 10 ? NULL : $this->customer_model->lookup($hp)));
	}

	/* ------------------------------------------------------------------
	 * Daftar & ekspor
	 * ------------------------------------------------------------------ */

	/** BA (tanpa logbook.view_all) hanya melihat LogBook miliknya */
	protected function _scope_ba()
	{
		return $this->can('logbook.view_all') ? NULL : $this->user['id'];
	}

	protected function _filters()
	{
		return array(
			'q'      => trim((string) $this->input->get('q')),
			'dari'   => $this->date_param('dari', date('Y-m-d', strtotime('-13 days'))),
			'sampai' => $this->date_param('sampai', date('Y-m-d')),
			'toko'   => (int) $this->input->get('toko'),
			'ba'     => (int) $this->input->get('ba'),
		);
	}

	/** Pilihan filter toko & BA (BA hanya untuk yang melihat semua LogBook) */
	protected function _filter_options()
	{
		$this->load->model('master_model');
		$all = $this->can('logbook.view_all');
		return array('all' => $all, 'stores' => $this->master_model->stores(), 'bas' => $all ? $this->user_model->bas() : array(), 'can_export' => $this->can('laporan.export'));
	}

	/** Satu baris Excel sesuai EXPORT_HEADER */
	protected function _export_row(array $lb)
	{
		return array(
			$lb['id'], $lb['tanggal'], $lb['jam_kunjungan'], $lb['ba_nama'], $lb['toko_nama'],
			$lb['nama_customer'], $lb['no_hp'], $lb['gender'], $lb['tanggal_lahir'], $lb['umur'], $lb['tipe_kulit'],
			implode(', ', $lb['kebutuhan']), $lb['kebutuhan_lain'], $lb['skincare_sebelumnya'],
			$lb['alamat'], $lb['kecamatan'], $lb['kabupaten'], $lb['provinsi'],
			$lb['topik_edukasi'], implode(', ', $lb['ringkas']), $lb['tanggal_follow_up'], $lb['catatan_follow_up'],
		);
	}

	/* ------------------------------------------------------------------
	 * Form input
	 * ------------------------------------------------------------------ */

	/** Isian form untuk Logbook_model::create() */
	protected function _entry()
	{
		return $this->input->post(array('no_hp', 'nama_customer', 'jam_kunjungan', 'topik_edukasi', 'tanggal_follow_up', 'catatan_follow_up'))
			+ array('profile' => Customer_model::profile($this->input->post()));
	}

	protected function _form_rules()
	{
		return array_merge($this->_customer_rules(), $this->_address_rules(), $this->_visit_rules());
	}

	protected function _customer_rules()
	{
		return array(
			'no_hp'               => array('Nomor HP', 'trim|required|max_length[25]|callback__valid_phone'),
			'nama_customer'       => array('Nama customer', 'trim|required|max_length[150]'),
			'gender'              => array('Gender', 'required|in_list['.implode(',', Customer_model::GENDERS).']'),
			'tanggal_lahir'       => array('Tanggal lahir', 'callback__valid_birth_date'),
			'tipe_kulit'          => array('Tipe kulit', 'in_list['.implode(',', Customer_model::SKIN_TYPES).']'),
			'skincare_sebelumnya' => array('Skincare sebelumnya', 'trim|max_length[255]'),
			'kebutuhan_lain'      => array('Kebutuhan lain', 'trim|max_length[255]'),
		);
	}

	protected function _address_rules()
	{
		return array(
			'provinsi_kode'  => array('Provinsi', 'required|regex_match[/^\d{2}$/]'),
			'kabupaten_kode' => array('Kabupaten/Kota', 'required|regex_match[/^\d{2}\.\d{2}$/]'),
			'kecamatan_kode' => array('Kecamatan', 'required|regex_match[/^\d{2}\.\d{2}\.\d{2}$/]|callback__valid_district'),
			'alamat'         => array('Detail alamat', 'trim|max_length[255]'),
		);
	}

	/** Jam & topik wajib; follow-up hanya diperiksa bila tanggalnya diisi */
	protected function _visit_rules()
	{
		$rules = array(
			'jam_kunjungan' => array('Jam kunjungan', array('required', 'regex_match[/^([01]\d|2[0-3]):[0-5]\d$/]')),
			'topik_edukasi' => array('Topik edukasi', 'trim|required|min_length[3]|max_length[2000]'),
		);
		if ( ! $this->input->post('tanggal_follow_up')) return $rules;
		return $rules + array(
			'tanggal_follow_up' => array('Tanggal follow-up', 'callback__future_date'),
			'catatan_follow_up' => array('Catatan follow-up', 'trim|max_length[1000]'),
		);
	}

	/* Callback form_validation (diawali "_" sehingga tidak bisa dibuka sebagai URL) */

	public function _valid_phone($hp)
	{
		$digits = normalize_hp($hp);
		if (strlen($digits) >= 10 && strlen($digits) <= 15 && $digits[0] === '0') return TRUE;
		$this->form_validation->set_message('_valid_phone', 'Nomor HP harus 10–15 digit dan diawali 0 atau +62.');
		return FALSE;
	}

	/** Kecamatan harus ada dan sesuai dengan kabupaten/kota & provinsi yang dipilih */
	public function _valid_district($kode)
	{
		$area = $this->area_model->district($kode);
		if ($area && $area['kabupaten_kode'] === $this->input->post('kabupaten_kode') && $area['provinsi_kode'] === $this->input->post('provinsi_kode')) return TRUE;
		$this->form_validation->set_message('_valid_district', 'Pilih kecamatan yang sesuai dengan kabupaten/kota dan provinsinya.');
		return FALSE;
	}

	/** Opsional; bila diisi harus tanggal sah antara 1900 dan hari ini */
	public function _valid_birth_date($date)
	{
		if ($date === NULL || $date === '') return TRUE;
		$parsed = DateTime::createFromFormat('!Y-m-d', $date);
		if ($parsed && $parsed->format('Y-m-d') === $date && $date >= '1900-01-01' && $date <= date('Y-m-d')) return TRUE;
		$this->form_validation->set_message('_valid_birth_date', 'Tanggal lahir tidak valid (tidak boleh setelah hari ini).');
		return FALSE;
	}

	public function _future_date($date)
	{
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && $date > date('Y-m-d')) return TRUE;
		$this->form_validation->set_message('_future_date', 'Tanggal follow-up harus setelah hari ini.');
		return FALSE;
	}
}

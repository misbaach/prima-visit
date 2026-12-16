<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Data Customer (migrasi 032 & 034): kode customer, asal bergabung, toko yang pernah didatangi, status (Baru / Aktif / Tidak aktif) & riwayat.
 * Buku customer bersama (migrasi 071): semua role (customer.view) — lapangan maupun Primaderma Center — melihat semua customer
 * se-Indonesia, termasuk riwayat retail & PDC; hanya lihat, ubah data hanya Admin (customer.edit). Kunjungan & belanja per unit.
 * @property Customer_model $customer_model
 * @property Master_model   $master_model
 */
class Customer extends MY_Controller {

	const EXPORT_HEADER = array('Kode', 'Nama', 'No. HP', 'Status', 'Tanggal Bergabung', 'Toko Bergabung', 'Kota Bergabung', 'BA yang Mencatat', 'Lewat',
		'Kunjungan Retail', 'Belanja Retail (Rp)', 'Kunjungan PDC', 'Belanja PDC (Rp)', 'Terakhir Datang', 'Toko Terakhir',
		'Toko yang Pernah Didatangi');

	public function __construct()
	{
		parent::__construct();
		$this->require_perm('customer.view');
		$this->load->model(array('customer_model', 'master_model'));
	}

	public function index()
	{
		$f      = $this->_filters();
		$opts   = $this->_options($f);
		if ( ! isset($opts['stores'][$f['toko']])) $f['toko'] = 0;   // toko di luar kota terpilih diabaikan
		$total  = $this->customer_model->search_count($f);
		$paging = $this->paginate($total, Customer_model::PER_PAGE);
		$rows   = $this->customer_model->search($f + array('offset' => $paging['offset']));
		$this->render('customer/index', array('rows' => $rows, 'f' => $f, 'total' => $total, 'counts' => $this->customer_model->status_counts($f))
			+ $paging + $opts, array('title' => 'Data Customer', 'active' => 'customer'));
	}

	public function lihat($id = 0)
	{
		$c = $this->customer_model->find($id);
		if ( ! $c) show_404();
		$skin = $this->can('analisis_kulit.view_all') ? 'analisis-kulit' : ($this->can('pdc.linevu') ? 'pdc/analisis-kulit' : NULL);
		$can  = array('can_analysis' => $skin !== NULL, 'skin_base' => $skin,
			'can_logbook' => $this->can('logbook.view_all') || $this->can('logbook.view_own'), 'can_pdc' => $this->can('pdc.serve'));
		$this->render('customer/lihat', array('c' => $c, 'edit' => $this->_edit_data($c)) + $can
			+ $this->customer_model->overview($c['id']), array('title' => $c['nama_customer'], 'active' => 'customer', 'breadcrumbs' => array('Data Customer' => 'customer', $c['kode'] => NULL)));
	}

	/** Perbaikan data customer oleh Admin (fitur 6): nama, no HP, gender, tanggal lahir, alamat — di form LogBook terkunci */
	public function ubah($id = 0)
	{
		$this->require_perm('customer.edit');
		$this->require_post();
		if ( ! $this->customer_model->find($id)) show_404();
		if ( ! $this->validate($this->_edit_rules())) return;
		$this->customer_model->update_profile($id, $this->input->post(array('nama_customer', 'no_hp', 'gender', 'tanggal_lahir', 'alamat', 'kecamatan_kode')));
		$this->json_ok('Data customer diperbarui.', array('reload' => TRUE));
	}

	public function _valid_district_or_empty($kode)
	{
		$this->load->model('area_model');
		if ($kode === NULL || $kode === '' || $this->area_model->district($kode)) return TRUE;
		$this->form_validation->set_message('_valid_district_or_empty', 'Pilih kecamatan dari daftar.');
		return FALSE;
	}

	protected function _edit_rules()
	{
		$this->load->library('field_rules');
		return array(
			'nama_customer'  => array('Nama customer', 'trim|required|max_length[150]'),
			'no_hp'          => array('Nomor HP', array('trim', 'required', 'max_length[25]', $this->field_rules->rule('valid_phone'))),
			'gender'         => array('Gender', 'in_list['.implode(',', Customer_model::GENDERS).']'),
			'tanggal_lahir'  => array('Tanggal lahir', array($this->field_rules->rule('valid_birth_date'))),
			'alamat'         => array('Detail alamat', 'trim|max_length[255]'),
			'kecamatan_kode' => array('Kecamatan', 'callback__valid_district_or_empty'),
		);
	}

	/** Isian awal modal "Ubah data" (Admin): wilayah tersimpan + daftar provinsi */
	protected function _edit_data(array $c)
	{
		if ( ! $this->can('customer.edit')) return NULL;
		$this->load->model('area_model');
		$area = $c['kecamatan_kode'] ? $this->area_model->district($c['kecamatan_kode']) : NULL;
		return array('provinsi' => $this->area_model->provinces(), 'area' => $area);
	}

	public function export()
	{
		$this->require_perm('laporan.export');
		$f = $this->_filters() + array('kota_in' => $this->region_ids);   // TL: hanya customer yang bergabung / pernah datang di kotanya; Admin: semua
		$this->stream_xlsx(array('file' => 'customer_'.date('Y-m-d'), 'header' => self::EXPORT_HEADER, 'title' => 'Customer', 'total' => $this->customer_model->search_count($f)), function ($limit, $offset) use ($f) {
			$rows = $this->customer_model->search($f + array('limit' => $limit, 'offset' => $offset));
			$toko = $this->customer_model->store_names(array_column($rows, 'id'));
			return array_map(function ($c) use ($toko) { return $this->_export_row($c, $toko); }, $rows);
		});
	}

	protected function _filters()
	{
		$status = input_str($this->input->get('status'));
		return array(
			'q'      => mb_substr(trim(input_str($this->input->get('q'))), 0, 60),
			'kota'   => (int) $this->input->get('kota'),
			'toko'   => (int) $this->input->get('toko'),
			'status' => isset(Customer_model::STATUSES[$status]) ? $status : '',
			'dari'   => $this->date_param('dari', ''),
			'sampai' => $this->date_param('sampai', ''),
		);
	}

	/** Semua kota se-Indonesia (di luar batas wilayah login); pilihan toko mengikuti kota yang dipilih */
	protected function _options(array $f)
	{
		return MY_Model::within(NULL, function () use ($f) {
			return array('cities' => $this->master_model->cities(), 'stores' => $this->master_model->stores(FALSE, $f['kota'] ?: NULL), 'can_export' => $this->can('laporan.export'));
		});
	}

	protected function _export_row(array $c, array $toko)
	{
		return array($c['kode'], $c['nama_customer'], $c['no_hp'], $c['status'], $c['bergabung_pada'], $c['toko_bergabung'], $c['kota_bergabung'], $c['ba_bergabung'],
			$c['bergabung_via'], (int) $c['kunjungan'], (int) $c['total_belanja'], (int) $c['pdc_kunjungan'], (int) $c['pdc_belanja'],
			$c['terakhir_datang'], $c['toko_terakhir'], isset($toko[$c['id']]) ? $toko[$c['id']] : '');
	}
}

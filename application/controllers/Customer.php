<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Data Customer (migrasi 032): kode customer, asal bergabung, status (Baru / Aktif / Tidak aktif) & riwayat.
 * Semua role (customer.view); BA melihat customer di kota tugasnya, role berwilayah sesuai wilayahnya.
 * @property Customer_model $customer_model
 * @property Master_model   $master_model
 */
class Customer extends MY_Controller {

	const EXPORT_LIMIT  = 10000;
	const EXPORT_HEADER = array('Kode', 'Nama', 'No. HP', 'Status', 'Tanggal Bergabung', 'Toko Bergabung', 'Kota Bergabung', 'BA yang Mencatat', 'Lewat',
		'Kunjungan', 'Total Belanja (Rp)', 'Terakhir Datang', 'Toko Terakhir');

	public function __construct()
	{
		parent::__construct();
		$this->require_perm('customer.view');
		$this->load->model(array('customer_model', 'master_model'));
	}

	public function index()
	{
		$f      = $this->_filters();
		$total  = $this->customer_model->search_count($f, $this->_cities());
		$paging = $this->paginate($total, Customer_model::PER_PAGE);
		$rows   = $this->customer_model->search($f + array('offset' => $paging['offset']), $this->_cities());
		$this->render('customer/index', array('rows' => $rows, 'f' => $f, 'total' => $total, 'counts' => $this->customer_model->status_counts($f, $this->_cities()))
			+ $paging + $this->_options(), array('title' => 'Data Customer', 'active' => 'customer'));
	}

	public function lihat($id = 0)
	{
		$c = $this->customer_model->find($id, $this->_cities());
		if ( ! $c) show_404();
		$this->render('customer/lihat', array('c' => $c, 'can_analysis' => $this->can_any(array('analisis_kulit.import', 'analisis_kulit.view_all')))
			+ $this->customer_model->overview($c['id']), array('title' => $c['nama_customer'], 'active' => 'customer', 'breadcrumbs' => array('Data Customer' => 'customer', $c['kode'] => NULL)));
	}

	public function export()
	{
		$this->require_perm('laporan.export');
		$rows = $this->customer_model->search($this->_filters() + array('limit' => self::EXPORT_LIMIT), $this->_cities());
		$this->xlsx('customer_'.date('Y-m-d'), self::EXPORT_HEADER, array_map(array($this, '_export_row'), $rows), 'Customer');
	}

	/** BA: kota tugasnya; role lain: batas wilayah login (NULL) */
	protected function _cities()
	{
		return $this->is_role('ba') ? array((int) $this->user['kota_id']) : NULL;
	}

	protected function _filters()
	{
		$status = (string) $this->input->get('status');
		return array(
			'q'      => mb_substr(trim((string) $this->input->get('q')), 0, 60),
			'kota'   => (int) $this->input->get('kota'),
			'toko'   => (int) $this->input->get('toko'),
			'status' => isset(Customer_model::STATUSES[$status]) ? $status : '',
			'dari'   => $this->date_param('dari', ''),
			'sampai' => $this->date_param('sampai', ''),
		);
	}

	protected function _options()
	{
		$kota = $this->is_role('ba') ? $this->user['kota_id'] : NULL;
		return array('cities' => $kota ? array() : $this->master_model->cities(), 'stores' => $this->master_model->stores(FALSE, $kota), 'can_export' => $this->can('laporan.export'));
	}

	protected function _export_row(array $c)
	{
		return array($c['kode'], $c['nama_customer'], $c['no_hp'], $c['status'], $c['bergabung_pada'], $c['toko_bergabung'], $c['kota_bergabung'], $c['ba_bergabung'],
			$c['bergabung_via'], (int) $c['kunjungan'], (int) $c['total_belanja'], $c['terakhir_datang'], $c['toko_terakhir']);
	}
}

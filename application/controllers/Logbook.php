<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * @property Logbook_model  $logbook_model
 * @property Customer_model $customer_model
 * @property Area_model     $area_model
 * @property Master_model   $master_model
 * @property Photo_upload   $photo_upload
 * @property Logbook_edit_model $logbook_edit_model
 * @property User_model     $user_model
 */
class Logbook extends MY_Controller {

	protected $read_only_session = array('foto');

	const PER_PAGE     = 15;
	const EXPORT_HEADER = array('ID', 'Tanggal', 'Jam', 'Beauty Advisor', 'Toko', 'Kode Customer', 'Customer', 'No. HP', 'Bergabung', 'Toko Bergabung', 'Kota Bergabung', 'Gender', 'Tanggal Lahir', 'Umur', 'Tipe Kulit',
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
		$query = $this->_filters() + array('scope_ba' => $this->_scope_ba());
		$after = NULL;   // lanjut dari baris terakhir halaman sebelumnya (bukan OFFSET — tetap cepat di halaman ke-50)
		$this->stream_xlsx(array('file' => 'logbook_'.$query['dari'].'_'.$query['sampai'], 'header' => self::EXPORT_HEADER, 'title' => 'LogBook', 'total' => $this->logbook_model->search_count($query)), function ($limit) use ($query, &$after) {
			$rows = $this->logbook_model->search($query + array('limit' => $limit, 'after' => $after));
			if ($rows) $after = array(end($rows)['tanggal'], end($rows)['jam_kunjungan'], end($rows)['id']);
			return array_map(array($this, '_export_row'), $rows);
		});
	}

	public function tambah()
	{
		$this->require_perm('logbook.create');
		$choice = $this->visit_model->store_choice($this->user, $this->input->get('toko'));
		$this->render('logbook/tambah', $choice + $this->_form_data($choice['store'] ? (int) $choice['store']['id'] : 0),
			array('title' => 'Input LogBook', 'active' => 'logbook_add'));
	}

	/** Pilihan form Input LogBook; kecamatan bawaan "sesuai toko" = kabupaten customer toko itu (revisi UI 25 Des 2026) */
	protected function _form_data($store)
	{
		$area = $store ? $this->area_model->usual_regency($store) : NULL;
		return array(
			'products'  => $this->stock_model->logbook_products($store),
			'area'      => $area,
			'districts' => $area ? $this->area_model->districts($area['kabupaten_kode']) : array(),
			'provinsi'  => $this->area_model->provinces(),
			'opsi'      => array('gender' => Customer_model::GENDERS, 'tipe_kulit' => Customer_model::SKIN_TYPES,
				'kebutuhan' => Customer_model::SKIN_NEEDS),
			'topics'    => Logbook_model::TOPICS,
		);
	}

	public function simpan()
	{
		$this->require_perm('logbook.create');
		$this->require_post();
		$this->reject_repeat();
		$input  = array_merge($this->input->post(), $this->customer_model->locked_input(input_str($this->input->post('no_hp'))));   // customer lama: profil terkunci (fitur 6)
		$input['tanggal'] = input_str($this->input->post('tanggal')) ?: date('Y-m-d');   // tanggal kunjungan; kosong (form lama) = hari ini
		$rules = array('tanggal' => array('Tanggal kunjungan', 'callback__visit_date')) + $this->_customer_rules();
		if ( ! $this->validate(array_merge($rules, $this->_address_rules(), $this->_visit_rules()), $input)) return;
		$items  = $this->input->post('items');
		$result = $this->_create_with_photo($input, is_array($items) ? $items : array());
		$this->json_ok('LogBook '.nama_besar($input['nama_customer']).' tersimpan.', $result);
	}

	/**
	 * Foto bersama customer (opsional) — aturannya sama dengan daftar LogBook: BA hanya miliknya, TL/MR/Admin di wilayahnya,
	 * peran lain (mis. PDC) ditolak. LogBook di luar jangkauan dijawab 404, jadi keberadaannya tidak bisa ditebak.
	 */
	public function foto($id = 0)
	{
		$this->require_perm(array('logbook.view_own', 'logbook.view_all'));
		$this->load->library('photo_upload');
		$file = $this->photo_upload->path($this->logbook_model->photo_of($id, $this->_scope_ba()));
		if ( ! $file) return $this->_not_found();
		$this->photo_upload->send($file);
	}

	/** Foto disimpan dulu (bila ada), lalu LogBook; foto dihapus lagi bila LogBook gagal disimpan (mis. stok berubah) */
	protected function _create_with_photo(array $input, array $items)
	{
		$this->load->library('photo_upload');
		$file = $this->photo_upload->posted('foto');
		$foto = $file ? $this->_for_field('foto', function () use ($file) { return $this->photo_upload->save($file, 'logbook', 'Foto bersama customer'); }) : NULL;
		return $this->photo_upload->rollback_on_failure(array($foto), function () use ($input, $foto, $items) {
			return $this->logbook_model->create($this->user, $this->_entry($input) + array('foto' => $foto), $items);
		});
	}

	/** Edit LogBook oleh Admin (izin logbook.edit, migrasi 105) — semua isian; stok, customer & follow up ikut dikoreksi */
	public function ubah($id = 0)
	{
		$this->require_perm('logbook.edit');
		$this->load->model('logbook_edit_model');
		$lb = $this->logbook_edit_model->find($id);
		if ( ! $lb) return $this->_not_found();
		$data = array('lb' => $lb, 'history' => $this->logbook_edit_model->history($lb['id'])) + $this->_edit_options($lb);
		$this->render('logbook/ubah', $data, array('title' => 'Edit LogBook #'.$lb['id'], 'active' => 'logbook',
			'breadcrumbs' => array('Riwayat LogBook' => site_url('logbook'), 'Edit #'.$lb['id'] => NULL)));
	}

	public function perbarui($id = 0)
	{
		$this->require_perm('logbook.edit');
		$this->require_post();
		$this->load->model('logbook_edit_model');
		$missing = 'LogBook tidak ditemukan — mungkin sudah dihapus.';
		if ( ! $this->logbook_edit_model->find($id)) return $this->json_error($missing, array(), 404);
		$input = $this->input->post();
		if ( ! $this->validate($this->_edit_rules(), $input)) return;
		$items  = $this->input->post('items');
		$result = $this->_update_with_photo((int) $id, array('items' => is_array($items) ? $items : array()) + $input);
		$this->json_ok('LogBook #'.(int) $id.' diperbarui ('.$result['perubahan'].' isian berubah).',
			array('redirect' => site_url('logbook/ubah/'.(int) $id)));
	}

	/** Foto baru disimpan dulu & dihapus lagi bila gagal; foto lama dihapus setelah perubahan tersimpan */
	protected function _update_with_photo($id, array $input)
	{
		$this->load->library('photo_upload');
		$old  = $this->logbook_edit_model->find($id)['foto'];
		$file = $this->photo_upload->posted('foto');
		$save = function () use ($file) { return $this->photo_upload->save($file, 'logbook', 'Foto bersama customer'); };
		$new  = $file ? $this->_for_field('foto', $save) : NULL;
		$foto = $new ?: ( ! empty($input['hapus_foto']) ? NULL : $old);
		$result = $this->photo_upload->rollback_on_failure(array($new), function () use ($id, $input, $foto) {
			return $this->logbook_edit_model->update($id, array('foto' => $foto) + $input, $this->user['id']);
		});
		if ($result['foto_lama']) $this->photo_upload->delete($result['foto_lama']);
		return $result;
	}

	protected function _edit_options(array $lb)
	{
		$this->load->model(array('master_model', 'user_model'));
		$area = $lb['area'];
		return array(
			'products'  => $this->master_model->products(),
			'bas'       => $this->user_model->bas(),
			'stores'    => $this->master_model->stores(TRUE) + array($lb['store_id'] => array('id' => $lb['store_id'],
				'nama_toko' => $lb['nama_toko'], 'nama_kota' => '')),
			'provinsi'  => $this->area_model->provinces(),
			'kabupaten' => $area ? $this->area_model->regencies($area['provinsi_kode']) : array(),
			'kecamatan' => $area ? $this->area_model->districts($area['kabupaten_kode']) : array(),
			'opsi'      => array('kebutuhan' => Customer_model::SKIN_NEEDS),
			'topics'    => Logbook_model::TOPICS,
		);
	}

	protected function _edit_rules()
	{
		$this->load->library('field_rules');
		$rules = array(
			'tanggal'       => array('Tanggal', 'required|callback__past_date'),
			'ba_id'         => array('Beauty Advisor', 'required|is_natural_no_zero'),
			'no_hp'         => array('Nomor HP', array('trim', 'required', 'max_length[25]', $this->field_rules->rule('valid_phone'))),
			'nama_customer' => array('Nama customer', 'trim|required|max_length[150]'),
			'kebutuhan_lain' => array('Kebutuhan lain', 'trim|max_length[255]'),
			'alasan'        => array('Alasan perubahan', 'trim|required|min_length[5]|max_length['.Logbook_edit_model::REASON_MAX.']'),
			'catatan_follow_up' => array('Catatan follow-up', 'trim|max_length[1000]'),
		);
		$rules = $rules + array_diff_key($this->_visit_rules(), array('tanggal_follow_up' => 1)) + $this->_address_rules();
		if ( ! $this->input->post('tanggal_follow_up')) return $rules;
		return $rules + array('tanggal_follow_up' => array('Tanggal follow-up', 'callback__valid_date'));
	}

	public function cari_customer()
	{
		$this->require_perm('logbook.create');
		$hp = normalize_hp($this->input->get('hp'));
		$this->json(array('ok' => TRUE, 'customer' => strlen($hp) < 10 ? NULL : $this->customer_model->lookup($hp)));
	}

	protected function _scope_ba()
	{
		return $this->can('logbook.view_all') ? NULL : $this->user['id'];
	}

	protected function _filters()
	{
		return array(
			'q'      => trim(input_str($this->input->get('q'))),
			'dari'   => $this->date_param('dari', date('Y-m-d', strtotime('-13 days'))),
			'sampai' => $this->date_param('sampai', date('Y-m-d')),
			'toko'   => $this->_store_filter(),
			'ba'     => (int) $this->input->get('ba'),
		);
	}

	/** Filter toko; TL yang membuka daftar tanpa filter apa pun langsung melihat toko kunjungannya hari ini (bila ada) */
	protected function _store_filter()
	{
		$fresh = (string) $this->input->server('QUERY_STRING') === '' && $this->is_role(Role::TL);
		if ($fresh) $this->load->model('tl_visit_model');
		return $fresh ? $this->tl_visit_model->today_store_id($this->user['id']) : (int) $this->input->get('toko');
	}

	protected function _filter_options()
	{
		$this->load->model('master_model');
		$all = $this->can('logbook.view_all');
		return array('all' => $all, 'stores' => $this->master_model->stores(), 'bas' => $all ? $this->user_model->bas() : array(),
			'can_export' => $this->can('laporan.export'), 'can_edit' => $this->can('logbook.edit'));
	}

	protected function _export_row(array $lb)
	{
		return array(
			$lb['id'], $lb['tanggal'], $lb['jam_kunjungan'], $lb['ba_nama'], $lb['toko_nama'], $lb['kode_customer'],
			$lb['nama_customer'], $lb['no_hp'], $lb['bergabung_pada'], $lb['toko_bergabung'], $lb['kota_bergabung'], $lb['gender'], $lb['tanggal_lahir'], $lb['umur'], $lb['tipe_kulit'],
			implode(', ', $lb['kebutuhan']), $lb['kebutuhan_lain'], $lb['skincare_sebelumnya'],
			$lb['alamat'], $lb['kecamatan'], $lb['kabupaten'], $lb['provinsi'],
			$lb['topik_edukasi'], implode(', ', $lb['ringkas']), $lb['tanggal_follow_up'], $lb['catatan_follow_up'],
		);
	}

	/** @param array $input POST + profil terkunci customer lama (simpan()) */
	protected function _entry(array $input)
	{
		$keys = array('store_id', 'tanggal', 'no_hp', 'nama_customer', 'jam_kunjungan', 'topik_edukasi',
			'tanggal_follow_up', 'catatan_follow_up');
		return array_merge(array_fill_keys($keys, NULL), array_intersect_key($input, array_flip($keys))) + array('profile' => Customer_model::profile($input));
	}

	protected function _customer_rules()
	{
		$this->load->library('field_rules');
		return array(
			'no_hp'               => array('Nomor HP',
				array('trim', 'required', 'max_length[25]', $this->field_rules->rule('valid_phone'))),
			'nama_customer'       => array('Nama customer', 'trim|required|max_length[150]'),
			'gender'              => array('Gender', 'required|in_list['.implode(',', Customer_model::GENDERS).']'),
			'tanggal_lahir'       => array('Tanggal lahir', array($this->field_rules->rule('valid_birth_date'))),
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

	protected function _visit_rules()
	{
		$rules = array(
			'store_id'      => array('Toko', 'required|is_natural_no_zero'),
			'jam_kunjungan' => array('Jam kunjungan', array('required', 'regex_match[/^([01]\d|2[0-3]):[0-5]\d$/]')),
			'topik_edukasi' => array('Topik edukasi', 'trim|required|min_length[3]|max_length[2000]'),
		);
		if ( ! $this->input->post('tanggal_follow_up')) return $rules;
		return $rules + array(
			'tanggal_follow_up' => array('Tanggal follow-up', 'callback__future_date'),
			'catatan_follow_up' => array('Catatan follow-up', 'trim|max_length[1000]'),
		);
	}

	public function _valid_district($kode)
	{
		$area = $this->area_model->district($kode);
		$in   = $this->form_validation->validation_data;   // isian yang divalidasi: POST + profil terkunci customer lama
		if ($area && $area['kabupaten_kode'] === ($in['kabupaten_kode'] ?? NULL) && $area['provinsi_kode'] === ($in['provinsi_kode'] ?? NULL)) return TRUE;
		$this->form_validation->set_message('_valid_district', 'Pilih kecamatan yang sesuai dengan kabupaten/kota dan provinsinya.');
		return FALSE;
	}

	public function _past_date($date)
	{
		if ($this->_valid_date($date) && $date <= date('Y-m-d')) return TRUE;
		$this->form_validation->set_message('_past_date', 'Tanggal LogBook tidak boleh setelah hari ini.');
		return FALSE;
	}

	/** Tanggal kunjungan Input LogBook: hari ini s.d. Logbook_model::BACKDATE_DAYS hari lalu */
	public function _visit_date($date)
	{
		$from = date('Y-m-d', strtotime('-'.Logbook_model::BACKDATE_DAYS.' days'));
		if ($this->_valid_date($date) && $date >= $from && $date <= date('Y-m-d')) return TRUE;
		$this->form_validation->set_message('_visit_date', 'Tanggal kunjungan paling jauh '.Logbook_model::BACKDATE_DAYS
			.' hari lalu dan tidak boleh setelah hari ini.');
		return FALSE;
	}

	public function _valid_date($date)
	{
		$d = DateTime::createFromFormat('!Y-m-d', (string) $date);
		if ($d && $d->format('Y-m-d') === $date) return TRUE;
		$this->form_validation->set_message('_valid_date', 'Isi tanggal yang valid.');
		return FALSE;
	}

	public function _future_date($date)
	{
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && $date > date('Y-m-d')) return TRUE;
		$this->form_validation->set_message('_future_date', 'Tanggal follow-up harus setelah hari ini.');
		return FALSE;
	}
}

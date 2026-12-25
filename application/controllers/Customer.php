<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Rfm_segment.php';

/**
 * Data Customer (migrasi 032 & 034): kode customer, asal bergabung, toko yang pernah didatangi, status (Baru / Aktif / Tidak aktif) & riwayat.
 * Buku customer bersama (migrasi 071): semua role (customer.view) — lapangan maupun Primaderma Center — melihat semua customer
 * se-Indonesia, termasuk riwayat retail & PDC; hanya lihat, ubah data hanya Admin (customer.edit). Kunjungan & belanja per unit.
 * Satu Data Customer (keputusan 16 Des 2026, docs/keputusan/2026-12-16-satu-data-customer.md): halaman Pelanggan PDC digabung ke
 * sini — pemegang pdc.serve mendapat daftar "Pembeli Primaderma Center" (segmen, data kurang, kontak; bawaan bila unit aktif PDC)
 * dan, di profil, kartu PDC (segmen, status kontak, catatan, lengkapi data) + tab Follow up. Tim lapangan tidak melihat bagian PDC
 * itu. Tab Riwayat belanja (kasir PDC) terbuka untuk semua peran sejak 25 Des 2026. Aksi PDC (catatan, kontak, lengkapi) tetap di
 * Pdc_pelanggan.
 *
 * @property Customer_model     $customer_model
 * @property Master_model       $master_model
 * @property Pdc_customer_model $pdc_customer_model
 * @property Online_profile_model $online_profile_model
 * @property Pdc_followup_model $pdc_followup_model
 */
class Customer extends MY_Controller {

	const PDC_PERM = 'pdc.serve';
	/** Daftar yang bisa dipilih pemegang pdc.serve (?daftar=) */
	const LISTS = array('pdc' => 'Pembeli Primaderma Center', 'semua' => 'Semua customer');
	/** Tab profil; followup hanya pdc.serve; riwayat belanja (25 Des 2026) & analisis (Mark-Vu + LineVu, 24 Des 2026) semua peran */
	const TABS = array('ringkasan' => 'Ringkasan', 'riwayat' => 'Riwayat belanja', 'followup' => 'Follow up',
		'analisis' => 'Analisis kulit');
	/** Tab yang hanya untuk pemegang pdc.serve */
	const PDC_TABS = array('followup');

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
		if ($this->_list() === 'pdc') return $this->_pdc_index();
		$f      = $this->_filters();
		$opts   = $this->_options($f);
		if ( ! isset($opts['stores'][$f['toko']])) $f['toko'] = 0;   // toko di luar kota terpilih diabaikan
		$total  = $this->customer_model->search_count($f);
		$paging = $this->paginate($total, Customer_model::PER_PAGE);
		$rows   = $this->customer_model->search($f + array('offset' => $paging['offset']));
		$data = array('rows' => $rows, 'f' => $f, 'total' => $total, 'counts' => $this->customer_model->status_counts($f),
			'lists' => $this->_list_links(), 'can_create' => $this->can('customer.create'));
		$this->render('customer/index', $data + $paging + $opts, array('title' => 'Data Customer', 'active' => 'customer'));
	}

	/** Daftar yang dibuka: 'pdc' | 'semua'; tanpa ?daftar= → pembeli PDC bila unit aktif Primaderma Center */
	protected function _list()
	{
		if ( ! $this->can(self::PDC_PERM)) return 'semua';
		$pick = input_str($this->input->get('daftar'));
		if (isset(self::LISTS[$pick])) return $pick;
		return Work_unit::active($this->units(), NULL, $this->user['unit_terakhir']) === Work_unit::PDC ? 'pdc' : 'semua';
	}

	/** @return array|NULL label => URL pilihan daftar (hanya pemegang pdc.serve) */
	protected function _list_links()
	{
		if ( ! $this->can(self::PDC_PERM)) return NULL;
		$links = array();
		foreach (self::LISTS as $key => $label) $links[$key] = array($label, site_url('customer?daftar='.$key));
		return $links;
	}

	/** Pembeli kasir Primaderma Center per segmen RFM (dulu /pdc/pelanggan, migrasi 074 & 077) */
	protected function _pdc_index()
	{
		$this->load->model('pdc_customer_model');
		$m = $this->pdc_customer_model;
		$f = array('q' => input_str($this->input->get('q')), 'segmen' => input_str($this->input->get('segmen')),
			'kurang' => $this->input->get('kurang') === '1' ? '1' : '');
		if ( ! isset(Pdc_customer_model::SEGMENTS[$f['segmen']])) $f['segmen'] = '';
		$total  = $m->search_count($f);
		$paging = $this->paginate($total, Pdc_customer_model::PER_PAGE);
		$data   = array('f' => $f, 'total' => $total, 'counts' => $m->segment_counts($f['q'], $f['kurang']),
			'lists' => $this->_list_links(), 'rows' => $m->search($f + array('offset' => $paging['offset'])),
			'can_create' => $this->can('customer.create'));
		$this->render('customer/pdc_list', $data + $paging, array('title' => 'Data Customer', 'active' => 'customer'));
	}

	public function lihat($id = 0)
	{
		$c = $this->customer_model->find($id);
		if ( ! $c) show_404();
		$base = $this->_profile_base($c);
		$tab  = input_str($this->input->get('tab'));
		$tab  = isset($base['tabs'][$tab]) ? $tab : 'ringkasan';
		$data = $base + array('tab' => $tab) + $this->_pdc_head($c) + $this->_retail_head($c) + $this->_tab_data($c, $tab);
		$this->render('customer/lihat', $data, array('title' => $c['nama_customer'], 'active' => 'customer',
			'breadcrumbs' => array('Data Customer' => 'customer', $c['kode'] => NULL)));
	}

	/** Data profil untuk semua tab: customer, izin, tab yang tersedia */
	protected function _profile_base(array $c)
	{
		$pdc  = $this->can(self::PDC_PERM);
		// halaman hasil LineVu: arsip (Admin) atau PDC; peran lain melihat hasil & fotonya di tab saja (NULL = tanpa tautan)
		$skin = $this->can('analisis_kulit.view_all') ? 'analisis-kulit/arsip' : ($this->can('pdc.linevu') ? 'pdc/analisis-kulit' : NULL);
		$tabs = $pdc ? self::TABS : array_diff_key(self::TABS, array_flip(self::PDC_TABS));
		if ($pdc){
			$this->load->model('customer_merge_model');
			$c += array('nomor_lain' => $this->customer_merge_model->aliases($c['id']));
		}
		return array('c' => $c, 'tabs' => $tabs, 'can_pdc' => $pdc, 'can_merge' => $this->can('pdc.merge'),
			'skin_base' => $skin, 'can_linevu' => $this->can('pdc.linevu'),
			'edit' => $this->_edit_data($c), 'can_logbook' => $this->can('logbook.view_all') || $this->can('logbook.view_own'));
	}

	/**
	 * Kepala profil PDC: ringkasan belanja kasir ($sum — tab Riwayat belanja & jumlahnya, semua peran sejak 25 Des 2026) + bagi
	 * pdc.serve segmen, status kontak, barang favorit & saran cek kulit untuk tombol Follow up
	 */
	protected function _pdc_head(array $c)
	{
		$this->load->model('pdc_customer_model');
		$m = $this->pdc_customer_model;
		if ( ! $this->can(self::PDC_PERM)) return array('sum' => $m->summary($c['id']));
		$this->load->model(array('pdc_followup_model', 'pdc_skin_suggestion_model'));
		$this->load->helper('pdc');
		return array('sum' => $m->summary($c['id']), 'contact' => $m->contact($c['id']), 'items' => $m->top_items($c['id']),
			'fu_templates' => $this->pdc_followup_model->templates(TRUE), 'fu_ba' => Wa_message::panggilan($this->user['nama_lengkap']),
			'kulit' => $this->pdc_skin_suggestion_model->for_customer($c['id']));
	}

	/** Tombol & modal Follow up WhatsApp Retail (migrasi 094) bagi BA (followup.manage); pemegang pdc.serve memakai follow up PDC */
	protected function _retail_head(array $c)
	{
		if ($this->can(self::PDC_PERM) || ! $this->can('followup.manage')) return array('retail_fu' => NULL);
		$this->load->model(array('retail_followup_model', 'retail_wa_template_model'));
		$this->load->helper('follow_up');
		$m    = $this->retail_followup_model;
		$last = $m->last_logbook($c['id']) ?: array('toko' => NULL, 'tanggal_kunjungan' => NULL);
		return array('retail_fu' => array('dnc' => $m->do_not_contact($c['id']),
			'vars' => Retail_followup_model::vars(array('nama_customer' => $c['nama_customer'], 'produk' => '') + $last),
			'recent' => retail_followup_recent(...$m->recent_contact($c['id'], $this->user['id'])),
			'templates' => $this->retail_wa_template_model->usable($this->user['id'])));
	}

	/** Isi tab yang dibuka saja (tanpa JS, tab = tautan ?tab=) */
	protected function _tab_data(array $c, $tab)
	{
		if ($tab === 'analisis') return $this->_skin_progress($c['id']) + $this->_markvu($c['id']);
		if ($tab === 'followup') return array('followups' => $this->pdc_followup_model->for_customer($c['id']));
		if ($tab === 'riwayat') return $this->_orders($c['id']);
		$data = $this->customer_model->overview($c['id']);
		if ( ! $this->can(self::PDC_PERM)) return $data;
		$m = $this->pdc_customer_model;
		return $data + array('notes' => $m->notes($c['id']), 'fills' => $m->fills($c['id']), 'user_id' => (int) $this->user['id'],
			'moderator' => in_array($this->user['role'], Pdc_customer_model::NOTE_MODERATORS, TRUE));
	}

	/**
	 * Tab Analisis Kulit (keputusan 17 Des 2026): rekap semua skin check, grafik, metrik vs kelompok usia, pembanding dua tanggal.
	 * GET metrik (kartu Bandingkan) & grafik (grafik metrik) — Skin_analysis_model::METRICS, bawaan pori-pori; keduanya juga ditukar
	 * di browser tanpa memuat ulang. sebelum & sesudah (id pemeriksaan; bawaan pertama & terakhir).
	 */
	protected function _skin_progress($customer_id)
	{
		$this->load->model('skin_analysis_model');
		$this->load->helper(array('analisis_kulit', 'chart'));
		$history = $this->skin_analysis_model->history($customer_id, NULL);   // satu riwayat kulit untuk semua peran (24 Des 2026)
		$metric  = function ($key) {
			$m = input_str($this->input->get($key));
			return isset(Skin_analysis_model::METRICS[$m]) ? $m : 'pores';
		};
		$pick    = function ($key, $fallback) use ($history) {
			$id = (int) $this->input->get($key);
			return isset($history[$id]) ? $id : $fallback;
		};
		$ids     = array_keys($history);
		$before  = $pick('sebelum', reset($ids));
		$after   = $pick('sesudah', end($ids));
		return array('history' => $history, 'metric' => $metric('metrik'), 'chart' => $metric('grafik'), 'before' => $before,
			'after' => $after, 'groups' => $history ? $this->skin_analysis_model->age_group_averages() : array())
			+ $this->_skin_between($history, $before, $after);
	}

	/** Hasil Mark-Vu Retail yang terhubung ke customer ini (Tahap 1B) — semua peran; halaman hasilnya terbuka lewat profil */
	protected function _markvu($customer_id)
	{
		$this->load->model('markvu_model');
		$this->load->helper('markvu');
		return array('markvu' => $this->markvu_model->for_customer($customer_id));
	}

	/**
	 * Kartu Bandingkan (progres kulit, keputusan 23 Des 2026): ringkasan semua metrik (Skin_analysis_model::compare) + belanja kasir
	 * PDC di antara dua tanggal (semua peran, sama dengan tab Riwayat belanja). @return array skin_summary, skin_between|NULL
	 */
	protected function _skin_between(array $history, $before, $after)
	{
		if ( ! $history || $before === $after) return array('skin_summary' => NULL, 'skin_between' => NULL);
		list($a, $b) = Skin_analysis_model::chronological($history[$before], $history[$after]);
		$this->load->model('pdc_skin_progress_model');
		$m = $this->pdc_skin_progress_model;
		return array('skin_summary' => Skin_analysis_model::compare($a, $b),
			'skin_between' => $m->purchases_between($a['customer_id'], $a['tanggal_pemeriksaan'], $b['tanggal_pemeriksaan']));
	}

	/**
	 * Riwayat belanja kasir PDC (revisi UI 17 Des 2026): GET q (cari produk), periode (Pdc_customer_model::ORDER_PERIODS), tampil
	 * (jumlah transaksi yang ditampilkan — tombol "Tampilkan N transaksi lainnya" menambah ORDERS_PAGE). Siklus belanja pribadi
	 * (jarak belanja biasa, Analitik tahap G — Pdc_shopping_cycle_model).
	 */
	protected function _orders($customer_id)
	{
		$f = array('q' => trim(input_str($this->input->get('q'))), 'hari' => input_str($this->input->get('periode')));
		if ( ! isset(Pdc_customer_model::ORDER_PERIODS[$f['hari']])) $f['hari'] = '';
		$shown = min(max((int) $this->input->get('tampil'), Pdc_customer_model::ORDERS_PAGE), Pdc_customer_model::ORDERS_MAX);
		$m     = $this->pdc_customer_model;
		$this->load->model('pdc_shopping_cycle_model');
		return array('orders' => $m->orders($customer_id, $f, $shown), 'order_total' => $m->order_count($customer_id, $f),
			'shown' => $shown, 'of' => $f, 'cycle' => $this->pdc_shopping_cycle_model->for_customer($customer_id))
			+ $this->_online($customer_id);
	}

	/** Belanja online Shopee & Tokopedia yang tertaut (migrasi 110) — hanya pemegang pdc.online (Admin, Admin & Supervisor PDC) */
	protected function _online($customer_id)
	{
		if ( ! $this->can('pdc.online')) return array('online' => NULL);
		$this->load->model('online_profile_model');
		return array('online' => $this->online_profile_model->for_customer($customer_id));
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

	/**
	 * Tambah customer (keputusan 20 Des 2026): orang yang cek kulit di Primaderma Center tanpa belanja tetap tercatat.
	 * Admin & peran PDC; customer baru bergabung di toko Primaderma Center (kode SDA-PDC-…). Nama, nomor HP & gender wajib.
	 */
	public function tambah()
	{
		$this->require_perm('customer.create');
		$this->load->model('area_model');
		$this->render('customer/tambah', array('provinsi' => $this->area_model->provinces()), array('title' => 'Tambah customer',
			'active' => 'customer', 'breadcrumbs' => array('Data Customer' => 'customer', 'Tambah customer' => NULL)));
	}

	public function simpan()
	{
		$this->require_perm('customer.create');
		$this->require_post();
		if ( ! $this->validate($this->_create_rules())) return;
		$this->load->model('jubelio_order_model');
		$store = $this->jubelio_order_model->pdc_store();
		if ( ! $store) throw new Domain_exception('Toko Primaderma Center belum dibuat. Minta Admin menambahkannya di Data Master Toko.');
		$input = $this->input->post(array('nama_customer', 'no_hp', 'gender', 'tanggal_lahir', 'tipe_kulit', 'alamat', 'kecamatan_kode'));
		$id = $this->customer_model->create_manual($input, $store, $this->user['id']);
		$this->json_ok('Customer '.nama_besar($input['nama_customer']).' ditambahkan.',
			array('redirect' => site_url('customer/lihat/'.$id)));
	}

	protected function _create_rules()
	{
		return array_merge($this->_edit_rules(), array(
			'gender'     => array('Gender', 'required|in_list['.implode(',', Customer_model::GENDERS).']'),
			'tipe_kulit' => array('Tipe kulit', 'in_list['.implode(',', Customer_model::SKIN_TYPES).']'),
		));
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

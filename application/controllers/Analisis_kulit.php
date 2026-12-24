<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Analisis kulit (mesin LineVu). PDF laporan dibaca di browser (assets/js/analisis-kulit.js) dan TIDAK diunggah;
 * yang dikirim: data customer, angka hasil yang sudah ditinjau BA, dan 11 foto wajah WebP terkompres.
 * Hasil terhubung ke customer lewat no HP (tabel customers yang sama dengan LogBook).
 *
 * @property Skin_analysis_model $skin_analysis_model
 * @property Customer_model      $customer_model
 * @property Skin_photo          $skin_photo
 * @property Master_model        $master_model
 */
class Analisis_kulit extends MY_Controller {

	/** Arsip (fitur 8, migrasi 052): alat LineVu belum siap → impor ditutup, data lama hanya dibaca (izin analisis_kulit.view_all — Admin).
	    Membuka kembali: ubah ke TRUE, beri izin analisis_kulit.import lagi, lalu jalankan uji di tools/tests/arsip/.
	    Primaderma Center memakai mesin yang sama lewat Pdc_analisis (migrasi 082) — konstanta & method di bawah sengaja dibaca
	    lewat static:: agar turunan itu cukup menimpa bagian yang berbeda. */
	const IMPORT_OPEN = FALSE;
	const ARCHIVE_NOTE = 'Analisis Kulit diarsipkan — impor laporan dinonaktifkan sampai alat LineVu siap. Data lama tetap bisa dibaca Admin.';
	const IMPORT_PERM = 'analisis_kulit.import';
	const VIEW_PERMS = array('analisis_kulit.view_all');
	const DELETE_PERM = 'analisis_kulit.delete';
	/** TRUE = customer lama tidak ditimpa nama/gender/tanggal lahirnya (hanya kolom kosong diisi) */
	const KEEP_IDENTITY = FALSE;
	/** Awal URL halaman ini (dipakai view lewat $skin_base) */
	const BASE = 'analisis-kulit/arsip';   // menu Analisis Kulit kini Mark-Vu (migrasi 102)
	const PAGE = array('title' => 'Analisis Kulit', 'active' => 'analisis_kulit');

	protected $read_only_session = array('foto');

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('skin_analysis_model', 'customer_model', 'visit_model'));
		$this->load->helper('analisis_kulit');
		$this->load->vars('skin_base', static::BASE);
	}

	public function index()
	{
		$this->require_perm(static::VIEW_PERMS);
		$f     = array('q' => trim(input_str($this->input->get('q'))));
		$scope = $this->_list_scope();
		$total = $this->skin_analysis_model->count($f, $scope);
		$page  = $this->paginate($total, Skin_analysis_model::PER_PAGE);
		$rows  = $this->skin_analysis_model->search($f, $scope, $page['offset']);
		$flags = array('can_import' => static::IMPORT_OPEN && $this->can(static::IMPORT_PERM), 'arsip' => ! static::IMPORT_OPEN);
		$this->render('analisis_kulit/index', compact('rows', 'f', 'total') + $page + $flags, static::PAGE);
	}

	public function tambah()
	{
		if ( ! $this->_import_allowed()) return;
		$data = array('vendor' => base_url('assets/vendor/'), 'tipe_kulit' => Customer_model::SKIN_TYPES,
			'gender' => Customer_model::GENDERS, 'produk' => $this->_product_options(), 'hp' => normalize_hp($this->input->get('hp')),
			'keep_identity' => static::KEEP_IDENTITY, 'pdc_store' => FALSE);
		$this->render('analisis_kulit/tambah', $this->_store_choice() + $data, array('title' => 'Impor Analisis Kulit') + static::PAGE);
	}

	public function simpan()
	{
		if ( ! $this->_import_allowed()) return;
		$this->require_post();
		if ( ! $this->validate($this->_rules())) return;
		$photos = $this->_save_photos();
		try{
			$id = $this->skin_analysis_model->create($this->_entry($photos));
		}
		catch (Throwable $e){
			array_map(array($this->skin_photo, 'delete'), $photos);
			throw $e;
		}
		$saved = 'Hasil analisis '.$this->input->post('nama_customer').' tersimpan.';
		$this->json_ok($saved, array('redirect' => site_url(static::BASE.'/lihat/'.$id)));
	}

	public function lihat($id = 0)
	{
		$this->require_perm(static::VIEW_PERMS);
		$a = $this->skin_analysis_model->find($id, $this->_scope());
		if ( ! $a) return $this->_not_found();
		$others = $this->skin_analysis_model->others_of($a['customer_id'], $a['id'], $this->_scope());
		// Halaman selalu menampilkan pemeriksaan TERAKHIR; membuka pemeriksaan lama = terakhir dibandingkan dengan yang lama itu
		$latest = $others ? Skin_analysis_model::chronological($a, $others[0])[1] : $a;
		if ((int) $latest['id'] !== (int) $a['id']) return redirect(static::BASE.'/lihat/'.$latest['id'].'?banding='.$a['id']);
		$b    = $this->_baseline($others);
		$data = compact('a', 'others', 'b') + array('diff' => $b ? Skin_analysis_model::compare($b, $a) : NULL,
			'can_delete' => $this->can(static::DELETE_PERM), 'pdc_items' => $this->_pdc_items($a));
		$this->render('analisis_kulit/lihat', $data, array('title' => 'Analisis Kulit '.$a['nama_customer']) + static::PAGE);
	}

	/** Hapus satu pemeriksaan + fotonya (Admin); customer tetap. Kembali ke riwayat customer bila masih ada pemeriksaan lain. */
	public function hapus($id = 0)
	{
		$this->require_perm(static::DELETE_PERM);
		$this->require_post();
		$this->load->library('skin_photo');
		$done = $this->skin_analysis_model->delete($id);
		array_map(array($this->skin_photo, 'delete'), $done['foto']);
		$more = $this->skin_analysis_model->count_of_customer($done['customer_id']);
		$back = $more ? static::BASE.'/customer/'.$done['customer_id'] : static::BASE;
		$this->json_ok('Hasil analisis dihapus.', array('redirect' => site_url($back)));
	}

	/** Tautan lama "riwayat/perkembangan customer" → kondisi terakhir customer tsb (perbandingan ada di halaman lihat) */
	public function customer($id = 0)
	{
		$this->require_perm(static::VIEW_PERMS);
		$history = $this->skin_analysis_model->history($id, $this->_scope());
		if ( ! $history) return $this->_not_found();
		redirect(static::BASE.'/lihat/'.array_key_last($history));
	}

	/** Foto wajah per analisis — hanya bagi yang boleh melihat hasil analisis tsb */
	public function foto($id = 0, $metrik = '')
	{
		$this->require_perm(static::VIEW_PERMS);
		$this->load->library('skin_photo');
		$path = $this->skin_photo->path($this->skin_analysis_model->photo_of($id, $metrik, $this->_scope()));
		if ( ! $path) return $this->_not_found();
		$this->skin_photo->send($path);
	}

	public function cari_customer()
	{
		if ( ! $this->_import_allowed()) return;
		$hp = normalize_hp($this->input->get('hp'));
		$c  = strlen($hp) < 10 ? NULL : $this->customer_model->basic($hp);
		$this->json(array('ok' => TRUE, 'customer' => $c ? $c + $this->_customer_history($hp, $c['id']) : NULL));
	}

	protected function _customer_history($hp, $customer_id)
	{
		$dates = $this->skin_analysis_model->dates_for_phone($hp, $this->_scope());
		return array('analisis' => count($dates), 'tanggal' => $dates,
			'riwayat' => $dates ? site_url(static::BASE.'/customer/'.$customer_id) : NULL,
			'produk' => $this->skin_analysis_model->product_suggestions($customer_id));
	}

	/** Pilihan "produk yang dipakai": produk Jual Primaderma yang aktif */
	protected function _product_options()
	{
		$this->load->model('master_model');
		return array_values(array_map(function ($p) { return array('id' => (int) $p['id'], 'kode' => $p['kode_barang'], 'nama' => nama_ringkas($p['nama_produk'])); }, $this->master_model->products('Jual', TRUE)));
	}

	/** Impor terbuka & berizin? Arsip (IMPORT_OPEN = FALSE): halaman → 404, permintaan data → 410 dengan penjelasan */
	protected function _import_allowed()
	{
		if (static::IMPORT_OPEN){
			$this->require_perm(static::IMPORT_PERM);
			return TRUE;
		}
		if ($this->input->method() === 'post' || $this->input->is_ajax_request()) $this->json_error(static::ARCHIVE_NOTE, array(), 410);
		else show_404();
		return FALSE;
	}

	/** NULL = semua hasil; selain itu hasil di kota user + yang diinputnya sendiri */
	protected function _scope()
	{
		return $this->can('analisis_kulit.view_all') ? NULL : array('user_id' => (int) $this->user['id'], 'kota_id' => (int) $this->user['kota_id']);
	}

	/** Cakupan daftar halaman index (bawaan = cakupan lihat) */
	protected function _list_scope()
	{
		return $this->_scope();
	}

	/** Pilihan toko di form impor: BA memilih toko aktif di kotanya; selain BA tanpa toko */
	protected function _store_choice()
	{
		if ( ! $this->is_role(Role::BA)) return array('stores' => array(), 'store' => NULL);
		return $this->visit_model->store_choice($this->user, $this->input->get('toko'));
	}

	/** Barang Primaderma Center (POS Jubelio) yang dibeli customer s.d. tanggal pemeriksaan — hanya bagi pemegang izin LineVu PDC */
	protected function _pdc_items(array $a)
	{
		if ( ! $this->can('pdc.linevu')) return array();
		$this->load->model('pdc_customer_model');
		return $this->pdc_customer_model->top_items($a['customer_id'], $a['tanggal_pemeriksaan']);
	}

	/** Pembanding pilihan BA (?banding=<id>, salah satu pemeriksaan lain customer ini); tanpa pilihan = tidak dibandingkan */
	protected function _baseline(array $others)
	{
		$pick = input_str($this->input->get('banding'));
		return in_array($pick, array_column($others, 'id'), TRUE) ? $this->skin_analysis_model->find($pick, $this->_scope()) : NULL;
	}

	/** Toko pilihan BA (harus toko aktif di kotanya); NULL untuk selain BA */
	protected function _chosen_store()
	{
		$stores = $this->is_role(Role::BA) ? $this->visit_model->ba_stores($this->user) : array();
		$id     = (int) $this->input->post('store_id');
		return isset($stores[$id]) ? $stores[$id] : NULL;
	}

	/* ---------- simpan ---------- */

	protected function _entry(array $photos)
	{
		$store = $this->_chosen_store();
		return array(
			'customer'    => $this->_customer(),
			'store_id'    => $store ? (int) $store['id'] : NULL,
			'kota_id'     => $store ? (int) $store['kota_id'] : ($this->user['kota_id'] ? (int) $this->user['kota_id'] : NULL),
			'dibuat_oleh' => (int) $this->user['id'],
			'summary'     => $this->_summary(),
			'metrics'     => $this->_metrics((array) $this->input->post('metrik')),
			'photos'      => $photos,
			'products'    => $this->_products(),
			'lihat_url'   => site_url(static::BASE.'/lihat/'),
		);
	}

	protected function _customer()
	{
		return array('no_hp' => $this->input->post('no_hp'), 'nama_customer' => $this->input->post('nama_customer'), 'gender' => $this->input->post('gender'),
			'tanggal_lahir' => $this->input->post('tanggal_lahir') ?: NULL, 'tipe_kulit' => $this->input->post('tipe_kulit') ?: NULL,
			'isi_kosong' => static::KEEP_IDENTITY);
	}

	/** @return array produk_id => tanggal beli; produk yang sama digabung (tanggal terbaru), baris tanpa produk diabaikan */
	protected function _products()
	{
		$this->load->model('master_model');
		$valid = $this->master_model->products('Jual', TRUE);
		$out   = array();
		foreach ((array) $this->input->post('produk') as $i => $p){
			$line = is_array($p) ? $this->_product_line($p, $i, $valid) : NULL;
			if ($line) $out[$line[0]] = isset($out[$line[0]]) ? max($out[$line[0]], $line[1]) : $line[1];
		}
		if (count($out) > Skin_analysis_model::MAX_PRODUCTS) throw new Domain_exception('Maksimal '.Skin_analysis_model::MAX_PRODUCTS.' produk yang dipakai per pemeriksaan.');
		return $out;
	}

	/** @return array|NULL array(produk_id, tanggal beli) */
	protected function _product_line(array $p, $i, array $valid)
	{
		$id = isset($p['produk_id']) ? (int) $p['produk_id'] : 0;
		if ( ! $id) return NULL;
		if ( ! isset($valid[$id])) throw new Domain_exception('Produk yang dipakai tidak ditemukan atau nonaktif. Muat ulang halaman lalu coba lagi.');
		$date = isset($p['tanggal_beli']) ? (string) $p['tanggal_beli'] : '';
		$ok   = DateTime::createFromFormat('!Y-m-d', $date);
		if ($ok && $ok->format('Y-m-d') === $date && $date >= '2000-01-01' && $date <= date('Y-m-d')) return array($id, $date);
		$msg = 'Tanggal beli '.$valid[$id]['nama_produk'].' wajib diisi dan tidak boleh setelah hari ini.';
		throw new Domain_exception($msg, array('produk['.$i.'][tanggal_beli]' => $msg));
	}

	protected function _summary()
	{
		$row = array('tanggal_pemeriksaan' => $this->input->post('tanggal_pemeriksaan'), 'tipe_kulit' => $this->input->post('tipe_kulit_mesin') ?: NULL, 'pdf_sha256' => $this->input->post('pdf_sha256') ?: NULL);
		foreach (array_keys(Skin_analysis_model::SUMMARY) as $col) $row[$col] = input_str($this->input->post($col)) !== '' ? (int) $this->input->post($col) : NULL;
		return $row;
	}

	protected function _metrics(array $input)
	{
		$out = array();
		foreach (array_keys(Skin_analysis_model::METRICS) as $key){
			$out[$key] = array('rata_rata' => (int) $input[$key]['rata_rata'], 'status' => $input[$key]['status']);
		}
		return $out;
	}

	/** @return array metrik => path foto tersimpan; semua atau tidak sama sekali */
	protected function _save_photos()
	{
		$this->load->library('skin_photo');
		$saved = array();
		try{
			foreach (array_keys(Skin_analysis_model::METRICS) as $key) $saved[$key] = $this->skin_photo->save_upload($this->_photo_file($key));
		}
		catch (Domain_exception $e){
			array_map(array($this->skin_photo, 'delete'), $saved);
			throw $e;
		}
		return $saved;
	}

	protected function _photo_file($key)
	{
		$f = isset($_FILES['foto']['error'][$key]) ? $_FILES['foto'] : NULL;
		if ( ! $f) throw new Domain_exception('Foto analisis belum lengkap — pilih ulang file PDF-nya.');
		return array('tmp_name' => $f['tmp_name'][$key], 'error' => $f['error'][$key], 'size' => $f['size'][$key]);
	}

	/* ---------- validasi ---------- */

	protected function _rules()
	{
		return array_merge($this->_customer_rules(), $this->_summary_rules(), $this->_metric_rules());
	}

	protected function _customer_rules()
	{
		$this->load->library('field_rules');
		return array(
			'no_hp'         => array('Nomor HP', array('trim', 'required', 'max_length[25]', $this->field_rules->rule('valid_phone'))),
			'nama_customer' => array('Nama customer', 'trim|required|max_length[150]'),
			'gender'        => array('Gender', 'required|in_list['.implode(',', Customer_model::GENDERS).']'),
			'tanggal_lahir' => array('Tanggal lahir', array($this->field_rules->rule('valid_birth_date'))),
			'tipe_kulit'    => array('Tipe kulit', 'in_list['.implode(',', Customer_model::SKIN_TYPES).']'),
			'persetujuan'   => array('Persetujuan customer', 'callback__consent'),
		);
	}

	protected function _summary_rules()
	{
		$rules = array(
			'tanggal_pemeriksaan' => array('Tanggal pemeriksaan', 'required|callback__valid_exam_date'),
			'tipe_kulit_mesin'    => array('Tipe kulit (mesin)', 'in_list['.implode(',', Skin_analysis_model::SKIN_TYPES).']'),
			'pdf_sha256'          => array('Sidik PDF', 'regex_match[/^[0-9a-f]{64}$/]'),
		);
		foreach (Skin_analysis_model::SUMMARY as $col => $s) $rules[$col] = array($s[0], 'integer|greater_than_equal_to['.$s[1].']|less_than_equal_to['.$s[2].']');
		return $rules;
	}

	protected function _metric_rules()
	{
		$rules = array();
		foreach (Skin_analysis_model::METRICS as $key => $def){
			$rules['metrik['.$key.'][rata_rata]'] = array('Rata-rata '.$def['label'], 'required|integer|greater_than_equal_to[0]|less_than_equal_to[999]');
			$rules['metrik['.$key.'][status]']    = array('Status '.$def['label'], 'required|in_list['.implode(',', Skin_analysis_model::SCALES[$def['skala']]).']');
		}
		return $rules;
	}

	public function _consent($value)
	{
		if ($value === '1') return TRUE;
		$this->form_validation->set_message('_consent', 'Customer harus menyetujui penyimpanan foto & hasil analisis kulitnya.');
		return FALSE;
	}

	public function _valid_exam_date($date)
	{
		$parsed = DateTime::createFromFormat('!Y-m-d', (string) $date);
		if ($parsed && $parsed->format('Y-m-d') === $date && $date >= '2015-01-01' && $date <= date('Y-m-d')) return TRUE;
		$this->form_validation->set_message('_valid_exam_date', 'Tanggal pemeriksaan tidak valid (tidak boleh setelah hari ini).');
		return FALSE;
	}
}

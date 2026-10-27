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
 */
class Analisis_kulit extends MY_Controller {

	const VIEW_PERMS = array('analisis_kulit.import', 'analisis_kulit.view_all');
	const PAGE = array('title' => 'Analisis Kulit', 'active' => 'analisis_kulit');
	/** Foto per (pemeriksaan, metrik) tidak pernah berubah → boleh disimpan lama di browser pengguna (private) */
	const PHOTO_CACHE = 'Cache-Control: private, max-age=2592000, immutable';

	protected $read_only_session = array('foto');

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('skin_analysis_model', 'customer_model', 'visit_model'));
		$this->load->helper('analisis_kulit');
	}

	public function index()
	{
		$this->require_perm(self::VIEW_PERMS);
		$f     = array('q' => trim((string) $this->input->get('q')));
		$total = $this->skin_analysis_model->count($f, $this->_scope());
		$page  = $this->paginate($total, Skin_analysis_model::PER_PAGE);
		$rows  = $this->skin_analysis_model->search($f, $this->_scope(), $page['offset']);
		$this->render('analisis_kulit/index', compact('rows', 'f', 'total') + $page + array('can_import' => $this->can('analisis_kulit.import')), self::PAGE);
	}

	public function tambah()
	{
		$this->require_perm('analisis_kulit.import');
		$choice = $this->is_role('ba') ? $this->visit_model->store_choice($this->user, $this->input->get('toko')) : array('stores' => array(), 'store' => NULL);
		$data   = array('vendor' => base_url('assets/vendor/'), 'tipe_kulit' => Customer_model::SKIN_TYPES, 'gender' => Customer_model::GENDERS);
		$this->render('analisis_kulit/tambah', $choice + $data, array('title' => 'Impor Analisis Kulit') + self::PAGE);
	}

	public function simpan()
	{
		$this->require_perm('analisis_kulit.import');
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
		$this->json_ok('Hasil analisis '.$this->input->post('nama_customer').' tersimpan.', array('redirect' => site_url('analisis-kulit/lihat/'.$id)));
	}

	public function lihat($id = 0)
	{
		$this->require_perm(self::VIEW_PERMS);
		$a = $this->skin_analysis_model->find($id, $this->_scope());
		if ( ! $a) return $this->_not_found();
		$others = $this->skin_analysis_model->others_of($a['customer_id'], $a['id'], $this->_scope());
		// Halaman selalu menampilkan pemeriksaan TERAKHIR; membuka pemeriksaan lama = terakhir dibandingkan dengan yang lama itu
		if ($others && (int) Skin_analysis_model::chronological($a, $others[0])[1]['id'] !== (int) $a['id']) return redirect('analisis-kulit/lihat/'.$others[0]['id'].'?banding='.$a['id']);
		$b    = $this->_baseline($others);
		$data = compact('a', 'others', 'b') + array('diff' => $b ? Skin_analysis_model::compare($b, $a) : NULL, 'can_delete' => $this->can('analisis_kulit.delete'));
		$this->render('analisis_kulit/lihat', $data, array('title' => 'Analisis Kulit '.$a['nama_customer']) + self::PAGE);
	}

	/** Hapus satu pemeriksaan + fotonya (Admin); customer tetap. Kembali ke riwayat customer bila masih ada pemeriksaan lain. */
	public function hapus($id = 0)
	{
		$this->require_perm('analisis_kulit.delete');
		$this->require_post();
		$this->load->library('skin_photo');
		$done = $this->skin_analysis_model->delete($id);
		array_map(array($this->skin_photo, 'delete'), $done['foto']);
		$back = $this->skin_analysis_model->count_of_customer($done['customer_id']) ? 'analisis-kulit/customer/'.$done['customer_id'] : 'analisis-kulit';
		$this->json_ok('Hasil analisis dihapus.', array('redirect' => site_url($back)));
	}

	/** Tautan lama "riwayat/perkembangan customer" → kondisi terakhir customer tsb (perbandingan ada di halaman lihat) */
	public function customer($id = 0)
	{
		$this->require_perm(self::VIEW_PERMS);
		$history = $this->skin_analysis_model->history($id, $this->_scope());
		if ( ! $history) return $this->_not_found();
		redirect('analisis-kulit/lihat/'.array_key_last($history));
	}

	/** Foto wajah per analisis — hanya bagi yang boleh melihat hasil analisis tsb */
	public function foto($id = 0, $metrik = '')
	{
		$this->require_perm(self::VIEW_PERMS);
		$this->load->library('skin_photo');
		$path = $this->skin_photo->path($this->skin_analysis_model->photo_of($id, $metrik, $this->_scope()));
		if ( ! $path) return $this->_not_found();
		$etag = '"'.substr(sha1($path), 0, 16).'"';
		array_map('header_remove', array('Pragma', 'Expires'));   // bawaan session/hook keamanan; foto boleh di-cache
		$this->output->set_header(self::PHOTO_CACHE)->set_header('ETag: '.$etag);
		if ($this->input->server('HTTP_IF_NONE_MATCH') === $etag) return $this->output->set_status_header(304);
		$this->output->set_header('Content-Type: image/webp')->set_output(file_get_contents($path));
	}

	public function cari_customer()
	{
		$this->require_perm('analisis_kulit.import');
		$hp = normalize_hp($this->input->get('hp'));
		$c  = strlen($hp) < 10 ? NULL : $this->customer_model->basic($hp);
		$this->json(array('ok' => TRUE, 'customer' => $c ? $c + $this->_customer_history($hp, $c['id']) : NULL));
	}

	protected function _customer_history($hp, $customer_id)
	{
		$dates = $this->skin_analysis_model->dates_for_phone($hp, $this->_scope());
		return array('analisis' => count($dates), 'tanggal' => $dates, 'riwayat' => $dates ? site_url('analisis-kulit/customer/'.$customer_id) : NULL);
	}

	/** NULL = semua hasil; selain itu hasil di kota user + yang diinputnya sendiri */
	protected function _scope()
	{
		return $this->can('analisis_kulit.view_all') ? NULL : array('user_id' => (int) $this->user['id'], 'kota_id' => (int) $this->user['kota_id']);
	}

	/** Pembanding pilihan BA (?banding=<id>, salah satu pemeriksaan lain customer ini); tanpa pilihan = tidak dibandingkan */
	protected function _baseline(array $others)
	{
		$pick = (string) $this->input->get('banding');
		return in_array($pick, array_column($others, 'id'), TRUE) ? $this->skin_analysis_model->find($pick, $this->_scope()) : NULL;
	}

	/** Toko pilihan BA (harus toko aktif di kotanya); NULL untuk selain BA */
	protected function _chosen_store()
	{
		$stores = $this->is_role('ba') ? $this->visit_model->ba_stores($this->user) : array();
		$id     = (int) $this->input->post('store_id');
		return isset($stores[$id]) ? $stores[$id] : NULL;
	}

	/* ---------- simpan ---------- */

	protected function _entry(array $photos)
	{
		$store = $this->_chosen_store();
		return array(
			'customer'    => array('no_hp' => $this->input->post('no_hp'), 'nama_customer' => $this->input->post('nama_customer'), 'gender' => $this->input->post('gender'),
				'tanggal_lahir' => $this->input->post('tanggal_lahir') ?: NULL, 'tipe_kulit' => $this->input->post('tipe_kulit') ?: NULL),
			'store_id'    => $store ? (int) $store['id'] : NULL,
			'kota_id'     => $store ? (int) $store['kota_id'] : ($this->user['kota_id'] ? (int) $this->user['kota_id'] : NULL),
			'dibuat_oleh' => (int) $this->user['id'],
			'summary'     => $this->_summary(),
			'metrics'     => $this->_metrics((array) $this->input->post('metrik')),
			'photos'      => $photos,
		);
	}

	protected function _summary()
	{
		$row = array('tanggal_pemeriksaan' => $this->input->post('tanggal_pemeriksaan'), 'tipe_kulit' => $this->input->post('tipe_kulit_mesin') ?: NULL, 'pdf_sha256' => $this->input->post('pdf_sha256') ?: NULL);
		foreach (array_keys(Skin_analysis_model::SUMMARY) as $col) $row[$col] = (string) $this->input->post($col) !== '' ? (int) $this->input->post($col) : NULL;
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
		return array(
			'no_hp'         => array('Nomor HP', 'trim|required|max_length[25]|callback__valid_phone'),
			'nama_customer' => array('Nama customer', 'trim|required|max_length[150]'),
			'gender'        => array('Gender', 'required|in_list['.implode(',', Customer_model::GENDERS).']'),
			'tanggal_lahir' => array('Tanggal lahir', 'callback__valid_birth_date'),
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

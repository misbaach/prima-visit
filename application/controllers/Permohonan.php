<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * @property Stock_request_model    $stock_request_model
 * @property Tester_audit_model     $tester_audit_model
 * @property Request_approval_model $request_approval_model
 * @property Master_model           $master_model
 * @property Signature              $signature
 * @property Request_letter         $request_letter
 * @property Photo_upload           $photo_upload
 * @property Approval_link_model    $approval_link_model
 * @property Request_receipt_model  $request_receipt_model
 * @property Request_shipping_model $request_shipping_model
 * @property Request_policy         $request_policy
 * @property Tl_request_model       $tl_request_model
 */
class Permohonan extends MY_Controller {

	const PER_PAGE = 15;
	const CREATE_RULES = array(
		'store_id'  => array('Toko', 'required|is_natural_no_zero'),
		'keperluan' => array('Keperluan', 'trim|required|min_length[10]|max_length[1000]'),
	);

	protected $read_only_session = array('lampiran');

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(Permission_model::REQUEST_ACCESS);
		$this->load->model(array('stock_request_model', 'request_approval_model', 'request_shipping_model'));
		$this->load->library('request_policy');   // siapa boleh apa terhadap satu surat (F8)
	}

	const EXPORT_HEADER = array('Nomor', 'Tanggal', 'Beauty Advisor', 'Toko', 'Kota', 'Jalur', 'Status', 'Menunggu', 'Team Leader', 'Manager Retail',
		'Diterima di toko', 'Alasan penolakan', 'Jenis', 'Kode barang', 'Produk', 'Jumlah', 'Satuan', 'Alasan tester', 'Catatan',
		'Kondisi diterima', 'Jumlah diterima', 'Alasan rusak / kurang', 'Catatan penerimaan', 'Cara kirim', 'Surat asal', 'Surat susulan');
	const RECEIPT_RULES = array('catatan' => array('Catatan', 'trim|max_length[500]'));
	const RECEIPT_PHOTO = 'foto_terima';

	/** Ekspor daftar surat (filter tab & pencarian yang sama) — satu baris per produk; batas jumlah = jumlah surat */
	public function export()
	{
		$this->require_perm('laporan.export');
		$query = $this->_list_query();
		$this->stream_xlsx(array('file' => 'permohonan_'.date('Y-m-d'), 'header' => self::EXPORT_HEADER, 'title' => 'Surat Permohonan', 'total' => $this->stock_request_model->search_count($query)), function ($limit, $offset) use ($query) {
			return array_map(array($this, '_export_row'), $this->stock_request_model->export_rows($query + array('limit' => $limit, 'offset' => $offset)));
		});
	}

	protected function _export_row(array $x)
	{
		$r   = $x['surat'];
		$it  = $x['item'] ?: array_fill_keys(array('jenis', 'kode_barang', 'nama_produk', 'jumlah', 'satuan', 'alasan', 'catatan', 'kondisi_terima', 'jumlah_diterima', 'alasan_terima'), '');
		$who = function ($step) use ($r) { $a = isset($r['keputusan'][$step]) ? $r['keputusan'][$step] : NULL; return $a ? $a['keputusan'].' · '.$a['nama_lengkap'].' · '.substr($a['waktu'], 0, 16) : ''; };
		return array($r['nomor'], substr($r['dibuat_pada'], 0, 10), $r['ba_nama'], $r['nama_toko'], $r['nama_kota'], $r['jalur'] === 'jual' ? 'Produk Jual' : 'Tester & Sample', $r['label'],
			$r['status'] === Stock_request_model::PENDING ? Request_approval_model::STEP_LABELS[$r['tahap']] : '', $who('TL'), $who('MR'), $r['diterima_pada'] ? substr($r['diterima_pada'], 0, 16) : '', (string) $r['alasan_penolakan'],
			$it['jenis'] === 'Jual' ? 'Produk Jual' : $it['jenis'], $it['kode_barang'], $it['nama_produk'], $it['jumlah'], $it['satuan'],
			isset(Stock_request_model::TESTER_REASONS[$it['alasan']]) ? Stock_request_model::TESTER_REASONS[$it['alasan']] : '', (string) $it['catatan'],
			(string) $it['kondisi_terima'], (string) $it['jumlah_diterima'], (string) $it['alasan_terima'], (string) $r['catatan_terima'], Request_shipping_model::label($r),
			(string) $r['nomor_asal'], (string) $r['nomor_susulan']);
	}

	public function index()
	{
		$query  = $this->_list_query();
		$total  = $this->stock_request_model->search_count($query);
		$paging = $this->paginate($total, self::PER_PAGE);
		$rows   = $this->stock_request_model->search(array('limit' => self::PER_PAGE, 'offset' => $paging['offset']) + $query);
		$this->render('permohonan/index', array(
			'rows' => $rows, 'counts' => $this->stock_request_model->status_counts($query), 'total' => $total, 'f' => array('status' => $query['status'], 'q' => $query['q']),
			'own' => (bool) $query['scope_ba'], 'aksi' => $query['actions'], 'can_create' => $this->can('permohonan.create'), 'can_export' => $this->can('laporan.export'),
		) + $paging, array('title' => 'Permohonan Produk', 'active' => 'permohonan'));
	}

	public function buat()
	{
		$this->require_perm('permohonan.create');
		$this->load->model(array('master_model', 'visit_model', 'stock_model'));
		$this->load->library('signature');
		$this->render('permohonan/buat', $this->_form_data(), array(
			'title' => 'Buat Surat Permohonan', 'active' => 'permohonan', 'breadcrumbs' => array('Permohonan Produk' => 'permohonan', 'Buat Surat' => NULL)));
	}

	public function simpan()
	{
		$this->require_perm('permohonan.create');
		$this->require_post();
		$this->reject_repeat();
		if ( ! $this->validate(self::CREATE_RULES)) return;
		$items   = $this->input->post('items');
		$id      = $this->_create_with_attachments(is_array($items) ? $items : array());
		$request = $this->stock_request_model->find($id);
		$this->json_ok('Surat permohonan '.$request['nomor'].' terkirim ke '.$request['kepada'][0].'.', array('redirect' => site_url('permohonan/lihat/'.$id)));
	}

	/**
	 * Kiriman surat yang sudah disetujui sampai di toko: review per produk (Sesuai / Kurang / Rusak) + catatan + foto kiriman
	 * (wajib bila ada kurang / rusak). Produk Jual yang diterima menambah stok; tester yang diterima tercatat baru.
	 */
	public function terima($id = 0)
	{
		$this->require_post();
		$request = $this->_find_or_404($id);
		if ( ! $this->request_policy->can_receive($request, $this->user, $this->perms)) return $this->json_error('Surat ini tidak sedang menunggu dicatat diterima oleh Anda.', array(), 409);
		if ( ! $this->validate(self::RECEIPT_RULES)) return;
		$this->load->model('request_receipt_model');
		$this->json_ok($this->_receipt_message($this->_receive($request)), array('reload' => TRUE));
	}

	/** Link persetujuan tanpa login untuk Manager Retail (disalin & dikirim sendiri); ditolak bila surat ini masih punya link aktif */
	public function buat_link($id = 0)
	{
		$this->require_post();
		$request = $this->_find_or_404($id);
		if ( ! $this->request_policy->can_link($request, $this->user, $this->perms)) return $this->json_error('Anda tidak bisa membuat link untuk surat ini.', array(), 403);
		$this->load->model('approval_link_model');
		$link = $this->approval_link_model->create($request, (int) $this->input->post('mr_id'), $this->user['id']);
		$until = tanggal_indo($link['berlaku_sampai'], 'short').' '.substr($link['berlaku_sampai'], 11, 5);
		$this->json_ok('Link untuk '.$link['mr']['nama_lengkap'].' dibuat — salin lalu kirim ke Manager Retail.',
			array('link' => $link['url'], 'info' => 'Link aktif untuk '.$link['mr']['nama_lengkap'].' · berlaku sampai '.$until));
	}

	/** Foto lampiran (surat manual / kondisi tester) — hanya bagi yang boleh melihat surat ini */
	public function lampiran($id = 0, $kind = '')
	{
		$request = $this->_find_or_404($id);
		$this->load->library('photo_upload');
		$file = $this->photo_upload->path($this->stock_request_model->attachment_path($request['id'], $kind));   // surat / kondisi / tester<id item>
		if ( ! $file) return $this->_not_found();
		$this->photo_upload->send($file);
	}

	public function lihat($id = 0)
	{
		$request = $this->_find_or_404($id);
		$this->load->library(array('signature', 'request_letter'));
		$this->render('permohonan/lihat', $this->_detail_data($request), array(
			'title' => 'Surat '.$request['nomor'], 'active' => 'permohonan', 'breadcrumbs' => array('Permohonan Produk' => 'permohonan', $request['nomor'] => NULL)));
	}

	public function setujui($id = 0)
	{
		$this->_decide($id, Stock_request_model::APPROVED);
	}

	/** Nama ekspedisi & no. resi diisi / diubah Manager Retail atau Admin selama kiriman ekspedisi belum dicatat diterima */
	public function resi($id = 0)
	{
		$this->require_post();
		$request = $this->_find_or_404($id);
		if ( ! $this->request_policy->can_edit_resi($request, $this->perms)) return $this->json_error('Ekspedisi & no. resi hanya bisa diisi Manager Retail / Admin untuk kiriman ekspedisi yang belum diterima.', array(), 409);
		$x = $this->request_shipping_model->update_courier($request['id'], $this->input->post(array('ekspedisi', 'no_resi')));
		$this->json_ok('Pengiriman surat '.$x['nomor'].' diperbarui: '.($x['ekspedisi'] ?: 'ekspedisi belum diisi').' · '.($x['no_resi'] ? 'resi '.$x['no_resi'] : 'resi belum diisi').'.', array('reload' => TRUE));
	}

	/** Surat stok TL: BA pemohon membatalkan sebelum disetujui Team Leader; pesanan stok TL dilepas */
	public function batal($id = 0)
	{
		$this->require_perm('permohonan.create');
		$this->require_post();
		$request = $this->_find_or_404($id);
		if ( ! $this->request_policy->can_cancel($request, $this->user)){
			return $this->json_error('Surat ini tidak bisa dibatalkan.', array(), 409);
		}
		$this->load->model('tl_request_model');
		$nomor = $this->tl_request_model->cancel($request['id'], $this->user['id']);
		$this->json_ok('Surat '.$nomor.' dibatalkan. Pesanan di stok Team Leader dilepas.', array('reload' => TRUE));
	}

	public function tolak($id = 0)
	{
		$this->require_post();
		if ( ! $this->validate(array('alasan' => array('Alasan penolakan', 'trim|required|min_length[5]|max_length[1000]')))) return;
		$this->_decide($id, Stock_request_model::REJECTED);
	}

	/** Kirim ulang email surat yang sudah selesai (mis. email distributor / gudang baru diisi) — izin permohonan.email (Admin) */
	public function kirim_email($id = 0)
	{
		$this->require_perm('permohonan.email');
		$this->require_post();
		$request = $this->_find_or_404($id);
		if ($request['status'] !== Stock_request_model::APPROVED) return $this->json_error('Hanya surat yang sudah selesai disetujui yang bisa dikirim ulang.', array(), 409);
		$this->load->library('request_letter');
		$result = $this->request_letter->send_email($request, $this->user['id']);
		if ($result['status'] === 'Gagal') return $this->json_error($result['pesan'], array(), 422);
		$this->json_ok($result['pesan'], array('reload' => TRUE));
	}

	public function pdf($id = 0)
	{
		$request = $this->_find_or_404($id);
		$this->load->library('request_letter');
		$this->output->set_content_type('application/pdf')
			->set_header('Content-Disposition: attachment; filename="'.$this->request_letter->file_name($request).'"')
			->set_header('Cache-Control: no-store')
			->set_output($this->request_letter->pdf($request));
	}

	/** Simpan foto lampiran yang wajib, lalu surat; foto dihapus lagi bila surat gagal dibuat */
	protected function _create_with_attachments(array $items)
	{
		$files = $this->_save_attachments($this->stock_request_model->attachment_needs($items));
		return $this->photo_upload->rollback_on_failure($files, function () use ($files, $items) {
			return $this->stock_request_model->create($this->user, $this->input->post(array('store_id', 'keperluan')) + $files, $items);
		});
	}

	/** @param array $needs field => judul lampiran yang wajib */
	protected function _save_attachments(array $needs)
	{
		$this->load->library('photo_upload');
		$this->_require_files($needs);
		$saved = array();
		foreach ($needs as $field => $label) $saved += $this->photo_upload->rollback_on_failure($saved, function () use ($field, $label) {
			return array($field => $this->_for_field($field, function () use ($field, $label) { return $this->photo_upload->save($this->photo_upload->posted($field), 'permohonan', $label); }));
		});
		return $saved;
	}

	/** Semua lampiran yang belum dipilih dilaporkan sekaligus, per field */
	protected function _require_files(array $needs)
	{
		$missing = array();
		foreach ($needs as $field => $label) if ( ! $this->photo_upload->posted($field)) $missing[$field] = $label.' wajib dilampirkan.';
		if ($missing) throw new Domain_exception(reset($missing), $missing);
	}

	protected function _list_query()
	{
		$status = input_str($this->input->get('status'));
		return array(
			'status'   => in_array($status, array_merge(Stock_request_model::STATUSES, array('aksi')), TRUE) ? $status : '',
			'q'        => trim(input_str($this->input->get('q'))),
			'scope_ba' => $this->_scope_ba(),
			'actions'  => Request_approval_model::steps_for($this->perms),
		);
	}

	protected function _form_data()
	{
		$this->load->model('daily_store_model');
		$stores = $this->daily_store_model->stores_for($this->user);   // toko aktif yang ditugaskan ke BA
		$this->load->model('tl_request_model');
		$data   = array(
			'stores'   => $stores,
			'tersedia' => $this->tl_request_model->available($stores),   // On Available stok TL kota toko (jalur tl)
			'products' => $this->stock_request_model->product_options(),
			'stok'     => $this->stock_model->stock_map(array_column($stores, 'id')),
			'my_ttd'   => $this->signature->url($this->user['tanda_tangan_url']),
		) + $this->_prefill($stores);
		$kota = $data['store_id'] ? (int) $stores[$data['store_id']]['kota_id'] : (int) $this->user['kota_id'];   // jalur ikut kota toko
		return $data + array('tanpa_tl' => ! $this->request_approval_model->has_team_leader($kota));
	}

	/**
	 * Toko bawaan (?toko= di kota tugas, selain itu toko aktif BA) + isi otomatis dari Stok Toko / dashboard (?isi=Jual|Sample):
	 * produk yang menipis / habis di toko itu dengan jumlah usulan, dan teks keperluan
	 * @return array store_id, prefill (list produk_id, jumlah, stok, min), isi (Jual|Sample|NULL), keperluan
	 */
	protected function _prefill(array $stores)
	{
		$asked = (int) $this->input->get('toko');
		$store = isset($stores[$asked]) ? $asked : (int) $this->visit_model->active_store_id($this->user['id']);
		$store = isset($stores[$store]) ? $store : 0;
		$isi   = in_array($this->input->get('isi'), Stock_model::STOCKED_TYPES, TRUE) && $store ? $this->input->get('isi') : NULL;
		$lines = $isi ? Stock_model::restock($this->stock_model->store_items($store, array($isi)), $isi) : array();
		$what  = $isi === 'Sample' ? 'sample' : 'produk jual';
		return array('store_id' => $store, 'prefill' => $lines, 'isi' => $lines ? $isi : NULL,
			'keperluan' => $lines ? 'Isi ulang stok '.$what.' yang menipis / habis di '.$stores[$store]['nama_toko'].' ('.count($lines).' produk).' : '');
	}

	protected function _detail_data(array $request)
	{
		$decide = $request['status'] === Stock_request_model::PENDING && in_array($request['tahap'], Request_approval_model::steps_for($this->perms), TRUE);
		return $this->_attachment_data($request, $decide) + $this->_tester_data($request) + $this->_shipping_data($request, $decide) + $this->_timeline_data($request) + array(
			'r'           => $request,
			'surat'       => $this->request_letter->html($request, FALSE),
			'step_labels' => Request_approval_model::STEP_LABELS,
			'can_decide'  => $decide,
			'can_email'   => $request['status'] === Stock_request_model::APPROVED && $request['jalur'] !== 'tl'
				&& $this->can('permohonan.email'),
			'can_cancel'  => $this->request_policy->can_cancel($request, $this->user),
			'penerima'    => $this->request_letter->recipients($request),
			'my_ttd'      => $decide ? $this->signature->url($this->user['tanda_tangan_url']) : NULL,
		);
	}

	/** Timeline Diajukan → validasi → dikirim → diterima (Request_timeline, F14); Request_letter sudah dimuat lihat() */
	protected function _timeline_data(array $request)
	{
		$this->load->library('request_timeline');
		$labels = array('steps' => Request_approval_model::STEP_LABELS, 'recipient' => Request_letter::recipient_label($request), 'ship' => Request_shipping_model::label($request));
		return array('timeline' => $this->request_timeline->build($request, $labels));
	}

	/** Angka kewajaran tester (Tester_audit_model) hanya untuk penyetuju & Admin, tidak untuk BA */
	protected function _tester_data(array $request)
	{
		$audit = $this->request_policy->can_audit($this->perms);
		if ($audit) $this->load->model('tester_audit_model');
		return array('audit' => $audit ? $this->tester_audit_model->for_request($request) : array());
	}

	/** Tester & Sample: MR memilih cara kirim saat menyetujui; nama ekspedisi & no. resi bisa diisi belakangan */
	protected function _shipping_data(array $request, $decide)
	{
		return array('can_resi' => $this->request_policy->can_edit_resi($request, $this->perms), 'ship_choice' => $decide && Request_shipping_model::required($request, array('keputusan' => Stock_request_model::APPROVED)));
	}

	/** Review dicek dulu (tahu apakah foto wajib), lalu foto disimpan; foto dihapus lagi bila penerimaan gagal */
	protected function _receive(array $request)
	{
		$lines = $this->request_receipt_model->lines($request, (array) $this->input->post('items'));
		$photo = $this->_receipt_photo(Request_receipt_model::needs_photo($lines));
		return $this->photo_upload->rollback_on_failure(array($photo), function () use ($request, $lines, $photo) {
			return $this->request_receipt_model->receive($request['id'], array('lines' => $lines, 'catatan' => $this->input->post('catatan'), 'foto' => $photo), $this->user['id']);
		});
	}

	/** @return string|NULL path foto kiriman */
	protected function _receipt_photo($required)
	{
		$this->load->library('photo_upload');
		$file = $this->photo_upload->posted(self::RECEIPT_PHOTO);
		if ( ! $file && $required) throw new Domain_exception('Foto kiriman wajib bila ada produk yang kurang / rusak.', array(self::RECEIPT_PHOTO => 'Foto kiriman wajib bila ada produk yang kurang / rusak.'));
		if ( ! $file) return NULL;
		return $this->_for_field(self::RECEIPT_PHOTO, function () use ($file) { return $this->photo_upload->save($file, 'permohonan', 'Foto kiriman'); });
	}

	protected function _receipt_message(array $x)
	{
		$parts = array_filter(array($x['Sesuai'] ? $x['Sesuai'].' sesuai' : '', $x['Kurang'] ? $x['Kurang'].' kurang' : '', $x['Rusak'] ? $x['Rusak'].' rusak / ditolak' : ''));
		$stock = $x['masuk'] ? ' Stok bertambah '.number_format($x['masuk'], 0, ',', '.').' unit.' : '';
		return 'Penerimaan surat '.$x['nomor'].' tercatat: '.implode(', ', $parts).'.'.$stock.($x['tester'] ? ' '.$x['tester'].' tester baru tercatat.' : '').$this->_followup_message($x['susulan']);
	}

	/** Surat susulan otomatis (migrasi 054) untuk produk yang kurang / rusak */
	protected function _followup_message($susulan)
	{
		if ( ! $susulan) return '';
		return ' Surat susulan '.$susulan['nomor'].' dibuat otomatis untuk '.$susulan['produk'].' produk yang kurang / rusak — menunggu '.Request_approval_model::STEP_LABELS[$susulan['tahap']].'.';
	}

	/** Lampiran surat (tahap pertama wajib mencentang "sudah diperiksa"); surat selesai → catat penerimaan; link TTD MR */
	protected function _attachment_data(array $request, $decide)
	{
		return array('lampiran' => Stock_request_model::attachments($request), 'periksa' => $decide && Request_approval_model::reviews_attachments($request),
			'can_receive' => $this->request_policy->can_receive($request, $this->user, $this->perms),
			'link_mr'     => $this->request_policy->can_link($request, $this->user, $this->perms) ? $this->_link_data($request) : NULL);
	}

	protected function _link_data(array $request)
	{
		$this->load->model('approval_link_model');
		return array('kandidat' => $this->approval_link_model->candidates($request), 'aktif' => $this->approval_link_model->active_for($request['id']));
	}

	protected function _decide($id, $verdict)
	{
		$this->require_perm(Permission_model::REQUEST_APPROVE);
		$this->require_post();
		$decision = array('keputusan' => $verdict, 'alasan' => input_str($this->input->post('alasan')), 'lampiran_ok' => (bool) $this->input->post('lampiran_ok'),
			'kirim' => $this->input->post(array('cara_kirim', 'pengantar', 'ekspedisi', 'no_resi')),
			'jumlah' => $this->input->post('jumlah'));
		$result   = $this->request_approval_model->decide($id, $decision, $this->user + array('perms' => $this->perms));
		$request  = $this->stock_request_model->find($id);
		$this->load->library('request_letter');
		$email    = $result['selesai'] ? $this->request_letter->send_if_done($request, $this->user['id']) : NULL;   // selesai → distributor (Produk Jual) / gudang (Tester & Sample)
		$this->json_ok($this->_decision_message($request, $verdict, $result).($email ? ' '.$email['pesan'] : ''), array('reload' => TRUE));
	}

	protected function _decision_message(array $request, $verdict, array $result)
	{
		$letter = 'Surat '.$request['nomor'];
		if ($verdict === Stock_request_model::REJECTED) return $letter.' ditolak. '.$request['ba_nama'].' mendapat notifikasi.';
		if ($result['selesai']) return $letter.' disetujui — semua tahap selesai. '.$request['ba_nama'].' mendapat notifikasi.';
		return $letter.' disetujui — lanjut ke '.Request_approval_model::STEP_LABELS[$result['tahap_berikut']].'.';
	}

	protected function _scope_ba()
	{
		return Request_approval_model::steps_for($this->perms) ? NULL : $this->user['id'];
	}

	protected function _find_or_404($id)
	{
		$request = $this->stock_request_model->find($id, $this->_scope_ba());
		if ( ! $request) show_404();
		return $request;
	}
}

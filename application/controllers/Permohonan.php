<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Surat permohonan produk dengan persetujuan bertingkat (lihat Request_approval_model):
 * Tester/Sample: BA → Team Leader → Manager Retail.
 * Produk Jual:   BA → Team Leader → Manager Retail → Admin Wilayah → TTD Toko (kanvas) → email ke distributor & Admin Wilayah.
 *
 * @property Stock_request_model    $stock_request_model
 * @property Request_approval_model $request_approval_model
 * @property Master_model           $master_model
 * @property Signature              $signature
 * @property Request_letter         $request_letter
 */
class Permohonan extends MY_Controller {

	const PER_PAGE = 15;

	const CREATE_RULES = array(
		'store_id'  => array('Toko', 'required|is_natural_no_zero'),
		'keperluan' => array('Keperluan', 'trim|required|min_length[10]|max_length[1000]'),
	);

	const STORE_SIGNATURE_RULES = array(
		'nama'    => array('Nama penanda tangan', 'trim|required|min_length[3]|max_length[100]'),
		'jabatan' => array('Jabatan', 'trim|max_length[100]'),
		'ttd'     => array('Tanda tangan', 'required'),
	);

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(Permission_model::REQUEST_ACCESS);
		$this->load->model(array('stock_request_model', 'request_approval_model'));
	}

	public function index()
	{
		$query  = $this->_list_query();
		$total  = $this->stock_request_model->search_count($query);
		$paging = $this->paginate($total, self::PER_PAGE);
		$rows   = $this->stock_request_model->search(array('limit' => self::PER_PAGE, 'offset' => $paging['offset']) + $query);
		$this->render('permohonan/index', array(
			'rows' => $rows, 'counts' => $this->stock_request_model->status_counts($query), 'total' => $total, 'f' => array('status' => $query['status'], 'q' => $query['q']),
			'own' => (bool) $query['scope_ba'], 'aksi' => $query['actions'], 'can_create' => $this->can('permohonan.create'),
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

	/** POST: store_id, keperluan, items[i][produk_id|jumlah|catatan] */
	public function simpan()
	{
		$this->require_perm('permohonan.create');
		$this->require_post();
		if ( ! $this->validate(self::CREATE_RULES)) return;
		$items   = $this->input->post('items');
		$id      = $this->stock_request_model->create($this->user, $this->input->post(array('store_id', 'keperluan')), is_array($items) ? $items : array());
		$request = $this->stock_request_model->find($id);
		$this->json_ok('Surat permohonan '.$request['nomor'].' terkirim ke '.$request['kepada'][0].'.', array('redirect' => site_url('permohonan/lihat/'.$id)));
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
		$this->_decide($id, 'Disetujui');
	}

	/** POST: alasan */
	public function tolak($id = 0)
	{
		$this->require_post();
		if ( ! $this->validate(array('alasan' => array('Alasan penolakan', 'trim|required|min_length[5]|max_length[1000]')))) return;
		$this->_decide($id, 'Ditolak');
	}

	/**
	 * TTD Toko (tahap terakhir surat produk jual), digambar di kanvas pada HP BA saat di toko.
	 * POST: nama, jabatan, ttd (data URI PNG). Setelah tersimpan, surat dikirim ke distributor & Admin Wilayah.
	 */
	public function ttd_toko($id = 0)
	{
		$this->require_post();
		$request = $this->_find_or_404($id);
		if ( ! $this->_can_sign_store($request)) return $this->json_error('Surat ini tidak sedang menunggu tanda tangan toko Anda.', array(), 409);
		if ( ! $this->validate(self::STORE_SIGNATURE_RULES)) return;
		$this->load->library(array('signature', 'request_letter'));
		$this->_save_store_signature($request);
		$email = $this->request_letter->send_email($this->stock_request_model->find($request['id']), $this->user['id']);
		$this->json_ok('Tanda tangan toko tersimpan — surat '.$request['nomor'].' selesai. '.$email['pesan'], array('reload' => TRUE));
	}

	/** Kirim ulang surat yang sudah selesai ke distributor & Admin Wilayah (Admin Wilayah / Admin) */
	public function kirim_email($id = 0)
	{
		$this->require_perm('permohonan.approve_aw');
		$this->require_post();
		$request = $this->_find_or_404($id);
		if ($request['status'] !== 'Disetujui' || $request['jalur'] !== 'jual') return $this->json_error('Hanya surat produk jual yang sudah selesai yang dikirim ke distributor.', array(), 409);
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

	/* ------------------------------------------------------------------
	 * Halaman
	 * ------------------------------------------------------------------ */

	protected function _list_query()
	{
		$status = (string) $this->input->get('status');
		return array(
			'status'   => in_array($status, array_merge(Stock_request_model::STATUSES, array('aksi')), TRUE) ? $status : '',
			'q'        => trim((string) $this->input->get('q')),
			'scope_ba' => $this->_scope_ba(),
			'actions'  => $this->_actions(),
		);
	}

	protected function _form_data()
	{
		$stores = $this->user['kota_id'] ? $this->master_model->stores(TRUE, $this->user['kota_id']) : array();
		$card   = $this->visit_model->today_card($this->user['id']);
		return array(
			'stores'   => $stores,
			'store_id' => ! empty($card['store_id']) ? (int) $card['store_id'] : 0,
			'products' => $this->stock_request_model->product_options(),
			'stok'     => $this->stock_model->jual_stock_map(array_column($stores, 'id')), // stok Produk Jual per toko — tampil di pilihan produk jual
			'my_ttd'   => $this->signature->data_uri($this->user['ttd_file']),
		);
	}

	protected function _detail_data(array $request)
	{
		$decide = $request['status'] === 'Menunggu' && in_array($request['tahap'], Request_approval_model::steps_for($this->perms), TRUE);
		return array(
			'r'           => $request,
			'surat'       => $this->request_letter->html($request),
			'step_labels' => Request_approval_model::STEP_LABELS,
			'can_decide'  => $decide,
			'can_store'   => $this->_can_sign_store($request),
			'can_email'   => $request['status'] === 'Disetujui' && $request['jalur'] === 'jual' && $this->can('permohonan.approve_aw'),
			'penerima'    => $request['jalur'] === 'jual' ? $this->request_letter->recipients($request) : array(),
			'my_ttd'      => $decide ? $this->signature->data_uri($this->user['ttd_file']) : NULL,
		);
	}

	/* ------------------------------------------------------------------
	 * Keputusan & tanda tangan
	 * ------------------------------------------------------------------ */

	protected function _decide($id, $verdict)
	{
		$this->require_perm(Permission_model::REQUEST_APPROVE);
		$this->require_post();
		$decision = array('keputusan' => $verdict, 'alasan' => (string) $this->input->post('alasan'));
		$result   = $this->request_approval_model->decide($id, $decision, $this->user + array('perms' => $this->perms));
		$this->json_ok($this->_decision_message($this->stock_request_model->find($id), $verdict, $result), array('reload' => TRUE));
	}

	protected function _decision_message(array $request, $verdict, array $result)
	{
		$letter = 'Surat '.$request['nomor'];
		if ($verdict === 'Ditolak') return $letter.' ditolak. '.$request['ba_nama'].' mendapat notifikasi.';
		if ($result['selesai']) return $letter.' disetujui — semua tahap selesai. '.$request['ba_nama'].' mendapat notifikasi.';
		$next = $result['tahap_berikut'] === 'TOKO' ? 'tanda tangan toko oleh '.$request['ba_nama'] : Request_approval_model::STEP_LABELS[$result['tahap_berikut']];
		return $letter.' disetujui — lanjut ke '.$next.'.';
	}

	/** Simpan gambar TTD toko lalu catat di surat; gambar dihapus lagi bila surat gagal diperbarui */
	protected function _save_store_signature(array $request)
	{
		$file = $this->_for_field('ttd', function () use ($request) { return $this->signature->save_canvas($this->input->post('ttd'), $request['store_id']); });
		try
		{
			$this->request_approval_model->sign_store($request['id'], $this->user, array('file' => $file) + $this->input->post(array('nama', 'jabatan')));
		}
		catch (Domain_exception $e)
		{
			$this->signature->delete($file);
			throw $e;
		}
	}

	/* ------------------------------------------------------------------
	 * Akses
	 * ------------------------------------------------------------------ */

	/** Tahap yang menunggu tindakan pengguna ini (BA: TTD toko suratnya sendiri) */
	protected function _actions()
	{
		$actions = Request_approval_model::steps_for($this->perms);
		if ($this->can('permohonan.create')) $actions[] = 'TOKO';
		return $actions;
	}

	protected function _can_sign_store(array $request)
	{
		return $request['status'] === 'Menunggu' && $request['tahap'] === 'TOKO' && ($request['ba_id'] === (int) $this->user['id'] || $this->is_role('admin'));
	}

	/** BA (tanpa hak validasi) hanya melihat suratnya sendiri */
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

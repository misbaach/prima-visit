<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Kiriman sample & tester PE → TL (stok-tl/kiriman, migrasi 125, keputusan 2 Jan 2027). PE & Admin mencatat kiriman (isian massal
 * stok/massal mode kirim) dan boleh membatalkan selama belum diterima; TL tujuan mencatat penerimaan per produk (modal
 * permohonan/_terima); Admin memutuskan selisih kurang / rusak. TL hanya melihat kirimannya; MR, PE & Admin semua TL.
 *
 * @property Tl_shipment_model      $tl_shipment_model
 * @property Tl_stock_model         $tl_stock_model
 * @property Request_receipt_model  $request_receipt_model
 * @property Photo_upload           $photo_upload
 */
class Kiriman_tl extends MY_Controller {

	const PERM   = 'stok_tl.view';
	const SEND   = 'stok_tl.kirim';
	const MANAGE = 'stok_tl.manage';
	const PHOTO  = 'foto_terima';
	const RULES  = array(
		'user_id' => array('Team Leader', 'required|is_natural_no_zero'),
		'catatan' => array('Catatan', 'trim|max_length[200]'),
	);

	protected $watch_writes = array('simpan', 'batal');   // PE pantau saja, kecuali mencatat / membatalkan kiriman

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('stock_model', 'tl_shipment_model', 'request_receipt_model'));   // Stock_model::MAX_QTY di halaman isian
	}

	public function index()
	{
		$this->require_perm(self::PERM);
		$leaders = $this->_leaders();
		$tl      = $this->_national() ? (int) $this->input->get('tl') : (int) $this->user['id'];
		$tl      = isset($leaders[$tl]) ? $tl : ($this->_national() ? 0 : -1);
		$status  = (string) $this->input->get('status');
		$status  = in_array($status, array_merge(Tl_shipment_model::STATUSES, array('selisih')), TRUE) ? $status : '';
		$this->render('stok_tl/kiriman', array('rows' => $this->tl_shipment_model->search(array('tl' => $tl, 'status' => $status)),
			'counts' => $this->tl_shipment_model->counts($tl), 'leaders' => $leaders, 'tl' => $tl, 'status' => $status,
			'can_send' => $this->can(self::SEND)),
			array('title' => 'Kiriman TL', 'active' => 'kiriman_tl', 'breadcrumbs' => array('Stok TL' => 'stok-tl', 'Kiriman' => NULL)));
	}

	public function baru()
	{
		$this->require_perm(self::SEND);
		$leaders = $this->tl_stock_model->leaders();
		$id      = (int) $this->input->get('tl');
		$leader  = isset($leaders[$id]) ? $leaders[$id] : reset($leaders);
		if ( ! $leader) show_404();
		$items = array_map(function ($p) { return $p + array('stok' => $p['on_hand']); }, $this->tl_stock_model->items($leader['id']));
		$data  = array('mode' => 'kirim', 'leaders' => $leaders, 'leader' => $leader, 'items' => $items, 'ready' => TRUE);
		$this->render('stok/massal', $data,
			array('title' => 'Kirim ke TL — '.$leader['nama_lengkap'], 'active' => 'kiriman_tl',
				'breadcrumbs' => array('Stok TL' => 'stok-tl', 'Kiriman' => 'stok-tl/kiriman', 'Catat kiriman' => NULL)));
	}

	public function simpan()
	{
		$this->require_perm(self::SEND);
		$this->require_post();
		if ( ! $this->validate(self::RULES)) return;
		$x = $this->tl_shipment_model->create((int) $this->input->post('user_id'), (array) $this->input->post('jumlah'),
			$this->input->post('catatan'), $this->user['id']);
		$this->json_ok('Kiriman '.$x['nomor'].' ke '.$x['tl'].' tercatat — '.$x['produk'].' produk, '.angka($x['pcs']).' pcs.'
			.' TL mengonfirmasi saat barang sampai.',
			array('redirect' => site_url('stok-tl/kiriman/lihat/'.$x['id'])));
	}

	public function lihat($id = 0)
	{
		$this->require_perm(self::PERM);
		$row = $this->_find_or_404($id);
		$this->render('stok_tl/kiriman_lihat', array('k' => $row, 'can_receive' => $this->_can_receive($row),
			'can_cancel' => $row['status'] === Tl_shipment_model::SENT && $this->can(self::SEND), 'can_decide' => $this->can(self::MANAGE)),
			array('title' => 'Kiriman '.$row['nomor'], 'active' => 'kiriman_tl',
				'breadcrumbs' => array('Stok TL' => 'stok-tl', 'Kiriman' => 'stok-tl/kiriman', $row['nomor'] => NULL)));
	}

	public function terima($id = 0)
	{
		$this->require_perm(self::PERM);
		$this->require_post();
		$row = $this->_find_or_404($id);
		if ( ! $this->_can_receive($row)){
			return $this->json_error('Kiriman ini tidak sedang menunggu dikonfirmasi oleh Anda.', array(), 409);
		}
		if ( ! $this->validate(array('catatan' => array('Catatan', 'trim|max_length[500]')))) return;
		$lines = $this->request_receipt_model->lines($row, (array) $this->input->post('items'));
		$photo = $this->_photo(Request_receipt_model::needs_photo($lines));
		$x = $this->photo_upload->rollback_on_failure(array($photo), function () use ($row, $lines, $photo) {
			$receipt = array('lines' => $lines, 'catatan' => $this->input->post('catatan'), 'foto' => $photo);
			return $this->tl_shipment_model->receive($row['id'], $receipt, $this->user['id']);
		});
		$gap = $x['Kurang'] + $x['Rusak'];
		$this->json_ok('Kiriman '.$x['nomor'].' diterima — stok Anda bertambah '.angka($x['masuk']).' pcs.'
			.($gap ? ' '.$gap.' produk kurang / rusak diteruskan ke Admin.' : ''), array('reload' => TRUE));
	}

	public function batal($id = 0)
	{
		$this->require_perm(self::SEND);
		$this->require_post();
		$this->_find_or_404($id);
		$this->json_ok('Kiriman '.$this->tl_shipment_model->cancel($id, $this->user['id']).' dibatalkan.', array('reload' => TRUE));
	}

	public function putuskan()
	{
		$this->require_perm(self::MANAGE);
		$this->require_post();
		$in = $this->input->post(array('id', 'hasil', 'catatan'));
		$x  = $this->tl_shipment_model->decide((int) $in['id'], $in['hasil'], $in['catatan'], $this->user['id']);
		$this->json_ok('Selisih '.nama_ringkas($x['nama_produk']).' ('.$x['nomor'].') diputuskan '.$x['hasil'].'.',
			array('reload' => TRUE));
	}

	public function foto($id = 0)
	{
		$this->require_perm(self::PERM);
		$row = $this->_find_or_404($id);
		$this->load->library('photo_upload');
		$file = $this->photo_upload->path($row['foto_terima']);
		if ( ! $file) return $this->_not_found();
		$this->photo_upload->send($file);
	}

	/** TL hanya kirimannya sendiri (kiriman TL lain = 404) */
	protected function _find_or_404($id)
	{
		$row = $this->tl_shipment_model->find($id);
		if ( ! $row || ( ! $this->_national() && (int) $row['user_id'] !== (int) $this->user['id'])) show_404();
		return $row;
	}

	protected function _can_receive(array $row)
	{
		return $row['status'] === Tl_shipment_model::SENT && (int) $row['user_id'] === (int) $this->user['id'];
	}

	protected function _national()
	{
		return $this->can('wilayah.nasional');
	}

	protected function _leaders()
	{
		$all = $this->tl_stock_model->leaders();
		return $this->_national() ? $all : array_intersect_key($all, array((int) $this->user['id'] => TRUE));
	}

	/** @return string|NULL path foto kiriman (wajib bila ada yang kurang / rusak) */
	protected function _photo($required)
	{
		$this->load->library('photo_upload');
		$file = $this->photo_upload->posted(self::PHOTO);
		$msg  = 'Foto kiriman wajib bila ada produk yang kurang / rusak.';
		if ( ! $file && $required) throw new Domain_exception($msg, array(self::PHOTO => $msg));
		if ( ! $file) return NULL;
		return $this->_for_field(self::PHOTO, function () use ($file) { return $this->photo_upload->save($file, 'stok', 'Foto kiriman'); });
	}
}

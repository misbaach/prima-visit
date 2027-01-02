<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Stok TL (stok-tl, migrasi 124, keputusan 2 Jan 2027): stok sample & tester di tangan Team Leader. TL melihat stoknya sendiri;
 * MR, PE & Admin (wilayah.nasional) memilih TL. Admin mengoreksi & mengisi stok awal (halaman isian massal stok/massal, mode tl).
 *
 * @property Tl_stock_model    $tl_stock_model
 * @property Tl_shipment_model $tl_shipment_model
 */
class Stok_tl extends MY_Controller {

	const PERM   = 'stok_tl.view';
	const MANAGE = 'stok_tl.manage';
	const RULES  = array(
		'user_id' => array('Team Leader', 'required|is_natural_no_zero'),
		'catatan' => array('Alasan koreksi', 'trim|required|min_length[5]|max_length[200]'),
	);

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('stock_model', 'tl_stock_model', 'tl_shipment_model'));   // Stock_model::MAX_QTY di halaman isian
	}

	public function index()
	{
		$this->require_perm(self::PERM);
		$leaders = $this->_leaders();
		$leader  = $this->_selected($leaders);
		$jenis   = in_array($this->input->get('jenis'), Tl_stock_model::TYPES, TRUE) ? $this->input->get('jenis') : 'Sample';
		$this->render('stok_tl/index', array('leaders' => $leaders, 'leader' => $leader, 'jenis' => $jenis,
			'items' => $leader ? $this->tl_stock_model->items($leader['id']) : array(), 'can_manage' => $this->can(self::MANAGE),
			'moves' => $leader ? $this->tl_stock_model->moves($leader['id']) : array(),
			'waiting' => $leader ? count($this->tl_shipment_model->waiting($leader['id'])) : 0),
			array('title' => 'Stok TL', 'active' => 'stok_tl'));
	}

	/** Admin: isi stok sebenarnya di TL (stok awal / koreksi), alasan wajib */
	public function koreksi()
	{
		$this->require_perm(self::MANAGE);
		$leaders = $this->_leaders();
		$leader  = $this->_selected($leaders);
		if ( ! $leader) show_404();
		$items = array_map(function ($p) { return $p + array('stok' => $p['on_hand']); }, $this->tl_stock_model->items($leader['id']));
		$ready = (bool) array_filter(array_column($items, 'tercatat'));
		$data  = array('mode' => 'tl', 'leaders' => $leaders, 'leader' => $leader, 'items' => $items, 'ready' => $ready);
		$this->render('stok/massal', $data,
			array('title' => 'Koreksi stok TL — '.$leader['nama_lengkap'], 'active' => 'stok_tl',
				'breadcrumbs' => array('Stok TL' => 'stok-tl?tl='.$leader['id'], 'Koreksi stok' => NULL)));
	}

	public function simpan_koreksi()
	{
		$this->require_perm(self::MANAGE);
		$this->require_post();
		$_POST['catatan'] = Stock_ledger_model::reason_note($this->input->post('alasan'), $this->input->post('catatan'));
		if ( ! $this->validate(self::RULES)) return;
		$tl_id  = (int) $this->input->post('user_id');
		$lines  = (array) $this->input->post('jumlah');
		$result = $this->tl_stock_model->adjust_many($tl_id, $lines, $this->input->post('catatan'), $this->user['id']);
		$fixed  = $result['disesuaikan'] ? $result['disesuaikan'].' produk disesuaikan' : 'semua sudah sesuai, tidak ada yang berubah';
		$this->json_ok('Koreksi stok '.$result['produk'].' produk di '.$result['tl'].' tersimpan — '.$fixed.'.',
			array('redirect' => site_url('stok-tl').'?tl='.$tl_id));
	}

	/** TL hanya dirinya; MR, PE & Admin semua TL aktif */
	protected function _leaders()
	{
		$all = $this->tl_stock_model->leaders();
		return $this->can('wilayah.nasional') ? $all : array_intersect_key($all, array((int) $this->user['id'] => TRUE));
	}

	protected function _selected(array $leaders)
	{
		$id = (int) $this->input->get('tl');
		if (isset($leaders[$id])) return $leaders[$id];
		return $leaders ? reset($leaders) : NULL;
	}
}

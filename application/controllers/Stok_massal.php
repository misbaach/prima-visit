<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Isian stok banyak produk sekaligus (URL tetap stok/penyesuaian, stok/opname, … lewat routes) — dipisah dari controller Stok
 * (refactor Tahap 2, 8 Des 2026): penyesuaian stok Admin (Produk Jual & Sample, migrasi 048) dan stok opname BA (Produk Jual,
 * migrasi 049). Selisih kurang saat opname wajib beralasan, Rusak / Kedaluwarsa wajib foto (migrasi 067).
 *
 * @property Stock_stores            $stock_stores
 * @property Stock_ledger_model      $stock_ledger_model
 * @property Stock_discrepancy_model $stock_discrepancy_model
 * @property Photo_upload            $photo_upload
 */
class Stok_massal extends MY_Controller {

	const PAGES = array(
		'penyesuaian' => array('title' => 'Hitung ulang stok', 'perm' => 'stok.manage', 'types' => array('Jual', 'Sample')),
		'opname'      => array('title' => 'Stok Opname', 'perm' => 'stok.opname', 'types' => array('Jual')),
	);
	const OPNAME_RULES = array(
		'store_id' => array('Toko', 'required|is_natural_no_zero'),
		'catatan'  => array('Catatan', 'trim|max_length[200]'),
	);
	/** Chip alasan Hitung ulang stok (revisi UI 25 Des 2026) — disimpan di depan catatan: "Barang rusak — 2 botol pecah" */
	const REASONS = array('Stok awal', 'Hitung ulang rutin', 'Barang rusak', 'Barang hilang', 'Lainnya');
	const ADJUST_RULES = array(
		'store_id' => array('Toko', 'required|is_natural_no_zero'),
		'catatan'  => array('Alasan penyesuaian', 'trim|required|min_length[5]|max_length[200]'),
	);

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('stock_model', 'stock_ledger_model'));
		$this->load->library('stock_stores', array('user' => $this->user));
	}

	/** Penyesuaian stok Admin: isi stok sebenarnya Produk Jual & Sample sekaligus, alasan wajib */
	public function penyesuaian()
	{
		$this->_page('penyesuaian');
	}

	/** Alamat lama Barang masuk → Penyesuaian stok */
	public function masuk()
	{
		redirect('stok/penyesuaian'.($this->input->get('toko') ? '?toko='.(int) $this->input->get('toko') : ''));
	}

	/** Stok opname Produk Jual oleh BA di toko aktifnya; Admin (tanpa izin opname) → Penyesuaian stok */
	public function opname()
	{
		if ( ! $this->can('stok.opname') && $this->can('stok.manage')) return $this->masuk();
		$this->_page('opname');
	}

	public function simpan_massal()
	{
		$this->require_perm('stok.manage');
		$this->require_post();
		$_POST['catatan'] = $this->_reason_note();
		if ( ! $this->validate(self::ADJUST_RULES)) return;
		$batch  = array('jenis' => Stock_model::ADJUST) + $this->input->post(array('store_id', 'catatan'))
			+ array('lines' => (array) $this->input->post('jumlah'));
		$result = $this->stock_ledger_model->adjust_many($batch, $this->user['id']);
		$this->json_ok($this->_adjust_message($result), array('redirect' => $this->_stock_url($batch['store_id'])));
	}

	/** Simpan stok opname BA: hasil hitung fisik Produk Jual → selisih tercatat "Stok opname" */
	public function simpan_opname()
	{
		$this->require_perm('stok.opname');
		$this->require_post();
		if ( ! $this->validate(self::OPNAME_RULES)) return;
		if ( ! $this->stock_stores->has($this->input->post('store_id'))){
			return $this->json_error('Stok opname hanya untuk toko aktif di kotamu.', array(), 409);
		}
		$lines  = (array) $this->input->post('jumlah');
		$batch  = array('jenis' => Stock_model::STOCK_TAKE, 'types' => array('Jual'), 'lines' => $lines)
			+ $this->input->post(array('store_id', 'catatan'));
		$batch['meta'] = $this->_shortage_meta((int) $batch['store_id'], $lines);   // selisih kurang: alasan + foto (migrasi 067)
		$result = $this->photo_upload->rollback_on_failure(array_column($batch['meta'], 'foto'), function () use ($batch) {
			return $this->stock_ledger_model->adjust_many($batch, $this->user['id']);
		});
		$this->json_ok($this->_opname_message($result), array('redirect' => $this->_stock_url($batch['store_id'])));
	}

	protected function _page($mode)
	{
		$page = self::PAGES[$mode];
		$this->require_perm($page['perm']);
		$stores = $this->stock_stores->allowed();
		if ( ! $stores) show_404();
		$id    = $this->stock_stores->selected($this->input->get('toko'));
		$crumb = array('Stok Toko' => 'stok?toko='.$id.'&jenis=Jual', $page['title'] => NULL);
		$items = $this->stock_model->store_items($id, $page['types']);
		$ready = (bool) $this->stock_model->filled_store_ids(array($id));
		$data  = array('mode' => $mode, 'stores' => $stores, 'store' => $stores[$id], 'items' => $items, 'ready' => $ready);
		$this->render('stok/massal', $data,
			array('title' => $page['title'].' — '.$stores[$id]['nama_toko'], 'active' => 'stok', 'breadcrumbs' => $crumb));
	}

	/**
	 * Catatan penyesuaian dari chip alasan + catatan opsional: "Stok awal", "Barang rusak — 2 botol pecah"; "Lainnya" / tanpa chip =
	 * catatan saja (wajib, min. 5 karakter lewat ADJUST_RULES).
	 */
	protected function _reason_note()
	{
		$reason = (string) $this->input->post('alasan');
		$note   = trim((string) $this->input->post('catatan'));
		if ( ! in_array($reason, self::REASONS, TRUE) || $reason === 'Lainnya') return $note;
		return $reason.($note !== '' ? ' — '.$note : '');
	}

	/** Produk yang fisiknya kurang dari sistem: alasan wajib, Rusak / Kedaluwarsa wajib foto. @return array produk_id => alasan, foto */
	protected function _shortage_meta($store_id, array $lines)
	{
		$this->load->model('stock_discrepancy_model');
		$this->load->library('photo_upload');
		$short  = $this->stock_discrepancy_model->shortages($store_id, $lines, array('Jual'));   // opname BA: Produk Jual saja
		$alasan = Stock_discrepancy_model::reasons($short, (array) $this->input->post('alasan'), function ($id) {
			return (bool) $this->photo_upload->posted('foto_'.$id);
		});
		return $this->_shortage_photos($alasan);
	}

	/** Simpan foto bukti; bila satu gagal, foto yang sudah tersimpan dihapus lagi */
	protected function _shortage_photos(array $alasan)
	{
		$meta = array();
		try{
			foreach ($alasan as $id => $a){
				$file = in_array($a, Stock_discrepancy_model::NEED_PHOTO, TRUE) ? $this->photo_upload->posted('foto_'.$id) : NULL;
				$save = function () use ($file) { return $this->photo_upload->save($file, 'stok', 'Foto bukti selisih'); };
				$foto = $file ? $this->_for_field('foto_'.$id, $save) : NULL;
				$meta[$id] = array('alasan' => $a, 'foto' => $foto);
			}
		}
		catch (Throwable $e){
			array_map(array($this->photo_upload, 'delete'), array_filter(array_column($meta, 'foto')));
			throw $e;
		}
		return $meta;
	}

	protected function _stock_url($store_id)
	{
		return site_url('stok').'?toko='.(int) $store_id.'&jenis=Jual';
	}

	protected function _opname_message(array $result)
	{
		$fixed = $result['disesuaikan'] ? $result['disesuaikan'].' produk ada selisih dan disesuaikan' : 'semua sesuai dengan sistem';
		return 'Stok opname '.$result['produk'].' produk di '.$result['toko'].' tersimpan — '.$fixed.'.';
	}

	protected function _adjust_message(array $result)
	{
		$fixed = $result['disesuaikan'] ? $result['disesuaikan'].' produk disesuaikan' : 'semua sudah sesuai, tidak ada yang berubah';
		return 'Penyesuaian stok '.$result['produk'].' produk di '.$result['toko'].' tersimpan — '.$fixed.'.';
	}
}

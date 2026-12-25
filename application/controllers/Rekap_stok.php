<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Rekap Stok per bulan + ekspor Excel (URL tetap stok/rekap, stok/rekap_export, stok/stok_export, stok/riwayat_export lewat
 * routes) — dipisah dari controller Stok (refactor Tahap 2, 8 Des 2026). Cakupan toko: Stock_stores (BA: tokonya; lainnya:
 * wilayahnya). Jejak di Log Ekspor tetap bernama stok/<method> seperti sebelum dipisah.
 *
 * @property Stock_stores      $stock_stores
 * @property Stock_recap_model $stock_recap_model
 * @property Master_model      $master_model
 */
class Rekap_stok extends MY_Controller {

	const MONTHS = 24;
	const FIELDS = array('Stok Awal', 'Masuk', 'Terjual', 'Penyesuaian', 'Stok Akhir');
	const FIRST_COLUMNS = array('toko' => array('Toko', 'Kota'), 'produk' => array('Produk', 'Kode · Satuan'), 'kota' => array('Kota'),
		'bulan' => array('Bulan'));
	const STOCK_HEADER = array('Toko', 'Kota', 'Retailer', 'Jenis', 'Kode Barang', 'Produk', 'Satuan', 'Stok', 'Batas Minimum', 'Status');
	const MOVES_HEADER = array('Waktu', 'Toko', 'Kota', 'Kode Barang', 'Produk', 'Jenis', 'Masuk', 'Keluar', 'Rujukan', 'Dicatat Oleh',
		'Catatan');

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('stock_model', 'stock_recap_model'));
		$this->load->library('stock_stores', array('user' => $this->user));
	}

	public function index()
	{
		$this->require_perm('stok.view');
		$f      = $this->_filter();
		$stores = $this->stock_stores->allowed();
		$data   = $this->stock_recap_model->recap($f, array_keys($stores)) + array('f' => $f) + $this->_options($stores, $f);
		$data  += array('unfilled' => $this->_unfilled($stores, $f, $data['rows']), 'can_adjust' => $this->can('stok.manage'));
		$this->render('stok/rekap', $data, array('title' => 'Rekap Stok', 'active' => 'stok',
			'breadcrumbs' => array('Stok Toko' => 'stok', 'Rekap Stok' => NULL)));
	}

	public function rekap_export()
	{
		$this->require_perm('stok.view');
		$f    = $this->_filter();
		$data = $this->stock_recap_model->recap($f, array_keys($this->stock_stores->allowed()));
		$rows = array_map(function ($r) use ($f) { return $this->_recap_row($r, $f['group']); }, $data['rows']);
		$rows[] = $this->_recap_row(array('label' => 'Total', 'sub' => '') + $data['total'], $f['group']);
		$header = array_merge(self::FIRST_COLUMNS[$f['group']], self::FIELDS);
		$this->xlsx('rekap_stok_'.$f['group'].'_'.$f['bulan'], $header, $rows, 'Rekap Stok');
	}

	/** Stok Produk Jual & Sample saat ini per toko & produk — mengikuti filter kota/toko/produk halaman Rekap */
	public function stok_export()
	{
		$this->require_perm('stok.view');
		$f    = $this->_filter();
		$rows = array_map(array($this, '_stock_row'), $this->stock_model->stock_table($this->_store_ids($f), $f['produk']));
		$this->xlsx('stok_'.date('Y-m-d'), self::STOCK_HEADER, $rows, 'Stok Toko');
	}

	/** Riwayat pergerakan stok bulan yang dipilih di Rekap (ekspor bertahap, lanjut dari baris terakhir — bukan OFFSET) */
	public function riwayat_export()
	{
		$this->require_perm('stok.view');
		$f     = $this->_filter();
		$q     = array('stores' => $this->_store_ids($f), 'dari' => $f['bulan'].'-01',
			'sampai' => date('Y-m-t', strtotime($f['bulan'].'-01')), 'produk' => $f['produk']);
		$x     = array('file' => 'riwayat_stok_'.$f['bulan'], 'header' => self::MOVES_HEADER, 'title' => 'Riwayat Stok',
			'total' => $this->stock_model->movement_count($q));
		$after = NULL;
		$this->stream_xlsx($x, function ($limit) use ($q, &$after) {
			$rows  = $this->stock_model->movement_page($q, $limit, $after);
			$after = $rows ? array(end($rows)['waktu'], end($rows)['id']) : $after;
			return array_map(array($this, '_move_row'), $rows);
		});
	}

	/** Nama di Log Ekspor tetap stok/<method> (sebelum refactor Tahap 2 ekspor ini ada di controller Stok) */
	protected function _export_kind()
	{
		return 'stok/'.$this->router->fetch_method();
	}

	/** @return array bulan (Y-m, MONTHS bulan terakhir), group (Stock_recap_model::GROUPS), kota, toko, produk */
	protected function _filter()
	{
		$group = input_str($this->input->get('per'));
		$ids   = array_map('intval', $this->input->get(array('kota', 'toko', 'produk')));
		return array('bulan' => $this->month_param('bulan', self::MONTHS),
			'group' => isset(Stock_recap_model::GROUPS[$group]) ? $group : 'toko') + $ids;
	}

	protected function _options(array $stores, array $f)
	{
		$this->load->model('master_model');
		$cities  = array_unique(array_column($stores, 'nama_kota', 'kota_id'));
		$in_city = $f['kota'] ? array_filter($stores, function ($s) use ($f) { return (int) $s['kota_id'] === $f['kota']; }) : $stores;
		return array('months_opt' => self::month_options(self::MONTHS), 'cities' => $cities, 'stores' => $in_city,
			'products' => $this->master_model->products(Stock_model::STOCKED_TYPE));
	}

	/** Toko dalam cakupan, disaring kota / toko dari filter Rekap */
	protected function _store_ids(array $f)
	{
		$stores = array_filter($this->stock_stores->allowed(), function ($s) use ($f) {
			return ( ! $f['kota'] || (int) $s['kota_id'] === $f['kota']) && ( ! $f['toko'] || (int) $s['id'] === $f['toko']);
		});
		return array_keys($stores);
	}

	/**
	 * Tab Per toko: toko dalam filter yang belum punya catatan stok Produk Jual — tampil abu-abu "stok awal belum diisi", tidak ikut
	 * total (revisi UI 25 Des 2026). Saat menyaring satu produk tidak ditampilkan.
	 */
	protected function _unfilled(array $stores, array $f, array $rows)
	{
		if ($f['group'] !== 'toko' || $f['produk']) return array();
		$shown = array_map(function ($r) { return (int) substr($r['key'], 1); }, $rows);
		return array_values(array_intersect_key($stores, array_flip(array_diff($this->_store_ids($f), $shown))));
	}

	protected function _recap_row(array $r, $group)
	{
		$first = in_array($group, array('toko', 'produk'), TRUE) ? array($r['label'], $r['sub']) : array($r['label']);
		return array_merge($first, array_map('intval', array($r['awal'], $r['masuk'], $r['terjual'], $r['opname'], $r['akhir'])));
	}

	protected function _stock_row(array $s)
	{
		$status = (int) $s['stok'] <= 0 ? 'Habis' : ((int) $s['stok'] <= (int) $s['minimum'] ? 'Menipis' : 'Aman');
		$jenis  = $s['jenis'] === 'Jual' ? 'Produk Jual' : $s['jenis'];
		return array($s['nama_toko'], $s['nama_kota'], $s['nama_retailer'], $jenis, $s['kode_barang'], $s['nama_produk'], $s['satuan'],
			(int) $s['stok'], (int) $s['minimum'], $status);
	}

	protected function _move_row(array $m)
	{
		$in    = $m['jenis_pergerakan'] === 'Masuk';
		$ref   = $m['sumber'] === 'LogBook' ? 'LogBook #'.$m['referensi_id'] : ($m['surat_nomor'] ? 'Surat '.$m['surat_nomor'] : '');
		$label = Stock_presenter::movement_label($m['sumber'], $m['jenis']);
		return array(substr($m['waktu'], 0, 16), $m['nama_toko'], $m['nama_kota'], $m['kode_barang'], $m['nama_produk'], $label,
			$in ? (int) $m['jumlah'] : '', $in ? '' : (int) $m['jumlah'], $ref, $m['oleh'], (string) $m['catatan']);
	}
}

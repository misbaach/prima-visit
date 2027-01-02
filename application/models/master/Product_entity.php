<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__.'/Master_entity.php';

/**
 * @property Stock_model         $stock_model
 * @property Product_photo_model $product_photo_model
 * @property Photo_upload        $photo_upload
 */
class Product_entity extends Master_entity {

	const KEY        = 'produk';
	const PERMISSION = 'master.produk';
	const MENU       = 'm_produk';
	const TABLE      = 'products';
	const STOCK_LOW     = 'Ada toko menipis';
	const STOCK_OK      = 'Semua toko aman';
	const STOCK_NONE    = 'Tanpa stok (Tester & Sample)';
	const STOCK_MISSING = 'Belum ada di wilayah';
	/** Isian form Data Master; aturan ber-callback (harga → valid_sale_price) ditambahkan di rules() */
	const FIELDS = array(
		array('name' => 'kode_barang', 'label' => 'Kode barang', 'type' => 'text', 'required' => TRUE, 'placeholder' => 'Mis. JL-001',
			'help' => 'Unik per produk. Huruf, angka, dan tanda - . / _', 'pattern' => '[A-Za-z0-9._\/\-]{1,30}',
			'rules' => array('trim', 'required', 'max_length[30]', 'regex_match[/^[A-Za-z0-9._\/-]+$/]')),
		array('name' => 'nama_produk', 'label' => 'Nama produk', 'type' => 'text', 'required' => TRUE,
			'rules' => 'trim|required|max_length[150]'),
		array('name' => 'jenis', 'label' => 'Jenis', 'type' => 'select', 'required' => TRUE,
			'options' => array('Jual' => 'Jual', 'Tester' => 'Tester', 'Sample' => 'Sample'),
			'help' => 'Produk Jual & Sample dicatat stoknya per toko. Tester dicatat kondisinya.',
			'rules' => 'required|in_list[Jual,Tester,Sample]'),
		array('name' => 'satuan', 'label' => 'Satuan', 'type' => 'select', 'required' => TRUE,
			'options' => array('pcs' => 'pcs', 'sachet' => 'sachet', 'botol' => 'botol', 'tube' => 'tube'),
			'rules' => 'required|in_list[pcs,sachet,botol,tube]'),
		array('name' => 'harga', 'label' => 'HNA — harga jual (Rp)', 'type' => 'text', 'inputmode' => 'numeric',
			'placeholder' => 'Mis. 125.000', 'help' => 'Wajib untuk produk Jual — dipakai menghitung nilai penjualan.',
			'rules' => array('trim', 'max_length[15]', 'regex_match[/^[0-9.\s]*$/]')),
		array('name' => 'batas_stok_minimum', 'label' => 'Batas stok minimum', 'type' => 'number', 'required' => TRUE,
			'min' => 0, 'value' => 5, 'help' => 'Untuk Produk Jual & Sample: stok di suatu toko ≤ angka ini ditandai menipis.',
			'rules' => 'required|is_natural|less_than[100000]'),
		array('name' => 'batas_stok_tl', 'label' => 'Batas stok TL', 'type' => 'number', 'required' => TRUE,
			'min' => 0, 'value' => 20, 'help' => 'Untuk Sample & Tester: stok tersedia di TL ≤ angka ini, PE diberi tahu.',
			'rules' => 'is_natural|less_than[65536]'),
		array('name' => 'status_aktif', 'label' => 'Produk aktif', 'type' => 'switch'),
	);

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('stock_model', 'product_photo_model'));   // Product_photo_model::MAX_SIDE dipakai modal foto
	}

	protected function _page($region)
	{
		return array(
			'title'    => 'Produk',
			'entity'   => 'Produk',
			'subtitle' => $this->_subtitle($region),
			'stats'    => $this->_stats($region),
			'columns'  => $this->_columns($region),
			'filters'  => array(
				array('key' => 'jenis', 'label' => 'Semua jenis', 'options' => array('Jual', 'Tester', 'Sample')),
				array('key' => 'stok', 'label' => 'Semua kondisi stok', 'options' => $this->_stock_options($region)),
				$this->_status_filter(),
			),
		);
	}

	protected function _subtitle($region)
	{
		if ( ! $region) return 'Produk jual, tester, dan sample. Stok dicatat per toko di halaman Stok Toko; '
			.'kolom stok di sini = total semua toko.';
		return $region['has_area']
			? 'Katalog produk berlaku nasional; angka stok hanya dari '.$region['toko'].' toko aktif di wilayah Anda ('.$region['nama'].').'
			: 'Akun Anda belum punya wilayah (kota tugas / provinsi), jadi data stok toko tidak ditampilkan. Hubungi Admin.';
	}

	protected function _stats($region)
	{
		$counts = array_count_values(array_column($this->master_model->products(), 'jenis'));
		$counts += array('Jual' => 0, 'Tester' => 0, 'Sample' => 0);
		$stats  = array(
			array('label' => 'Produk jual', 'value' => $counts['Jual']),
			array('label' => 'Tester', 'value' => $counts['Tester']),
			array('label' => 'Sample', 'value' => $counts['Sample']),
		);
		if ($region) $stats[] = array('label' => 'Toko aktif di '.$region['nama'], 'value' => $region['toko']);
		return $stats;
	}

	protected function _columns($region)
	{
		$stock = $region ? 'Stok (wilayah '.$region['nama'].')' : 'Stok (semua toko)';
		return array(
			array('key' => 'kode',   'label' => 'Kode', 'type' => 'code', 'more' => TRUE),
			array('key' => 'nama',   'label' => 'Produk', 'type' => 'product'),
			array('key' => 'jenis',  'label' => 'Jenis', 'type' => 'jenis'),
			array('key' => 'harga',  'label' => 'HNA (harga jual)', 'type' => 'price', 'more' => TRUE),
			array('key' => 'stok',   'label' => $stock, 'type' => 'stock_total'),
			array('key' => 'min',    'label' => 'Batas min.', 'type' => 'number', 'more' => TRUE),
			array('key' => 'status', 'label' => 'Status', 'type' => 'status'),
		);
	}

	protected function _stock_options($region)
	{
		$options = array(self::STOCK_LOW, self::STOCK_OK, self::STOCK_NONE);
		if ($region) $options[] = self::STOCK_MISSING;
		return $options;
	}

	/** FIELDS + pilihan produk Jual aslinya (migrasi 107) setelah Jenis */
	public function fields()
	{
		$jual = array_map(function ($p) { return $p['kode_barang'].' · '.$p['nama_produk']; }, $this->master_model->products('Jual'));
		$link = array('name' => 'produk_jual_id', 'label' => 'Produk Jual aslinya', 'type' => 'select', 'options' => $jual,
			'help' => 'Hanya untuk Sample & Tester — dipakai Analitik untuk menghitung customer yang lalu membeli produk aslinya.',
			'rules' => 'trim|is_natural_no_zero');
		return array_merge(array_slice(self::FIELDS, 0, 3), array($link), array_slice(self::FIELDS, 3));
	}

	/** HNA wajib untuk produk Jual — jenis dibaca dari isian yang divalidasi, bukan dari request */
	public function rules($id, array $input = array())
	{
		$rules = parent::rules($id, $input);
		$jual  = isset($input['jenis']) && $input['jenis'] === 'Jual';
		$rules['harga'][1][] = array('valid_sale_price', function ($harga) use ($jual) {
			return $this->_valid_sale_price($harga, $jual);
		});
		return $rules;
	}

	public function rows($region)
	{
		$totals = $this->stock_model->totals_by_product();
		$empty  = array('total' => 0, 'menipis' => 0, 'toko' => 0);
		return array_values(array_map(function ($p) use ($totals, $region, $empty) {
			return $this->_row($p, isset($totals[$p['id']]) ? $totals[$p['id']] : $empty, $region);
		}, $this->master_model->products()));
	}

	protected function _row(array $p, array $total, $region)
	{
		$status   = $this->_status_label($p['status_aktif']);
		$no_stock = $this->_no_stock_note($p['jenis']);
		$missing  = ! $no_stock && $region && ! $total['toko'];
		$stock = $no_stock ? self::STOCK_NONE : ($missing ? self::STOCK_MISSING : ($total['menipis'] ? self::STOCK_LOW : self::STOCK_OK));
		return array(
			'id'      => $p['id'],
			'cells'   => array(
				'kode' => $p['kode_barang'], 'nama' => array($p['nama_produk'], product_photo_url($p)), 'jenis' => $p['jenis'],
				'harga' => array($p['harga'], $p['jenis']),
				'stok' => array($total['total'], $p['satuan'], $total['menipis'], $missing, $no_stock),
				'min' => $no_stock ? '—' : $p['batas_stok_minimum'], 'status' => $status,
			),
			'filters' => array('jenis' => $p['jenis'], 'status' => $status, 'stok' => $stock),
			'fill'    => $this->_fill($p), 'name' => $p['kode_barang'].' · '.$p['nama_produk'],
			'photo'   => array('id' => (int) $p['id'], 'url' => product_photo_url($p)),   // tombol foto (Admin)
		);
	}

	protected function _no_stock_note($jenis)
	{
		return in_array($jenis, Stock_model::STOCKED_TYPES, TRUE) ? FALSE : 'Tanpa stok · kondisi saja';
	}

	protected function _fill(array $p)
	{
		return array('id' => $p['id'], 'kode_barang' => $p['kode_barang'], 'nama_produk' => $p['nama_produk'], 'jenis' => $p['jenis'],
			'produk_jual_id' => $p['produk_jual_id'] !== NULL ? (string) $p['produk_jual_id'] : '',
			'satuan' => $p['satuan'], 'harga' => $p['harga'] !== NULL ? number_format((float) $p['harga'], 0, ',', '.') : '',
			'batas_stok_minimum' => $p['batas_stok_minimum'], 'batas_stok_tl' => $p['batas_stok_tl'], 'status_aktif' => $p['status_aktif']);
	}

	/** Produk yang belum pernah dipakai boleh dihapus; fotonya ikut dihapus dari disk */
	public function delete($id)
	{
		$photo = $this->product_photo_model->path_of($id);
		$message = parent::delete($id);
		$this->load->library('photo_upload');
		if ($photo) $this->photo_upload->delete($photo);
		return $message;
	}

	public function save($id, array $input)
	{
		$code = strtoupper(trim($input['kode_barang']));
		$this->_ensure_unique(array('kode_barang' => $code), $id, 'Kode barang sudah dipakai produk lain.');
		$this->master_model->save_product($id, array('produk_jual_id' => $this->_jual_link($input, $id)) + $input);
	}

	public function export($region)
	{
		$totals = $this->stock_model->totals_by_product();
		$rows   = array_map(function ($p) use ($totals) {
			return $this->_export_row($p, isset($totals[$p['id']]) ? $totals[$p['id']] : array('total' => 0, 'menipis' => 0));
		}, $this->master_model->products());
		$stock  = $region ? 'Total Stok Wilayah '.$region['nama'] : 'Total Stok Semua Toko';
		$header = array('Kode Barang', 'Produk', 'Jenis', 'HNA / Harga Jual (Rp)', $stock, 'Satuan', 'Batas Minimum',
			'Jumlah Toko Menipis', 'Status');
		return array('produk', $header, array_values($rows));
	}

	protected function _export_row(array $p, array $total)
	{
		$stocked = in_array($p['jenis'], Stock_model::STOCKED_TYPES, TRUE);
		return array($p['kode_barang'], $p['nama_produk'], $p['jenis'], $p['harga'] !== NULL ? (int) $p['harga'] : '',
			$stocked ? $total['total'] : '', $p['satuan'], $stocked ? $p['batas_stok_minimum'] : '', $stocked ? $total['menipis'] : '',
			$this->_status_label($p['status_aktif']));
	}

	/** @return int|NULL produk Jual aslinya untuk Sample/Tester; produk Jual sendiri selalu NULL */
	protected function _jual_link(array $input, $id)
	{
		$link = isset($input['produk_jual_id']) ? (int) $input['produk_jual_id'] : 0;
		if ($input['jenis'] === 'Jual' || ! $link) return NULL;
		if ($link !== (int) $id && isset($this->master_model->products('Jual')[$link])) return $link;
		$message = 'Pilih produk Jual yang terdaftar.';
		throw new Domain_exception($message, array('produk_jual_id' => $message));
	}

	protected function _valid_sale_price($harga, $jual)
	{
		if ( ! $jual || preg_replace('/\D/', '', (string) $harga) !== '') return TRUE;
		$this->form_validation->set_message('valid_sale_price', 'HNA (harga jual) wajib diisi untuk produk Jual.');
		return FALSE;
	}
}

<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Katalog produk Primaderma (data resmi Oktober 2026): 22 produk jual (SKU + HNA termasuk PPN),
 * 12 tester, dan 16 sample.
 *
 * Produk dengan kode barang yang sudah ada di database dilewati, jadi aman dijalankan pada database
 * yang sudah berisi katalog. Perubahan harga / produk baru selanjutnya diatur lewat Data Master → Produk.
 * Rollback tidak menghapus produk (bisa sudah dipakai di LogBook, stok, dan surat permohonan).
 */
class Migration_Katalog_produk extends CI_Migration {

	/** array(kode barang, nama produk, harga) — satuan pcs, batas stok minimum 10 */
	const JUAL = array(
		array('K00081', 'PRIMADERMA Normal Skin Face Wash 135 ml', 36500),
		array('K00085', 'PRIMADERMA Oily Skin Face Wash 135 ml', 36500),
		array('K00083', 'PRIMADERMA Acne Skin Face Wash 135 ml', 37000),
		array('K00087', 'PRIMADERMA Pha Skin Face Wash 135 ml', 36500),
		array('K03134', 'PRIMADERMA Cica B3 GEL 20G', 59000),
		array('K02974', 'PRIMADERMA Cica Comfort Barrier Cream 20G', 51500),
		array('K03051', 'PRIMADERMA Cica Comfort Serum 20 ML', 32500),
		array('K00042', 'PRIMADERMA Vitalizing C10 Serum 15 ml', 63400),
		array('K02912', 'PRIMADERMA Nia Plus UV Protection Cream P1 SPF 34 PA++++ 12.5 gr', 38800),
		array('K02969', 'PRIMADERMA Nia Plus UV Protection Cream P1 SPF 34 PA++++ 30G', 63500),
		array('K02911', 'PRIMADERMA Nia Plus UV Protection Cream SPF 34 PA++++ 12.5 gr', 38800),
		array('K02968', 'PRIMADERMA Nia Plus UV Protection Cream SPF 34 PA++++ 30G', 63500),
		array('K02915', 'PRIMADERMA UV Protection Cream P1 SPF 34 PA++++ 12.5 gr', 36600),
		array('K02972', 'PRIMADERMA UV Protection Cream P1 SPF 34 PA++++ 30G', 59500),
		array('K02914', 'PRIMADERMA UV Protection Cream R01 SPF 34 PA++++ 12.5G', 36600),
		array('K02971', 'PRIMADERMA UV Protection Cream R01 SPF 34 PA++++ 30G', 59500),
		array('K02970', 'PRIMADERMA UV Protection Cream SPF 34 PA++++ 30G', 59500),
		array('K02913', 'PRIMADERMA UV Protection Cream SPF 34 PA++++ 12.5 gr', 36600),
		array('K03025', 'PRIMADERMA Mineral Active Micellar Cleansing Water 150 ML', 45000),
		array('K03024', 'PRIMADERMA Mineral Active Micellar Cleansing Water 75 ML', 26000),
		array('K03011', 'PRIMADERMA Maringa White Body Lotion 100 ML', 58000),
		array('K03009', 'PRIMADERMA Maringa White Body Wash 100 ML', 40000),
	);

	/** Kode TS-001 … sesuai urutan; satuan pcs, batas stok minimum 1, tanpa harga */
	const TESTER = array(
		'PRIMADERMA Acne Skin Face Wash 135 ml',
		'PRIMADERMA Normal Skin Face Wash 135 ml',
		'PRIMADERMA Cica B3 GEL 20G',
		'PRIMADERMA Cica Comfort Barrier Cream 20G',
		'PRIMADERMA Nia Plus UV Protection Cream P1 SPF 34 PA++++ 12.5 gr',
		'PRIMADERMA Nia Plus UV Protection Cream SPF 34 PA++++ 12.5 gr',
		'PRIMADERMA UV Protection Cream P1 SPF 34 PA++++ 12.5 gr',
		'PRIMADERMA UV Protection Cream R01 SPF 34 PA++++ 12.5 gr',
		'PRIMADERMA UV Protection Cream SPF 34 PA++++ 30 gr',
		'PRIMADERMA Mineral Active Micellar Cleansing Water 75 ml',
		'PRIMADERMA Maringa White Body Lotion 100 ml',
		'PRIMADERMA Maringa White Body Wash 100 ml',
	);

	/** Kode SM-001 … sesuai urutan; satuan sachet, batas stok minimum 5, tanpa harga */
	const SAMPLE = array(
		'PRIMADERMA Normal Skin Face Wash',
		'PRIMADERMA Oily Skin Face Wash',
		'PRIMADERMA Acne Skin Face Wash',
		'PRIMADERMA Pha Skin Face Wash',
		'PRIMADERMA Cica B3 GEL',
		'PRIMADERMA Cica Comfort Barrier Cream',
		'PRIMADERMA Cica Comfort Serum',
		'PRIMADERMA Vitalizing C10 Serum',
		'PRIMADERMA Nia Plus UV Protection Cream P1 SPF 34 PA++++',
		'PRIMADERMA Nia Plus UV Protection Cream SPF 34 PA++++',
		'PRIMADERMA UV Protection Cream P1 SPF 34 PA++++',
		'PRIMADERMA UV Protection Cream R01 SPF 34 PA++++',
		'PRIMADERMA UV Protection Cream SPF 34 PA++++',
		'PRIMADERMA Mineral Active Micellar Cleansing Water',
		'PRIMADERMA Maringa White Body Lotion',
		'PRIMADERMA Maringa White Body Wash',
	);

	public function up()
	{
		$existing = array_flip(array_column($this->db->select('kode_barang')->get('products')->result_array(), 'kode_barang'));
		$new = array_filter(self::catalog(), function ($p) use ($existing) { return ! isset($existing[$p['kode_barang']]); });
		if ($new) $this->db->insert_batch('products', array_values($new));
	}

	public function down()
	{
		// Sengaja kosong: produk tidak dihapus saat rollback (lihat keterangan kelas)
	}

	/** Semua baris katalog dalam urutan tetap (jual, tester, sample) */
	public static function catalog()
	{
		$rows = array();
		foreach (self::JUAL as $p) $rows[] = self::_row($p[0], $p[1], 'Jual', 'pcs', $p[2], 10);
		foreach (self::TESTER as $i => $name) $rows[] = self::_row(sprintf('TS-%03d', $i + 1), $name, 'Tester', 'pcs', NULL, 1);
		foreach (self::SAMPLE as $i => $name) $rows[] = self::_row(sprintf('SM-%03d', $i + 1), $name, 'Sample', 'sachet', NULL, 5);
		return $rows;
	}

	protected static function _row($kode, $nama, $jenis, $satuan, $harga, $minimum)
	{
		return array('kode_barang' => $kode, 'nama_produk' => $nama, 'jenis' => $jenis, 'satuan' => $satuan,
			'harga' => $harga, 'batas_stok_minimum' => $minimum, 'status_aktif' => 1);
	}
}

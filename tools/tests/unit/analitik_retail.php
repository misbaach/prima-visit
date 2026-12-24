<?php
/**
 * Unit test Analitik Retail tanpa database — tahap A: Retail_product_analytics_model (repeat_row, slowing, age_group, profile_of) &
 * Retail_area_filter (parse, options, query); tahap B: Retail_sample_analytics_model (rate_row, wasteful, compare_rows, pct):
 *   php tools/tests/unit/analitik_retail.php      (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
date_default_timezone_set('Asia/Jakarta');
class MY_Model {}   // cukup untuk memuat method statis model
require_once APPPATH.'models/Retail_product_analytics_model.php';
require_once APPPATH.'libraries/Retail_area_filter.php';
require_once APPPATH.'models/Retail_sample_analytics_model.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

$M = 'Retail_product_analytics_model';

// beli ulang: 3 pembeli, 2 membeli di ≥ 2 hari; rentang 61 + 20 hari dari (3 − 1) + (2 − 1) jarak → jeda 27
$r = $M::repeat_row(array('k' => '7', 'pembeli' => '3', 'ulang' => '2', 'rentang' => '81', 'jarak' => '3'));
check('Beli ulang 2 dari 3 = 67%, jeda Σ rentang ÷ Σ jarak = 27 hari, basis 3', $r === array('k' => 7, 'basis' => 3, 'ulang' => 67, 'jeda' => 27));
check('Tanpa pembelian ulang: 0%, jeda kosong',
	$M::repeat_row(array('k' => 1, 'pembeli' => 4, 'ulang' => 0, 'rentang' => 0, 'jarak' => 0))['jeda'] === NULL);

$item = function ($qty) { return array('kode' => 'K', 'nama' => 'N', 'qty' => (float) $qty); };
$slow = $M::slowing(array(1 => $item(2), 2 => $item(3), 4 => $item(0)), array(1 => $item(5), 2 => $item(6), 3 => $item(8), 4 => $item(4)));
check('Melambat: turun ≥ 50% dari ≥ 5 pcs (3: 8→0, 1: 5→2); 2: 6→3 tepat 50% ikut; 4 (4 pcs) tidak',
	array_column($slow, 'k') === array(3, 1, 2) && $slow[0]['turun'] === 100 && $slow[1]['turun'] === 60 && $slow[2]['turun'] === 50);

check('Usia: 24 → di bawah 25, 25 → 25–34, 45 → 45 ke atas, kosong → NULL',
	$M::age_group('2002-12-25', '2026-12-24') === 'Di bawah 25 tahun' && $M::age_group('2001-12-24', '2026-12-24') === '25–34 tahun'
	&& $M::age_group('1981-01-01', '2026-12-24') === '45 tahun ke atas' && $M::age_group(NULL, '2026-12-24') === NULL);

$p = $M::profile_of(array(
	array('gender' => 'Perempuan', 'tanggal_lahir' => '1998-06-15', 'tipe_kulit' => 'Berminyak', 'kebutuhan_kulit' => 'Jerawat,Kusam'),
	array('gender' => 'Perempuan', 'tanggal_lahir' => '1986-06-15', 'tipe_kulit' => 'Berminyak', 'kebutuhan_kulit' => 'Jerawat'),
	array('gender' => 'Laki-laki', 'tanggal_lahir' => NULL, 'tipe_kulit' => NULL, 'kebutuhan_kulit' => NULL),
), '2026-12-24');
check('Profil: total 3, gender terbanyak dulu', $p['total'] === 3 && $p['gender'] === array('Perempuan' => 2, 'Laki-laki' => 1));
check('Profil: "Belum diisi" selalu terakhir', array_keys($p['usia']) === array('25–34 tahun', '35–44 tahun', 'Belum diisi')
	&& $p['kulit'] === array('Berminyak' => 2, 'Belum diisi' => 1));
check('Profil: kebutuhan dipisah koma, tanpa "Belum diisi"', $p['kebutuhan'] === array('Jerawat' => 2, 'Kusam' => 1));

$stores = array(
	array('id' => 10, 'kota_id' => 1, 'nama_kota' => 'Kota B', 'retailer_id' => 5, 'nama_retailer' => 'Ritel Z', 'nama_toko' => 'T1', 'status_aktif' => 1),
	array('id' => 11, 'kota_id' => 1, 'nama_kota' => 'Kota B', 'retailer_id' => 6, 'nama_retailer' => 'Ritel A', 'nama_toko' => 'T2', 'status_aktif' => 1),
	array('id' => 12, 'kota_id' => 2, 'nama_kota' => 'Kota A', 'retailer_id' => 5, 'nama_retailer' => 'Ritel Z', 'nama_toko' => 'T3', 'status_aktif' => 0),
);
$F = 'Retail_area_filter';
check('Saringan sah dipakai', $F::parse(array('kota' => '1', 'retailer' => '6', 'toko' => '11'), $stores) === array('kota' => 1, 'retailer' => 6, 'toko' => 11));
check('Id di luar wilayah / tidak cocok diabaikan', $F::parse(array('kota' => '9', 'retailer' => 'x', 'toko' => '99'), $stores)
	=== array('kota' => 0, 'retailer' => 0, 'toko' => 0));
check('Toko di luar kota terpilih diabaikan', $F::parse(array('kota' => '1', 'toko' => '12'), $stores)['toko'] === 0);
check('Nilai bukan teks (array) diabaikan', $F::parse(array('kota' => array(1)), $stores)['kota'] === 0);
$o = $F::options($stores, array('kota' => 1, 'retailer' => 0, 'toko' => 0));
check('Pilihan: kota & retailer urut abjad, toko sesuai kota', $o['cities'] === array(2 => 'Kota A', 1 => 'Kota B')
	&& array_values($o['retailers']) === array('Ritel A', 'Ritel Z') && array_column($o['stores'], 'id') === array(10, 11));
check('Query hanya saringan terpakai', $F::query(array('kota' => 1, 'retailer' => 0, 'toko' => 0)) === array('kota' => 1));

// ---------------------------------------------------------------- tahap B: sample & tester
$S = 'Retail_sample_analytics_model';
$r = $S::rate_row(array('pcs' => '7', 'pemberian' => '4', 'langsung' => '1', 'matang' => '3', 'beli' => '3', 'pcs_matang' => '5',
	'asli' => '2', 'asli_basis' => '3'));
check('Sample: langsung 25%, ≤ 30 hari 100%, 1,7 pcs per pembeli, produk aslinya 67%', $r['langsung_pct'] === 25 && $r['beli_pct'] === 100
	&& $r['per_pembeli'] === 1.7 && $r['asli_pct'] === 67 && $r['pcs'] === 7);
$r = $S::rate_row(array('pcs' => 2, 'pemberian' => 1, 'langsung' => 0, 'matang' => 0, 'beli' => 0, 'pcs_matang' => 0));
check('Semua masih berjalan: ≤ 30 hari & pcs per pembeli kosong; tanpa tautan → produk aslinya kosong',
	$r['beli_pct'] === NULL && $r['per_pembeli'] === NULL && $r['asli_pct'] === NULL && $r['langsung_pct'] === 0);
$row = function ($id, $pcs, $matang, $beli, $pcs_matang) { return compact('id', 'pcs', 'matang', 'beli', 'pcs_matang'); };
$w   = $S::wasteful(array($row(1, 10, 2, 2, 10), $row(2, 3, 1, 0, 3), $row(3, 30, 0, 0, 0), $row(4, 12, 3, 1, 12), $row(5, 20, 2, 2, 10)));
check('Paling boros: matang tanpa pembeli, lalu pcs per pembeli terbesar (seri: pcs terbanyak), masih berjalan terakhir',
	array_column($w, 'id') === array(2, 4, 5, 1, 3));
$c = $S::compare_rows(array(array('baru' => '1', 'n' => '2', 'beli' => '1')), array(array('baru' => '0', 'n' => '3', 'beli' => '2')));
check('Pembanding: baru dengan sample 50%, lama tanpa sample 67%, sisi kosong → 0 kunjungan & persen kosong',
	$c[1]['sample'] === array('n' => 2, 'beli' => 1, 'pct' => 50) && $c[0]['tanpa']['pct'] === 67
	&& $c[1]['tanpa'] === array('n' => 0, 'beli' => 0, 'pct' => NULL) && $c[0]['sample']['pct'] === NULL);
check('Persen: 3 dari 8 = 38 (dibulatkan), penyebut 0 = kosong', $S::pct(3, 8) === 38 && $S::pct(1, 0) === NULL);

exit($failures ? 1 : 0);

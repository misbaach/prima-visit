<?php
/**
 * Unit test analitik transaksi PDC tanpa database — Pdc_order_filter (parse, query, chips) dan Pdc_order_analytics_model::grid &
 * bucket_rows:   php tools/tests/unit/analitik_transaksi.php      (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
date_default_timezone_set('Asia/Jakarta');
class MY_Model {}   // cukup untuk memuat method statis model
require_once APPPATH.'models/Pdc_order_analytics_model.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

$F = 'Pdc_order_filter';
$f = $F::parse(array('min' => 'Rp200.000', 'max' => '150000', 'qty' => '3', 'penjual' => 'u12', 'pembeli' => 'baru',
	'gender' => 'Perempuan', 'usia' => '25', 'segmen' => 'setia', 'hari' => '6', 'jam_dari' => '18', 'jam_sampai' => '10'));
check('Nominal "Rp200.000" dibaca 200000; min > max ditukar', $f['min'] === '150000' && $f['max'] === '200000');
check('Jam dari > sampai ditukar (10–18)', $f['jam_dari'] === '10' && $f['jam_sampai'] === '18');
check('Pilihan sah dipertahankan', $f['qty'] === '3' && $f['penjual'] === 'u12' && $f['pembeli'] === 'baru' && $f['gender'] === 'Perempuan'
	&& $f['usia'] === '25' && $f['segmen'] === 'setia' && $f['hari'] === '6');

$bad = $F::parse(array('min' => '0', 'max' => 'abc', 'qty' => '0', 'penjual' => "u1' OR 1", 'pembeli' => 'x', 'gender' => 'pria',
	'usia' => '99', 'segmen' => 'vip', 'hari' => '8', 'jam_dari' => '24', 'jam_sampai' => '-1', 'barang' => str_repeat('a', 121),
	'lain' => '1', 'gender_arr' => array('x')));
check('Masukan tidak sah → tidak difilter (semua kosong)', $F::query($bad) === array());
check('Jam 00 & 23 = tanpa batas (tidak tampil di query)', $F::query($F::parse(array('jam_dari' => '0', 'jam_sampai' => '23'))) === array());
check('Penjual "-" (tanpa penjual) & s<id> sah', $F::parse(array('penjual' => '-'))['penjual'] === '-'
	&& $F::parse(array('penjual' => 's7'))['penjual'] === 's7');
check('Filter data pelanggan → hanya transaksi bernomor', $F::needs_customer($f) && ! $F::needs_customer($F::parse(array('pembeli' => 'umum'))));

$chips = $F::chips($f, array('penjual' => 'Sari'));
check('Label filter: nominal, qty, penjual, pembeli, gender, usia, segmen, hari, jam', array_column($chips, 'label') === array(
	'Belanja Rp150.000–Rp200.000', '≥ 3 barang', 'Penjual: Sari', 'Pelanggan baru', 'Gender perempuan', 'Usia 25–34 tahun',
	'Segmen Setia', 'Hari Sabtu', 'Jam 10.00–18.59'));
check('Hapus label nominal menghapus min & max', $chips[0]['drop'] === array('min', 'max'));
check('Belanja minimal saja: "Belanja ≥ Rp200.000"', $F::chips($F::parse(array('min' => '200000')))[0]['label'] === 'Belanja ≥ Rp200.000');

$M = 'Pdc_order_analytics_model';
$g = $M::grid(array(array('d' => '1', 'h' => '8', 'n' => '2'), array('d' => '7', 'h' => '22', 'n' => '5')));
check('Peta panas: jam 8–22 (melebar dari 9–18), sel & maksimum', $g['hours'] === range(8, 22) && $g['cells'][1][8] === 2
	&& $g['cells'][7][22] === 5 && $g['max'] === 5 && $g['cells'][3] === array());
check('Peta panas kosong: jam 9–18, maksimum 0', $M::grid(array())['hours'] === range(9, 18) && $M::grid(array())['max'] === 0);

$b = $M::bucket_rows(array(2 => array('n' => '3', 'omzet' => '900000'), 4 => array('n' => '1', 'omzet' => '1500000')));
check('Sebaran nominal: 5 kelompok, batas tautan & angka', count($b) === 5 && $b[0]['min'] === '' && $b[0]['max'] === '99999'
	&& $b[2]['min'] === '200000' && $b[2]['max'] === '499999' && $b[2]['transaksi'] === 3 && $b[4]['min'] === '1000000'
	&& $b[4]['max'] === '' && $b[4]['omzet'] === 1500000.0 && $b[1]['transaksi'] === 0);

echo $failures ? PHP_EOL.$failures.' GAGAL'.PHP_EOL : PHP_EOL.'SEMUA LULUS'.PHP_EOL;
exit($failures ? 1 : 0);

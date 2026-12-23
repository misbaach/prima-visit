<?php
/**
 * Unit test progres kulit sebelum–sesudah PDC tanpa database (tab Analitik › Kulit) — Pdc_skin_progress_model::build_pairs,
 * items_between, stats, board:
 *   php tools/tests/unit/progres_kulit.php      (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
date_default_timezone_set('Asia/Jakarta');
class MY_Model {}   // cukup untuk memuat method statis model
require_once APPPATH.'models/Pdc_skin_progress_model.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

$P = 'Pdc_skin_progress_model';
$check = function ($id, $cust, $date) { return array('id' => $id, 'customer_id' => $cust, 'tanggal_pemeriksaan' => $date, 'nama_customer' => 'C'.$cust); };
$checks = array($check(1, '7', '2026-09-01'), $check(2, '7', '2026-09-05'), $check(3, '7', '2026-10-01'), $check(4, '8', '2026-11-01'),
	$check(5, '9', '2026-08-01'), $check(6, '9', '2026-10-01'));
$st = array(
	1 => array('pores' => 'Buruk', 'red' => 'Normal', 'sebum' => 'Level 3'),
	3 => array('pores' => 'Normal', 'red' => 'Buruk', 'sebum' => 'Kering'),
	5 => array('pores' => 'Normal', 'wrinkles' => 'Buruk'), 6 => array('pores' => 'Baik', 'wrinkles' => 'Normal'),
);
$pairs = $P::build_pairs($checks, $st);
check('Pasangan: cek berjarak < 14 hari dilewati (1→3, bukan 1→2), pelanggan 1 cek tidak dipasangkan', count($pairs) === 2
	&& $pairs[0]['sebelum']['id'] === 1 && $pairs[0]['sesudah']['id'] === 3 && $pairs[1]['sebelum']['id'] === 5);
check('Penilaian dari status LineVu: pori membaik, kemerahan memburuk, sebum berubah', $pairs[0]['hasil']['metrik'] === array('pores' => 'membaik',
	'red' => 'memburuk', 'sebum' => 'berubah'));

$items = array('7' => array(array('tanggal' => '2026-09-01', 'kunci' => 'A', 'nama' => 'SERUM'), array('tanggal' => '2026-09-10', 'kunci' => 'B',
	'nama' => 'TONER'), array('tanggal' => '2026-10-01', 'kunci' => 'C', 'nama' => 'MASKER'), array('tanggal' => '2026-10-02', 'kunci' => 'D', 'nama' => 'X')));
check('Barang di antara cek: setelah hari cek pertama sampai hari cek kedua', $P::items_between($items, $pairs[0]) === array('B' => 'TONER', 'C' => 'MASKER'));
check('Pelanggan tanpa belanja → kosong', $P::items_between($items, $pairs[1]) === array());

$pair = function ($cust, $better, $worse, array $items) {
	return array('customer_id' => $cust, 'items' => $items, 'hasil' => array('jumlah' => array('membaik' => $better, 'memburuk' => $worse, 'tetap' => 0,
		'berubah' => 0), 'metrik' => array_fill_keys(array_slice(array('pores', 'red', 'melanin'), 0, $better), 'membaik')));
};
$s = $P::stats(array($pair(1, 3, 1, array()), $pair(2, 1, 2, array()), $pair(2, 2, 0, array())));
check('Statistik: rata-rata membaik 2, memburuk 1, 67% pasangan lebih banyak membaik, 2 pelanggan', $s['pasangan'] === 3 && $s['pelanggan'] === 2
	&& $s['membaik'] == 2.0 && $s['memburuk'] == 1.0 && $s['bersih'] === 67);
check('Metrik paling sering membaik = pori-pori (3 pasangan)', $s['teratas'] === 'pores' && $s['metrik']['pores']['membaik'] === 3);
check('Tanpa pasangan: semua 0, tanpa bagi nol', $P::stats(array())['pasangan'] === 0 && $P::stats(array())['teratas'] === NULL);

$all = array($pair(1, 3, 0, array('A' => 'SERUM')), $pair(2, 2, 0, array('A' => 'SERUM', 'B' => 'TONER')), $pair(3, 0, 2, array('A' => 'SERUM')),
	$pair(4, 1, 0, array('B' => 'TONER')), $pair(5, 0, 1, array()));
$b = $P::board($all);
check('Rekap: hanya produk ≥ '.$P::MIN_PAIRS.' pasangan (serum), toner dihitung "belum cukup data"', count($b['products']) === 1
	&& $b['products'][0]['kunci'] === 'A' && $b['products'][0]['pasangan'] === 3 && $b['tipis'] === 1);
check('Rekap: dengan belanja 4 pasangan (75% membaik) vs tanpa belanja 1 (0%)', $b['dengan']['pasangan'] === 4 && $b['dengan']['bersih'] === 75
	&& $b['tanpa']['pasangan'] === 1 && $b['tanpa']['bersih'] === 0 && $b['total']['pasangan'] === 5);

echo $failures ? PHP_EOL.$failures.' GAGAL'.PHP_EOL : PHP_EOL.'SEMUA LULUS'.PHP_EOL;
exit($failures ? 1 : 0);

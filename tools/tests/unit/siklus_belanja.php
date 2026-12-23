<?php
/**
 * Unit test siklus belanja pribadi PDC tanpa database (tugas "Siklus belanja", migrasi 101) — Pdc_shopping_cycle_model::median_gap,
 * window, group:
 *   php tools/tests/unit/siklus_belanja.php      (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
date_default_timezone_set('Asia/Jakarta');
class MY_Model {}   // cukup untuk memuat method statis model
require_once APPPATH.'models/Pdc_shopping_cycle_model.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

$M = 'Pdc_shopping_cycle_model';
$every = function ($start, array $gaps) {   // tanggal belanja dari jarak berurutan
	$d = array($start);
	foreach ($gaps as $g) $d[] = date('Y-m-d', strtotime(end($d).' +'.$g.' days'));
	return $d;
};

check('Kurang dari 3 hari belanja → tanpa jarak biasa', $M::median_gap(array('2026-10-01', '2026-11-01')) === NULL);
check('Median jarak ganjil: 10, 30, 31 → 30', $M::median_gap($every('2026-08-01', array(31, 10, 30))) === 30);
check('Median jarak genap dibulatkan: 20, 25 → 23 (22,5)', $M::median_gap($every('2026-08-01', array(20, 25))) === 23);
check('Satu jarak ekstrem tidak menggeser median: 28, 28, 120 → 28', $M::median_gap($every('2026-01-01', array(28, 120, 28))) === 28);
$old = $every('2025-01-01', array_merge(array_fill(0, 12, 90), array_fill(0, 11, 14)));
check('Hanya 12 hari belanja terakhir (kebiasaan terbaru) → 14', $M::median_gap($old) === 14);

check('Rentang 30 hari: hari 38 s.d. 59 (1,25× dibulatkan ke atas; sebelum 2×)', $M::window(30) === array(38, 59));
check('Rentang 40 hari: hari 50 s.d. 60 (berhenti sebelum Perlu perhatian, 61)', $M::window(40) === array(50, 60));
check('Rentang 7 hari: hari 9 s.d. 13', $M::window(7) === array(9, 13));
check('Jarak < 7 hari: tanpa tugas (pelanggan rutin)', $M::window(6) === NULL);
check('Jarak 49 hari: 1,25× = 62 > 60 → tanpa tugas (langsung Perlu diajak kembali)', $M::window(49) === NULL
	&& $M::window(48) === array(60, 60));

$g = $M::group(array(5 => $every('2026-09-01', array(30, 30)), 6 => $every('2026-09-01', array(30, 31, 29)),
	7 => $every('2026-09-01', array(3, 3)), 8 => array('2026-09-01', '2026-10-01')));
check('Kelompok per jarak: 30 => [5, 6]; jarak 3 & < 3 hari belanja tidak ikut', $g === array(30 => array(5, 6)));
check('Tambah hari: 2026-12-20 + 30 = 2027-01-19', $M::add_days('2026-12-20', 30) === '2027-01-19');

echo $failures ? PHP_EOL.$failures.' GAGAL'.PHP_EOL : PHP_EOL.'SEMUA LULUS'.PHP_EOL;
exit($failures ? 1 : 0);

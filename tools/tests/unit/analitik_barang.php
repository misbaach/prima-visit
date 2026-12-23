<?php
/**
 * Unit test analitik barang PDC tanpa database — Pdc_item_analytics_model::repeat_stats & slowing:
 *   php tools/tests/unit/analitik_barang.php      (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
date_default_timezone_set('Asia/Jakarta');
class MY_Model {}   // cukup untuk memuat method statis model
require_once APPPATH.'models/Pdc_item_analytics_model.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

$M = 'Pdc_item_analytics_model';
$rows = array(
	array('k' => 'SERUM', 'c' => 1, 'd' => '2026-10-01'), array('k' => 'SERUM', 'c' => 1, 'd' => '2026-11-01'),
	array('k' => 'SERUM', 'c' => 1, 'd' => '2026-12-11'), array('k' => 'SERUM', 'c' => 2, 'd' => '2026-12-05'),
	array('k' => 'SERUM', 'c' => 3, 'd' => '2026-09-01'), array('k' => 'SERUM', 'c' => 3, 'd' => '2026-09-21'),   // tidak membeli Desember
	array('k' => 'TONER', 'c' => 2, 'd' => '2026-12-02'),
);
$r = $M::repeat_stats($rows, '2026-12-01');
check('Beli ulang: hanya pembeli periode ini (1 & 2) → 1 dari 2 = 50%', $r['SERUM']['ulang'] === 50);
check('Jeda: rata-rata antar pembelian pembeli periode ini (31 & 40 hari → 36)', $r['SERUM']['jeda'] === 36);
check('Satu pembeli, sekali beli: 0%, jeda kosong', $r['TONER'] === array('ulang' => 0, 'jeda' => NULL));
check('Barang tanpa pembeli di periode ini: ulang kosong',
	$M::repeat_stats(array(array('k' => 'X', 'c' => 9, 'd' => '2026-01-01')), '2026-12-01')['X']['ulang'] === NULL);

$item = function ($qty) { return array('kode' => 'K', 'nama' => 'N', 'qty' => (float) $qty); };
$slow = $M::slowing(array('A' => $item(2), 'B' => $item(3), 'D' => $item(0)),
	array('A' => $item(5), 'B' => $item(5), 'C' => $item(4), 'D' => $item(2)));
check('Melambat: turun ≥ 50% dari ≥ 3 pcs (A 5→2, C 4→0); B 5→3 (40%) & D (2 pcs) tidak',
	array_column($slow, 'k') === array('C', 'A') && $slow[0]['turun'] === 100 && $slow[1]['turun'] === 60);

echo $failures ? PHP_EOL.$failures.' GAGAL'.PHP_EOL : PHP_EOL.'SEMUA LULUS'.PHP_EOL;
exit($failures ? 1 : 0);

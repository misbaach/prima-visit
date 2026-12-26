<?php
/**
 * Unit test periode Laporan Penjualan Retail (Sales_presenter::period, period_query, previous — revisi 26 Des 2026: Pilih tanggal),
 * tanpa database:
 *   php tools/tests/unit/laporan_periode.php      (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
require_once APPPATH.'libraries/Sales_presenter.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

$P     = 'Sales_presenter';
$today = '2026-12-26';
$show  = function (array $f) { return $f['periode'].'|'.($f['custom'] ? 'pilih' : 'cepat').'|'.$f['dari'].'..'.$f['sampai']; };

check('Pilihan cepat 30 hari: 27 Nov – 26 Des', $show($P::period('30', '', '', $today)) === '30|cepat|2026-11-27..2026-12-26');
check('Pilihan tidak dikenal → 7 hari', $show($P::period('45', '', '', $today)) === '7|cepat|2026-12-20..2026-12-26');
check('Pilih tanggal 1–15 Des = 15 hari', $show($P::period('pilih', '2026-12-01', '2026-12-15', $today)) === '15|pilih|2026-12-01..2026-12-15');
check('Pilih tanggal satu hari', $show($P::period('pilih', '2026-12-10', '2026-12-10', $today)) === '1|pilih|2026-12-10..2026-12-10');
check('Pilih tanggal terbalik → ditukar', $show($P::period('pilih', '2026-12-15', '2026-12-01', $today)) === '15|pilih|2026-12-01..2026-12-15');
check('Sampai setelah hari ini → dipotong hari ini', $show($P::period('pilih', '2026-12-20', '2027-01-05', $today)) === '7|pilih|2026-12-20..2026-12-26');
check('Lebih dari 366 hari → 366 hari terakhir', $show($P::period('pilih', '2024-01-01', '2026-12-26', $today)) === '366|pilih|2025-12-26..2026-12-26');
check('Dari setelah hari ini → 7 hari', $show($P::period('pilih', '2027-01-01', '2027-01-03', $today)) === '7|cepat|2026-12-20..2026-12-26');
check('Tanggal tidak sah → 7 hari', $show($P::period('pilih', '2026-02-30', 'x', $today)) === '7|cepat|2026-12-20..2026-12-26');

$f = $P::period('pilih', '2026-12-01', '2026-12-15', $today);
check('Query tautan Pilih tanggal', $P::period_query($f) === array('periode' => 'pilih', 'dari' => '2026-12-01', 'sampai' => '2026-12-15'));
check('Query tautan pilihan cepat', $P::period_query($P::period('14', '', '', $today)) === array('periode' => 14));
$prev = $P::previous($f);
check('Pembanding Pilih tanggal: 15 hari tepat sebelumnya (16–30 Nov)', $prev['dari'] === '2026-11-16' && $prev['sampai'] === '2026-11-30');

exit($failures ? 1 : 0);

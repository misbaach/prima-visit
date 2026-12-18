<?php
/**
 * Unit test label halaman Penjualan PDC, tanpa database: chart_ticks() (sumbu Y grafik batang) & rentang_tanggal():
 * php tools/tests/unit/penjualan_label.php   (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
require_once dirname(__DIR__, 3).'/application/helpers/chart_helper.php';
require_once dirname(__DIR__, 3).'/application/helpers/format_helper.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

$show = function ($top) { return implode(',', chart_ticks($top)); };
check('703 rb → 0, 250, 500, 750 rb', $show(703000) === '0,250000,500000,750000');
check('Tepat di garis: 750 rb → berhenti di 750 rb', $show(750000) === '0,250000,500000,750000');
check('120 → langkah 50', $show(120) === '0,50,100,150');
check('4,03 jt → langkah 2 jt', $show(4030000) === '0,2000000,4000000,6000000');
check('Garis teratas selalu ≥ nilai terbesar', max(chart_ticks(1234567)) >= 1234567);

check('Rentang sebulan: 1–17 Des 2026', rentang_tanggal('2026-12-01', '2026-12-17') === '1–17 Des 2026');
check('Rentang lintas bulan: 1 Okt – 17 Des 2026', rentang_tanggal('2026-10-01', '2026-12-17') === '1 Okt – 17 Des 2026');
check('Rentang lintas tahun menyebut tahun awal', rentang_tanggal('2025-12-01', '2026-12-17') === '1 Des 2025 – 17 Des 2026');
check('Satu hari: 17 Des 2026', rentang_tanggal('2026-12-17', '2026-12-17') === '17 Des 2026');

echo $failures ? $failures.' FAILED'.PHP_EOL : 'ALL PASSED'.PHP_EOL;
exit($failures ? 1 : 0);

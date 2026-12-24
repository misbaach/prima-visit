<?php
/**
 * Unit test ringkasan mingguan PDC tanpa database (Analitik tahap H) — Pdc_weekly_summary_model::monday, week, pick, movers:
 *   php tools/tests/unit/ringkasan_mingguan.php      (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
date_default_timezone_set('Asia/Jakarta');
class MY_Model {}   // cukup untuk memuat method statis model
require_once APPPATH.'models/Pdc_weekly_summary_model.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

$M = 'Pdc_weekly_summary_model';
check('Senin dari Kamis 24 Des 2026 = 21 Des', $M::monday('2026-12-24') === '2026-12-21');
check('Senin dari Minggu 27 Des = 21 Des; dari Senin = dirinya', $M::monday('2026-12-27') === '2026-12-21' && $M::monday('2026-12-21') === '2026-12-21');
check('Minggu 28 Des 2026: s.d. 3 Jan 2027, pembanding 21–27 Des', $M::week('2026-12-28')
	=== array('dari' => '2026-12-28', 'sampai' => '2027-01-03', 'prev_dari' => '2026-12-21', 'prev_sampai' => '2026-12-27'));
check('Bawaan: minggu lalu', $M::pick(NULL, '2026-12-24') === '2026-12-14' && $M::pick('', '2026-12-24') === '2026-12-14');
check('Tanggal mana pun → Senin minggunya', $M::pick('2026-11-05', '2026-12-24') === '2026-11-02');
check('Lebih dari minggu berjalan → minggu berjalan', $M::pick('2027-02-01', '2026-12-24') === '2026-12-21');
check('Tanggal tidak sah → minggu lalu', $M::pick('2026-02-30', '2026-12-24') === '2026-12-14' && $M::pick('besok', '2026-12-24') === '2026-12-14');

$item = function ($nama, $nilai, $qty) { return array('nama' => $nama, 'nilai' => (float) $nilai, 'qty' => (float) $qty); };
$now  = array('A' => $item('SERUM', 500000, 5), 'B' => $item('TONER', 100000, 1), 'N' => $item('BARU', 80000, 1), 'S' => $item('SAMA', 50000, 1));
$prev = array('A' => $item('SERUM', 200000, 2), 'B' => $item('TONER', 300000, 3), 'H' => $item('HILANG', 120000, 1), 'S' => $item('SAMA', 50000, 1));
$m = $M::movers($now, $prev);
check('Naik: SERUM (+300 rb) lalu BARU (+80 rb, belum terjual minggu lalu)', array_column($m['naik'], 'k') === array('A', 'N')
	&& $m['naik'][0]['selisih'] === 300000.0 && $m['naik'][1]['nilai_lalu'] === 0.0);
check('Turun: TONER (−200 rb) lalu HILANG (−120 rb, tidak terjual minggu ini); yang sama tidak ikut',
	array_column($m['turun'], 'k') === array('B', 'H') && $m['turun'][1]['nama'] === 'HILANG' && $m['turun'][1]['nilai'] === 0.0);
$many = array();
for ($i = 1; $i <= 8; $i++) $many['K'.$i] = $item('X'.$i, $i * 1000, 1);
check('Paling banyak 5 per arah', count($M::movers($many, array())['naik']) === $M::MOVERS && $M::movers(array(), $many)['naik'] === array());

echo $failures ? PHP_EOL.$failures.' GAGAL'.PHP_EOL : PHP_EOL.'SEMUA LULUS'.PHP_EOL;
exit($failures ? 1 : 0);

<?php
/**
 * Unit test Sales_period (periode & pembanding halaman Penjualan Primaderma Center), tanpa database:
 *   php tools/tests/unit/sales_period.php      (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
require_once dirname(__DIR__, 3).'/application/libraries/Sales_period.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

/** @return string "dari..sampai | prev_dari..prev_sampai | grain" */
function show(array $p)
{
	return $p['dari'].'..'.$p['sampai'].' | '.$p['prev_dari'].'..'.$p['prev_sampai'].' | '.$p['grain'];
}

$today = '2026-12-14';
check('Bulan ini: 1–14 Des dibanding 1–14 Nov, per hari',
	show(Sales_period::resolve('bulan', '', '', $today)) === '2026-12-01..2026-12-14 | 2026-11-01..2026-11-14 | hari');
check('Bulan lalu: November penuh dibanding Oktober penuh (31 hari)',
	show(Sales_period::resolve('bulan-lalu', '', '', $today)) === '2026-11-01..2026-11-30 | 2026-10-01..2026-10-31 | hari');
check('3 bulan: 1 Okt–14 Des dibanding 1 Jul–14 Sep, per bulan',
	show(Sales_period::resolve('3-bulan', '', '', $today)) === '2026-10-01..2026-12-14 | 2026-07-01..2026-09-14 | bulan');
check('12 bulan: 1 Jan–14 Des 2026 dibanding 1 Jan–14 Des 2025',
	show(Sales_period::resolve('12-bulan', '', '', $today)) === '2026-01-01..2026-12-14 | 2025-01-01..2025-12-14 | bulan');
check('Bulan ini di 31 Mar: pembanding seluruh Februari',
	show(Sales_period::resolve('bulan', '', '', '2026-03-31')) === '2026-03-01..2026-03-31 | 2026-02-01..2026-02-28 | hari');
check('Bulan ini di 30 Mar: pembanding dipotong ke akhir Februari',
	show(Sales_period::resolve('bulan', '', '', '2026-03-30')) === '2026-03-01..2026-03-30 | 2026-02-01..2026-02-28 | hari');
check('Bulan lalu di Januari: Desember tahun lalu dibanding November',
	show(Sales_period::resolve('bulan-lalu', '', '', '2027-01-05')) === '2026-12-01..2026-12-31 | 2026-11-01..2026-11-30 | hari');

check('Pilih sendiri 10 hari: pembanding 10 hari tepat sebelumnya',
	show(Sales_period::resolve('pilih', '2026-12-05', '2026-12-14', $today)) === '2026-12-05..2026-12-14 | 2026-11-25..2026-12-04 | hari');
check('Pilih sendiri 63 hari: grafik per bulan', Sales_period::resolve('pilih', '2026-10-13', '2026-12-14', $today)['grain'] === 'bulan');
check('Pilih sendiri 62 hari: grafik masih per hari', Sales_period::resolve('pilih', '2026-10-14', '2026-12-14', $today)['grain'] === 'hari');
foreach (array('terbalik' => array('2026-12-14', '2026-12-01'), 'tanggal tidak ada' => array('2026-02-30', '2026-03-05'),
	'bukan tanggal' => array('kemarin', '2026-12-01'), 'lebih dari 3 tahun' => array('2022-01-01', '2026-12-14')) as $why => $r){
	check('Pilih sendiri '.$why.' → kembali ke Bulan ini', Sales_period::resolve('pilih', $r[0], $r[1], $today)['kode'] === 'bulan');
}
check('Kode periode tidak dikenal → Bulan ini', Sales_period::resolve('<script>', '', '', $today)['kode'] === 'bulan');

check('Geser bulan: 31 Mei → 30 Apr (akhir bulan tetap akhir bulan)', Sales_period::shift_months('2026-05-31', 1) === '2026-04-30');
check('Geser bulan: 29 Feb 2028 mundur 12 → 28 Feb 2027', Sales_period::shift_months('2028-02-29', 12) === '2027-02-28');
check('Sumbu bulan melewati tahun', Sales_period::months('2025-11-20', '2026-02-03') === array('2025-11', '2025-12', '2026-01', '2026-02'));
check('Jumlah hari termasuk kedua ujung (melewati pergantian jam musim tidak berpengaruh)', Sales_period::days('2026-03-01', '2026-03-31') === 31);

$t = function ($omzet, $trx) { return array('omzet' => $omzet, 'transaksi' => $trx); };
$say = function ($now, $prev) { $r = Sales_period::insight($now, $prev); return $r ? $r['tone'].' | '.$r['text'] : 'NULL'; };
check('Ringkasan: omzet turun karena rata-rata turun, transaksi masih naik (contoh 35 vs 34 transaksi)',
	$say($t(4030000, 35), $t(4477778, 34)) === 'turun | Omzet turun 10% terutama karena rata-rata belanja turun 13%. Jumlah transaksi masih naik 3%.');
check('Ringkasan: omzet naik karena transaksi, rata-rata justru turun',
	$say($t(1200000, 12), $t(1000000, 8)) === 'naik | Omzet naik 20% terutama karena jumlah transaksi naik 50%. Rata-rata belanja justru turun 20%.');
check('Ringkasan: keduanya searah → "juga"; faktor terbesar disebut dulu',
	$say($t(600000, 9), $t(1000000, 10)) === 'turun | Omzet turun 40% terutama karena rata-rata belanja turun 33%. Jumlah transaksi juga turun 10%.');
check('Ringkasan: transaksi sama → "tetap"', $say($t(1100000, 10), $t(1000000, 10))
	=== 'naik | Omzet naik 10% terutama karena rata-rata belanja naik 10%. Jumlah transaksi tetap.');
check('Ringkasan: omzet sama', $say($t(1000000, 10), $t(1000000, 10)) === 'tetap | Omzet sama dengan periode sebelumnya.');
check('Ringkasan: tanpa pembanding → NULL', $say($t(1000000, 10), $t(0, 0)) === 'NULL');

exit($failures ? 1 : 0);

<?php
/**
 * Unit test Rfm_segment (segmen pelanggan Primaderma Center, migrasi 074), tanpa database:
 *   php tools/tests/unit/rfm_segment.php      (atau: bash tools/tests/run.sh unit)
 * Kesamaan ekspresi SQL dengan of() diuji di e2e/pdc-pelanggan.js (segmen daftar = segmen profil).
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
require_once dirname(__DIR__, 3).'/application/libraries/Rfm_segment.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

$cases = array(
	array(1, 0, 'baru', 'Sekali belanja hari ini → Baru'),
	array(1, 60, 'baru', 'Sekali belanja 60 hari lalu → masih Baru (batas aktif ≤ 60)'),
	array(2, 60, 'potensial', '2 hari belanja, terakhir 60 hari → Potensial'),
	array(3, 0, 'setia', '3 hari belanja → Setia'),
	array(25, 10, 'setia', '25 hari belanja → Setia'),
	array(3, 61, 'perhatian', '61 hari tanpa belanja → Perlu perhatian, walau dulu Setia'),
	array(1, 120, 'perhatian', '120 hari → Perlu perhatian (batas ≤ 120)'),
	array(5, 121, 'hampir_hilang', '121 hari → Hampir hilang'),
	array(1, 240, 'hampir_hilang', '240 hari → Hampir hilang (batas ≤ 240)'),
	array(9, 241, 'tidak_aktif', '241 hari → Tidak aktif'),
);
foreach ($cases as $c) check($c[3], Rfm_segment::of($c[0], $c[1]) === $c[2]);

check('Setiap segmen punya label & keterangan', count(array_filter(Rfm_segment::SEGMENTS, function ($s) { return $s[0] !== '' && $s[1] !== ''; })) === 6);
check('Label: kode dikenal → label, tidak dikenal → kosong', Rfm_segment::label('perhatian') === 'Perlu perhatian' && Rfm_segment::label('x') === '');

$sql = Rfm_segment::sql('s.hari', 'd');
check('SQL memakai ambang yang sama (60 / 120 / 240 hari, ≥ 3 hari belanja)',
	strpos($sql, 'd > 240') !== FALSE && strpos($sql, 'd > 120') !== FALSE && strpos($sql, 'd > 60') !== FALSE && strpos($sql, 's.hari >= 3') !== FALSE);
check('SQL: setiap kode segmen bisa dihasilkan', count(array_filter(array_keys(Rfm_segment::SEGMENTS), function ($k) use ($sql) {
	return strpos($sql, "'".$k."'") !== FALSE;
})) === 6);

echo $failures ? "$failures FAILED".PHP_EOL : 'ALL PASSED'.PHP_EOL;
exit($failures ? 1 : 0);

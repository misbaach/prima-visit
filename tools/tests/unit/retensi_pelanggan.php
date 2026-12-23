<?php
/**
 * Unit test retensi pelanggan PDC tanpa database (tab Analitik › Pelanggan) — Pdc_retention_model::with_rates, cohort_total,
 * frequency_rows, move_kind, movement_summary:
 *   php tools/tests/unit/retensi_pelanggan.php      (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
date_default_timezone_set('Asia/Jakarta');
class MY_Model {}   // cukup untuk memuat method statis model
require_once APPPATH.'models/Pdc_retention_model.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

$M = 'Pdc_retention_model';
$c = $M::with_rates(array('layak_30' => '4', 'kembali_30' => '1', 'layak_60' => '3', 'kembali_60' => '2', 'layak_90' => '0', 'kembali_90' => '0'));
check('Tingkat kembali dari pelanggan yang jendelanya sudah lewat: 1/4 = 25%, 2/3 = 67%', $c['rate_30'] === 25 && $c['rate_60'] === 67);
check('Belum ada yang lewat 90 hari → kosong (bukan 0%)', $c['rate_90'] === NULL);
$row = function ($baru, $l30, $k30, $l60, $k60, $l90, $k90, $pernah) {
	return array('baru' => $baru, 'pernah' => $pernah, 'layak_30' => $l30, 'kembali_30' => $k30, 'layak_60' => $l60, 'kembali_60' => $k60,
		'layak_90' => $l90, 'kembali_90' => $k90);
};
$t = $M::cohort_total(array($row(5, 5, 1, 5, 2, 5, 3, 3), $row(3, 3, 1, 0, 0, 0, 0, 1)));
check('Total kohort: dijumlah dulu, baru dibagi (2/8 = 25%, 2/5 = 40%, 3/5 = 60%)', $t['baru'] === 8 && $t['pernah'] === 4
	&& $t['rate_30'] === 25 && $t['rate_60'] === 40 && $t['rate_90'] === 60);

$f = $M::frequency_rows(array(1 => array('pelanggan' => '2', 'total' => '200000'), 3 => array('pelanggan' => '1', 'total' => '600000')));
check('Frekuensi: semua kelompok tampil, rata-rata & porsi omzet', count($f) === 4 && $f[0]['belanja'] === 100000 && $f[0]['porsi'] === 25
	&& $f[1]['pelanggan'] === 0 && $f[2]['belanja'] === 600000 && $f[2]['porsi'] === 75 && $f[3]['porsi'] === 0);
check('Frekuensi tanpa data: porsi 0, tanpa bagi nol', array_sum(array_column($M::frequency_rows(array()), 'porsi')) === 0);

check('Belum pernah belanja → pelanggan baru', $M::move_kind('belum', 'baru') === 'baru');
check('Baru → Potensial = naik kelas', $M::move_kind('baru', 'potensial') === 'naik');
check('Perlu perhatian → Setia = kembali aktif', $M::move_kind('perhatian', 'setia') === 'kembali');
check('Setia → Perlu perhatian dan Hampir hilang → Tidak aktif = menjauh', $M::move_kind('setia', 'perhatian') === 'turun'
	&& $M::move_kind('hampir_hilang', 'tidak_aktif') === 'turun');
check('Segmen sama = tetap', $M::move_kind('potensial', 'potensial') === 'tetap');
$s = $M::movement_summary(array('belum' => array('baru' => 2), 'baru' => array('potensial' => 1, 'perhatian' => 3),
	'perhatian' => array('perhatian' => 4, 'setia' => 1)));
check('Ringkasan perpindahan: baru 2, naik 1, kembali 1, menjauh 3, tetap 4', $s === array('baru' => 2, 'naik' => 1, 'kembali' => 1,
	'turun' => 3, 'tetap' => 4));

echo $failures ? PHP_EOL.$failures.' GAGAL'.PHP_EOL : PHP_EOL.'SEMUA LULUS'.PHP_EOL;
exit($failures ? 1 : 0);

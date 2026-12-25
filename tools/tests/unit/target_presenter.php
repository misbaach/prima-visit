<?php
/**
 * Unit test Target_presenter (revisi UI Target & KPI 26 Des 2026), tanpa database — data fiktif:
 *   php tools/tests/unit/target_presenter.php   (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');

class Performance_model { const PACE_TOLERANCE = 20; const MAX_SCORE_PCT = 150; }

require_once APPPATH.'libraries/Performance_presenter.php';
require_once APPPATH.'libraries/Target_presenter.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

function target(array $v)
{
	return $v + array('konsumen' => NULL, 'terjual' => NULL, 'penjualan' => NULL, 'konversi' => NULL);
}

function waktu($elapsed, $days = 31, $current = TRUE)
{
	return array('elapsed' => $elapsed, 'days' => $days, 'pct' => (int) round($elapsed / $days * 100), 'current' => $current);
}

// KPI dipakai = ada minimal satu BA bertarget, urut tampilan (Data konsumen, Nilai penjualan, Unit terjual, Konversi)
$targets = array(1 => target(array('konsumen' => 90, 'konversi' => 30)), 2 => target(array('penjualan' => 5000000)));
check('KPI dipakai urut tampilan', Target_presenter::active($targets) === array('konsumen', 'penjualan', 'konversi'));
check('Tanpa target = tanpa KPI dipakai', Target_presenter::active(array()) === array());

check('Preset: bulan ini lebih dulu', Target_presenter::preset(array(1 => target(array('terjual' => 10))), $targets) === array('terjual'));
check('Preset: bulan lalu bila bulan ini kosong', Target_presenter::preset(array(), $targets) === array('konsumen', 'penjualan', 'konversi'));
check('Preset: bawaan Data konsumen + Nilai penjualan', Target_presenter::preset(array(), array()) === array('konsumen', 'penjualan'));

$real = Target_presenter::real(array(7 => array('konsumen' => 45, 'penjualan' => 1000000.0)), 7);
check('Realisasi dilengkapi nol', $real['konsumen'] === 45 && $real['terjual'] === 0 && $real['konsumen_beli'] === 0);
check('BA tanpa realisasi = semua nol', Target_presenter::real(array(), 9) === Target_presenter::EMPTY_REAL);

// Sel: hari ke-24 dari 31 (77%) — 45/90 = 50% → tertinggal (< 57), 70/90 = 78% → sesuai, 60/90 = 67% → sedikit
$t24 = waktu(24);
$cell = Target_presenter::cell('konsumen', $real, target(array('konsumen' => 90)), $t24);
check('Sel 45/90 = 50%, tertinggal', $cell['pct'] === 50 && $cell['bar'] === 50 && $cell['status'] === 'tertinggal');
$cell = Target_presenter::cell('konsumen', array('konsumen' => 70) + $real, target(array('konsumen' => 90)), $t24);
check('Sel 70/90 = 78%, sesuai jalur', $cell['pct'] === 78 && $cell['status'] === 'sesuai');
$cell = Target_presenter::cell('konsumen', array('konsumen' => 60) + $real, target(array('konsumen' => 90)), $t24);
check('Sel 60/90 = 67%, sedikit tertinggal', $cell['status'] === 'sedikit');
$cell = Target_presenter::cell('konsumen', array('konsumen' => 200) + $real, target(array('konsumen' => 90)), $t24);
check('Bar dibatasi 100 walau capaian 222%', $cell['pct'] === 222 && $cell['bar'] === 100);
$cell = Target_presenter::cell('penjualan', $real, target(array('konsumen' => 90)), $t24);
check('KPI tanpa target: tanpa persen & status', $cell['goal'] === NULL && $cell['pct'] === NULL && $cell['status'] === NULL);
check('Bulan belum mulai: tanpa status', Target_presenter::cell('konsumen', $real, target(array('konsumen' => 90)), waktu(0))['status'] === NULL);

// Baris: rata-rata persen KPI bertarget, tiap KPI maks. 150%
$row = Target_presenter::row(array('konsumen' => 180, 'penjualan' => 0.0) + $real, target(array('konsumen' => 90, 'penjualan' => 1000000)),
	array('konsumen', 'penjualan'), $t24);
check('Skor baris = (150 + 0) / 2 = 75, sedikit tertinggal di 77%', $row['score'] === 75 && $row['status'] === 'sedikit');
$row = Target_presenter::row($real, target(array('konsumen' => 90)), array('konsumen', 'penjualan'), $t24);
check('Skor baris hanya KPI bertarget', $row['score'] === 50 && $row['cells']['penjualan']['pct'] === NULL);
check('BA tanpa target: tanpa skor', Target_presenter::row($real, NULL, array('konsumen'), $t24)['score'] === NULL);

// Total tim: hanya BA yang punya target KPI itu
$reals = array(
	1 => array('konsumen' => 40, 'konsumen_beli' => 10) + Target_presenter::EMPTY_REAL,
	2 => array('konsumen' => 20, 'konsumen_beli' => 2) + Target_presenter::EMPTY_REAL,
	3 => array('konsumen' => 99, 'konsumen_beli' => 99) + Target_presenter::EMPTY_REAL,
);
$targets = array(1 => target(array('konsumen' => 90, 'konversi' => 30)), 2 => target(array('konsumen' => 110, 'konversi' => 20)),
	3 => target(array('penjualan' => 1000000)));
$team = Target_presenter::team('konsumen', $reals, $targets, $t24);
check('Tim Data konsumen 60 dari 200 = 30%', $team['real'] === 60 && $team['goal'] === 200 && $team['pct'] === 30.0 && $team['n'] === 2);
check('Tim 30% di hari ke-24 = tertinggal', $team['status'] === 'tertinggal');
$team = Target_presenter::team('konversi', $reals, $targets, $t24);
check('Tim Konversi = 12/60 = 20% vs rata-rata target 25%', $team['real'] === 20.0 && $team['goal'] === 25.0 && $team['pct'] === 80.0);
check('Konversi dibanding 100%: 80% = sedikit tertinggal', $team['status'] === 'sedikit');
$team = Target_presenter::team('terjual', $reals, $targets, $t24);
check('Tim tanpa BA bertarget: goal 0, tanpa persen', $team['goal'] === 0 && $team['pct'] === NULL && $team['n'] === 0);

// Peringatan "target berlaku seluruh bulan" mulai hari ke-8 bulan berjalan
check('Hari ke-7: tanpa peringatan', Target_presenter::late(waktu(7)) === NULL);
check('Hari ke-24 dari 31: sisa 7 hari', Target_presenter::late($t24) === 7);
check('Bulan lalu: tanpa peringatan', Target_presenter::late(waktu(30, 30, FALSE)) === NULL);

echo $failures ? $failures.' FAILED'.PHP_EOL : 'ALL PASSED'.PHP_EOL;
exit($failures ? 1 : 0);

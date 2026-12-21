<?php
/**
 * Unit test kandidat pelanggan ganda "nomor HP mirip" (Customer_merge_model::near_phone_sets, keputusan 20 Des 2026), tanpa
 * database — nomor rekaan: beda satu digit (ganti / kurang / lebih satu angka) terhubung, berantai jadi satu kelompok.
 * php tools/tests/unit/nomor_mirip.php   (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
class MY_Model {}   // model hanya dipakai lewat metode statis
require_once APPPATH.'helpers/format_helper.php';
require_once APPPATH.'models/Customer_merge_model.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

$sets = function (array $phones) {
	$rows = array();
	foreach ($phones as $id => $hp) $rows[] = array('id' => $id, 'no_hp' => $hp);
	return Customer_merge_model::near_phone_sets($rows);
};

check('Lebih satu angka di belakang (0812-3456-7890 vs 0812-3456-78900) → satu kelompok',
	$sets(array(1 => '0812-3456-7890', 2 => '0812-3456-78900')) === array(array(1, 2)));
check('Satu digit tertukar nilainya (…7890 vs …7891) → satu kelompok', $sets(array(1 => '081234567890', 2 => '081234567891')) === array(array(1, 2)));
check('Kurang satu angka di tengah → satu kelompok', $sets(array(1 => '081234567890', 2 => '08124567890')) === array(array(1, 2)));
check('Format berbeda (+62, spasi) dinormalkan dulu', $sets(array(1 => '+62 812 3456 7890', 2 => '081234567891')) === array(array(1, 2)));
check('Beda dua digit → bukan kandidat', $sets(array(1 => '081234567890', 2 => '081234567811')) === array());
check('Berantai A~B~C jadi satu kelompok, D sendiri tidak ikut',
	$sets(array(5 => '081234567890', 7 => '081234567891', 9 => '0812345678911', 3 => '085799990000')) === array(array(5, 7, 9)));
check('Dua kelompok terpisah tetap terpisah', count($sets(array(1 => '081211110000', 2 => '081211110001', 3 => '085722223333', 4 => '085722223334'))) === 2);
check('Nomor pendek (< 10 digit) diabaikan', $sets(array(1 => '0812345', 2 => '0812346')) === array());
check('Tanpa data → kosong', $sets(array()) === array());

echo PHP_EOL.($failures ? "$failures GAGAL" : 'ALL PASSED').PHP_EOL;
exit($failures ? 1 : 0);

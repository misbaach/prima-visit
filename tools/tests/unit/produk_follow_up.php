<?php
/**
 * Unit test {produk} & {cara_pakai} follow up otomatis dari penjualan (Pdc_followup_auto_model::product_text & usage_text), tanpa
 * database — nama barang rekaan: "A, B dan C"; lebih dari 150 karakter diringkas "… dan N produk lain".
 * php tools/tests/unit/produk_follow_up.php   (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
class MY_Model {}   // model hanya dipakai lewat metode statis
require_once APPPATH.'models/Pdc_followup_auto_model.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

$text = function (array $names) { return Pdc_followup_auto_model::product_text($names); };
check('Satu barang → namanya saja', $text(array('SERUM A')) === 'SERUM A');
check('Dua barang → "A dan B"', $text(array('SERUM A', 'TONER B')) === 'SERUM A dan TONER B');
check('Empat barang → "A, B, C dan D"', $text(array('A', 'B', 'C', 'D')) === 'A, B, C dan D');
check('Tanpa barang → "produk Primaderma"', $text(array()) === 'produk Primaderma');

$long = array_map(function ($i) { return 'PRODUK UJI DENGAN NAMA PANJANG NOMOR '.$i; }, range(1, 6));
$short = $text($long);
check('Lebih dari 150 karakter → diringkas "… dan N produk lain" (≤ 150)',
	mb_strlen($short) <= 150 && preg_match('/^PRODUK UJI DENGAN NAMA PANJANG NOMOR 1, .* dan \d produk lain$/', $short) === 1);
$huge = array(str_repeat('X', 200), 'B');
check('Satu nama saja sudah terlalu panjang → dipotong 150 karakter', mb_strlen($text($huge)) === 150);

// {cara_pakai} (migrasi 090): Pdc_followup_auto_model::usage_text
$usage = function (array $rows) { return Pdc_followup_auto_model::usage_text($rows); };
check('Cara pakai: satu barang → cara pakainya saja', $usage(array(array('nama_barang' => 'SERUM A', 'cara_pakai' => 'Oles malam.'))) === 'Oles malam.');
check('Cara pakai: beberapa barang → "A: cara; B: cara"', $usage(array(array('nama_barang' => 'SERUM A', 'cara_pakai' => 'Oles malam.'),
	array('nama_barang' => 'TONER B', 'cara_pakai' => 'Usap pagi.'))) === 'SERUM A: Oles malam.; TONER B: Usap pagi.');
check('Cara pakai: tidak ada → kosong ({cara_pakai} dibiarkan)', $usage(array()) === '');

echo $failures ? "$failures FAILED".PHP_EOL : 'ALL PASSED'.PHP_EOL;
exit($failures ? 1 : 0);

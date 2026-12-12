<?php
/**
 * Unit test normalize_hp() / format_hp() (kunci customer = nomor HP), tanpa database:
 * php tools/tests/unit/normalize_hp.php   (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
require_once dirname(__DIR__, 3).'/application/helpers/format_helper.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

check('08… dengan strip/spasi → angka saja', normalize_hp('0812-3456 7890') === '081234567890');
check('+62 / 62… → 08…', normalize_hp('+62 812 3456 7890') === '081234567890' && normalize_hp('6281234567890') === '081234567890');
check('Nomor lengkap tanpa 0 (8…) → 08…', normalize_hp('81234567890') === '081234567890' && normalize_hp('812-345-678') === '0812345678');
check('Nomor terpanjang tanpa 0 (12 digit) → 08…', normalize_hp('812345678901') === '0812345678901');
check('Potongan pendek untuk pencarian dibiarkan', normalize_hp('8901') === '8901' && normalize_hp('81234567') === '81234567');
check('Terlalu panjang tidak ditambah 0', normalize_hp('8123456789012') === '8123456789012');
check('Kosong tetap kosong', normalize_hp('') === '' && normalize_hp(NULL) === '');
check('format_hp nomor tanpa 0 → 0812-3456-7890', format_hp('81234567890') === '0812-3456-7890');

echo $failures ? $failures.' FAILED'.PHP_EOL : 'ALL PASSED'.PHP_EOL;
exit($failures ? 1 : 0);

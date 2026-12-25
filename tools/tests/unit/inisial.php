<?php
/**
 * Unit test initials() — inisial avatar (Riwayat LogBook & avatar akun), tanpa database:
 * php tools/tests/unit/inisial.php   (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
require_once dirname(__DIR__, 3).'/application/helpers/ui_helper.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

check('Dua kata atau lebih → huruf awal kata pertama & terakhir', initials('Rina Kartika') === 'RK' && initials('siti nur haliza') === 'SH');
check('Satu kata → dua huruf awal', initials('OLINE') === 'OL' && initials('Eca') === 'EC' && initials('A') === 'A');
check('Keterangan dalam kurung diabaikan', initials('VIKKU MANTRA SAKTI (UFI)') === 'VS');
check('Tanda baca diabaikan', initials('Ny. Sri') === 'NS' && initials('  Dewi   Lestari  ') === 'DL');
check('Huruf non-Latin tetap utuh (multibyte)', initials('élise ömer') === 'ÉÖ');
check('Kosong / hanya tanda baca → "?"', initials('') === '?' && initials('(x)') === '?' && initials(NULL) === '?');

exit($failures ? 1 : 0);

<?php
/**
 * Unit test Wa_message (pesan follow up WhatsApp Primaderma Center, migrasi 075), tanpa database:
 *   php tools/tests/unit/wa_message.php      (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
require_once dirname(__DIR__, 3).'/application/libraries/Wa_message.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

check('Panggilan: kata pertama, huruf kapital awal', Wa_message::panggilan('SALSA NABILA') === 'Salsa');
check('Panggilan: sapaan di depan dilewati (IBU, Dr., KAK)', Wa_message::panggilan('IBU SITI AMINAH') === 'Siti'
	&& Wa_message::panggilan('Dr. ANNA') === 'Anna' && Wa_message::panggilan('KAK  rina') === 'Rina');
check('Panggilan: nama satu kata yang juga sapaan tetap dipakai', Wa_message::panggilan('MAS') === 'Mas');
check('Panggilan: kosong → kosong', Wa_message::panggilan('  ') === '');

$isi = 'Halo Kak {nama}, bagaimana {produk}? Salam, {nama_ba}. {lain}';
check('Render: variabel terisi diganti, yang kosong & tak dikenal dibiarkan',
	Wa_message::render($isi, array('nama' => 'Salsa', 'produk' => '', 'nama_ba' => 'Dewi')) === 'Halo Kak Salsa, bagaimana {produk}? Salam, Dewi. {lain}');
check('Leftover: hanya variabel dikenal yang belum terisi', Wa_message::leftover('Hai {nama}, {produk} {produk} {lain}') === array('nama', 'produk'));
check('Leftover: pesan lengkap → kosong', Wa_message::leftover('Hai Salsa') === array());

check('Nomor: 08… → 628…', Wa_message::number('0812-3456-7890') === '6281234567890');
check('Nomor: +62 & 8… tanpa 0', Wa_message::number('+62 812 3456 789') === '628123456789' && Wa_message::number('81234567890') === '6281234567890');
check('Nomor: tersamar / bukan HP → NULL', Wa_message::number('62812****') === NULL && Wa_message::number('0215550000') === NULL);
check('Tautan api.whatsapp.com/send dengan pesan ter-encode (spasi, baris baru, &, +)',
	Wa_message::link('081234567890', "Halo Kak\nA & B PA++++")
		=== 'https://api.whatsapp.com/send?phone=6281234567890&text=Halo%20Kak%0AA%20%26%20B%20PA%2B%2B%2B%2B');
check('Tautan: nomor tidak sah → NULL', Wa_message::link('123', 'x') === NULL);

echo $failures ? "$failures FAILED".PHP_EOL : 'ALL PASSED'.PHP_EOL;
exit($failures ? 1 : 0);

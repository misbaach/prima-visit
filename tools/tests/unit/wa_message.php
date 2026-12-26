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
check('{nama_ba}: username diisi → dipakai, huruf awal besar (migrasi 112)',
	Wa_message::sender(array('nama_lengkap' => 'DINI AMINARTI NATASYA', 'username' => 'natasya')) === 'Natasya');
check('{nama_ba}: username kosong / NULL → nama depan seperti sebelumnya',
	Wa_message::sender(array('nama_lengkap' => 'INAM AFIFIN', 'username' => NULL)) === 'Inam'
	&& Wa_message::sender(array('nama_lengkap' => 'INAM AFIFIN', 'username' => '')) === 'Inam');

$isi = 'Halo Kak {nama}, bagaimana {produk}? Salam, {nama_ba}. {lain}';
check('Render: variabel terisi diganti, yang kosong & tak dikenal dibiarkan',
	Wa_message::render($isi, array('nama' => 'Salsa', 'produk' => '', 'nama_ba' => 'Dewi')) === 'Halo Kak Salsa, bagaimana {produk}? Salam, Dewi. {lain}');
check('Leftover: hanya variabel dikenal yang belum terisi', Wa_message::leftover('Hai {nama}, {produk} {produk} {lain}') === array('nama', 'produk'));
check('Leftover: pesan lengkap → kosong', Wa_message::leftover('Hai Salsa') === array());

// {nama_ba} = nama BA yang login & mengirim (migrasi 093)
check('Leftover: {nama_ba} boleh tersisa (diisi saat dikirim)', Wa_message::leftover('Hai {nama}, saya {nama_ba}') === array('nama'));
check('Sign: {nama_ba} → nama pengirim; nama kosong → dibiarkan', Wa_message::sign('Saya {nama_ba}. Salam, {nama_ba}.', 'Mawar')
	=== 'Saya Mawar. Salam, Mawar.' && Wa_message::sign('Saya {nama_ba}', '') === 'Saya {nama_ba}');
$tpl = 'Halo Kak {nama}, saya {nama_ba} dari Primaderma Center. {produk} sudah habis? Salam, {nama_ba}.';
check('Unsign: nama di posisi {nama_ba} template dikembalikan (nama pelanggan sama tidak tersentuh)',
	Wa_message::unsign('Halo Kak Melati, saya Melati dari Primaderma Center. Serum A sudah habis? Salam, Melati.', $tpl, 'Melati')
	=== 'Halo Kak Melati, saya {nama_ba} dari Primaderma Center. Serum A sudah habis? Salam, {nama_ba}.');
check('Unsign: huruf non-ASCII & tanda baca regex di pesan aman', Wa_message::unsign('Halo Kak Ñoña (x), saya Dewi dari Primaderma Center. '
	.'A+B? sudah habis? Salam, Dewi.', $tpl, 'Dewi') === 'Halo Kak Ñoña (x), saya {nama_ba} dari Primaderma Center. A+B? sudah habis? Salam, {nama_ba}.');
check('Unsign: pesan sudah diubah BA / template tanpa {nama_ba} / nama lain → NULL',
	Wa_message::unsign('Halo Salsa, ini Melati ya.', $tpl, 'Melati') === NULL && Wa_message::unsign('Halo Melati', 'Halo {nama}', 'Melati') === NULL
	&& Wa_message::unsign('Halo Kak A, saya Sari dari Primaderma Center. B sudah habis? Salam, Sari.', $tpl, 'Melati') === NULL);

check('Nomor: 08… → 628…', Wa_message::number('0812-3456-7890') === '6281234567890');
check('Nomor: +62 & 8… tanpa 0', Wa_message::number('+62 812 3456 789') === '628123456789' && Wa_message::number('81234567890') === '6281234567890');
check('Nomor: tersamar / bukan HP → NULL', Wa_message::number('62812****') === NULL && Wa_message::number('0215550000') === NULL);
check('Tautan api.whatsapp.com/send dengan pesan ter-encode (spasi, baris baru, &, +)',
	Wa_message::link('081234567890', "Halo Kak\nA & B PA++++")
		=== 'https://api.whatsapp.com/send?phone=6281234567890&text=Halo%20Kak%0AA%20%26%20B%20PA%2B%2B%2B%2B');
check('Tautan: nomor tidak sah → NULL', Wa_message::link('123', 'x') === NULL);

echo $failures ? "$failures FAILED".PHP_EOL : 'ALL PASSED'.PHP_EOL;
exit($failures ? 1 : 0);

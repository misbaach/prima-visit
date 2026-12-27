<?php
/**
 * Unit test Region_match (wilayah pengiriman marketplace → wil_*, Pembeli Online PDC migrasi 110), tanpa database — data wilayah fiktif
 * berbentuk tabel wil_*: php tools/tests/unit/region_match.php   (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
require_once APPPATH.'libraries/Region_match.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

$provinsi  = array(array('kode' => '91', 'nama' => 'Daerah Khusus Ibukota Contoh'), array('kode' => '92', 'nama' => 'Jawa Contoh'),
	array('kode' => '93', 'nama' => 'Daerah Istimewa Contoh'), array('kode' => '94', 'nama' => 'Sumatera Contoh'),
	array('kode' => '95', 'nama' => 'Daerah Istimewa Jauhkarta'), array('kode' => '96', 'nama' => 'Sulawesi Tenggara'));
$kabupaten = array(
	array('kode' => '91.01', 'provinsi_kode' => '91', 'nama' => 'Kota Administrasi Contoh Selatan'),
	array('kode' => '92.01', 'provinsi_kode' => '92', 'nama' => 'Kabupaten Sukamaju'),
	array('kode' => '92.71', 'provinsi_kode' => '92', 'nama' => 'Kota Sukamaju'),
	array('kode' => '92.02', 'provinsi_kode' => '92', 'nama' => 'Kabupaten Tunggal'),
	array('kode' => '93.01', 'provinsi_kode' => '93', 'nama' => 'Kabupaten Kembar'),
	array('kode' => '94.01', 'provinsi_kode' => '94', 'nama' => 'Kabupaten Kembar'),
	array('kode' => '92.03', 'provinsi_kode' => '92', 'nama' => 'Kabupaten Gunungsari'),
	array('kode' => '95.01', 'provinsi_kode' => '95', 'nama' => 'Kabupaten Jauh'),
);
$kecamatan = array(
	'91.01' => array('91.01.01' => 'Pasar Contoh'),
	'92.01' => array('92.01.01' => 'Cileuncang', '92.01.02' => 'Ma\'u'),
	'92.71' => array('92.71.01' => 'Kota Lama', '92.71.02' => 'Ma\'u'),
	'92.02' => array('92.02.01' => 'Tiro/Truseb'),
	'93.01' => array('93.01.01' => 'Kidul'),
	'94.01' => array('94.01.01' => 'Lor'),
	'92.03' => array('92.03.01' => 'Ngadirejo', '92.03.02' => 'Pakisaji'),
);
$loads = 0;
$m = new Region_match($provinsi, $kabupaten, function ($kode) use ($kecamatan, &$loads) {
	$loads++;
	return isset($kecamatan[$kode]) ? $kecamatan[$kode] : array();
});

check('Normalisasi: huruf kecil, tanpa kurung & tanda baca, Kab. → kabupaten, Adm. dibuang',
	Region_match::norm(' KAB. Suka-Maju (Jabar) ') === 'kabupaten suka maju' && Region_match::norm('Kota Adm. Contoh') === 'kota contoh'
	&& Region_match::bare('kabupaten sukamaju') === 'sukamaju' && Region_match::norm(NULL) === '');
check('Provinsi: DKI / D.K.I. / Daerah Khusus Ibukota sama; DI / D.I. / Daerah Istimewa sama',
	Region_match::province_key('DKI Contoh') === Region_match::province_key('Daerah Khusus Ibukota Contoh')
	&& Region_match::province_key('D.K.I. Contoh') === 'dki contoh' && Region_match::province_key('D.I. Contoh') === 'di contoh'
	&& Region_match::province_key('Daerah Istimewa Contoh') === 'di contoh');
check('Kota: nama lengkap (Kab. = Kabupaten, Kota Adm. = Kota Administrasi)', $m->city('Jawa Contoh', 'Kab. Sukamaju') === '92.01'
	&& $m->city('Jawa Contoh', 'KOTA SUKAMAJU') === '92.71' && $m->city('DKI Contoh', 'Kota Adm. Contoh Selatan') === '91.01');
check('Kota: tanpa "Kabupaten/Kota" — satu-satunya → cocok', $m->city('', 'Tunggal') === '92.02' && $m->city('DKI Contoh', 'Contoh Selatan') === '91.01');
check('Kota ganda (Kab. & Kota Sukamaju): dipilih dari kecamatan; kecamatan ada di keduanya / tidak ada → NULL',
	$m->city('Jawa Contoh', 'Sukamaju', 'Kota Lama') === '92.71' && $m->city('Jawa Contoh', 'Sukamaju', 'Cileuncang') === '92.01'
	&& $m->city('Jawa Contoh', 'Sukamaju', "Ma'u") === NULL && $m->city('Jawa Contoh', 'Sukamaju', '') === NULL);
check('Nama sama di dua provinsi: provinsi menentukan; provinsi tak dikenal + kecamatan menentukan',
	$m->city('D.I. Contoh', 'Kabupaten Kembar') === '93.01' && $m->city('Sumatera Contoh', 'Kembar') === '94.01'
	&& $m->city('Antah', 'Kembar', 'Lor') === '94.01' && $m->city('Antah', 'Kembar') === NULL);
check('Kota kosong / tidak dikenal / provinsi lain → NULL', $m->city('Jawa Contoh', '') === NULL && $m->city('Jawa Contoh', 'Antah Berantah') === NULL
	&& $m->city('Sumatera Contoh', 'Kab. Sukamaju') === NULL);
$r = $m->match('Jawa Contoh', 'Kabupaten Tunggal', 'Kec. Tiro / Truseb');
check('Kecamatan dicocokkan di kabupaten itu (Kec. dibuang, tanda baca diabaikan)', $r === array('kabupaten_kode' => '92.02',
	'kecamatan_kode' => '92.02.01') && $m->match('Jawa Contoh', 'Kota Sukamaju', "MA'U")['kecamatan_kode'] === '92.71.02');
check('Kecamatan tidak cocok → kode kecamatan NULL, kota tetap; kota tidak cocok → keduanya NULL',
	$m->match('Jawa Contoh', 'Kota Sukamaju', 'Cileuncang') === array('kabupaten_kode' => '92.71', 'kecamatan_kode' => NULL)
	&& $m->match('', 'Antah', 'Kidul') === array('kabupaten_kode' => NULL, 'kecamatan_kode' => NULL));
check('Revisi PR D: tanpa spasi (Gunung Sari = Gunungsari), "Tunggal Kota" = Tunggal, akhiran kode kurir kecamatan dibuang',
	$m->city('Jawa Contoh', 'KAB. GUNUNG SARI') === '92.03' && $m->city('Jawa Contoh', 'Tunggal Kota') === '92.02'
	&& $m->match('Jawa Contoh', 'Gunungsari', 'PAKIS AJI-GNS') === array('kabupaten_kode' => '92.03', 'kecamatan_kode' => '92.03.02')
	&& $m->city('Jawa Contoh', 'Sukamaju', 'KOTA LAMA-SKM') === '92.71');
check('Revisi PR D: kota bukan kabupaten → kecamatan pengiriman di provinsi itu, lalu kecamatan bernama kota itu; ganda → NULL',
	$m->city('Jawa Contoh', 'Ibukota', 'Cileuncang') === '92.01' && $m->city('Jawa Contoh', 'NGADIREJO', '') === '92.03'
	&& $m->city('Jawa Contoh', 'Cileuncang', "Ma'u") === '92.01' && $m->city('Jawa Contoh', 'Ibukota', "Ma'u") === NULL
	&& $m->city('', 'Ibukota', 'Cileuncang') === NULL && $m->city('Sumatera Contoh', 'Ibukota', 'Cileuncang') === NULL);
check('Revisi PR D: provinsi salah ketik dikenali dari kata terakhir bila satu-satunya; kata arah & nama ganda tidak',
	$m->province('D.Il. Jauhkarta') === '95' && $m->city('D.Il. Jauhkarta', 'Kab. Jauh') === '95.01'
	&& $m->province('Nusa Tenggara') === NULL && $m->province('Antah Contoh') === NULL && $m->province('') === NULL);
$before = $loads;
$m->district('92.01', 'Cileuncang');
$m->district('92.01', 'Lainnya');
check('Kecamatan satu kabupaten dibaca sekali (disimpan)', $loads === $before);

echo $failures ? $failures.' FAILED'.PHP_EOL : 'ALL PASSED'.PHP_EOL;
exit($failures ? 1 : 0);

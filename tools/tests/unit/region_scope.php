<?php
/**
 * Unit test Region_scope (kebijakan wilayah akun, refactor Tahap 3), tanpa database:
 * php tools/tests/unit/region_scope.php   (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
require_once APPPATH.'core/Region_scope.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}
function akun($role, $kota_id = NULL, array $kota_ids = array(), $kota = 'Kediri')
{
	return array('role' => $role, 'kota_id' => $kota_id, 'kota_ids' => $kota_ids, 'kota' => $kota);
}

$nasional = array('stok.view', 'wilayah.nasional');
check('Admin/MR (wilayah.nasional) → semua kota', Region_scope::city_ids(akun('admin', 3), $nasional) === NULL);
check('Peran apa pun dengan wilayah.nasional → semua kota', Region_scope::city_ids(akun('tl', 3, array(3, 4)), $nasional) === NULL);
check('TL → kota yang dipegang (multi-kota)', Region_scope::city_ids(akun('tl', 3, array(3, 4)), array()) === array(3, 4));
check('TL tanpa kota → tidak ada data (fail-closed)', Region_scope::city_ids(akun('tl', NULL, array()), array()) === array());
check('BA → tidak dibatasi wilayah (per akun)', Region_scope::city_ids(akun('ba', 3, array(3)), array()) === NULL);
check('Peran lain → kota utama', Region_scope::city_ids(akun('manager_retail', '5'), array()) === array(5));
check('Peran lain tanpa kota → tidak ada data (fail-closed)', Region_scope::city_ids(akun('manager_retail'), array()) === array());
foreach (array('ba_pdc', 'supervisor_pdc', 'admin_pdc') as $pdc) {
	check('Peran '.$pdc.' → tanpa data lapangan walau wilayah.nasional & berkota',
		Region_scope::city_ids(akun($pdc, 3, array(3)), $nasional) === array() && Role::is_pdc(akun($pdc)));
}
check('Role::is_pdc salah untuk peran lapangan & akun tanpa peran',
	! Role::is_pdc(akun('ba')) && ! Role::is_pdc(akun('admin')) && ! Role::is_pdc(array()));

check('Kota tugas: user_cities didahulukan', Region_scope::cities_of(akun('ba', 3, array(3, 7))) === array(3, 7));
check('Kota tugas: kota utama bila user_cities kosong', Region_scope::cities_of(akun('ba', '3')) === array(3));
check('Kota tugas: kosong bila tanpa kota', Region_scope::cities_of(akun('ba')) === array());

check('Hanya Manager Retail: ringkasan Dashboard kota tanpa TL', Region_scope::watches_cities_without_tl(akun('manager_retail'))
	&& ! Region_scope::watches_cities_without_tl(akun('tl')) && ! Region_scope::watches_cities_without_tl(akun('admin')));
check('is_nationwide hanya dari permission', Region_scope::is_nationwide($nasional) && ! Region_scope::is_nationwide(array('stok.view')));

check('Info nasional → NULL', Region_scope::info(akun('admin'), NULL) === NULL);
$one = Region_scope::info(akun('tl', 3, array(3)), array(3));
check('Info satu kota: kota_id & nama kota', $one === array('kota_id' => 3, 'kota_ids' => array(3), 'nama' => 'Kediri'));
$two = Region_scope::info(akun('tl', 3, array(3, 4), 'Kediri, Nganjuk'), array(3, 4));
check('Info dua kota: kota_id 0', $two['kota_id'] === 0 && $two['nama'] === 'Kediri, Nganjuk');
check('Info tanpa kota: nama NULL', Region_scope::info(akun('tl'), array())['nama'] === NULL);
// MR tidak lagi mendapat wilayah "kota tanpa TL" di halaman pantau BA (nasional, keputusan 24 Des 2026)
check('Info MR berkota: nama kotanya, tanpa penanda tanpa_tl', ! isset(Region_scope::info(akun('manager_retail'), array(8))['tanpa_tl']));

echo $failures ? $failures.' FAILED'.PHP_EOL : 'ALL PASSED'.PHP_EOL;
exit($failures ? 1 : 0);

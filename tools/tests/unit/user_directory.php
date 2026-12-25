<?php
/**
 * Unit test User_directory (revisi UI Pengguna & Role 26 Des 2026), tanpa database — data fiktif:
 *   php tools/tests/unit/user_directory.php   (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
require_once APPPATH.'core/Role.php';
require_once APPPATH.'libraries/User_directory.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

function akun($id, $nama, $role, array $extra = array())
{
	return $extra + array('id' => $id, 'nama_lengkap' => $nama, 'email' => 'u'.$id.'@contoh.test', 'role' => $role, 'status_aktif' => TRUE,
		'kota' => '', 'kota_ids' => array(), 'dibuat_pada' => '2026-12-0'.($id % 9 + 1).' 08:00:00');
}

$roles = array_fill_keys(array('ba', 'tl', 'admin', 'manager_retail', 'ba_pdc', 'supervisor_pdc', 'admin_pdc', 'kasir'), array());
check('Urutan role: Retail → PDC → Admin, role buatan Admin di belakang', User_directory::role_order($roles)
	=== array('manager_retail', 'tl', 'ba', 'supervisor_pdc', 'admin_pdc', 'ba_pdc', 'admin', 'kasir'));
check('Bagian: Admin = semua, peran PDC = pdc, lainnya retail', User_directory::unit('admin') === 'semua'
	&& User_directory::unit('admin_pdc') === 'pdc' && User_directory::unit('tl') === 'retail' && User_directory::unit('kasir') === 'retail');

$users = array(
	akun(1, 'ZAHRA UJI', 'ba', array('kota' => 'Kota A', 'kota_ids' => array(3))),
	akun(2, 'ANI UJI', 'ba', array('kota' => 'Kota B', 'kota_ids' => array(4))),
	akun(3, 'BUDI UJI', 'tl'),
	akun(4, 'CICI UJI', 'manager_retail'),
	akun(5, 'DODI UJI', 'tl', array('status_aktif' => FALSE)),
);
$groups = User_directory::groups($users, $roles);
check('Kelompok hanya role yang punya akun, urut ORDER', array_keys($groups) === array('manager_retail', 'tl', 'ba'));
check('Akun dalam kelompok urut nama', array_column($groups['ba'], 'id') === array(2, 1));

$missing = User_directory::missing_area($users);
check('Tanpa wilayah: hanya TL / BA aktif tanpa kota', array_keys($missing) === array('tl') && array_column($missing['tl'], 'id') === array(3));
check('Label wilayah: kota, "Semua wilayah" (MR tanpa kota), kosong (TL tanpa kota)', User_directory::area_label($users[0]) === 'Kota A'
	&& User_directory::area_label($users[3]) === 'Semua wilayah' && User_directory::area_label($users[2]) === '');

$twins = User_directory::duplicates(array(
	akun(10, 'EKO  UJI', 'manager_retail', array('dibuat_pada' => '2026-12-05 08:00:00')),
	akun(11, 'Eko Uji', 'manager_retail', array('dibuat_pada' => '2026-12-01 08:00:00')),
	akun(12, 'EKO UJI', 'ba', array('status_aktif' => FALSE)),
	akun(13, 'FANI UJI', 'ba'),
));
check('Akun ganda: nama sama (abaikan huruf & spasi ganda), hanya akun aktif', count($twins) === 1 && count(reset($twins)) === 2);
check('Akun ganda: akun terlama dulu, kunci = nama akun terlama', array_keys($twins) === array('Eko Uji') && array_column($twins['Eko Uji'], 'id') === array(11, 10));
check('Tanpa akun ganda → kosong', User_directory::duplicates(array_slice($users, 0, 4)) === array());

echo $failures ? $failures.' FAILED'.PHP_EOL : 'ALL PASSED'.PHP_EOL;
exit($failures ? 1 : 0);

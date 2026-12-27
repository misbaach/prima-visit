<?php
/**
 * Unit test Work_unit (pemilih unit kerja Retail / Primaderma Center, keputusan 14 Des 2026), tanpa database:
 *   php tools/tests/unit/work_unit.php   (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
require_once APPPATH.'core/Role.php';
require_once APPPATH.'core/Work_unit.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

$both = array(Work_unit::RETAIL, Work_unit::PDC);
check('Admin (pdc.toko) → dua unit, Retail dulu', Work_unit::available(array('role' => 'admin'), array('pdc.toko', 'stok.view')) === $both);
check('PE (pdc.sales, migrasi 120) → dua unit', Work_unit::available(array('role' => 'pe'), array('pdc.sales')) === $both);
check('BA / TL / MR → Retail saja', Work_unit::available(array('role' => 'ba'), array('stok.view')) === array(Work_unit::RETAIL));
check('Peran PDC → Primaderma Center saja', Work_unit::available(array('role' => 'admin_pdc'), array('pdc.sync')) === array(Work_unit::PDC));
check('Peran PDC tetap satu unit walau diberi pdc.toko', Work_unit::available(array('role' => 'ba_pdc'), array('pdc.toko')) === array(Work_unit::PDC));

check('Halaman PDC → unit PDC (tautan notifikasi selalu benar)', Work_unit::active($both, Work_unit::PDC, Work_unit::RETAIL) === Work_unit::PDC);
check('Halaman Retail → unit Retail', Work_unit::active($both, Work_unit::RETAIL, Work_unit::PDC) === Work_unit::RETAIL);
check('Halaman umum → unit terakhir', Work_unit::active($both, NULL, Work_unit::PDC) === Work_unit::PDC);
check('Belum pernah memilih → Retail', Work_unit::active($both, NULL, NULL) === Work_unit::RETAIL);
check('Unit terakhir tidak dimiliki lagi → unit pertama', Work_unit::active(array(Work_unit::RETAIL), NULL, Work_unit::PDC) === Work_unit::RETAIL);
check('Akun satu unit membuka halaman unit lain → tetap unitnya', Work_unit::active(array(Work_unit::PDC), Work_unit::RETAIL, NULL) === Work_unit::PDC);
check('Beranda tiap unit', Work_unit::HOME === array(Work_unit::RETAIL => 'dashboard', Work_unit::PDC => 'pdc'));

echo $failures ? $failures.' FAILED'.PHP_EOL : 'ALL PASSED'.PHP_EOL;
exit($failures ? 1 : 0);

<?php
/**
 * Unit test live selling PDC (migrasi 084), tanpa database: jam_menit() (tampilan durasi), target yang berlaku pada tanggal
 * tertentu (Pdc_live_setting_model::target_on) & rentang bulan (Pdc_live_model::month_range):
 * php tools/tests/unit/live_durasi.php   (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
class MY_Model {}   // model hanya dipakai lewat metode statis
require_once APPPATH.'helpers/format_helper.php';
require_once APPPATH.'models/Pdc_live_model.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

check('0 detik → 0m', jam_menit(0) === '0m');
check('30 detik → < 1m', jam_menit(30) === '< 1m');
check('51 menit → 51m', jam_menit(51 * 60) === '51m');
check('01:07:43 → 1j 07m (detik dibuang, bukan dibulatkan)', jam_menit(3600 + 7 * 60 + 43) === '1j 07m');
check('37j 56m 59d → 37j 56m', jam_menit(37 * 3600 + 56 * 60 + 59) === '37j 56m');

$list = array(array('2026-12-01', 300), array('2026-12-10', 120), array('2026-12-20', 0));
check('Sebelum target pertama → NULL (belum diatur)', Pdc_live_setting_model::target_on($list, '2026-11-30') === NULL);
check('Tepat di tanggal berlaku → target baru', Pdc_live_setting_model::target_on($list, '2026-12-10') === 120);
check('Di antara dua tanggal → target sebelumnya', Pdc_live_setting_model::target_on($list, '2026-12-09') === 300);
check('Target 0 = tanpa target', Pdc_live_setting_model::target_on($list, '2027-01-05') === 0);
check('Daftar kosong → NULL', Pdc_live_setting_model::target_on(array(), '2026-12-10') === NULL);

check('Rentang Desember', Pdc_live_model::month_range('2026-12') === array('2026-12-01 00:00:00', '2027-01-01 00:00:00'));
check('Rentang Februari (bukan kabisat)', Pdc_live_model::month_range('2027-02') === array('2027-02-01 00:00:00', '2027-03-01 00:00:00'));

echo $failures ? $failures.' FAILED'.PHP_EOL : 'ALL PASSED'.PHP_EOL;
exit($failures ? 1 : 0);

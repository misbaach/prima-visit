<?php
/**
 * Unit test Sales_channel (kanal Laporan Analitik gabungan, migrasi 117; penanda berkanal, migrasi 118), tanpa database:
 *   php tools/tests/unit/sales_channel.php      (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
require_once dirname(__DIR__, 3).'/application/libraries/Sales_channel.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

$all    = array('analitik.retail', 'analitik.pdc', 'analitik.online', 'performa.view');
$tl     = array('analitik.retail', 'performa.view');
$pdc    = array('analitik.pdc', 'analitik.online', 'pdc.sales');
$admin  = Sales_channel::allowed($all);
$tlc    = Sales_channel::allowed($tl);
$pdcc   = Sales_channel::allowed($pdc);

check('Admin/MR: empat kanal urut Retail, PDC, Shopee, Tokopedia', $admin === array('retail', 'pdc', 'shopee', 'tokopedia'));
check('TL: hanya Retail', $tlc === array('retail'));
check('Admin & Supervisor PDC: PDC + Shopee + Tokopedia', $pdcc === array('pdc', 'shopee', 'tokopedia'));
check('Tanpa izin analitik: tidak ada kanal', Sales_channel::allowed(array('performa.view')) === array());

$r = Sales_channel::resolve('online', $admin);
check('Pilih Online → Shopee + Tokopedia', $r['pick'] === 'online' && $r['channels'] === array('shopee', 'tokopedia'));
$r = Sales_channel::resolve('pdc', $admin);
check('Pilih satu kanal → hanya kanal itu', $r['channels'] === array('pdc'));
$r = Sales_channel::resolve('retail', $pdcc);
check('Kanal yang tidak diizinkan (Admin PDC minta Retail) → Semua yang boleh', $r['pick'] === 'semua' && $r['channels'] === $pdcc);
$r = Sales_channel::resolve('offline', $pdcc);
check('Admin PDC pilih Offline → hanya PDC', $r['channels'] === array('pdc'));
$r = Sales_channel::resolve('<script>', $admin);
check('Pilihan tidak dikenal → Semua', $r['pick'] === 'semua' && $r['channels'] === $admin);

$o = Sales_channel::options('semua', $admin);
check('Admin: tab Semua | Offline | Online, tanpa sub-kanal', $o['tabs'] === array('semua' => 'Semua', 'offline' => 'Offline', 'online' => 'Online')
	&& $o['subs'] === array());
$o = Sales_channel::options('offline', $admin);
check('Admin buka Offline: sub-kanal Retail · PDC', $o['subs'] === array('retail', 'pdc') && $o['group'] === 'offline');
$o = Sales_channel::options('shopee', $admin);
check('Admin pilih Shopee: grup Online tetap terbuka', $o['group'] === 'online' && $o['subs'] === array('shopee', 'tokopedia'));
$o = Sales_channel::options('semua', $pdcc);
check('Admin PDC: grup satu kanal memakai nama kanal (Semua | Primaderma Center | Online)',
	$o['tabs'] === array('semua' => 'Semua', 'offline' => 'Primaderma Center', 'online' => 'Online'));
$o = Sales_channel::options('semua', $tlc);
check('TL: tanpa bilah kanal sama sekali', $o['tabs'] === array() && $o['subs'] === array());
check('Penanda berlaku: semua = kanal terpilih; Online/Offline dipotong ke kanal terpilih (TL + penanda Online → kosong)',
	Sales_channel::scope('semua', array('retail', 'shopee')) === array('retail', 'shopee')
	&& Sales_channel::scope('online', array('retail', 'pdc', 'shopee', 'tokopedia')) === array('shopee', 'tokopedia')
	&& Sales_channel::scope('offline', array('pdc', 'tokopedia')) === array('pdc') && Sales_channel::scope('online', array('retail')) === array());
check('Grup dari kanal: urut kemunculan, tanpa ganda', Sales_channel::groups(array('shopee', 'retail', 'pdc')) === array('online', 'offline')
	&& Sales_channel::groups(array()) === array());

exit($failures ? 1 : 0);

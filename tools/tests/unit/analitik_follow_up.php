<?php
/**
 * Unit test follow up dari hasil filter Analitik PDC tanpa database — Pdc_followup_campaign_model::skip_reason & vars:
 *   php tools/tests/unit/analitik_follow_up.php      (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
date_default_timezone_set('Asia/Jakarta');
class MY_Model {}   // cukup untuk memuat method statis model
require_once APPPATH.'helpers/format_helper.php';
require_once APPPATH.'models/Pdc_followup_campaign_model.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

$M = 'Pdc_followup_campaign_model';
$c = array('jangan_hubungi_pada' => NULL, 'no_hp' => '0812-3456-7890');
check('Nomor sah, tanpa follow up terbuka → dibuatkan', $M::skip_reason($c, FALSE) === NULL);
check('Jangan dihubungi → dilewati lebih dulu', $M::skip_reason(array('jangan_hubungi_pada' => '2026-12-01 10:00:00') + $c, TRUE) === 'jangan');
check('Nomor tidak sah → dilewati', $M::skip_reason(array('no_hp' => '12345') + $c, FALSE) === 'nomor');
check('Masih punya follow up terbuka → dilewati', $M::skip_reason($c, TRUE) === 'terbuka');

$t     = array('nama_customer' => 'IBU SALSA NABILA', 'terakhir' => '2026-12-20 10:05:00');
$items = array(array('nama_barang' => 'TONER UJI', 'kode_barang' => 'T'), array('nama_barang' => 'SERUM UJI', 'kode_barang' => 'S'));
$usage = array('S' => array('nama_barang' => 'SERUM UJI', 'cara_pakai' => 'Pagi & malam'));
$v = $M::vars($t, $items, array('fixed' => '', 'codes' => array('T', 'S'), 'usage' => $usage,
	'skin' => array('tanggal' => '2026-11-02', 'ringkasan' => 'pori-pori besar')));
check('Variabel: nama panggilan, produk urut nama, tanggal belanja', $v['nama'] === 'Salsa' && $v['produk'] === 'SERUM UJI dan TONER UJI'
	&& $v['tanggal_belanja'] === tanggal_indo('2026-12-20', 'short').' 2026');
check('Cara pakai hanya barang yang diisi; cek kulit terakhir', $v['cara_pakai'] === 'Pagi & malam'
	&& $v['tanggal_cek'] === tanggal_indo('2026-11-02', 'short').' 2026' && $v['ringkasan_kulit'] === 'pori-pori besar');
$v = $M::vars($t, $items, array('fixed' => 'MASKER UJI', 'codes' => array('M'), 'usage' => $usage, 'skin' => NULL));
check('Barang disaring → {produk} barang itu; tanpa cek kulit → kosong (variabel dibiarkan)', $v['produk'] === 'MASKER UJI'
	&& $v['cara_pakai'] === '' && $v['tanggal_cek'] === '' && $v['ringkasan_kulit'] === '');

echo $failures ? PHP_EOL.$failures.' GAGAL'.PHP_EOL : PHP_EOL.'SEMUA LULUS'.PHP_EOL;
exit($failures ? 1 : 0);

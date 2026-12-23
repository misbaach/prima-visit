<?php
/**
 * Unit test hasil kampanye follow up PDC tanpa database (migrasi 100) — Pdc_followup_campaign_model::default_name &
 * Pdc_campaign_report_model::with_rates / totals:
 *   php tools/tests/unit/kampanye_follow_up.php      (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
date_default_timezone_set('Asia/Jakarta');
class MY_Model {}   // cukup untuk memuat method statis model
require_once APPPATH.'helpers/format_helper.php';
require_once APPPATH.'models/Pdc_followup_campaign_model.php';
require_once APPPATH.'models/Pdc_campaign_report_model.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

$C = 'Pdc_followup_campaign_model';
$R = 'Pdc_campaign_report_model';
check('Nama bawaan: label filter + rentang periode', $C::default_name(array('Belanja ≥ Rp200.000', 'Pelanggan lama'), '2026-12-01',
	'2026-12-23') === 'Belanja ≥ Rp200.000, Pelanggan lama · 1–'.tanggal_indo('2026-12-23', 'short').' 2026');
check('Tanpa filter → "Semua pembeli"', strpos($C::default_name(array(), '2026-12-23', '2026-12-23'), 'Semua pembeli · ') === 0);
$long = $C::default_name(array(str_repeat('Barang: SERUM UJI SANGAT PANJANG ', 6)), '2026-11-01', '2026-12-23');
check('Nama terlalu panjang dipotong ≤ '.$C::NAME_MAX.' karakter dengan elipsis', mb_strlen($long) === $C::NAME_MAX
	&& mb_substr($long, -1) === '…');

$r = $R::with_rates(array('terkirim' => 0, 'dibalas' => 0, 'membeli' => 0));
check('Belum ada yang terkirim → tingkat kosong (bukan 0%)', $r['balas'] === NULL && $r['beli'] === NULL);
$r = $R::with_rates(array('terkirim' => '3', 'dibalas' => '2', 'membeli' => '1'));
check('Tingkat dibulatkan dari terkirim: 2/3 = 67%, 1/3 = 33%', $r['balas'] === 67 && $r['beli'] === 33);

$row = function ($total, $sent, $replied, $bought, $omzet) {
	return array('total' => $total, 'terkirim' => $sent, 'belum' => $total - $sent, 'batal' => 0, 'dibalas' => $replied,
		'membeli' => $bought, 'omzet' => $omzet);
};
$t = $R::totals(array($row(10, 8, 4, 2, 500000), $row(5, 2, 1, 1, 150000)));
check('Total: jumlah kampanye, follow up, terkirim, membeli, omzet', $t['kampanye'] === 2 && $t['total'] === 15 && $t['terkirim'] === 10
	&& $t['belum'] === 5 && $t['membeli'] === 3 && $t['omzet'] === 650000);
check('Total: tingkat dari semua terkirim (3/10 = 30%, 5/10 = 50%)', $t['beli'] === 30 && $t['balas'] === 50);
$t = $R::totals(array());
check('Tanpa kampanye: semua 0, tingkat kosong', $t['kampanye'] === 0 && $t['total'] === 0 && $t['beli'] === NULL);

echo $failures ? PHP_EOL.$failures.' GAGAL'.PHP_EOL : PHP_EOL.'SEMUA LULUS'.PHP_EOL;
exit($failures ? 1 : 0);

<?php
/**
 * Unit test saran produk dari hasil cek kulit PDC (migrasi 092): Pdc_skin_suggestion_model::summarize & phrase, tanpa database —
 * nama produk rekaan. Hasil urut seperti Skin_analysis_model::METRICS, produk unik & diringkas (tanpa "PRIMADERMA "),
 * {ringkasan_kulit} = "pori-pori, sebum berminyak dan kilau kulit".
 * php tools/tests/unit/saran_kulit.php   (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
class MY_Model {}   // model hanya dipakai lewat metode statis
require_once APPPATH.'helpers/format_helper.php';
require_once APPPATH.'models/Pdc_skin_suggestion_model.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

$row = function ($metrik, $status, $produk) { return array('metrik' => $metrik, 'status' => $status, 'nama_produk' => $produk); };
$sum = Pdc_skin_suggestion_model::summarize(array(
	$row('sebum', 'Berminyak', 'PRIMADERMA SERUM UJI A'),
	$row('radiance', 'Buruk', 'PRIMADERMA KRIM UJI B'),
	$row('pores', 'Buruk', 'PRIMADERMA SERUM UJI A'),
	$row('pores', 'Buruk', 'TONER UJI C'),
));
check('Hasil urut METRICS (pori-pori, sebum, kilau kulit), bukan urutan baris', array_column($sum['hasil'], 'metrik') === array('pores', 'sebum', 'radiance'));
check('Pori-pori → dua produk, nama diringkas', $sum['hasil'][0]['produk'] === array('SERUM UJI A', 'TONER UJI C'));
check('Label & status ikut', $sum['hasil'][0]['label'] === 'Pori-pori' && $sum['hasil'][0]['status'] === 'Buruk');
check('Produk unik di semua hasil', $sum['produk'] === array('SERUM UJI A', 'TONER UJI C', 'KRIM UJI B'));
check('Ringkasan: "pori-pori, sebum berminyak dan kilau kulit"', $sum['ringkasan'] === 'pori-pori, sebum berminyak dan kilau kulit');

$one = Pdc_skin_suggestion_model::summarize(array($row('porphyrin', 'Buruk', 'SABUN UJI D')));
check('Satu hasil: keterangan dalam kurung dibuang ("porfirin")', $one['ringkasan'] === 'porfirin');
$two = Pdc_skin_suggestion_model::summarize(array($row('skin_tone', 'Normal', 'X'), $row('sebum', 'Kering', 'Y')));
check('Dua hasil: "A dan B"; sebum memakai statusnya', $two['ringkasan'] === 'sebum kering dan skin tone');

$none = Pdc_skin_suggestion_model::summarize(array());
check('Tanpa saran → kosong ({ringkasan_kulit} dibiarkan)', $none === array('hasil' => array(), 'produk' => array(), 'ringkasan' => ''));

echo $failures ? "$failures FAILED".PHP_EOL : 'ALL PASSED'.PHP_EOL;
exit($failures ? 1 : 0);

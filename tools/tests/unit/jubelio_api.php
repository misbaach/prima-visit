<?php
/**
 * Unit test Jubelio_api: coba ulang SEKALI untuk galat sesaat (tidak bisa dihubungi, HTTP 429/502/503/504), tanpa coba
 * ulang untuk galat lain (login salah, HTTP 500). Tanpa database & tanpa internet — jawaban HTTP diganti skrip:
 *   php tools/tests/unit/jubelio_api.php      (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
require_once dirname(__DIR__, 3).'/application/libraries/Jubelio_api.php';

/** Jubelio_api dengan jawaban HTTP berurutan dari $script: [status, isi] atau RuntimeException (tidak bisa dihubungi) */
class Scripted_jubelio_api extends Jubelio_api {

	public $script = array();
	public $calls  = 0;

	protected function _transport($curl, array $args)
	{
		$this->calls++;
		$next = array_shift($this->script);
		if ($next === NULL) throw new LogicException('Permintaan ke-'.$this->calls.' tidak ada di skrip.');
		if ($next instanceof Exception) throw $next;
		return $next;
	}
}

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

/** @return array [hasil get() atau pesan galat, jumlah permintaan HTTP] */
function scenario(array $script)
{
	$api = new Scripted_jubelio_api(array('base_url' => 'https://contoh.invalid/', 'email' => 'a@b.c', 'password' => 'x', 'retry_wait' => 0));
	$api->script = $script;
	try{
		$result = $api->get('sales/orders/1');
	}
	catch (RuntimeException $e){
		$result = $e->getMessage();
	}
	return array($result, $api->calls);
}

$token = array(200, '{"token":"t"}');
$order = array(200, '{"salesorder_id":1}');
$down  = new RuntimeException('Jubelio tidak bisa dihubungi: Could not resolve host');

list($r, $n) = scenario(array($token, $order));
check('Normal: login + 1 permintaan, tanpa coba ulang', $r === array('salesorder_id' => 1) && $n === 2);

list($r, $n) = scenario(array(array(502, 'Bad Gateway'), $token, $order));
check('Login HTTP 502 → dicoba ulang sekali lalu berhasil', $r === array('salesorder_id' => 1) && $n === 3);

list($r, $n) = scenario(array($token, $down, $order));
check('Tidak bisa dihubungi (DNS) → dicoba ulang sekali lalu berhasil', $r === array('salesorder_id' => 1) && $n === 3);

foreach (array(429, 503, 504) as $status){
	list($r, $n) = scenario(array($token, array($status, ''), $order));
	check('HTTP '.$status.' → dicoba ulang sekali', $r === array('salesorder_id' => 1) && $n === 3);
}

list($r, $n) = scenario(array($token, array(502, ''), array(502, '')));
check('HTTP 502 dua kali → berhenti setelah 1 coba ulang, galat menyebut 502', is_string($r) && strpos($r, 'HTTP 502') !== FALSE && $n === 3);

list($r, $n) = scenario(array($token, $down, $down));
check('Tidak bisa dihubungi dua kali → galat dilaporkan', is_string($r) && strpos($r, 'tidak bisa dihubungi') !== FALSE && $n === 3);

list($r, $n) = scenario(array(array(401, '{"message":"invalid"}')));
check('Login salah (HTTP 401) → TIDAK dicoba ulang', is_string($r) && strpos($r, 'Login Jubelio gagal') !== FALSE && $n === 1);

list($r, $n) = scenario(array($token, array(500, '')));
check('HTTP 500 → TIDAK dicoba ulang', is_string($r) && strpos($r, 'HTTP 500') !== FALSE && $n === 2);

echo $failures ? $failures.' FAILED'.PHP_EOL : 'ALL PASSED'.PHP_EOL;
exit($failures ? 1 : 0);

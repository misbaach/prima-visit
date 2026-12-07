<?php
/**
 * Unit test Ufi_api (penghubung API data pabrik), tanpa database & tanpa internet:
 *   php tools/tests/unit/ufi_api.php      (atau: bash tools/tests/run.sh unit)
 * Memakai mode berkas (file://) yang juga dipakai uji E2E; panggilan HTTP sungguhan tidak diuji di sini.
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
putenv('PF_UFI_API_BASE');   // jangan terpengaruh env run.sh
require_once dirname(__DIR__, 3).'/application/libraries/Ufi_api.php';

$failures = 0;
$tmp = sys_get_temp_dir().'/pf-ufi-'.getmypid().'/';
@mkdir($tmp);
file_put_contents($tmp.'store.json', '[{"code_internal":"OTL1","name":"A"},{"code_internal":"OTL2","name":"B"}]');
file_put_contents($tmp.'kosong.json', '[]');
file_put_contents($tmp.'objek.json', '{"data":[{"code_internal":"OTL1"}]}');
file_put_contents($tmp.'rusak.json', '<html>bukan json</html>');

function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

/** @return string|NULL pesan galat bila $work melempar RuntimeException */
function error_of(callable $work)
{
	try{ $work(); return NULL; }
	catch (RuntimeException $e){ return $e->getMessage(); }
}

$api = new Ufi_api(array('base_url' => 'file://'.$tmp));
$rows = $api->fetch('store');
check('Mode berkas: daftar 2 baris terbaca', count($rows) === 2 && $rows[1]['code_internal'] === 'OTL2');
check('Daftar kosong diterima apa adanya (pemanggil yang memutuskan)', $api->fetch('kosong') === array());
check('Jawaban berbentuk objek ditolak ("bukan daftar data")', strpos((string) error_of(function () use ($api) { $api->fetch('objek'); }), 'bukan daftar data') !== FALSE);
check('Jawaban bukan JSON ditolak', error_of(function () use ($api) { $api->fetch('rusak'); }) !== NULL);
check('Berkas tidak ada → galat jelas', strpos((string) error_of(function () use ($api) { $api->fetch('tidak_ada'); }), 'tidak ditemukan') !== FALSE);

putenv('PF_UFI_API_BASE=file://'.$tmp);
check('Env PF_UFI_API_BASE menimpa base_url dari konfigurasi', count((new Ufi_api(array('base_url' => 'https://contoh.invalid/')))->fetch('store')) === 2);
putenv('PF_UFI_API_BASE');

$headers = (new ReflectionMethod('Ufi_api', '_headers'));
$headers->setAccessible(TRUE);
$plain = $headers->invoke(new Ufi_api());
$token = $headers->invoke(new Ufi_api(array('token' => 'TOKEN-UJI', 'session_token' => 'SESI-UJI')));
check('Tanpa token: header BZ-TOKEN / sessionToken tidak dikirim', ! preg_grep('/^(BZ-TOKEN|sessionToken):/', $plain));
check('Dengan token: header BZ-TOKEN & sessionToken dikirim', in_array('BZ-TOKEN: TOKEN-UJI', $token, TRUE) && in_array('sessionToken: SESI-UJI', $token, TRUE));
check('Base bawaan = server produksi pabrik', (new ReflectionProperty('Ufi_api', 'config'))->getDeclaringClass()->getConstant('DEFAULT_BASE') === 'https://ufiapi.unitedfarmatic.com/api/ba-modules-report/');

// Cadangan tanpa curl (stream HTTPS, hosting yang menonaktifkan curl_exec): kode status dibaca dari header jawaban
check('Status stream: 200 dibaca dari header', Ufi_api::status_of(array('HTTP/1.1 200 OK', 'Content-Type: application/json')) === 200);
check('Status stream: setelah pengalihan dipakai status terakhir', Ufi_api::status_of(array('HTTP/1.1 301 Moved', 'Location: x', 'HTTP/2 500')) === 500);
check('Status stream: tanpa baris status = 0 (dianggap tidak terhubung)', Ufi_api::status_of(array()) === 0);

array_map('unlink', glob($tmp.'*.json'));
@rmdir($tmp);
echo ($failures ? $failures.' FAILED' : 'ALL PASSED').PHP_EOL;
exit($failures ? 1 : 0);

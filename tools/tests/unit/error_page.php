<?php
/**
 * Unit test halaman error (helpers/error_page_helper.php), tanpa database & tanpa CI: isi halaman 500 (dipakai hook Error_page saat
 * exception/fatal error, tidak bisa dipicu aman dari e2e), teks di-escape, tombol hanya ke situs sendiri, JSON untuk AJAX:
 * php tools/tests/unit/error_page.php   (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
define('VIEWPATH', APPPATH.'views/');
require_once APPPATH.'helpers/error_page_helper.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

function request(array $server)
{
	$_SERVER = $server + array('SCRIPT_NAME' => '/index.php', 'REQUEST_URI' => '/stok', 'REQUEST_METHOD' => 'GET', 'HTTP_HOST' => 'prima.test');
}

request(array());
$html = pf_error_page_html(500);
check('500: halaman lengkap dengan kode, label & judul', strpos($html, 'data-error-page="500"') !== FALSE && strpos($html, 'Gangguan server') !== FALSE
	&& strpos($html, 'Layanan sedang bermasalah') !== FALSE);
check('500: ilustrasi maskot inline (tanpa permintaan gambar terpisah)', strpos($html, '<svg') !== FALSE && strpos($html, 'class="maskot"') !== FALSE);
check('500: tanpa placeholder tersisa', ! preg_match('/\{[A-Z]+\}/', $html));
check('500 (GET): tombol "Coba lagi" ke alamat ini + "Ke Beranda"', strpos($html, 'href="/stok" data-error-action="retry"') !== FALSE
	&& strpos($html, 'href="/" data-error-action="home"') !== FALSE);
check('Font dari folder aplikasi sendiri (CSP font-src self)', strpos($html, "url('/assets/fonts/plus-jakarta-sans") !== FALSE);

request(array('REQUEST_METHOD' => 'POST'));
check('500 (POST): tanpa "Coba lagi" (tidak mengulang kiriman lewat GET)', strpos(pf_error_page_html(500), 'data-error-action="retry"') === FALSE);

request(array('REQUEST_URI' => '//situs-lain.test/x'));
check('Alamat //host-lain tidak dijadikan tombol "Coba lagi"', pf_error_page_retry() === NULL);
request(array('REQUEST_URI' => 'http://situs-lain.test/x'));
check('Alamat absolut (bentuk proxy) tidak dijadikan tombol "Coba lagi"', pf_error_page_retry() === NULL);

request(array('HTTP_REFERER' => 'http://prima.test/dashboard'));
check('Kembali: halaman asal di situs sendiri dipakai', pf_error_page_referer() === 'http://prima.test/dashboard');
request(array('HTTP_REFERER' => 'https://situs-lain.test/dashboard'));
check('Kembali: halaman asal situs lain diabaikan', pf_error_page_referer() === NULL);
request(array('HTTP_REFERER' => 'javascript:alert(1)'));
check('Kembali: skema javascript: diabaikan', pf_error_page_referer() === NULL);
request(array('HTTP_REFERER' => 'http://prima.test/stok'));
check('Kembali (GET): halaman ini sendiri tidak dijadikan tombol', pf_error_page_referer() === NULL);
request(array('HTTP_REFERER' => 'http://prima.test/login', 'REQUEST_URI' => '/login', 'REQUEST_METHOD' => 'POST'));
check('Kembali (POST, mis. 419 login): boleh ke formulir yang sama', pf_error_page_referer() === 'http://prima.test/login');

request(array('HTTP_REFERER' => 'http://prima.test/a"><script>'));
$html = pf_error_page_html(403, array('detail' => 'Anda masuk sebagai <b>Uji</b> & "Kutip"'));
check('Detail di-escape (tanpa HTML mentah)', strpos($html, '&lt;b&gt;Uji&lt;/b&gt; &amp; &quot;Kutip&quot;') !== FALSE && strpos($html, '<b>Uji') === FALSE);
check('Alamat Kembali di-escape', strpos($html, '<script>') === FALSE && strpos($html, '&quot;&gt;&lt;script&gt;') !== FALSE);

request(array());
$html = pf_error_page_html(400);
check('Kode lain (400): teks umum + ilustrasi 500, kode tetap tampil', strpos($html, 'Permintaan tidak bisa diproses') !== FALSE
	&& strpos($html, 'data-error-page="400"') !== FALSE && strpos($html, 'class="maskot"') !== FALSE);
foreach (array(403, 404, 419, 429, 503) as $code){
	check($code.': punya ilustrasi sendiri', is_file(VIEWPATH.'errors/art/'.$code.'.svg') && strpos(pf_error_page_html($code), 'class="maskot"') !== FALSE);
}

request(array('HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'));
$json = json_decode(pf_error_page_body(503), TRUE);
check('AJAX: JSON {ok:false, message} — bukan HTML', $json === array('ok' => FALSE, 'message' => PF_ERROR_PAGES[503]['json']));
$json = json_decode(pf_error_page_body(429, array('detail' => 'Coba lagi dalam 3 menit.')), TRUE);
check('AJAX: detail dipakai sebagai pesan', $json['message'] === 'Coba lagi dalam 3 menit.');

echo $failures ? PHP_EOL.$failures.' cek GAGAL'.PHP_EOL : PHP_EOL.'Semua cek lulus'.PHP_EOL;
exit($failures ? 1 : 0);

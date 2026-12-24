<?php
/**
 * Unit test pembaca laporan Mark-Vu tanpa jaringan & database (Analisis Kulit Retail Tahap 1) — Markvu_report dengan laporan fiktif
 * tools/tests/fixtures/markvu/:
 *   php tools/tests/unit/markvu_laporan.php      (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
date_default_timezone_set('Asia/Jakarta');
require_once APPPATH.'core/Domain_exception.php';
require_once APPPATH.'libraries/Markvu_report.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}
/** @return string pesan Domain_exception, '' bila tidak gagal */
function fails(callable $fn)
{
	try{ $fn(); return ''; }
	catch (Domain_exception $e){ return $e->getMessage(); }
}

$M    = 'Markvu_report';
$dir  = dirname(__DIR__).'/fixtures/markvu/';
$rep  = file_get_contents($dir.'laporan.json');
$mea  = file_get_contents($dir.'pengukuran.json');
$CFXH = '11111111-2222-4333-8444-555555555555';
$JGBM = 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';
$QR   = 'https://aisiausa.umersoft.com:8861/index.html?activeKey=2&jgbm='.$JGBM.'&cfxh='.$CFXH.'&xtyy=Indonesia';

// ---------------------------------------------------------------- tautan QR
$link = $M::parse_link('  '.$QR.' ');
check('Tautan QR → cfxh, jgbm, tautan baku', $link === array('cfxh' => $CFXH, 'jgbm' => $JGBM, 'tautan' => $QR));
check('Huruf besar & urutan parameter lain → bentuk baku sama', $M::parse_link('HTTPS://AISIAUSA.umersoft.com:8861/index.html?xtyy=English&cfxh='
	.strtoupper($CFXH).'&jgbm='.$JGBM.'&lain=1') === $link);
$bad = array('http://aisiausa.umersoft.com:8861/index.html?jgbm='.$JGBM.'&cfxh='.$CFXH, 'https://aisiausa.umersoft.com/index.html?jgbm='.$JGBM.'&cfxh='.$CFXH,
	'https://evil.example:8861/index.html?jgbm='.$JGBM.'&cfxh='.$CFXH, 'https://aisiausa.umersoft.com.evil.example:8861/?jgbm='.$JGBM.'&cfxh='.$CFXH,
	'https://aisiausa.umersoft.com:8861/index.html?jgbm='.$JGBM.'&cfxh=bukan-uuid', 'https://aisiausa.umersoft.com:8861/index.html?cfxh='.$CFXH, 'teks biasa', '');
check('Bukan tautan laporan Mark-Vu (http, port lain, domain lain/menyamar, kode salah/kurang, teks) → NULL',
	count(array_filter(array_map(array($M, 'parse_link'), $bad))) === 0);
check('Alamat API hanya memuat kode pemeriksaan', $M::api_urls($CFXH) === array(
	'laporan' => 'https://aisiausa.umersoft.com:8871/api/AisiaO1/GetReportResultItemNewVersion?cfxh='.$CFXH.'&xtyy=Indonesia',
	'pengukuran' => 'https://aisiausa.umersoft.com:8871/api/AisiaO1/GetSkinMeasurement?cfxh='.$CFXH));

// ---------------------------------------------------------------- isi laporan
$n = $M::normalize($link, $rep, $mea);
check('Ringkasan: tanggal, nomor cek, skor total, usia kulit, masalah utama', $n['tanggal'] === '2026-12-20' && $n['nomor_cek'] === '202612200000001'
	&& $n['skor'] === 74 && $n['usia_kulit'] === 29 && $n['masalah_utama'] === 'Pigmentasi');
check('Profil dari alat: nama, HP (angka saja), gender (xb 0 → Perempuan), tanggal lahir', $n['profil']
	=== array('nama' => 'Uji Markvu', 'no_hp' => '081200000001', 'gender' => 'Perempuan', 'tanggal_lahir' => '1995-05-17'));
check('4 skor permukaan & 6 skor lapisan dalam', count($n['permukaan']) === 4 && count($n['dalam']) === 6
	&& implode(',', array_column($n['dalam'], 'nama')) === 'Kerutan,Spot gelap,Pori-Pori,Komedo,Jerawat,Sensitivitas');
check('Satu skor: kode, nama, nilai, tingkat, keterangan', $n['permukaan'][1]
	=== array('kode' => '1008', 'nama' => 'Pigmentasi', 'nilai' => 38, 'tingkat' => 2, 'keterangan' => 'Perawatan kedua'));
check('Rincian minyak T/U & warna kulit', array_keys($n['rincian']) === array('minyak_t', 'minyak_u', 'warna')
	&& $n['rincian']['warna']['tingkat'] === 3 && $n['rincian']['minyak_t']['uraian'] === 'Uraian uji untuk Sebum T - Sedikit Berlebih.');
check('Teks kesimpulan, perhatian, saran', $n['teks']['kesimpulan'] === 'Kesimpulan uji: kulit cukup sehat.' && $n['teks']['saran'] !== '');
$urls = array_column($n['foto'], 'url');
check('Foto: hanya server foto Mark-Vu, tanpa duplikat (putih, 3 rincian, dimensi)', count($n['foto']) === 5
	&& count(array_filter($urls, function ($u) { return strpos($u, 'https://android-o1-images-usa.oss-accelerate.aliyuncs.com/') === 0; })) === 5);
check('Foto berlabel: wajah, nama rincian & dimensi dari laporan', array_column($n['foto'], 'label')
	=== array('Wajah (cahaya putih)', 'Sebum T - Sedikit Berlebih', 'Sebum U - Sedikit Berlebih', 'Warna Kulit', 'Pigmentasi'));
check('Alamat foto: port lain / host lain / http ditolak', ! Markvu_report::photo_url('https://'.Markvu_report::PHOTO_HOST.':8443/a.jpg')
	&& ! Markvu_report::photo_url('https://evil.example/a.jpg') && ! Markvu_report::photo_url('http://'.Markvu_report::PHOTO_HOST.'/a.jpg')
	&& Markvu_report::photo_url('https://'.Markvu_report::PHOTO_HOST.'/a.jpg'));

// ---------------------------------------------------------------- kiriman tablet tidak dipercaya
$edit = function ($json, callable $change) { $d = json_decode($json, TRUE); $change($d); return json_encode($d); };
$other = $M::parse_link(str_replace($CFXH, '11111111-2222-4333-8444-666666666666', $QR));
check('Laporan pemeriksaan lain (cfxh beda dari QR) ditolak', strpos(fails(function () use ($M, $other, $rep, $mea) { $M::normalize($other, $rep, $mea); }), 'tidak cocok') !== FALSE);
$swapped = $edit($rep, function (&$d) { $d['api_data']['cfh'] = '202612200000999'; });
check('Laporan & pengukuran dari pemeriksaan berbeda (cfh beda) ditolak', fails(function () use ($M, $link, $swapped, $mea) { $M::normalize($link, $swapped, $mea); }) !== '');
$shop = $M::parse_link(str_replace($JGBM, 'aaaaaaaa-bbbb-4ccc-8ddd-ffffffffffff', $QR));
check('Kode toko vendor (jgbm) beda ditolak', fails(function () use ($M, $shop, $rep, $mea) { $M::normalize($shop, $rep, $mea); }) !== '');
$gagal = '{"api_code":"21706430","api_message":"x","api_data":{},"success":false}';
check('Jawaban gagal vendor / bukan JSON → "tidak ditemukan"', strpos(fails(function () use ($M, $link, $gagal, $mea) { $M::normalize($link, $gagal, $mea); }), 'tidak ditemukan') !== FALSE
	&& fails(function () use ($M, $link, $mea) { $M::normalize($link, '<html>', $mea); }) !== '');
check('Kiriman terlalu besar ditolak', strpos(fails(function () use ($M, $link, $mea) { $M::normalize($link, str_repeat(' ', Markvu_report::MAX_JSON + 1), $mea); }), 'terlalu besar') !== FALSE);
$future = $edit($mea, function (&$d) { $d['api_data']['cfrq'] = date('Y-m-d', strtotime('+3 day')); });
check('Tanggal pemeriksaan di masa depan ditolak', strpos(fails(function () use ($M, $link, $rep, $future) { $M::normalize($link, $rep, $future); }), 'Tanggal') !== FALSE);
$dirty = $edit($rep, function (&$d) {
	$d['api_data']['zhjcz'] = '250';
	$d['api_data']['PredictAge'] = 'tiga puluh';
	$d['api_data']['zhcfjg'] = '<script>alert(1)</script>Teks <b>tebal</b>'.str_repeat('x', 5000);
	$d['api_data']['sc']['ScoresSc'][0]['jcz'] = '-5';
	$d['api_data']['sc']['ScoresSc'][1]['jcmc'] = array('bukan teks');
	$d['api_data']['WhiteImage'] = 'https://evil.example/foto.jpg';
	$d['api_data']['FsItem']['Image'] = 'http://android-o1-images-usa.oss-accelerate.aliyuncs.com/a.jpg';
	$d['api_data']['Hyxx']['xb'] = '1';
	$d['api_data']['Hyxx']['csrq'] = '2099-01-01';
	$d['api_data']['Hyxx']['sjhm'] = '+62 812-0000-0001';
});
$x = $M::normalize($link, $dirty, $mea);
check('Angka di luar batas / bukan angka → kosong', $x['skor'] === NULL && $x['usia_kulit'] === NULL);
check('Teks tanpa tag & dipotong 3000 huruf', strpos($x['teks']['kesimpulan'], '<') === FALSE && strpos($x['teks']['kesimpulan'], 'Teks tebal') !== FALSE
	&& mb_strlen($x['teks']['kesimpulan']) === 3000);
check('Skor tanpa nilai sah / nama bukan teks dibuang', count($x['permukaan']) === 2);
check('Foto dari domain lain atau http dibuang', count($x['foto']) === 3 && ! preg_grep('/evil|^http:/', array_column($x['foto'], 'url')));
check('xb 1 → Laki-laki; tanggal lahir masa depan → kosong; HP hanya angka', $x['profil']['gender'] === 'Laki-laki'
	&& $x['profil']['tanggal_lahir'] === NULL && $x['profil']['no_hp'] === '6281200000001');
check('Tingkat → label', Markvu_report::LEVELS[1] === 'Sangat perlu perawatan' && Markvu_report::LEVELS[5] === 'Sangat baik');

echo $failures ? "\n$failures GAGAL".PHP_EOL : "\nSemua lulus".PHP_EOL;
exit($failures ? 1 : 0);

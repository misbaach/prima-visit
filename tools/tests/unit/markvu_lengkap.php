<?php
/**
 * Unit test laporan lengkap 3 sisi wajah Mark-Vu tanpa jaringan & database (Analisis Kulit Retail Tahap 3A) — Markvu_full_report
 * dengan jawaban fiktif tools/tests/fixtures/markvu/ (sisi, baumann, cahaya, indikator + laporan & pengukuran Tahap 1):
 *   php tools/tests/unit/markvu_lengkap.php      (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
date_default_timezone_set('Asia/Jakarta');
require_once APPPATH.'core/Domain_exception.php';
require_once APPPATH.'libraries/Markvu_full_report.php';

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

$F    = 'Markvu_full_report';
$dir  = dirname(__DIR__).'/fixtures/markvu/';
$fix  = function ($name) use ($dir) { return json_decode(file_get_contents($dir.$name.'.json'), TRUE); };
$C0   = '11111111-2222-4333-8444-555555555555';
$SIDE = array('depan' => $C0, 'kiri' => '22222222-2222-4333-8444-555555555555', 'kanan' => '33333333-2222-4333-8444-555555555555');
$JGBM = 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';
$link = Markvu_report::parse_link('https://aisiausa.umersoft.com:8861/index.html?jgbm='.$JGBM.'&cfxh='.$C0);
$mea  = file_get_contents($dir.'pengukuran.json');
/** Jawaban fiktif untuk satu sisi: kode pemeriksaan & folder foto diganti (alamat foto tiap sisi berbeda, seperti aslinya) */
$for = function ($answer, $cfxh) use ($C0) {
	return json_decode(str_replace(array($C0, '/uji/uji/'), array($cfxh, '/uji/'.$cfxh.'/'), json_encode($answer, JSON_UNESCAPED_SLASHES)), TRUE);
};
/** Kiriman tablet lengkap 3 sisi; $change mengubahnya sebelum di-encode */
$payload = function (callable $change = NULL) use ($fix, $for, $SIDE) {
	$in = array('sisi' => $fix('sisi'), 'data' => array());
	foreach ($SIDE as $side => $c){
		$d = array('laporan' => $for($fix('laporan'), $c), 'baumann' => $for($fix('baumann'), $c), 'indikator' => array());
		if ($side === 'depan') $d['cahaya'] = $for($fix('cahaya'), $c);
		foreach (array_keys(Markvu_full_report::INDICATORS) as $code){
			$d['indikator'][$code] = json_decode(str_replace('{kode}', $code, json_encode($for($fix('indikator'), $c))), TRUE);
		}
		$in['data'][$c] = $d;
	}
	if ($change) $change($in);
	return json_encode($in);
};

// ---------------------------------------------------------------- isi
$full = $F::read($link, $mea, $payload());
check('3 sisi, urut depan-kiri-kanan, kode tiap sisi', array_keys($full['sisi']) === array('depan', 'kiri', 'kanan')
	&& array_column($full['sisi'], 'cfxh') === array_values($SIDE) && $F::cfxh_list($full) === array_values($SIDE));
$d = $full['sisi']['depan'];
check('Ringkasan sisi: nomor cek, skor, usia kulit, masalah serius', $d['nomor_cek'] === '202612200000001' && $d['skor'] === 74
	&& $d['usia_kulit'] === 29 && $d['masalah'] === array('serius' => 'Pigmentasi', 'sedang' => '', 'umum' => ''));
check('Sisi juga memuat skor permukaan/dalam, rincian, teks (seperti ringkasan QR)', count($d['permukaan']) === 4 && count($d['dalam']) === 6
	&& array_keys($d['rincian']) === array('minyak_t', 'minyak_u', 'warna') && $d['teks']['kesimpulan'] !== '');
check('18 indikator dengan nama & kategori dari peta sendiri (bukan label alat)', count($d['indikator']) === 18
	&& $d['indikator'][1024]['nama'] === 'Tabir surya' && $d['indikator'][1024]['kategori'] === 'matahari'
	&& $d['indikator'][1000]['nama'] === 'Sebum zona T' && strpos(json_encode($full), 'Nama alat') === FALSE);
check('Satu indikator: nilai (pecahan dibulatkan), tingkat, rentang, uraian, perhatian', $d['indikator'][1008]
	=== array('kategori' => 'pigmen', 'nama' => 'Pigmentasi', 'nilai' => 62, 'tingkat' => 3, 'rentang' => 'Rentang uji',
		'uraian' => 'Uraian uji indikator 1008.', 'perhatian' => 'Perhatian uji indikator 1008.'));
check('Baumann: tipe, nama, 8 skala berlabel, teks', $d['baumann']['tipe'] === 'OSPW' && count($d['baumann']['skala']) === 8
	&& $d['baumann']['skala']['W'] === array('nama' => 'Rentan kerut', 'nilai' => 52, 'batas' => 41)
	&& $d['baumann']['saran'] === 'Saran Baumann uji.');
check('Riwayat skor: tanggal & skor saja (kode pemeriksaan lain tidak disimpan)', $d['riwayat'] === array(array('tanggal' => '2026-12-20',
	'skor' => 74)));
check('Kode klasifikasi alat disimpan pendek', $d['kode_alat'] === array('jclx' => 'O', 'wtsx' => 'uji', 'fz' => 'uji', 'sfJcz' => '74'));
check('Rekomendasi produk alat tidak diambil', strpos(json_encode($full), 'Produk uji') === FALSE && ! isset($d['produk']));

// ---------------------------------------------------------------- foto
$by = function ($side, $kind) use ($full) {
	return array_values(array_filter($full['foto'], function ($p) use ($side, $kind) { return $p['sisi'] === $side && $p['jenis'] === $kind; }));
};
check('Foto depan: wajah + 9 cahaya (1200 px) + 18 gambar indikator (800 px)', count($by('depan', 'wajah')) === 1
	&& count($by('depan', 'cahaya')) === 9 && count($by('depan', 'indikator')) === 18
	&& array_unique(array_column($by('depan', 'cahaya'), 'ukuran')) === array(1200)
	&& array_unique(array_column($by('depan', 'indikator'), 'ukuran')) === array(800));
check('Foto kiri & kanan: wajah saja', count($by('kiri', 'wajah')) === 1 && count($by('kanan', 'wajah')) === 1
	&& count($full['foto']) === 30);
check('Label foto Indonesia per sisi; kode cahaya/indikator', $by('depan', 'cahaya')[0]['label'] === 'Depan · Cahaya putih'
	&& $by('depan', 'cahaya')[0]['kode'] === 'WHITE' && $by('kiri', 'wajah')[0]['label'] === 'Kiri · Wajah'
	&& $by('depan', 'indikator')[0]['kode'] === '1000');
check('Semua foto dari server foto Mark-Vu, tanpa duplikat', count(array_unique(array_column($full['foto'], 'url'))) === 30
	&& count(array_filter(array_column($full['foto'], 'url'), array('Markvu_report', 'photo_url'))) === 30);
check('Ringkasan pratinjau', $F::summary($full) === '3 sisi wajah · 54 indikator · 30 foto');
$qr = array('skor' => 70, 'usia_kulit' => 30, 'masalah_utama' => 'Pori-Pori');
$front = $full;
$front['sisi']['depan']['skor'] = 81;
check('Ringkasan utama (Tahap 3B): dari sisi depan bila ada, selain itu ringkasan sisi QR',
	$F::main($qr + array('lengkap' => $front)) === array('skor' => 81, 'usia_kulit' => 29, 'masalah_utama' => 'Pigmentasi')
	&& $F::main($qr) === $qr && $F::main($qr + array('lengkap' => array('sisi' => array_diff_key($full['sisi'], array('depan' => 1))))) === $qr);

// ---------------------------------------------------------------- tidak lengkap tetap terbaca
$partial = $F::read($link, $mea, $payload(function (&$in) use ($SIDE) {
	unset($in['data'][$SIDE['kanan']]['laporan'], $in['data'][$SIDE['depan']]['cahaya'], $in['data'][$SIDE['depan']]['indikator'][1019]);
	$in['data'][$SIDE['kiri']]['baumann'] = array('success' => FALSE, 'api_data' => array());
}));
check('Laporan satu sisi gagal diambil → sisi itu dilewati; foto cahaya/indikator yang gagal dilewati', array_keys($partial['sisi'])
	=== array('depan', 'kiri') && count($partial['sisi']['depan']['indikator']) === 17 && $partial['sisi']['kiri']['baumann'] === NULL
	&& count($partial['foto']) === 1 + 17 + 1);

// ---------------------------------------------------------------- kiriman tablet tidak dipercaya
$rejects = array(
	'Sesi lain (cffz beda)' => function (&$in) { $in['sisi']['api_data'][0]['cffz'] = 'aaaaaaaa-bbbb-4ccc-8ddd-ffffffffffff'; },
	'Daftar sisi tanpa QR yang dipindai' => function (&$in) use ($C0) {
		$in['sisi']['api_data'][1]['cfxh'] = '44444444-2222-4333-8444-555555555555';
	},
	'Sisi ganda' => function (&$in) { $in['sisi']['api_data'][2]['cjbw'] = 'LEFT'; },
	'Sisi tak dikenal' => function (&$in) { $in['sisi']['api_data'][2]['cjbw'] = 'TOP'; },
	'Laporan sisi dari toko vendor lain' => function (&$in) use ($SIDE) { $in['data'][$SIDE['kiri']]['laporan']['api_data']['Jgbm'] = 'x'; },
	'Laporan sisi bernomor cek lain' => function (&$in) use ($SIDE) { $in['data'][$SIDE['kiri']]['laporan']['api_data']['cfh'] = '1'; },
	'Indikator milik sisi lain' => function (&$in) use ($SIDE) {
		$in['data'][$SIDE['depan']]['indikator'][1000]['api_data']['Cfxh'] = $SIDE['kiri'];
	},
	'Baumann milik sisi lain' => function (&$in) use ($SIDE) {
		$in['data'][$SIDE['depan']]['baumann']['api_data']['jffxs'][0]['cfxh'] = $SIDE['kanan'];
	},
	'Foto cahaya milik sisi lain' => function (&$in) use ($SIDE) {
		$in['data'][$SIDE['depan']]['cahaya']['api_data']['Yxcjs'][0]['cfxh'] = $SIDE['kanan'];
	},
	'Laporan sisi QR tidak ada' => function (&$in) use ($C0) { unset($in['data'][$C0]['laporan']); },
	'Daftar sisi gagal' => function (&$in) { $in['sisi'] = array('success' => FALSE); },
);
foreach ($rejects as $label => $change){
	$msg = fails(function () use ($F, $link, $mea, $payload, $change) { $F::read($link, $mea, $payload($change)); });
	check('Ditolak: '.$label, strpos($msg, 'tidak cocok') !== FALSE);
}
check('Bukan JSON / terlalu besar ditolak', fails(function () use ($F, $link, $mea) { $F::read($link, $mea, 'bukan json'); }) !== ''
	&& fails(function () use ($F, $link, $mea) { $F::read($link, $mea, str_repeat(' ', Markvu_full_report::MAX_FULL + 1).'{}'); }) !== '');
$evil = $F::read($link, $mea, $payload(function (&$in) use ($SIDE) {
	$in['data'][$SIDE['depan']]['indikator'][1003]['api_data']['ResultDesc'] = '<script>alert(1)</script>Kerutan halus';
	$in['data'][$SIDE['depan']]['indikator'][1004]['api_data']['Image'] = 'https://evil.example/uji/putih.jpg';
	$in['data'][$SIDE['depan']]['indikator'][1006]['api_data']['jcz'] = '250';
}));
check('Teks tanpa tag, foto di luar server Mark-Vu dibuang, angka di luar batas → NULL',
	$evil['sisi']['depan']['indikator'][1003]['uraian'] === 'alert(1)Kerutan halus' && count($evil['foto']) === 29
	&& $evil['sisi']['depan']['indikator'][1006]['nilai'] === NULL);

echo PHP_EOL.($failures ? "$failures GAGAL" : 'SEMUA LULUS').PHP_EOL;
exit($failures ? 1 : 0);
